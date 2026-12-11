<?php

namespace App\Services;

use App\Exceptions\LateCancellationRequiresConfirmation;
use App\Models\Reservation;
use App\Models\Table;
use Illuminate\Support\Facades\DB;

/**
 * Nghiệp vụ Hủy đặt bàn & Hoàn/Mất cọc. Dùng chung cho:
 *  - nút Hủy trên Website khách hàng,
 *  - nút Hủy / "Khách không đến" trên trang Quản lý (Staff/Admin),
 *  - lệnh tự quét No-show (php artisan reservations:mark-no-shows).
 *
 * Mốc thời gian lấy từ config/booking.php (FREE_CANCEL_MINUTES, NO_SHOW_GRACE_MINUTES).
 */
class ReservationCancellationService
{
    public function __construct(
        private ReservationItemService $items
    ) {}

    /**
     * Hủy đặt bàn.
     *
     * @param int|null $ownerId     Khách gọi: truyền user_id để chỉ hủy được đơn của chính mình. Staff/Admin: null.
     * @param int|null $actorId     Người thao tác (ghi vào cancelled_by / refunded_by).
     * @param bool     $confirmLate Đã bấm "Đồng ý" ở popup cảnh báo hủy muộn.
     *
     * @throws LateCancellationRequiresConfirmation khi hủy muộn mà chưa xác nhận popup
     * @throws \DomainException                     khi đơn không đủ điều kiện hủy
     */
    public function cancel(int $reservationId, ?int $ownerId, ?int $actorId, bool $confirmLate = false, ?string $reason = null): Reservation
    {
        return DB::transaction(function () use ($reservationId, $ownerId, $actorId, $confirmLate, $reason) {
            $query = Reservation::lockForUpdate();
            if ($ownerId !== null) {
                $query->where('user_id', $ownerId);
            }
            $reservation = $query->findOrFail($reservationId);

            if (!$reservation->isCancellable()) {
                throw new \DomainException('Đơn đặt bàn này không thể hủy ở trạng thái hiện tại (khách đã nhận bàn hoặc đơn đã đóng).');
            }

            // TH2 / TH3: đã cọc (nhân viên đã xác nhận nhận tiền cọc)
            if ($reservation->hasDepositHeld()) {
                if ($reservation->isWithinFreeCancelWindow()) {
                    return $this->finalize($reservation, Reservation::CANCEL_FREE, $actorId, $reason);
                }

                if (!$confirmLate) {
                    throw new LateCancellationRequiresConfirmation(Reservation::lateCancelWarning());
                }

                return $this->finalize($reservation, Reservation::CANCEL_LATE, $actorId, $reason);
            }

            // TH1: chưa cọc (PENDING)
            if ($reservation->status === 'pending_deposit' || $reservation->payment_status === 'unpaid') {
                // Khách đã gửi biên lai nhưng nhân viên chưa đối soát: khách không tự hủy.
                if ($reservation->payment_status === 'deposit_submitted') {
                    if ($ownerId !== null) {
                        throw new \DomainException('Bạn đã gửi biên lai chuyển khoản, đang chờ nhân viên đối soát. Vui lòng liên hệ nhà hàng nếu muốn hủy.');
                    }

                    throw new \DomainException('Đơn đã gửi biên lai. Nhân viên cần đối chiếu giao dịch và sử dụng chức năng hủy khi xác nhận chưa nhận được tiền.');
                }

                return $this->finalize($reservation, Reservation::CANCEL_UNPAID, $actorId, $reason);
            }

            throw new \DomainException('Đơn đặt bàn này không đủ điều kiện hủy.');
        });
    }

