<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - inventory: the stock of one sellable item (a simple product or one variation) in one warehouse.
     *   variation_key mirrors product_variation_id (0 for simple products; set by the Inventory model)
     *   so the unique index also holds when the variation is NULL.
     * - stock_movements: append-only ledger of every stock change, with the SKU / variation label
     *   snapshotted so history survives product edits and deletions.
     * - stock_transfers / stock_transfer_items: stock moved between warehouses.
     */
    public function up(): void
    {
        Schema::create('inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variation_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('variation_key')->default(0);
            $table->unsignedInteger('quantity')->default(0);
            $table->timestamps();

            $table->unique(['warehouse_id', 'product_id', 'variation_key']);
            $table->index(['product_id', 'product_variation_id']);
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_number', 30)->unique();
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('reference')->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('total_quantity')->default(0);
            $table->timestamp('transferred_at');
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('variation_label', 100)->nullable();
            $table->string('sku', 64)->nullable();
            $table->unsignedInteger('quantity');
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->string('variation_label', 100)->nullable();
            $table->string('sku', 64)->nullable();
            $table->string('type', 20)->index();
            $table->integer('quantity');
            $table->unsignedInteger('balance_after');
            $table->string('reason', 100)->nullable();
            $table->string('reference', 100)->nullable()->index();
            $table->nullableMorphs('source');
            $table->foreignId('stock_transfer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['product_id', 'product_variation_id', 'created_at']);
            $table->index(['warehouse_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('inventory');
    }
};
