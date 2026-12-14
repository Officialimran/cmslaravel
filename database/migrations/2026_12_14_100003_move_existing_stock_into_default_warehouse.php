<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Create the default warehouse and record the stock that existed before warehouses were
     * introduced as its opening balance, one "initial" movement per sellable item.
     */
    public function up(): void
    {
        $now = now();

        $warehouseId = DB::table('warehouses')->insertGetId([
            'name' => 'Main Warehouse',
            'code' => 'MAIN',
            'country' => 'BD',
            'is_default' => true,
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $items = DB::table('product_variations')
            ->join('products', 'products.id', '=', 'product_variations.product_id')
            ->where('products.type', 'variable')
            ->select([
                'products.id as product_id', 'product_variations.id as variation_id', 'products.name as product_name',
                DB::raw("CONCAT(product_variations.color_name, ' / ', product_variations.size) as variation_label"),
                'product_variations.sku', 'product_variations.quantity',
            ])
            ->get()
            ->concat(DB::table('products')
                ->where('type', 'simple')
                ->where('manage_stock', true)
                ->select(['id as product_id', DB::raw('NULL as variation_id'), 'name as product_name', DB::raw('NULL as variation_label'), 'sku', 'stock_quantity as quantity'])
                ->get());

        foreach ($items->chunk(500) as $chunk) {
            DB::table('inventory')->insert($chunk->map(fn (object $item): array => [
                'warehouse_id' => $warehouseId,
                'product_id' => $item->product_id,
                'product_variation_id' => $item->variation_id,
                'variation_key' => (int) ($item->variation_id ?? 0),
                'quantity' => (int) $item->quantity,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            DB::table('stock_movements')->insert($chunk->filter(fn (object $item): bool => (int) $item->quantity > 0)->map(fn (object $item): array => [
                'warehouse_id' => $warehouseId,
                'product_id' => $item->product_id,
                'product_variation_id' => $item->variation_id,
                'product_name' => $item->product_name,
                'variation_label' => $item->variation_label,
                'sku' => $item->sku,
                'type' => 'initial',
                'quantity' => (int) $item->quantity,
                'balance_after' => (int) $item->quantity,
                'reason' => 'Opening balance',
                'created_at' => $now,
            ])->values()->all());
        }
    }

    /**
     * Stock totals stay on products / variations, so rolling back only removes the ledger data.
     */
    public function down(): void
    {
        DB::table('stock_movements')->delete();
        DB::table('inventory')->delete();
        DB::table('warehouses')->delete();
    }
};
