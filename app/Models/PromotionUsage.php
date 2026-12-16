<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Một lượt dùng mã khuyến mãi ĐÃ CHỐT (lúc thanh toán). Mỗi đơn đặt bàn có tối đa 1 dòng.
 */
class PromotionUsage extends Model
{
    protected $fillable = [
        'promotion_id', 'reservation_id', 'user_id',
        'customer_key', 'discount_amount', 'used_at',
    ];

    protected $casts = [
        'discount_amount' => 'integer',
        'used_at'         => 'datetime',
    ];

    public function promotion()
    {
        return $this->belongsTo(Promotion::class);
    }

    public function reservation()
    {
        return $this->belongsTo(Reservation::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Khóa nhận diện "một khách" để đếm lượt dùng mã:
     *  - Đơn của tài khoản khách hàng            -> 'u:<user_id>'
     *  - Đơn do nhân viên/admin tạo tại quầy     -> 'p:<số điện thoại>' (user_id của đơn là nhân viên, không dùng được)
     * Trả null nếu không xác định được khách (không có tài khoản khách và không có số điện thoại).
     */
    public static function customerKeyFor(Reservation $reservation): ?string
    {
        if ($reservation->user_id) {
            $roleId = User::whereKey($reservation->user_id)->value('role_id');
            if ((int) $roleId === Role::CUSTOMER) {
                return 'u:' . $reservation->user_id;
            }
        }

        $phone = preg_replace('/\D+/', '', (string) $reservation->phone);
        if (strlen($phone) === 11 && str_starts_with($phone, '84')) {
            $phone = '0' . substr($phone, 2);          // +84901... == 0901...
        }

        return $phone !== '' ? 'p:' . $phone : null;
    }
}
