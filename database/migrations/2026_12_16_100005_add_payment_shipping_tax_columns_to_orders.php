<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('payment_method_id')->nullable()->after('payment_method')->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->after('coupon_code')->constrained()->nullOnDelete();
            $table->foreignId('shipping_method_id')->nullable()->after('coupon_discount')->constrained()->nullOnDelete();
            $table->string('shipping_method_name')->nullable()->after('shipping_method_id');
            $table->decimal('shipping_tax', 12, 2)->default(0)->after('shipping_total');
            $table->boolean('prices_include_tax')->default(false)->after('tax_total');
            $table->decimal('amount_paid', 12, 2)->default(0)->after('grand_total');
            $table->decimal('amount_refunded', 12, 2)->default(0)->after('amount_paid');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('coupon_discount', 12, 2)->default(0)->after('line_total');
            $table->string('tax_label', 100)->nullable()->after('tax_class');
            $table->decimal('tax_rate', 8, 4)->default(0)->after('tax_label');
            $table->decimal('tax_amount', 12, 2)->default(0)->after('tax_rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['coupon_discount', 'tax_label', 'tax_rate', 'tax_amount']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_method_id');
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropConstrainedForeignId('shipping_method_id');
            $table->dropColumn(['shipping_method_name', 'shipping_tax', 'prices_include_tax', 'amount_paid', 'amount_refunded']);
        });
    }
};
