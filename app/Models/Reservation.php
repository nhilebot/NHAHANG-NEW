<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reservation extends Model
{
    // Phần trăm cọc khi đặt bàn CÓ kèm món
const DEPOSIT_PERCENT = 20;
// Cọc cố định khi đặt bàn KHÔNG kèm món (VNĐ)
const TABLE_ONLY_DEPOSIT = 100000;

/**
 * Tính tiền cọc từ tổng tiền món.
 * - Tổng = 0 (không đặt món)  -> cọc cố định 100.000đ
 * - Tổng > 0                  -> cọc 20% tổng bill
 */
public static function calcDeposit(int $total): int
{
    if ($total <= 0) {
        return self::TABLE_ONLY_DEPOSIT;
    }
    return (int) round($total * self::DEPOSIT_PERCENT / 100);
}
    // Định nghĩa các trạng thái
    // app/Models/Reservation.php
    const STATUS_PREPARING = 'preparing'; // Đang chuẩn bị
    const STATUS_SERVED    = 'served';    // Đã lên món
    const STATUS_SERVING   = 'serving';   // Đang phục vụ
    const STATUS_COMPLETED = 'completed'; // Đã xong

    /**
     * Máy trạng thái (state machine) của đơn đặt bàn.
     * Chỉ các bước chuyển được liệt kê ở đây mới hợp lệ; mọi giá trị khác bị từ chối.
     * Lưu ý: 'served' -> 'paid_*' chỉ đi qua ReservationController::pay() (có tính tiền cọc).
     */
    public const TRANSITIONS = [
    'pending_deposit' => ['confirmed', 'cancelled'],
'pending'         => ['confirmed', 'cancelled'],
        'confirmed'       => ['arrived', 'cancelled'],
        'arrived'         => ['serving', 'cancelled'],   // Staff báo bếp
        'serving'         => ['ready', 'served'],        // Bếp nấu xong
        'ready'           => ['served'],                 // Staff bưng món
        'served'          => [],                         // -> thanh toán (pay)
        'paid_cash'       => ['completed'],
        'paid_transfer'   => ['completed'],
        'completed'       => [],
        'cancelled'       => [],
    ];

    public const PAID_STATUSES   = ['paid_cash', 'paid_transfer'];
    public const ACTIVE_STATUSES = ['pending_deposit', 'pending', 'confirmed', 'arrived', 'serving', 'ready', 'served', 'paid_cash', 'paid_transfer'];

    /** Bàn chỉ được giải phóng sau khi hoàn tất thanh toán và dọn bàn. */
    public const TABLE_HOLDING_STATUSES = ['pending', 'confirmed', 'arrived', 'serving', 'ready', 'served', 'paid_cash', 'paid_transfer'];

    /**
     * Đơn đã xác nhận, đang phục vụ hoặc đã thanh toán tiếp tục giữ bàn cho tới khi dọn xong.
     * pending_deposit chỉ giữ bàn sau khi khách bấm xác nhận thanh toán cọc.
     */
    public function scopeBlockingTable($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('status', self::TABLE_HOLDING_STATUSES)
              ->orWhere(function ($q2) {
                  $q2->where('status', 'pending_deposit')
                     ->where('payment_status', 'deposit_submitted');
              });
        });
    }

    /** Số phút sau khi tạo đơn PENDING thì hiện cảnh báo nhắc duyệt cọc (config/booking.php). */
    public static function pendingWarnMinutes(): int
    {
        return max(0, (int) config('booking.pending_warn_minutes', 5));
    }

    /** Thời điểm bắt đầu cảnh báo "chờ duyệt cọc quá hạn" = created_at + PENDING_WARN_MINUTES. */
    public function pendingWarnAt(): ?\Illuminate\Support\Carbon
    {
        return $this->created_at?->copy()->addMinutes(self::pendingWarnMinutes());
    }

    /**
     * Đơn còn PENDING (chưa được nhân viên xác nhận cọc) và đã quá created_at + PENDING_WARN_MINUTES.
     * CHỈ để hiển thị cảnh báo; KHÔNG dùng để tự hủy đơn. So sánh theo timestamp nên không lệch múi giờ.
     */
    public function isPendingOverdue(): bool
    {
        if ($this->status !== 'pending_deposit') {
            return false;
        }

        $warnAt = $this->pendingWarnAt();

        return $warnAt !== null && now()->getTimestamp() > $warnAt->getTimestamp();
    }

    /**
     * Đơn khách đã gửi biên lai và đang chờ nhân viên đối soát/xác nhận cọc.
     * Sắp xếp theo thời điểm gửi biên lai TĂNG DẦN (gửi sớm nhất đứng đầu) — thực hiện ở database.
     */
    public function scopeAwaitingDepositConfirmation($query)
    {
        return $query->where('status', 'pending_deposit')
            ->where('payment_status', 'deposit_submitted')
            ->orderByRaw('COALESCE(deposit_submitted_at, updated_at) asc')
            ->orderBy('id');
    }

    public function isAwaitingDepositConfirmation(): bool
    {
        return $this->status === 'pending_deposit'
            && $this->payment_status === 'deposit_submitted';
    }

    /** Thời điểm khách gửi biên lai (có phương án dự phòng cho dữ liệu cũ). */
    public function depositSubmittedTime(): ?\Illuminate\Support\Carbon
    {
        return $this->deposit_submitted_at
            ?? $this->latestReceipt?->created_at
            ?? $this->updated_at;
    }

    /** Nhân viên đã kiểm tra nhưng chưa thấy giao dịch (vẫn chờ đối chiếu, chưa thanh toán). */
    public function isDepositNotFound(): bool
    {
        return $this->isAwaitingDepositConfirmation()
            && $this->deposit_check_status === 'not_found';
    }

    /** Nhãn trạng thái thanh toán cọc hiển thị cho khách. */
    public function depositStateLabel(): string
    {
        return match ($this->payment_status) {
            'deposit_paid'      => 'Đã xác nhận cọc',
            'deposit_submitted' => $this->deposit_check_status === 'not_found'
                ? 'Đã gửi biên lai - nhân viên đang đối chiếu giao dịch'
                : 'Đã gửi biên lai - chờ nhân viên xác nhận',
            'unpaid'            => 'Chưa thanh toán cọc',
            default             => $this->payment_status ?: 'Chưa cập nhật',
        };
    }

    public function depositConfirmer()
    {
        return $this->belongsTo(\App\Models\User::class, 'deposit_confirmed_by');
    }

    public function depositChecker()
    {
        return $this->belongsTo(\App\Models\User::class, 'deposit_checked_by');
    }

    // ------------------------------------------------------------------
    // HỦY ĐẶT BÀN & HOÀN / MẤT CỌC
    // ------------------------------------------------------------------

    /** Giá trị refund_status. ('pending' là của luồng "khách xin hủy" cũ, vẫn giữ để không mất dữ liệu.) */
    public const REFUND_PENDING   = 'pending';    // Chờ hoàn cọc (nhân viên chưa chuyển khoản/xác nhận)
    public const REFUND_REFUNDED  = 'refunded';   // Đã hoàn cọc
    public const REFUND_FORFEITED = 'forfeited';  // Mất cọc (hủy muộn / no-show)

    /** Giá trị cancel_type. */
    public const CANCEL_UNPAID  = 'unpaid';   // Hủy đơn chưa cọc
    public const CANCEL_FREE    = 'free';     // Hủy hợp lệ, hoàn 100% cọc
    public const CANCEL_LATE    = 'late';     // Hủy muộn, mất cọc
    public const CANCEL_NO_SHOW = 'no_show';  // Khách không đến, mất cọc

    /** Lý do ghi vào đơn khi hệ thống/nhân viên đánh dấu No-show. */
    public const NO_SHOW_REASON = 'No-show - Khách không đến';

    /** Số phút tối thiểu trước giờ hẹn để được hủy miễn phí (config/booking.php). */
    public static function freeCancelMinutes(): int
    {
        return max(0, (int) config('booking.free_cancel_minutes', 5));
    }

    /** Số phút giữ bàn tối đa sau giờ hẹn (config/booking.php). */
    public static function noShowGraceMinutes(): int
    {
        return max(0, (int) config('booking.no_show_grace_minutes', 5));
    }

    /** Nội dung popup cảnh báo khi hủy muộn (số phút lấy từ config). */
    public static function lateCancelWarning(): string
    {
        return 'Đã quá thời hạn hủy miễn phí (trước giờ hẹn ' . self::freeCancelMinutes()
            . ' phút). Hủy lúc này sẽ mất toàn bộ tiền cọc. Bạn có chắc chắn muốn hủy?';
    }

    /**
     * Thời điểm giờ hẹn dưới dạng Carbon có múi giờ rõ ràng.
     * Ghép reservation_date + reservation_time theo múi giờ nhà hàng (config booking.timezone),
     * giống cách ReservationController::store kiểm tra giờ đặt. Khi so sánh với now() chỉ so sánh
     * timestamp (giây UTC) nên không bị lệch múi giờ giữa server/DB/client.
     */
    public function bookingAt(): ?\Illuminate\Support\Carbon
    {
        if (!$this->reservation_date || !$this->reservation_time) {
            return null;
        }

        $tz   = config('booking.timezone', config('app.timezone'));
        $time = substr((string) $this->reservation_time, 0, 5); // 'H:i' (bỏ phần giây nếu có)

        return \Illuminate\Support\Carbon::createFromFormat(
            '!Y-m-d H:i',
            $this->reservation_date->format('Y-m-d') . ' ' . $time,
            $tz
        );
    }

    /** Số giây còn lại tới giờ hẹn (âm nếu đã quá giờ hẹn). */
    public function secondsUntilBooking(): ?int
    {
        $at = $this->bookingAt();

        return $at ? $at->getTimestamp() - now()->getTimestamp() : null;
    }

    /** Còn trong thời hạn hủy miễn phí: (giờ hẹn - hiện tại) >= FREE_CANCEL_MINUTES. */
    public function isWithinFreeCancelWindow(): bool
    {
        $seconds = $this->secondsUntilBooking();

        return $seconds !== null && $seconds >= self::freeCancelMinutes() * 60;
    }

    /** Đã quá hạn giữ bàn: hiện tại > giờ hẹn + NO_SHOW_GRACE_MINUTES. */
    public function isNoShowDue(): bool
    {
        $seconds = $this->secondsUntilBooking();

        return $seconds !== null && $seconds < -(self::noShowGraceMinutes() * 60);
    }

    /** Đơn đã được nhân viên xác nhận cọc (tiền cọc đang được nhà hàng giữ), chưa check-in. */
    public function hasDepositHeld(): bool
    {
        return in_array($this->status, ['pending', 'confirmed'], true)
            && $this->payment_status === 'deposit_paid';
    }

    /** Đơn ở trạng thái còn hủy được (chưa check-in). Check-in rồi thì đi theo luồng phục vụ/thanh toán. */
    public function isCancellable(): bool
    {
        return in_array($this->status, ['pending_deposit', 'pending', 'confirmed'], true);
    }

    /**
     * Khách có được tự bấm Hủy hay không.
     * Đơn đã gửi biên lai nhưng nhân viên chưa đối soát thì khách KHÔNG tự hủy được
     * (tránh trường hợp đã chuyển tiền thật mà đơn bị hủy không hoàn cọc) — liên hệ nhà hàng.
     */
    public function canCustomerCancel(): bool
    {
        if (!$this->isCancellable()) {
            return false;
        }

        return $this->hasDepositHeld() || $this->payment_status === 'unpaid';
    }

    /** Khách chưa đến mà đã quá hạn giữ bàn => nhân viên có thể bấm "Khách không đến". */
    public function canMarkNoShow(): bool
    {
        return $this->hasDepositHeld() && $this->isNoShowDue();
    }

    /** Hủy hợp lệ (hoàn 100%) và nhân viên chưa xác nhận đã chuyển khoản hoàn cọc. */
    public function isAwaitingRefund(): bool
    {
        return $this->status === 'cancelled'
            && $this->cancel_type === self::CANCEL_FREE
            && $this->refund_status === self::REFUND_PENDING;
    }

    public function refunder()
    {
        return $this->belongsTo(\App\Models\User::class, 'refunded_by');
    }

    public function scopeForfeited($query)
    {
        return $query->where('status', 'cancelled')
            ->where('refund_status', self::REFUND_FORFEITED);
    }

    public static function canTransition(?string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** Các trạng thái Staff/Admin được phép đặt thủ công qua updateStatus (không gồm paid_*). */
    public static function manualTargets(): array
    {
        $all = array_unique(array_merge(...array_values(self::TRANSITIONS)));
        return array_values(array_diff($all, self::PAID_STATUSES));
    }

    /**
     * Hoá đơn (Order) gắn với đơn đặt bàn này.
     * Ưu tiên khoá reservation_id; nếu dữ liệu cũ chưa có thì khớp chặt theo user + bàn + còn mở.
     */
    public function linkedOrder(): ?Order
    {
        return Order::where('reservation_id', $this->id)->latest()->first()
            ?? Order::whereHas('orderItems', fn ($query) => $query->where('reservation_id', $this->id))
                ->latest()
                ->first();
    }

    protected $fillable = [
    'user_id', 
    'reservation_date', 
    'reservation_time', 
    'table_id', 
    'full_name', 
    'email',
    'phone', 
    'notes', 
    'cart_data', 
    'total_price', // THÊM DÒNG NÀY (Trong ảnh DB có cột này nhưng Fillable thiếu nên ko lưu được tiền)
    'payment_status', 
    'payment_method', 
    'deposit_amount', 
    'cleanup_started_at', 
    'status',
    'promotion_id',
    'promotion_code',
    'discount_amount',
    'refund_status',
    'refunded_at',
    'refunded_by',
    'cancel_type',
    'cancelled_at',
    'cancelled_by',
    'forfeited_at',
];  
    protected $casts = [
        'cleanup_started_at' => 'datetime',
        'paid_at' => 'datetime',
        'deposit_paid_at' => 'datetime',
        'deposit_submitted_at' => 'datetime',
        'deposit_checked_at' => 'datetime',
        'refunded_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'forfeited_at' => 'datetime',
        'reservation_date' => 'date',
        'cart_data' => 'array',
         'chef_statuses'  => 'array',
    ];
   public function orderItems()
{
    // Cực kỳ quan trọng: Liên kết trực tiếp bằng reservation_id
    // Nó sẽ chỉ lấy những món ăn có gắn ID của đúng hóa đơn này
    return $this->hasMany(\App\Models\OrderItem::class, 'reservation_id', 'id');
}
/** Các lần gọi món (nguồn dữ liệu chính). Khác với orderItems() là bảng hóa đơn cũ. */
public function reservationItems()
{
    return $this->hasMany(\App\Models\ReservationItem::class)->orderBy('batch')->orderBy('id');
}
public function order()
{
    return $this->hasOne(Order::class, 'reservation_id', 'id')->latestOfMany();
}
/** Các ảnh biên lai chuyển khoản cọc khách đã tải lên (mới nhất trước). */
public function receipts()
{
    return $this->hasMany(\App\Models\ReservationReceipt::class)->latest('id');
}

/** Biên lai mới nhất — dùng để hiển thị ở danh sách đặt bàn. */
public function latestReceipt()
{
    return $this->hasOne(\App\Models\ReservationReceipt::class)->latestOfMany();
}
/** Mã khuyến mãi đang gắn với đơn (chưa chắc đã được trừ tiền — xem discount_amount). */
public function promotion()
{
    return $this->belongsTo(\App\Models\Promotion::class, 'promotion_id');
}
public function user()
    {
        // Đơn của khách vãng lai không có tài khoản: trả về User tạm lấy thông tin từ đơn.
        return $this->belongsTo(\App\Models\User::class, 'user_id')
            ->withDefault(function ($user, $reservation) {
                $user->forceFill([
                    'name'  => $reservation->full_name ?: 'Khách vãng lai',
                    'email' => $reservation->email,
                    'phone' => $reservation->phone,
                ]);
            });
    }
    public function table()
    {
        // 'table_id' là tên cột khóa ngoại trong bảng reservations nối với bảng tables
        return $this->belongsTo(\App\Models\Table::class, 'table_id');
    }
    public function payments()
{
    return $this->hasMany(\App\Models\Payment::class);
}

public function bill()
{
    return $this->hasOne(\App\Models\Bill::class);
}
}