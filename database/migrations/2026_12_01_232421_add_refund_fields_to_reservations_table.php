<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
//refund_status = trạng thái hoàn cọc
//refunded_at = thời gian hoàn cọc
//refunded_by = người hoàn cọc (user_id)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('refund_status', 20)->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->foreignId('refunded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropForeign(['refunded_by']);
            $table->dropColumn([
                'refund_status',
                'refunded_at',
                'refunded_by',
            ]);
        });
    }
};