    /**
     * Nhân viên hủy đơn đã gửi biên lai sau khi đã đối chiếu và xác nhận
     * giao dịch chưa được ghi nhận. Không hoàn tiền, không mất cọc.
     */
    public function cancelUnreceivedDeposit(int $reservationId, int $actorId, ?string $reason = null): Reservation
    {
        return DB::transaction(function () use ($reservationId, $actorId, $reason) {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);

            if (!$reservation->isAwaitingDepositConfirmation()) {
                throw new \DomainException('Đơn không còn ở trạng thái chờ xác nhận tiền cọc.');
            }

            if ($reservation->deposit_check_status !== 'not_found') {
                throw new \DomainException('Vui lòng kiểm tra tài khoản ngân hàng và ghi nhận chưa tìm thấy giao dịch trước khi hủy.');
            }

            // Dùng chung quy trình giải phóng món, hóa đơn và bàn.
            // CANCEL_UNPAID không tạo nghiệp vụ hoàn tiền hoặc mất cọc.
            $cancelled = $this->finalize(
                $reservation,
                Reservation::CANCEL_UNPAID,
                $actorId,
                $reason ?: 'Nhân viên xác nhận chưa nhận được giao dịch tiền cọc'
            );

            // Biên lai chỉ là ảnh đối chiếu; giao dịch chưa vào tài khoản nên đơn không được xem là đã thanh toán.
            $cancelled->payment_status = 'unpaid';
            $cancelled->refund_status = null;
            $cancelled->refunded_at = null;
            $cancelled->refunded_by = null;
            $cancelled->forfeited_at = null;
            $cancelled->save();

            return $cancelled;
        });
    }

    /**
     * TH4 - Khách không đến: hiện tại > giờ hẹn + NO_SHOW_GRACE_MINUTES mà chưa check-in.
     * CHỈ áp dụng cho đơn ĐÃ XÁC NHẬN CỌC (hasDepositHeld). Đơn PENDING (chưa xác nhận cọc)
     * KHÔNG bao giờ bị hệ thống tự hủy: nhân viên tự quyết định.
     * Mất 100% cọc (FORFEITED), mở lại bàn. $actorId = null nghĩa là hệ thống tự quét.
     */
    public function markNoShow(int $reservationId, ?int $actorId = null): Reservation
    {
        return DB::transaction(function () use ($reservationId, $actorId) {
            $reservation = Reservation::lockForUpdate()->findOrFail($reservationId);

            if (!$reservation->hasDepositHeld()) {
                throw new \DomainException('Chỉ đánh dấu "Khách không đến" cho đơn đã xác nhận cọc và chưa check-in.');
            }

            if (!$reservation->isNoShowDue()) {
                throw new \DomainException(
                    'Chưa quá thời gian giữ bàn (' . Reservation::noShowGraceMinutes() . ' phút sau giờ hẹn).'
                );
            }

            return $this->finalize($reservation, Reservation::CANCEL_NO_SHOW, $actorId, Reservation::NO_SHOW_REASON);
        });
    }

    /**
     * Quét No-show: đánh dấu mọi đơn đã xác nhận cọc, chưa check-in, quá hạn giữ bàn. Trả về số đơn đã xử lý.
     * Gọi định kỳ (scheduler mỗi phút) VÀ gọi "lazy" mỗi khi tải trang danh sách đặt bàn / bàn trống
     * để trạng thái luôn được cập nhật tức thì, kể cả khi scheduler chưa chạy.
     * Giờ hẹn luôn được ghép theo múi giờ config('booking.timezone') = Asia/Ho_Chi_Minh.
     */
    public function scanNoShows(): int
    {
        $tz    = config('booking.timezone', config('app.timezone'));
        $today = now($tz)->toDateString();

        $ids = Reservation::query()
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('payment_status', 'deposit_paid')
            ->whereDate('reservation_date', '<=', $today)
            ->orderBy('id')
            ->get()
            ->filter(fn (Reservation $r) => $r->isNoShowDue())
            ->pluck('id');

        $done = 0;
        foreach ($ids as $id) {
            try {
                $this->markNoShow((int) $id, null);
                $done++;
            } catch (\DomainException $e) {
                // Đơn vừa được xử lý (check-in/hủy) giữa lúc quét: bỏ qua.
            }
        }

        return $done;
    }

    /**
     * Áp dụng kết quả hủy (đã khóa dòng, trong transaction):
     * trả món/nguyên liệu, hủy hóa đơn liên kết, ghi hoàn/mất cọc, mở lại bàn.
     */
    private function finalize(Reservation $reservation, string $type, ?int $actorId, ?string $reason): Reservation
    {
        // 1) Hủy món đặt trước: hoàn số phần món (menus.stock) đã giữ + xử lý nguyên liệu
        //    (nhả phần đang giữ / hoàn phần đã xuất chưa nấu / ghi hao hụt phần đã nấu).
        //    Hàm này chỉ hoàn phần còn hiệu lực nên gọi lại không bao giờ hoàn trùng.
        $this->items->cancelAllForReservation($reservation, $actorId, $reason);
        $reservation->refresh();

        // 2) Trạng thái đơn + kết quả cọc.
        $reservation->status       = 'cancelled';
        $reservation->cancel_type  = $type;
        $reservation->cancelled_at = now();
        $reservation->cancelled_by = $actorId;
        if ($reason) {
            $reservation->cancellation_reason = mb_substr($reason, 0, 1000);
        }

        $depositHeld = $reservation->payment_status === 'deposit_paid';

        if ($type === Reservation::CANCEL_FREE) {
            // Hoàn 100% cọc, KHÔNG tính vào doanh thu.
            // CHỈ ghi nhận "Chờ hoàn cọc": nhân viên phải chuyển khoản ngoài hệ thống rồi bấm
            // "Xác nhận đã hoàn cọc" (ReservationController::confirmRefund) mới chuyển sang "refunded".
            $reservation->refund_status = Reservation::REFUND_PENDING;
            $reservation->refunded_at   = null;
            $reservation->refunded_by   = null;
        } elseif ($depositHeld) {
            // Hủy muộn / No-show: giữ 100% cọc => doanh thu phạt cọc.
            $reservation->refund_status = Reservation::REFUND_FORFEITED;
            $reservation->forfeited_at  = now();
        }
        // Đơn chưa được xác nhận đã nhận tiền: không phát sinh hoàn tiền hoặc mất cọc.
        // refund_status giữ nguyên null.

        $reservation->save();

        // 3) Hủy hóa đơn liên kết (nếu có, chưa thanh toán).
        $order = \App\Models\Order::where('reservation_id', $reservation->id)->lockForUpdate()->first();
        if ($order && !in_array($order->status, ['paid', 'completed'], true)) {
            $order->status = 'cancelled';
            $order->save();
        }

        // 4) Mở lại bàn trống ngay (nếu không còn đơn khác giữ bàn).
        $this->releaseTableIfFree($reservation);

        return $reservation;
    }

    private function releaseTableIfFree(Reservation $reservation): void
    {
        $stillUsed = Reservation::where('table_id', $reservation->table_id)
            ->where('id', '!=', $reservation->id)
            ->blockingTable()
            ->exists();

        if (!$stillUsed) {
            Table::where('id', $reservation->table_id)->update(['status' => 'empty', 'cleanup_started_at' => null]);
        }
    }
}