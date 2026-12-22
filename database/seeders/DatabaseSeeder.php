<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $this->call([
            RoleSeeder::class,   // phải chạy trước UserSeeder (khoá ngoại role_id)
            UserSeeder::class,
            ShiftSeeder::class,  // lịch ca nhân viên (sau UserSeeder)
            CategorySeeder::class,
            MenuSeeder::class,
            TableSeeder::class,
            OrderSeeder::class,
            OrderItemSeeder::class,
            ReservationSeeder::class,
            CartSeeder::class,
            InventorySampleSeeder::class,
            OpeningBalanceSeeder::class,
            NewsSeeder::class,
            PromotionSeeder::class, // khuyến mãi mẫu
            RecipeSampleSeeder::class, // công thức mẫu
            BestSellersSeeder::class, // dữ liệu mẫu món bán chạy nhất
            CommentSeeder::class, // dữ liệu mẫu bình luận
        ]);
    }
}