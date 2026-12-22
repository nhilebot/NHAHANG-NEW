<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB; // ✅ QUAN TRỌNG

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        // ID cố định 1-6 vì App\Models\Menu::CATEGORY_SLUGS phụ thuộc vào ID.
        // insertOrIgnore: danh mục đã có (kể cả đã đổi tên) được giữ nguyên.
        $categories = [
            1 => ['Hải sản', 'seafood'],
            2 => ['Món đặc biệt', 'special'],
            3 => ['Salad', 'salad'],
            4 => ['Tráng miệng', 'desserts'],
            5 => ['Đồ uống', 'drinks'],
            6 => ['Món Việt', 'vietnamese'],
        ];

        foreach ($categories as $id => [$name, $image]) {
            DB::table('categories')->insertOrIgnore([
                'id' => $id,
                'name' => $name,
                'image' => "images/categories/{$image}.jpg",
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
