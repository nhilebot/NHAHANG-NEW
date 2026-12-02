<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')
                  ->constrained('reservations')
                  ->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()
                  ->constrained('users')
                  ->nullOnDelete();
            $table->string('disk', 20)->default('local');
            $table->string('path');            // đường dẫn file trong kho lưu trữ
            $table->string('original_name');   // tên file gốc khách tải lên
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');   // dung lượng (byte)
            $table->timestamps();

            $table->index(['reservation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_receipts');
    }
};