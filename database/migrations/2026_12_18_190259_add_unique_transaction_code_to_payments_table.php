<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Chống xử lý trùng khi Webhook bắn lặp lại.
            // MySQL vẫn cho phép nhiều dòng NULL cho thanh toán thủ công.
            $table->unique('transaction_code', 'payments_transaction_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_transaction_code_unique');
        });
    }
};