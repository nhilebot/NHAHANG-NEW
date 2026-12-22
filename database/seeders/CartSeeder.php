<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CartSeeder extends Seeder
{
    public function run(): void
    {
        $userId = User::where('email', UserSeeder::CUSTOMER_EMAIL)->firstOrFail()->id;

        foreach (['Cua Hấp' => 2, 'Sò điệp nướng phô mai' => 1] as $name => $quantity) {
            $menuId = DB::table('menus')->where('name', $name)->value('id');

            DB::table('carts')->updateOrInsert(
                ['user_id' => $userId, 'menu_id' => $menuId],
                ['quantity' => $quantity, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }
}
