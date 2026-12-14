<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            // Key of the gateway driver in config('ecommerce.payment_gateways').
            $table->string('gateway', 40)->default('offline');
            $table->text('settings')->nullable();
            $table->boolean('customer_reference')->default(false);
            $table->boolean('collect_on_delivery')->default(false);
            $table->decimal('min_order_amount', 12, 2)->nullable();
            $table->decimal('max_order_amount', 12, 2)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method_name');
            $table->string('gateway', 40);
            $table->string('type', 20);
            $table->string('status', 20)->index();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('transaction_id', 191)->nullable()->index();
            $table->foreignId('refunded_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->json('gateway_response')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'type', 'status']);
        });

        $now = now();
        DB::table('payment_methods')->insert([
            [
                'code' => 'cod', 'name' => 'Cash on delivery', 'description' => 'Pay in cash when your order arrives.',
                'instructions' => 'Please keep the exact amount ready for the delivery person.', 'gateway' => 'offline',
                'customer_reference' => false, 'collect_on_delivery' => true, 'is_active' => true, 'position' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'code' => 'bank_transfer', 'name' => 'Bank transfer', 'description' => 'Transfer the order total to our bank account.',
                'instructions' => 'Use your order number as the payment reference, then send us the transaction ID.', 'gateway' => 'offline',
                'customer_reference' => true, 'collect_on_delivery' => false, 'is_active' => true, 'position' => 2,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('payment_methods');
    }
};
