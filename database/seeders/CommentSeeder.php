<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Menu;
use App\Models\User;
use Illuminate\Database\Seeder;

class CommentSeeder extends Seeder
{
    public function run()
    {
        // Món nhận đánh giá mẫu
        $menu = Menu::where('name', 'Cua Hấp')->first();
        
        // Khách hàng demo
        $user = User::where('email', UserSeeder::CUSTOMER_EMAIL)->first();
        
        if($menu && $user) {
            $comments = [
                'Món ăn rất ngon! Tôi rất thích, sẽ quay lại ủng hộ.' => 5,
                'Giá cả hợp lý, chất lượng tốt.' => 4,
            ];

            foreach ($comments as $content => $rating) {
                Comment::firstOrCreate(
                    ['menu_id' => $menu->id, 'user_id' => $user->id, 'content' => $content],
                    ['rating' => $rating, 'status' => 1]
                );
            }
        }
    }
}
