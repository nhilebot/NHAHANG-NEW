<?php

namespace App\Console\Commands;

use App\Services\ReservationCancellationService;
use Illuminate\Console\Command;

class MarkNoShowReservations extends Command
{
    protected $signature = 'reservations:mark-no-shows';

    protected $description = 'Tự động đánh dấu No-show (mất cọc, mở lại bàn) cho đơn ĐÃ XÁC NHẬN CỌC quá giờ hẹn + thời gian giữ bàn mà chưa check-in';

    public function handle(ReservationCancellationService $service): int
    {
        $count = $service->scanNoShows();
        $this->info("Đã đánh dấu {$count} đơn khách không đến.");

        return self::SUCCESS;
    }
}
