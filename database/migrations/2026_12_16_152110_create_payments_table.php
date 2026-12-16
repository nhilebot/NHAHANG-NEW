
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('reservation_id')
                ->constrained('reservations')
                ->cascadeOnDelete();

            $table->foreignId('bill_id')
                ->nullable()
                ->constrained('bills')
                ->nullOnDelete();

            $table->string('payment_type', 30);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('payment_method', 30)->nullable();
            $table->string('status', 30)->default('completed');
            $table->string('transaction_code')->nullable();
            $table->dateTime('paid_at')->nullable();

            $table->foreignId('received_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index(['reservation_id', 'payment_type']);
            $table->index(['status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
