<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quy tắc dùng mã khuyến mãi:
     *  1. Một tài khoản chỉ dùng một mã tối đa `per_user_limit` lần (mặc định 1).
     *  2. Một đơn đặt bàn chỉ chốt tối đa MỘT mã  -> unique(reservation_id) trong promotion_usages.
     *  3. Nhiều tài khoản cùng dùng một mã; tổng lượt giới hạn bởi usage_limit / used_count.
     *
     * promotion_usages = sổ ghi từng lượt dùng ĐÃ CHỐT lúc thanh toán (ai dùng, đơn nào, giảm bao nhiêu).
     * customer_key: 'u:<id>' (tài khoản khách hàng) | 'p:<sđt>' (đơn do nhân viên tạo tại quầy)
     *               | 'r:<id đơn>' (dữ liệu cũ không xác định được khách -> không chặn ai).
     */
    public function up(): void
    {
        Schema::table('promotions', function (Blueprint $table) {
            $table->unsignedInteger('per_user_limit')->default(1)->after('used_count');
        });

        Schema::create('promotion_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('promotion_id')->constrained('promotions')->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_key', 40);
            $table->unsignedInteger('discount_amount')->default(0);
            $table->timestamp('used_at')->useCurrent();
            $table->timestamps();

            $table->unique('reservation_id');                      // 1 đơn = 1 mã
            $table->index(['promotion_id', 'customer_key']);       // đếm lượt dùng của từng khách
        });

        // Đưa các đơn đã thanh toán có giảm giá từ trước vào sổ lượt dùng.
        DB::table('reservations')
            ->whereNotNull('promotion_id')
            ->where('discount_amount', '>', 0)
            ->orderBy('id')
            ->get()
            ->each(function ($r) {
                $roleId = $r->user_id
                    ? DB::table('users')->where('id', $r->user_id)->value('role_id')
                    : null;

                if ($r->user_id && (int) $roleId === 5) {            // 5 = khách hàng (Role::CUSTOMER)
                    $key = 'u:' . $r->user_id;
                } else {
                    $phone = preg_replace('/\D+/', '', (string) $r->phone);
                    if (strlen($phone) === 11 && str_starts_with($phone, '84')) {
                        $phone = '0' . substr($phone, 2);
                    }
                    $key = $phone !== '' ? 'p:' . $phone : 'r:' . $r->id;
                }

                DB::table('promotion_usages')->insertOrIgnore([
                    'promotion_id'    => $r->promotion_id,
                    'reservation_id'  => $r->id,
                    'user_id'         => $r->user_id,
                    'customer_key'    => $key,
                    'discount_amount' => $r->discount_amount,
                    'used_at'         => $r->paid_at ?? $r->updated_at ?? now(),
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_usages');

        Schema::table('promotions', function (Blueprint $table) {
            $table->dropColumn('per_user_limit');
        });
    }
};
