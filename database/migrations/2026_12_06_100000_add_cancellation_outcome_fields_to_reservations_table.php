<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bổ sung dữ liệu cho nghiệp vụ Hủy đặt bàn & Hoàn/Mất cọc.
 * - Chỉ THÊM cột (nullable), không sửa/xóa cột cũ, không làm mất dữ liệu.
 * - refund_status (đã có) nay có thêm giá trị: 'refunded' (hoàn cọc) | 'forfeited' (mất cọc);
 *   giá trị cũ 'pending' vẫn được giữ cho luồng "khách xin hủy" cũ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            // Loại hủy: unpaid | free | late | no_show
            $table->string('cancel_type', 20)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()
                ->constrained('users')->nullOnDelete();      // null = hệ thống tự quét No-show
            $table->timestamp('forfeited_at')->nullable();   // thời điểm ghi nhận mất cọc (doanh thu phạt cọc)
            $table->index(['refund_status', 'forfeited_at'], 'reservations_forfeit_report_index');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_forfeit_report_index');
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['cancel_type', 'cancelled_at', 'forfeited_at']);
        });
    }
};
