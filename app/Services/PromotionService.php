<?php

namespace App\Services;

use App\Models\Promotion;
use App\Models\PromotionUsage;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

/**
 * Gắn / gỡ / chốt mã khuyến mãi cho một đặt bàn (hóa đơn).
 *
 * Quy tắc:
 *  1. Một tài khoản dùng một mã tối đa promotions.per_user_limit lần (mặc định 1).
 *     "Tài khoản" = tài khoản khách hàng; đơn do nhân viên tạo tại quầy được nhận diện bằng số điện thoại
 *     (xem PromotionUsage::customerKeyFor).
 *  2. Một đơn đặt bàn chỉ có MỘT mã: đã gắn mã thì phải gỡ rồi mới gắn mã khác; đã thanh toán thì không đổi được.
 *  3. Một mã dùng được cho nhiều tài khoản khác nhau, miễn còn hiệu lực, còn tổng lượt (usage_limit) và đủ điều kiện.
 *
 * Nguyên tắc tiền:
 *  - "Gắn mã" chỉ ghi promotion_id + promotion_code, KHÔNG trừ tiền, KHÔNG tăng lượt dùng.
 *  - Lượt dùng chỉ được tính 1 lần duy nhất lúc thanh toán (settle) và ghi vào promotion_usages.
 *  - total_price (tiền món gốc) và deposit_amount (cọc) không bao giờ bị sửa ở đây.
 */
class PromotionService
{
    /** Gắn mã vào đơn. $subtotal = tổng tiền món hiện tại. Ném DomainException nếu không dùng được. */
    public function attach(Reservation $reservation, string $code, int $subtotal): Promotion
    {
        $code = strtoupper(trim($code));

        return DB::transaction(function () use ($reservation, $code, $subtotal) {
            // Khóa đơn để 2 lần bấm "Áp dụng" cùng lúc không gắn được 2 mã.
            $locked = Reservation::lockForUpdate()->findOrFail($reservation->id);

            if ($this->isSettled($locked)) {
                throw new \DomainException('Đơn này đã chốt khuyến mãi lúc thanh toán, không thể đổi mã.');
            }
            if ($locked->promotion_id) {
                $current = $locked->promotion_code ?: 'khác';
                throw new \DomainException('Mỗi đơn đặt bàn chỉ được áp dụng một mã khuyến mãi (đang áp dụng mã '
                    . $current . '). Hãy gỡ mã này trước nếu muốn dùng mã khác.');
            }

            $promo = Promotion::where('code', $code)->first();
            if (!$promo) {
                throw new \DomainException('Mã khuyến mãi không tồn tại.');
            }
            if ($subtotal <= 0) {
                throw new \DomainException('Đơn chưa có món nên chưa áp dụng được mã khuyến mãi.');
            }
            if ($reason = $this->unavailableReason($promo, $locked, $subtotal)) {
                throw new \DomainException($reason);
            }

            $locked->promotion_id   = $promo->id;
            $locked->promotion_code = $promo->code;
            $locked->save();

            $reservation->promotion_id   = $locked->promotion_id;
            $reservation->promotion_code = $locked->promotion_code;

            return $promo;
        });
    }

