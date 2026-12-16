
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('bookings');
    }

    public function down(): void
    {
        // Không tự khôi phục bảng cũ vì chưa có cấu trúc và dữ liệu cần phục hồi.
    }
};
