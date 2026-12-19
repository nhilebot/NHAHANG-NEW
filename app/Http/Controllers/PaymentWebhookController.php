<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    /**
     * Endpoint nhận biến động số dư từ SePay (MB Bank).
     * POST /api/payments/webhook
     */
    public function handle(Request $request)
    {
        // 1. Xác thực API Key từ SePay: Header "Authorization: Apikey <KEY>"
        $expectedKey = (string) config('services.bank.webhook_secret');
        $authHeader  = (string) $request->header('Authorization', '');

        if (
            $expectedKey === ''
            || !str_starts_with($authHeader, 'Apikey ')
            || !hash_equals($expectedKey, trim(substr($authHeader, 7)))
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        $payload = $request->all();

        // 2. Bỏ qua giao dịch tiền ra
        if (($payload['transferType'] ?? '') !== 'in') {
            return response()->json(['success' => true, 'ignored' => true], 200);
        }

        // 3. Lấy đúng mã chống trùng từ SePay
        $txCode  = 'SEPAY-' . ($payload['id'] ?? ($payload['referenceCode'] ?? uniqid()));
        $amount  = (int) ($payload['transferAmount'] ?? 0);
        $content = trim((string) ($payload['content'] ?? $payload['description'] ?? ''));

        if ($amount <= 0 || $content === '') {
            return response()->json(['success' => true, 'ignored' => true], 200);
        }

        try {
            $result = $this->processTransfer(
                $txCode,
                $amount,
                $content,
                'Tự động xác nhận qua SePay (' . ($payload['gateway'] ?? 'MBBank') . ').'
            );

            return response()->json(array_merge(['success' => true], $result), 200);
        } catch (\DomainException $e) {
            // Vẫn trả HTTP 200 + success:true cho lỗi nghiệp vụ (sai nội dung/thiếu tiền)
            // để SePay không retry lặp lại giao dịch đó liên tục.
            Log::warning('SePay webhook unmatched: ' . $e->getMessage(), [
                'tx_code' => $txCode,
                'amount'  => $amount,
                'content' => $content,
            ]);

            return response()->json([
                'success' => true,
                'matched' => false,
                'message' => $e->getMessage(),
            ], 200);
        }
    }

    /**
     * Hàm đối soát lõi — dùng chung cho cả Webhook thật và chế độ giả lập.
     */
    public function processTransfer(
        string $transactionCode,
        int $amount,
        string $content,
        string $note = 'Đối soát tự động qua chuyển khoản.'
    ): array {
        $result = DB::transaction(function () use ($transactionCode, $amount, $content, $note) {
            // Chống xử lý trùng lặp (Idempotency)
            $existing = Payment::where('transaction_code', $transactionCode)->first();
            if ($existing) {
                return [
                    'success'   => true,
                    'duplicate' => true,
                    'message'   => 'Giao dịch đã được xử lý trước đó.',
                    'bill_id'   => $existing->bill_id,
                ];
            }

            $normalized = strtoupper(preg_replace('/\s+/', '', $content));

            // Trường hợp 1: Thanh toán hóa đơn cuối (HD00001)
            if (preg_match('/HD0*(\d+)/', $normalized, $matches)) {
                $reservationId = (int) $matches[1];
                return $this->settleFinalBill($reservationId, $transactionCode, $amount, $note);
            }

            // Trường hợp 2: Thanh toán tiền cọc đặt bàn (COC00001)
            if (preg_match('/COC0*(\d+)/', $normalized, $matches)) {
                $reservationId = (int) $matches[1];
                return $this->settleDeposit($reservationId, $transactionCode, $amount, $note);
            }

            throw new \DomainException('Không tìm thấy mã hóa đơn (HD...) hoặc mã cọc (COC...) hợp lệ trong nội dung chuyển khoản.');
        });

        // Chỉ gửi email xác nhận đặt bàn 1 lần khi cọc tự động thành công
        if (
            ($result['type'] ?? null) === 'deposit'
            && empty($result['already_paid'])
            && empty($result['duplicate'])
            && !empty($result['reservation_id'])
        ) {
            if ($reservation = Reservation::with('table')->find($result['reservation_id'])) {
                \App\Services\ReservationMailer::sendConfirmedEmail($reservation);
            }
        }

        return $result;
    }

    private function settleFinalBill(int $reservationId, string $transactionCode, int $amount, string $note): array
    {
        $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);

        if ($reservation->payment_status === 'paid' || Bill::where('reservation_id', $reservation->id)->exists()) {
            $bill = Bill::where('reservation_id', $reservation->id)->first();
            return [
                'success'      => true,
                'already_paid' => true,
                'message'      => 'Hóa đơn này đã được thanh toán trước đó.',
                'bill_id'      => $bill?->id,
            ];
        }

        if ($reservation->status !== 'served') {
            throw new \DomainException('Đơn đặt bàn chưa ở trạng thái "Đã lên món" nên chưa thể tự động chốt hóa đơn.');
        }

        $total    = (int) $reservation->total_price;
        $deposit  = min((int) ($reservation->deposit_amount ?? 0), $total);
        $promo    = app(\App\Services\PromotionService::class)->summary($reservation, $total);
        $discount = (int) $promo['discount'];

        $expectedDue = max(0, $total - $discount - $deposit);

        if ($amount < $expectedDue) {
            throw new \DomainException(
                'Số tiền chuyển (' . number_format($amount, 0, ',', '.')
                . 'đ) nhỏ hơn số tiền cần thanh toán (' . number_format($expectedDue, 0, ',', '.') . 'đ).'
            );
        }

        // Chốt khuyến mãi thật
        $discount  = app(\App\Services\PromotionService::class)->settle($reservation, $total);
        $remaining = max(0, $total - $discount - $deposit);
        $paidAt    = now();

        $reservation->status          = 'paid_transfer';
        $reservation->payment_status  = 'paid';
        $reservation->discount_amount = $discount;
        $reservation->paid_at         = $paidAt;
        $reservation->save();

        $bill = Bill::create([
            'reservation_id'  => $reservation->id,
            'bill_code'       => 'HD' . $paidAt->format('Ymd') . '-' . str_pad($reservation->id, 6, '0', STR_PAD_LEFT),
            'subtotal'        => $total,
            'discount_amount' => $discount,
            'deposit_amount'  => $deposit,
            'total_amount'    => max(0, $total - $discount),
            'paid_amount'     => $deposit + $remaining,
            'payment_status'  => 'paid',
            'payment_method'  => 'transfer',
            'issued_at'       => $paidAt,
            'created_by'      => null, // null = hệ thống tự động
        ]);

        if ($remaining > 0) {
            Payment::create([
                'reservation_id'   => $reservation->id,
                'bill_id'          => $bill->id,
                'payment_type'     => 'final',
                'amount'           => $amount,
                'payment_method'   => 'transfer',
                'status'           => 'completed',
                'transaction_code' => $transactionCode,
                'paid_at'          => $paidAt,
                'received_by'      => null,
                'notes'            => $note,
            ]);
        }

        Payment::where('reservation_id', $reservation->id)
            ->where('payment_type', 'deposit')
            ->where('status', 'completed')
            ->whereNull('bill_id')
            ->update([
                'bill_id'    => $bill->id,
                'updated_at' => $paidAt,
            ]);

        if ($order = $reservation->linkedOrder()) {
            $order->update([
                'status'         => 'paid',
                'payment_method' => 'transfer',
            ]);
        }

        return [
            'success'        => true,
            'type'           => 'final',
            'reservation_id' => $reservation->id,
            'bill_id'        => $bill->id,
            'message'        => 'Đã tự động xác nhận thanh toán hóa đơn ' . $bill->bill_code,
        ];
    }

    private function settleDeposit(int $reservationId, string $transactionCode, int $amount, string $note): array
    {
        $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);

        if ($reservation->payment_status === 'deposit_paid') {
            return [
                'success'      => true,
                'already_paid' => true,
                'message'      => 'Đơn đặt bàn này đã được xác nhận cọc trước đó.',
            ];
        }

        if ($reservation->status !== 'pending_deposit') {
            throw new \DomainException('Đơn đặt bàn không còn ở trạng thái chờ cọc.');
        }

        $expectedDeposit = (int) $reservation->deposit_amount;
        if ($amount < $expectedDeposit) {
            throw new \DomainException(
                'Số tiền chuyển (' . number_format($amount, 0, ',', '.')
                . 'đ) nhỏ hơn tiền cọc yêu cầu (' . number_format($expectedDeposit, 0, ',', '.') . 'đ).'
            );
        }

        $paidAt = now();
        $reservation->status          = 'confirmed';
        $reservation->payment_status  = 'deposit_paid';
        $reservation->deposit_paid_at = $paidAt;
        $reservation->save();

        // Tạo Order + đồng bộ món sang order_items để hiện ở tab "Đơn hàng"
        $order = \App\Models\Order::where('reservation_id', $reservation->id)->latest('id')->first();
        if (!$order && (int) $reservation->total_price > 0) {
            $order = \App\Models\Order::create([
                'user_id'        => $reservation->user_id,
                'reservation_id' => $reservation->id,
                'code'           => (string) random_int(100000, 999999),
                'total_price'    => $reservation->total_price,
                'status'         => 'confirmed',
                'payment_method' => 'transfer',
                'table_number'   => $reservation->table_id,
                'name'           => $reservation->full_name,
                'phone'          => $reservation->phone,
                'notes'          => $reservation->notes,
            ]);

            app(\App\Services\ReservationItemService::class)->syncCaches($reservation);

            // Trừ menus.stock cho các món khách đặt trước khi tạo Order tự động
            $preorderItems = \App\Models\ReservationItem::where('reservation_id', $reservation->id)
                ->where('source', \App\Models\ReservationItem::SOURCE_CUSTOMER_PREORDER)
                ->active()
                ->lockForUpdate()
                ->get();

            foreach ($preorderItems as $line) {
                if (!$line->menu_id || $line->active_quantity <= 0) {
                    continue;
                }

                $menu = \App\Models\Menu::whereKey($line->menu_id)->lockForUpdate()->first();
                if ($menu) {
                    $deduct = min((int) $menu->stock, (int) $line->active_quantity);
                    if ($deduct > 0) {
                        $menu->decrement('stock', $deduct);
                    }
                }
            }
        } elseif ($order && $order->status === 'pending_payment') {
            $order->update([
                'status'         => 'confirmed',
                'payment_method' => 'transfer',
            ]);
        }

        // Xóa giỏ hàng tự động sau khi cọc thành công
        if ($reservation->user_id) {
            \App\Models\Cart::where('user_id', $reservation->user_id)->delete();
        }

        Table::where('id', $reservation->table_id)
            ->where('status', 'empty')
            ->update(['status' => 'reserved']);

        Payment::create([
            'reservation_id'   => $reservation->id,
            'payment_type'     => 'deposit',
            'amount'           => $amount,
            'payment_method'   => 'transfer',
            'status'           => 'completed',
            'transaction_code' => $transactionCode,
            'paid_at'          => $paidAt,
            'received_by'      => null,
            'notes'            => $note,
        ]);

        return [
            'success'        => true,
            'type'           => 'deposit',
            'reservation_id' => $reservation->id,
            'message'        => 'Đã tự động xác nhận tiền cọc đặt bàn.',
        ];
    }
}