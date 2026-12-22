<?php

namespace Database\Seeders;

use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Đặt bàn mẫu để thử luồng đặt cọc. KHÔNG nằm trong DatabaseSeeder
 * vì đơn đã xác nhận sẽ giữ bàn. Chạy khi cần:
 *   php artisan db:seed --class=DepositSeeder
 */
class DepositSeeder extends Seeder
{
    public function run(): void
    {
        $customer = User::where('email', UserSeeder::CUSTOMER_EMAIL)->firstOrFail();

        // [mã, sau mấy ngày, giờ, bàn, ghi chú, trạng thái, cọc, món => số lượng]
        $samples = [
            ['DEMO-RES-003', 1, '18:00:00', 'Bàn 03', 'Bàn gần cửa sổ', 'pending_deposit', 'unpaid',
                ['Cua Hấp' => 1, 'Salad trái cây' => 2]],
            ['DEMO-RES-004', 2, '19:00:00', 'Bàn 04', 'Sinh nhật', 'confirmed', 'deposit_paid',
                ['Tôm Càng Xốt Me' => 1, 'Bánh kem' => 1]],
            ['DEMO-RES-005', 3, '17:30:00', 'Bàn 05', null, 'pending_deposit', 'unpaid', []],
        ];

        foreach ($samples as [$code, $days, $time, $tableName, $notes, $status, $paymentStatus, $dishes]) {
            // Đã có thì giữ nguyên, không đè trạng thái bạn đã thao tác trên web
            if (DB::table('reservations')->where('code', $code)->exists()) {
                continue;
            }

            $items = [];
            $total = 0;

            foreach ($dishes as $name => $quantity) {
                $menu = DB::table('menus')->where('name', $name)->first();
                $items[] = [
                    'name' => $menu->name,
                    'quantity' => $quantity,
                    'price' => (int) $menu->price,
                    'image' => $menu->image,
                ];
                $total += $quantity * (int) $menu->price;
            }

            DB::table('reservations')->insert([
                'code' => $code,
                'user_id' => $customer->id,
                'reservation_date' => now()->addDays($days)->toDateString(),
                'reservation_time' => $time,
                'table_id' => DB::table('tables')->where('name', $tableName)->value('id'),
                'full_name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'notes' => $notes,
                'cart_data' => $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null,
                'total_price' => $total,
                'deposit_amount' => Reservation::calcDeposit($total),
                'status' => $status,
                'payment_status' => $paymentStatus,
                'deposit_paid_at' => $paymentStatus === 'deposit_paid' ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
