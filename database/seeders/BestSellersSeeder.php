<?php

namespace Database\Seeders;

use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Support\BestSellers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BestSellersSeeder extends Seeder
{
    /**
     * Dữ liệu mẫu các đơn đã thanh toán (reservations + reservation_items + orders + order_items)
     * khớp đúng cột trong App\Models\ReservationItem (menu_name, unit_price, quantity, cancelled_quantity, batch, source, status)
     * để khu "Món bán chạy nhất" trên trang /menu hiển thị ngay đủ 4 món (>= 2 phần/món).
     *
     * An toàn khi chạy lại nhiều lần: dùng updateOrInsert theo mã code cố định.
     */
    private const SAMPLE_SALES = [
        [
            'code' => 'BEST-001',
            'reservation_code' => 'BEST-RES-001',
            'table_name' => 'Bàn 03',
            'reservation_time' => '18:30:00',
            'days_ago' => 3,
            'payment_method' => 'transfer',
            'items' => [
                ['name' => 'Cua Hấp', 'quantity' => 3],
                ['name' => 'Hàu nướng phô mai', 'quantity' => 2],
            ],
        ],
        [
            'code' => 'BEST-002',
            'reservation_code' => 'BEST-RES-002',
            'table_name' => 'Bàn 04',
            'reservation_time' => '19:00:00',
            'days_ago' => 2,
            'payment_method' => 'cash',
            'items' => [
                ['name' => 'Cua Hấp', 'quantity' => 2],
                ['name' => 'Sò điệp nướng phô mai', 'quantity' => 3],
            ],
        ],
        [
            'code' => 'BEST-003',
            'reservation_code' => 'BEST-RES-003',
            'table_name' => 'Bàn 05',
            'reservation_time' => '19:30:00',
            'days_ago' => 1,
            'payment_method' => 'transfer',
            'items' => [
                ['name' => 'Hàu nướng phô mai', 'quantity' => 2],
                ['name' => 'Bánh Cuốn Hấp Lá Sen', 'quantity' => 2],
            ],
        ],
    ];

    public function run(): void
    {
        $customer = DB::table('users')
            ->where('email', 'leyennhi22122006@gmail.com')
            ->first();

        $staff = DB::table('users')
            ->where('email', 'staff@gmail.com')
            ->first();

        if (!$customer) {
            throw new RuntimeException('Hãy chạy UserSeeder trước BestSellersSeeder.');
        }

        $menusByName = DB::table('menus')
            ->get(['id', 'name', 'price', 'image'])
            ->keyBy(fn ($m) => mb_strtolower(trim($m->name)));

        DB::transaction(function () use ($customer, $staff, $menusByName): void {
            foreach (self::SAMPLE_SALES as $sample) {
                $table = DB::table('tables')
                    ->where('name', $sample['table_name'])
                    ->first();

                if (!$table) {
                    throw new RuntimeException("Không tìm thấy bàn '{$sample['table_name']}'. Hãy chạy TableSeeder trước.");
                }

                $timestamp = now()->subDays($sample['days_ago']);
                $cartItems = [];
                $total = 0;

                foreach ($sample['items'] as $entry) {
                    $menu = $menusByName->get(mb_strtolower(trim($entry['name'])));
                    if (!$menu) {
                        throw new RuntimeException("Không tìm thấy món '{$entry['name']}'. Hãy chạy MenuSeeder trước.");
                    }

                    $qty = (int) $entry['quantity'];
                    $price = (int) $menu->price;
                    $total += $qty * $price;

                    $cartItems[] = [
                        'id' => $menu->id,
                        'menu_id' => $menu->id,
                        'name' => $menu->name,
                        'quantity' => $qty,
                        'price' => $price,
                        'image' => $menu->image,
                    ];
                }

                $deposit = Reservation::calcDeposit($total);

                DB::table('reservations')->updateOrInsert(
                    ['code' => $sample['reservation_code']],
                    [
                        'user_id' => $customer->id,
                        'reservation_date' => $timestamp->toDateString(),
                        'reservation_time' => $sample['reservation_time'],
                        'table_id' => $table->id,
                        'full_name' => $customer->name,
                        'email' => $customer->email,
                        'phone' => $customer->phone,
                        'notes' => 'Dữ liệu mẫu món bán chạy (Best Sellers)',
                        'cart_data' => json_encode($cartItems, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        'total_price' => $total,
                        'deposit_amount' => $deposit,
                        'paid_at' => $timestamp,
                        'deposit_paid_at' => $timestamp->copy()->subHour(),
                        'payment_status' => 'paid',
                        'payment_method' => $sample['payment_method'],
                        'status' => Reservation::STATUS_COMPLETED,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]
                );

                $reservationId = DB::table('reservations')
                    ->where('code', $sample['reservation_code'])
                    ->value('id');

                DB::table('orders')->updateOrInsert(
                    ['code' => $sample['code']],
                    [
                        'user_id' => $customer->id,
                        'reservation_id' => $reservationId,
                        'table_number' => (string) $table->id,
                        'total_price' => $total,
                        'status' => 'completed',
                        'payment_method' => $sample['payment_method'],
                        'name' => $customer->name,
                        'phone' => $customer->phone,
                        'notes' => 'Dữ liệu mẫu món bán chạy (Best Sellers)',
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]
                );

                $orderId = DB::table('orders')
                    ->where('code', $sample['code'])
                    ->value('id');

                foreach ($cartItems as $item) {
                    // Khớp đúng schema model ReservationItem: menu_name, unit_price, quantity, cancelled_quantity, batch, source, status
                    DB::table('reservation_items')->updateOrInsert(
                        [
                            'reservation_id' => $reservationId,
                            'menu_id' => $item['menu_id'],
                            'batch' => 1,
                        ],
                        [
                            'menu_name' => $item['name'],
                            'unit_price' => $item['price'],
                            'quantity' => $item['quantity'],
                            'cancelled_quantity' => 0,
                            'source' => ReservationItem::SOURCE_CUSTOMER_PREORDER,
                            'status' => ReservationItem::STATUS_SERVED,
                            'sent_at' => $timestamp->copy()->subMinutes(45),
                            'cooking_at' => $timestamp->copy()->subMinutes(35),
                            'done_at' => $timestamp->copy()->subMinutes(20),
                            'served_at' => $timestamp->copy()->subMinutes(10),
                            'created_by' => $staff?->id ?? $customer->id,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ]
                    );

                    // Bản sao đồng bộ vào order_items (để trang chi tiết đơn hàng cũng hiển thị đầy đủ)
                    DB::table('order_items')->updateOrInsert(
                        [
                            'order_id' => $orderId,
                            'reservation_id' => $reservationId,
                            'product_name' => $item['name'],
                        ],
                        [
                            'menu_id' => $item['menu_id'],
                            'quantity' => $item['quantity'],
                            'price' => $item['price'],
                            'chef_status' => 'served',
                            'is_extra' => false,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ]
                    );
                }
            }
        });

        if (class_exists(BestSellers::class)) {
            BestSellers::clearCache();
        }

        $this->command?->info('Đã tạo dữ liệu mẫu Món bán chạy nhất (3 đơn hoàn tất, 4 món >= 2 phần).');
    }
}