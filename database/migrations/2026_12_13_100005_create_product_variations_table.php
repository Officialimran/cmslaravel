<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A variation holds exactly five pieces of data: color (name + picker value), size, SKU,
     * quantity and price. No SEO, discount or override columns: the product's discount is
     * inherited through the PricingService.
     */
    public function up(): void
    {
        Schema::create('product_variations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('color_name', 50);
            $table->string('color_code', 7);
            $table->string('size', 30);
            $table->string('sku', 64)->unique();
            $table->unsignedInteger('quantity')->default(0);
            $table->decimal('price', 12, 2);
            $table->timestamps();

            $table->unique(['product_id', 'color_name', 'size']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_variations');
    }
};
