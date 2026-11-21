
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_item_ingredients', function (Blueprint $table) {
            $table->id();

            // Dòng món ăn trong đơn đặt bàn
            $table->foreignId('reservation_item_id')
                ->constrained('reservation_items')
                ->restrictOnDelete();

            // Nguyên liệu được sử dụng
            $table->foreignId('ingredient_id')
                ->constrained('ingredients')
                ->restrictOnDelete();

            // Định lượng cho một phần, đã quy đổi theo đơn vị kho
            $table->decimal('quantity_per_portion', 14, 3);

            // Số phần mà bản ghi này đang theo dõi
            $table->unsignedInteger('portion_quantity');

            // Tổng nguyên liệu cần cho số phần trên
            $table->decimal('required_quantity', 14, 3);

            // Số lượng đang giữ, chưa xuất kho
            $table->decimal('held_quantity', 14, 3)->default(0);

            // Tổng lượng đã xuất kho
            $table->decimal('exported_quantity', 14, 3)->default(0);

            // Tổng lượng đã giải phóng khi hủy phần chưa xuất
            $table->decimal('released_quantity', 14, 3)->default(0);

            // Tổng lượng đã hoàn kho
            $table->decimal('returned_quantity', 14, 3)->default(0);

            // Tổng lượng đã ghi nhận hao hụt
            $table->decimal('wasted_quantity', 14, 3)->default(0);

            // Đơn vị tính theo kho tại thời điểm giữ nguyên liệu
            $table->string('stock_unit', 30);

            $table->timestamps();

            // Một nguyên liệu chỉ có một bản ghi trong mỗi dòng món
            $table->unique(
                ['reservation_item_id', 'ingredient_id'],
                'rii_item_ingredient_unique'
            );

            $table->index('ingredient_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_item_ingredients');
    }
};
