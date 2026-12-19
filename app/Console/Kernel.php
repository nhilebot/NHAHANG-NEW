<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
protected function schedule(Schedule $schedule): void
    {
        // KHÔNG có tác vụ tự hủy đơn PENDING: đơn chờ xác nhận cọc chỉ hiện cảnh báo
        // (PENDING_WARN_MINUTES), nhân viên tự quyết định Xác nhận cọc hoặc Hủy đơn.

        // Quét khách không đến (No-show): đơn ĐÃ XÁC NHẬN CỌC, quá giờ hẹn + NO_SHOW_GRACE_MINUTES mà chưa check-in.
        $schedule->command('reservations:mark-no-shows')
            ->everyMinute()
            ->withoutOverlapping();

        // Quét đơn hết hạn thanh toán cọc (pending_deposit + unpaid quá 30 phút)
        $schedule->command('reservations:expire-deposits')
            ->everyMinute()
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
