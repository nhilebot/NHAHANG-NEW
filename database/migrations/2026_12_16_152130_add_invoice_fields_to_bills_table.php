
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->foreignId('reservation_id')
                ->unique()
                ->constrained('reservations')
                ->restrictOnDelete();

            $table->string('bill_code')->unique();

            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);

            $table->string('payment_status', 30)->default('paid');
            $table->string('payment_method', 30)->nullable();

            $table->dateTime('issued_at')->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');

            $table->dropUnique(['bill_code']);
            $table->dropConstrainedForeignId('reservation_id');

            $table->dropColumn([
                'bill_code',
                'subtotal',
                'discount_amount',
                'deposit_amount',
                'total_amount',
                'paid_amount',
                'payment_status',
                'payment_method',
                'issued_at',
            ]);
        });
    }
};
