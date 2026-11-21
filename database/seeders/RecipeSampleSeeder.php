<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class RecipeSampleSeeder extends Seeder
{
    public function run(): void
    {
        /*
         * Định mức nguyên liệu cho 1 phần.
         * Số lượng dùng cùng đơn vị tồn kho của nguyên liệu.
         *
         * Ví dụ:
         * 0.150 kg = 150 gram
         * 0.030 lít = 30 ml
         */

        $recipes = [

            // ===== 8 MÓN HẢI SẢN =====
            'Cua Hấp' => [
                'Cua biển' => 0.600,
                'Sả' => 0.030,
                'Gừng' => 0.010,
                'Muối' => 0.010,
            ],

            'Tôm Càng Hấp' => [
                'Tôm càng' => 0.500,
                'Sả' => 0.030,
                'Gừng' => 0.010,
                'Muối' => 0.010,
            ],

            'Mực hấp' => [
                'Mực tươi' => 0.400,
                'Sả' => 0.020,
                'Gừng' => 0.010,
                'Muối' => 0.005,
            ],

            'Sò Huyết Hấp' => [
                'Sò huyết' => 0.500,
                'Sả' => 0.020,
                'Gừng' => 0.010,
                'Muối' => 0.005,
            ],

            'Sò điệp nướng phô mai' => [
                'Sò điệp' => 0.350,
                'Phô mai Mozzarella' => 0.080,
                'Bơ lạt' => 0.030,
                'Tỏi' => 0.010,
            ],

            'Hàu nướng phô mai' => [
                'Hàu' => 0.400,
                'Phô mai Mozzarella' => 0.080,
                'Bơ lạt' => 0.030,
                'Tỏi' => 0.010,
            ],

            'Nhum nướng mỡ hành' => [
                'Nhum biển' => 0.150,
                'Hành lá' => 0.030,
                'Dầu ăn' => 0.020,
                'Muối' => 0.003,
            ],

            'Sò sữa nướng bơ tỏi' => [
                'Sò sữa' => 0.400,
                'Bơ lạt' => 0.030,
                'Tỏi' => 0.020,
                'Muối' => 0.005,
            ],

            // ===== 8 MÓN ĐẶC BIỆT =====
            'Bánh Cuốn Hấp Lá Sen' => [
                'Bột bánh xèo / bánh cuốn' => 0.150,
                'Thịt heo xay' => 0.080,
                'Nấm mèo' => 0.020,
                'Hành tím' => 0.010,
                'Dầu ăn' => 0.020,
            ],

            'Sườn Nướng Quế' => [
                'Sườn heo' => 0.350,
                'Quế' => 0.003,
                'Nước mắm' => 0.020,
                'Đường' => 0.015,
                'Tỏi' => 0.010,
            ],

            'Tôm Càng Xốt Me' => [
                'Tôm càng' => 0.450,
                'Me' => 0.030,
                'Đường' => 0.020,
                'Nước mắm' => 0.015,
                'Tỏi' => 0.010,
            ],

            'Súp hải sản chua cay' => [
                'Tôm thẻ' => 0.100,
                'Mực tươi' => 0.100,
                'Sò điệp' => 0.080,
                'Cà chua' => 0.050,
                'Nước mắm' => 0.010,
            ],

            'Gỏi hoa chuối tôm thịt' => [
                'Hoa chuối' => 0.150,
                'Tôm thẻ' => 0.080,
                'Thịt heo tươi' => 0.080,
                'Rau thơm' => 0.010,
                'Nước chấm' => 0.020,
            ],

            'Chả giò' => [
                'Thịt heo xay' => 0.100,
                'Nấm mèo' => 0.020,
                'Bánh tráng' => 0.100,
                'Miến khô' => 0.020,
                'Dầu ăn' => 0.030,
            ],

            'Thịt nguội Châu Âu' => [
                'Thịt nguội Châu Âu' => 0.150,
                'Rau xà lách, rau thơm' => 0.050,
                'Cà chua' => 0.050,
                'Dưa leo' => 0.050,
            ],

            'Ốc Bươu hấp' => [
                'Ốc bươu' => 0.400,
                'Sả' => 0.030,
                'Gừng' => 0.010,
                'Lá chanh' => 0.003,
            ],

            // ===== 8 MÓN SALAD =====
            'Salad trái cây' => [
                'Trái cây theo mùa' => 0.200,
                'Nước sốt trái cây' => 0.030,
            ],

            'Salad tôm xốt bơ tỏi' => [
                'Tôm thẻ' => 0.100,
                'Rau xà lách, rau thơm' => 0.080,
                'Bơ lạt' => 0.020,
                'Tỏi' => 0.005,
                'Sốt salad' => 0.030,
            ],

            'Salad bắp' => [
                'Bắp ngọt' => 0.150,
                'Rau xà lách, rau thơm' => 0.050,
                'Sốt salad' => 0.030,
            ],

            'Salad rong nho' => [
                'Rong nho' => 0.080,
                'Cà chua' => 0.050,
                'Dưa leo' => 0.050,
                'Sốt salad' => 0.020,
            ],

            'Salad tôm bưởi lá é' => [
                'Tôm thẻ' => 0.100,
                'Bưởi' => 0.100,
                'Lá é' => 0.005,
                'Rau xà lách, rau thơm' => 0.050,
                'Sốt salad' => 0.020,
            ],

            'Salad nấm' => [
                'Nấm các loại' => 0.150,
                'Rau xà lách, rau thơm' => 0.050,
                'Sốt salad' => 0.030,
            ],

            'Salad ức gà' => [
                'Ức gà' => 0.150,
                'Rau xà lách, rau thơm' => 0.080,
                'Cà chua' => 0.050,
                'Dưa leo' => 0.050,
                'Sốt salad' => 0.030,
            ],

            'Salad cá ngừ' => [
                'Cá ngừ' => 0.120,
                'Rau xà lách, rau thơm' => 0.080,
                'Cà chua' => 0.050,
                'Dưa leo' => 0.050,
                'Sốt salad' => 0.030,
            ],

            // ===== 8 MÓN VIỆT =====
            'Món chiên' => [
                'Thịt heo xay' => 0.100,
                'Bột chiên' => 0.050,
                'Dầu ăn' => 0.050,
                'Muối' => 0.003,
            ],

            'Rau củ' => [
                'Rau củ tươi' => 0.200,
                'Dầu ăn' => 0.010,
                'Tỏi' => 0.005,
                'Muối' => 0.003,
            ],

            'Bánh xèo' => [
                'Bột bánh xèo / bánh cuốn' => 0.120,
                'Tôm thẻ' => 0.050,
                'Thịt heo xay' => 0.050,
                'Giá đỗ' => 0.030,
                'Dầu ăn' => 0.020,
            ],

            'Gỏi cuốn' => [
                'Bánh tráng' => 0.100,
                'Thịt heo tươi' => 0.080,
                'Tôm thẻ' => 0.080,
                'Bún tươi' => 0.080,
                'Rau sống' => 0.050,
                'Nước chấm' => 0.020,
            ],

            'Ốc hấp' => [
                'Ốc bươu' => 0.400,
                'Sả' => 0.030,
                'Gừng' => 0.010,
                'Lá chanh' => 0.003,
            ],

            'Bánh hỏi heo quay' => [
                'Bánh hỏi' => 0.150,
                'Heo quay' => 0.120,
                'Nước mắm' => 0.020,
                'Rau thơm' => 0.010,
            ],

            'Phở bò' => [
                'Bánh phở' => 0.150,
                'Thịt bò (phở)' => 0.120,
                'Hành lá' => 0.010,
                'Gừng' => 0.010,
                'Nước mắm' => 0.010,
            ],

            'Bún chả' => [
                'Bún tươi' => 0.120,
                'Thịt heo xay' => 0.150,
                'Nước mắm' => 0.020,
                'Đường' => 0.010,
                'Rau sống' => 0.050,
            ],

            // ===== 8 MÓN TRÁNG MIỆNG =====
            'Kem tươi' => [
                'Kem tươi (whipping)' => 0.100,
                'Sữa tươi' => 0.050,
                'Đường' => 0.020,
                'Vani' => 0.002,
            ],

            'Bánh kem' => [
                'Bánh bông lan' => 0.100,
                'Kem tươi (whipping)' => 0.080,
                'Trứng gà' => 1,
                'Đường' => 0.020,
            ],

            'BanaCotta' => [
                'Kem tươi (whipping)' => 0.100,
                'Sữa tươi' => 0.080,
                'Gelatin' => 0.005,
                'Đường' => 0.015,
                'Vani' => 0.002,
            ],

            'Tiramisu' => [
                'Mascarpone' => 0.050,
                'Bánh ladyfinger' => 0.080,
                'Cà phê' => 0.010,
                'Bột cacao' => 0.005,
                'Trứng gà' => 1,
            ],

            'Pudding trứng' => [
                'Trứng gà' => 1,
                'Sữa tươi' => 0.080,
                'Đường' => 0.015,
                'Caramel' => 0.030,
            ],

            'Chè khúc bạch' => [
                'Kem tươi (whipping)' => 0.050,
                'Sữa tươi' => 0.080,
                'Gelatin' => 0.005,
                'Trái cây theo mùa' => 0.050,
                'Đường' => 0.015,
            ],

            'Trái cây dĩa' => [
                'Trái cây theo mùa' => 0.250,
            ],

            'Kem matcha' => [
                'Kem vani' => 0.080,
                'Kem tươi (whipping)' => 0.050,
                'Bột matcha' => 0.003,
                'Sữa tươi' => 0.050,
                'Đường' => 0.015,
            ],

            // ===== 4 MÓN NƯỚC UỐNG =====
            'Nước Cocktail Singapore Sling' => [
                'Gin' => 0.030,
                'Nước ép dứa' => 0.040,
                'Nước ép cam' => 0.030,
                'Siro lựu' => 0.010,
                'Nước cốt chanh' => 0.010,
                'Soda' => 0.100,
            ],

            'Nước Cocktail Whisky Ussina' => [
                'Whisky' => 0.040,
                'Soda' => 0.100,
                'Chanh' => 0.010,
                'Siro đường' => 0.010,
            ],

            'Nước Mocktail Hokkaido Strawberry' => [
                'Dâu Hokkaido' => 0.050,
                'Nước ép dứa' => 0.050,
                'Siro đường' => 0.020,
                'Nước cốt chanh' => 0.010,
                'Soda' => 0.100,
            ],

            'Nước Cocktail Whisky' => [
                'Whisky' => 0.040,
                'Chanh' => 0.020,
                'Siro đường' => 0.015,
                'Nước cốt chanh' => 0.010,
            ],
        ];

        DB::transaction(function () use ($recipes) {
            foreach ($recipes as $menuName => $ingredients) {

                // Tìm món ăn trong thực đơn
                $menu = Menu::where('name', $menuName)->first();

                if (!$menu) {
                    throw new RuntimeException(
                        "Không tìm thấy món ăn trong Menu: {$menuName}"
                    );
                }

                // Mỗi món chỉ có một công thức.
                // Nếu đã có công thức thật thì không ghi đè.
                $recipe = Recipe::firstOrCreate(
    ['menu_id' => $menu->id],
    [
        'is_sample' => true,
        'note' => 'Công thức mẫu, định mức nguyên liệu cho 1 phần.',
    ]
);

// Đã có công thức thì giữ nguyên, không thêm hoặc sửa nguyên liệu.
// Mỗi món chỉ có một công thức.
$recipe = Recipe::firstOrCreate(
    ['menu_id' => $menu->id],
    [
        'is_sample' => false,
        'note' => 'Định mức nguyên liệu cho 1 phần.',
    ]
);

// Luôn đánh dấu công thức không còn là công thức minh họa.
$recipe->update([
    'is_sample' => false,
]);

                foreach ($ingredients as $ingredientName => $quantity) {

                    $ingredient = Ingredient::where(
                        'name',
                        $ingredientName
                    )->first();

                    if (!$ingredient) {
                        throw new RuntimeException(
                            "Món {$menuName} đang thiếu nguyên liệu: {$ingredientName}. "
                            . "Hãy bổ sung nguyên liệu vào InventorySampleSeeder."
                        );
                    }

                    if (!$ingredient->is_active) {
                        throw new RuntimeException(
                            "Nguyên liệu {$ingredientName} đang bị ngừng sử dụng."
                        );
                    }

                    // Không tạo trùng nguyên liệu trong cùng công thức.
                    RecipeItem::firstOrCreate(
                        [
                            'recipe_id' => $recipe->id,
                            'ingredient_id' => $ingredient->id,
                        ],
                        [
                            'quantity' => $quantity,
                            'unit' => $ingredient->unit,
                        ]
                    );
                }
            }
        });

        $this->command->info(
            'Đã tạo/kiểm tra công thức mẫu cho ' . count($recipes) . ' món.'
        );
    }
}