    /**
     * Các mã đang chạy (bật, trong thời gian, còn tổng lượt) để chọn ở giỏ hàng / màn hình thanh toán.
     * Mã chưa đủ điều kiện "tiền món tối thiểu" vẫn có trong danh sách để hiện yêu cầu tối thiểu.
     * Truyền $reservation để ẩn các mã mà khách của đơn này đã dùng hết lượt.
     */
    public function listActive(?Reservation $reservation = null): array
    {
        $usedByThisCustomer = [];
        if ($reservation && ($key = PromotionUsage::customerKeyFor($reservation))) {
            $usedByThisCustomer = PromotionUsage::where('customer_key', $key)
                ->selectRaw('promotion_id, COUNT(*) AS used')
                ->groupBy('promotion_id')
                ->pluck('used', 'promotion_id')
                ->all();
        }

        return Promotion::query()
            ->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->where(fn ($w) => $w->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'))
            ->orderBy('min_order_amount')->orderBy('code')
            ->get()
            ->reject(fn (Promotion $p) => ($usedByThisCustomer[$p->id] ?? 0) >= max(1, (int) $p->per_user_limit))
            ->map(fn (Promotion $p) => [
                'code'  => $p->code,
                'name'  => $p->name,
                'type'  => $p->discount_type,
                'value' => (int) $p->discount_value,
                'min'   => (int) $p->min_order_amount,
            ])
            ->values()
            ->all();
    }

    /** Gỡ mã khỏi đơn. Không gỡ được nếu mã đã được chốt lúc thanh toán. */
    public function detach(Reservation $reservation): void
    {
        if ($this->isSettled($reservation)) {
            throw new \DomainException('Đơn này đã thanh toán với mã khuyến mãi, không thể gỡ mã.');
        }

        $reservation->promotion_id   = null;
        $reservation->promotion_code = null;
        $reservation->save();
    }

    /**
     * Xem trước (chỉ đọc): ['promotion' => ?Promotion, 'discount' => int, 'error' => ?string]
     * Dùng cho trang giỏ hàng và trang thanh toán.
     */
    public function summary(Reservation $reservation, int $subtotal): array
    {
        $promo = $reservation->promotion_id ? Promotion::find($reservation->promotion_id) : null;

        if (!$promo) {
            return ['promotion' => null, 'discount' => 0, 'error' => null];
        }

        $error = $this->unavailableReason($promo, $reservation, $subtotal);

        return [
            'promotion' => $promo,
            'discount'  => $error ? 0 : $promo->discountFor($subtotal),
            'error'     => $error,
        ];
    }

    /**
     * CHỐT giảm giá lúc thanh toán. PHẢI gọi bên trong DB::transaction
     * (ReservationController::pay đã có sẵn transaction + lockForUpdate trên reservation).
     * Khóa dòng khuyến mãi để 2 hóa đơn không cùng lấy lượt cuối cùng / cùng khách không dùng mã 2 lần.
     * Trả về số tiền giảm (0 nếu đơn không gắn mã).
     */
    public function settle(Reservation $reservation, int $subtotal): int
    {
        if (!$reservation->promotion_id) {
            return 0;
        }

        // Đã chốt rồi (gọi lặp) -> trả đúng số đã chốt, không cộng lượt thêm.
        if ($done = PromotionUsage::where('reservation_id', $reservation->id)->first()) {
            return (int) $done->discount_amount;
        }

        $promo = Promotion::lockForUpdate()->find($reservation->promotion_id);
        if (!$promo) {
            throw new \DomainException('Mã khuyến mãi gắn với đơn không còn tồn tại. Vui lòng gỡ mã rồi thanh toán lại.');
        }

        // Kiểm tra lại dưới khóa: hiệu lực, tổng lượt, điều kiện tối thiểu và lượt dùng của khách.
        if ($reason = $this->unavailableReason($promo, $reservation, $subtotal)) {
            throw new \DomainException('Mã ' . $promo->code . ' không dùng được: ' . $reason
                . ' Vui lòng gỡ mã ở màn hình thanh toán rồi thanh toán lại.');
        }

        $discount = $promo->discountFor($subtotal);
        if ($discount > 0) {
            $customerKey = PromotionUsage::customerKeyFor($reservation);

            PromotionUsage::create([
                'promotion_id'    => $promo->id,
                'reservation_id'  => $reservation->id,
                'user_id'         => $reservation->user_id,
                'customer_key'    => $customerKey,
                'discount_amount' => $discount,
                'used_at'         => now(),
            ]);
            $promo->increment('used_count');
        }

        return $discount;
    }

    /* --------------------------------------------------------- */

    /** Đơn này đã chốt một lượt dùng mã (đã thanh toán có giảm giá)? */
    private function isSettled(Reservation $reservation): bool
    {
        return PromotionUsage::where('reservation_id', $reservation->id)->exists();
    }

    /**
     * Lý do mã KHÔNG dùng được cho đơn này, hoặc null nếu dùng được.
     * Gồm điều kiện của mã (bật/hạn/tổng lượt/tối thiểu) + giới hạn lượt dùng mỗi tài khoản.
     */
    private function unavailableReason(Promotion $promo, Reservation $reservation, int $subtotal): ?string
    {
        if ($reason = $promo->unavailableReason($subtotal)) {
            return $reason;
        }

        // Đơn này đã chốt đúng mã này rồi thì lượt dùng của chính nó không được tính là "đã dùng trước đó".
        if ($this->isSettled($reservation)) {
            return null;
        }

        $customerKey = PromotionUsage::customerKeyFor($reservation);
        if ($customerKey === null) {
            return 'Không xác định được tài khoản/số điện thoại của khách nên chưa áp dụng được mã khuyến mãi.';
        }

        if ($promo->customerLimitReached($customerKey)) {
            $limit = max(1, (int) $promo->per_user_limit);

            return $limit === 1
                ? 'Mỗi tài khoản chỉ được dùng mã này một lần, bạn đã dùng mã này rồi.'
                : 'Bạn đã dùng hết ' . $limit . ' lượt của mã này.';
        }

        return null;
    }
}
