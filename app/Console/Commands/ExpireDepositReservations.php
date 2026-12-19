<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Reservation;
use App\Models\Table;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
// xử lý hết hạn cọc
class ExpireDepositReservations extends Command
{
    protected $signature = 'reservations:expire-deposits';
    protected $description = 'Hủy các đơn đặt bàn quá hạn thanh toán cọc và giải phóng bàn';

    public function handle(): int
    {
        $timeoutMinutes = (int) config('booking.deposit_timeout_minutes', 1);
        $deadline = now()->subMinutes($timeoutMinutes);

        $expiredReservations = Reservation::where('status', 'pending_deposit')
            ->where('payment_status', 'unpaid')
            ->where('created_at', '<=', $deadline)
            ->get();

        $count = 0;

        foreach ($expiredReservations as $reservation) {
            DB::transaction(function () use ($reservation, &$count) {
                $locked = Reservation::lockForUpdate()->find($reservation->id);

                // Kiểm tra lại trong transaction để tránh đụng độ với Webhook SePay vừa tới
                if (
                    !$locked
                    || $locked->status !== 'pending_deposit'
                    || $locked->payment_status !== 'unpaid'
                ) {
                    return;
                }

                $locked->status = 'cancelled';
                $locked->cancellation_status = 'expired';
                $locked->save();
                $locked->status = 'cancelled';
                $locked->cancellation_status = 'expired';
                $locked->cancel_type = 'unpaid';      // để hiện "Đã hủy (chưa cọc)"
                $locked->cancelled_at = now();        // để hiện thời gian hủy (vd: 19/12/2026 14:37)
                $locked->save();
                // Giải phóng bàn (chỉ mở nếu không có đơn khác đang giữ/đợi cùng bàn)
                $hasOtherActive = Reservation::where('table_id', $locked->table_id)
                    ->where('id', '!=', $locked->id)
                    ->whereIn('status', ['pending_deposit', 'confirmed', 'arrived', 'serving', 'ready', 'served'])
                    ->exists();

                if (!$hasOtherActive) {
                    Table::where('id', $locked->table_id)
                        ->where('status', 'reserved')
                        ->update(['status' => 'empty']);
                }

                // Hủy luôn đơn hàng liên kết (nếu có)
                Order::where('reservation_id', $locked->id)
                    ->whereIn('status', ['pending', 'pending_payment'])
                    ->update(['status' => 'cancelled']);

                $count++;
            });
        }

        $this->info("Đã hủy {$count} đơn đặt bàn hết hạn cọc.");

        return self::SUCCESS;
    }
}