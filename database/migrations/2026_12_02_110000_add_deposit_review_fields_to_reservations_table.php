<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung dữ liệu cho quy trình khách gửi biên lai -> nhân viên đối soát cọc.
 *
 * Tái sử dụng các cột sẵn có: payment_status ('deposit_submitted' / 'deposit_paid'),
 * deposit_paid_at (thời điểm nhân viên xác nhận cọc), bảng reservation_receipts (ảnh biên lai).
 * Chỉ thêm những gì thật sự còn thiếu:
 *  - deposit_submitted_at : thời điểm khách gửi biên lai (dùng để sắp xếp + tính thời gian chờ)
 *  - deposit_confirmed_by : nhân viên xác nhận đã nhận cọc
 *  - deposit_check_*      : kết quả đối chiếu "chưa tìm thấy giao dịch" (KHÔNG đổi trạng thái thanh toán)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestamp('deposit_submitted_at')->nullable();
            $table->foreignId('deposit_confirmed_by')->nullable()
                  ->constrained('users')->nullOnDelete();

            $table->string('deposit_check_status', 20)->nullable();   // null | 'not_found'
            $table->string('deposit_check_note', 500)->nullable();
            $table->timestamp('deposit_checked_at')->nullable();
            $table->foreignId('deposit_checked_by')->nullable()
                  ->constrained('users')->nullOnDelete();

            $table->index(['status', 'payment_status', 'deposit_submitted_at'], 'reservations_deposit_queue_index');
        });

        // Điền dữ liệu cho các đơn đã gửi biên lai từ trước khi có cột này.
        // 1) Ưu tiên thời điểm tải biên lai đầu tiên.
        DB::table('reservations')
            ->whereNull('deposit_submitted_at')
            ->whereIn('payment_status', ['deposit_submitted', 'deposit_paid'])
            ->update([
                'deposit_submitted_at' => DB::raw(
                    '(SELECT MIN(rr.created_at) FROM reservation_receipts rr WHERE rr.reservation_id = reservations.id)'
                ),
            ]);

        // 2) Đơn đang chờ nhưng không có biên lai (dữ liệu cũ): dùng updated_at để vẫn xếp được thứ tự.
        DB::table('reservations')
            ->whereNull('deposit_submitted_at')
            ->where('payment_status', 'deposit_submitted')
            ->update(['deposit_submitted_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_deposit_queue_index');
            $table->dropForeign(['deposit_confirmed_by']);
            $table->dropForeign(['deposit_checked_by']);
            $table->dropColumn([
                'deposit_submitted_at',
                'deposit_confirmed_by',
                'deposit_check_status',
                'deposit_check_note',
                'deposit_checked_at',
                'deposit_checked_by',
            ]);
        });
    }
};
