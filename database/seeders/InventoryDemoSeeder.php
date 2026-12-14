<?php

namespace Database\Seeders;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductVariation;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sample warehouse activity for local development: extra warehouses, supplier deliveries,
 * write-offs, stock counts and transfers spread over the last two months.
 *
 * Everything goes through the InventoryService, so the ledger and cached totals stay consistent.
 * Skipped when stock transfers already exist, so it is safe to run repeatedly.
 */
class InventoryDemoSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, city: string, contact_person: string, phone: string, address: string, status: int}>
     */
    private const WAREHOUSES = [
        'CTG-01' => ['name' => 'Chattogram Hub', 'city' => 'Chattogram', 'contact_person' => 'Rafiq Hossain', 'phone' => '+8801711000201', 'address' => 'Plot 14, Kalurghat Industrial Area', 'status' => 1],
        'SYL-01' => ['name' => 'Sylhet Depot', 'city' => 'Sylhet', 'contact_person' => 'Nusrat Jahan', 'phone' => '+8801711000301', 'address' => 'Amberkhana Road, House 22', 'status' => 1],
        'RAJ-01' => ['name' => 'Rajshahi Outlet Store', 'city' => 'Rajshahi', 'contact_person' => 'Kamal Uddin', 'phone' => '+8801711000401', 'address' => 'Shaheb Bazar, Shop 7', 'status' => 0],
    ];

    private ?Admin $admin = null;

    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Seed the warehouses and their stock history.
     */
    public function run(): void
    {
        if (StockTransfer::query()->exists()) {
            $this->command?->info('Inventory demo data already exists; skipping.');

            return;
        }

        $items = $this->stockableItems();

        if ($items->isEmpty()) {
            $this->command?->warn('No stock-tracked products found; run EcommerceDemoSeeder first.');

            return;
        }

        $this->admin = Admin::query()->orderBy('id')->first();
        $main = $this->inventory->defaultWarehouse();
        $warehouses = $this->seedWarehouses();
        [$chattogram, $sylhet] = [$warehouses['CTG-01'], $warehouses['SYL-01']];

        // Opening balances come first in the timeline.
        StockMovement::query()->where('type', StockMovementType::Initial->value)
            ->update(['created_at' => now()->subDays(60)->setTime(8, 0)]);

        try {
            $this->at(58, fn () => $this->transferShare($main, $chattogram, $items->shuffle()->take(14), 0.35, 'Initial stock for Chattogram Hub'));
            $this->at(56, fn () => $this->transferShare($main, $sylhet, $items->shuffle()->take(10), 0.25, 'Initial stock for Sylhet Depot'));

            foreach ([50, 41, 33, 24, 15, 6] as $index => $daysAgo) {
                $this->at($daysAgo, fn () => $this->supplierDelivery($index % 3 === 0 ? $chattogram : $main, $items->shuffle()->take(random_int(4, 8)), $index + 1));
            }

            foreach ([47, 36, 27, 18, 9] as $index => $daysAgo) {
                $warehouse = [$main, $chattogram, $sylhet][$index % 3];
                $this->at($daysAgo, fn () => $this->writeOff($warehouse, $items));
            }

            $this->at(30, fn () => $this->stockCount($main, $items));
            $this->at(12, fn () => $this->stockCount($chattogram, $items));
            $this->at(20, fn () => $this->transferShare($chattogram, $sylhet, $items, 0.2, 'Rebalancing fast movers'));
            $this->at(3, fn () => $this->transferShare($sylhet, $main, $items, 0.3, 'Return of slow movers'));
        } finally {
            Carbon::setTestNow();
        }

        $this->command?->info('Seeded '.count($warehouses).' warehouses and their stock history.');
    }

    /**
     * @return array<string, Warehouse>
     */
    private function seedWarehouses(): array
    {
        $warehouses = [];

        foreach (self::WAREHOUSES as $code => $attributes) {
            $warehouses[$code] = Warehouse::query()->firstOrCreate(
                ['code' => $code],
                [...$attributes, 'country' => 'BD', 'email' => strtolower(str_replace('-', '', $code)).'@warehouse.example.com', 'is_default' => false],
            );
        }

        return $warehouses;
    }

    /**
     * Every stock-tracked item: the variations of active variable products and active simple
     * products that manage stock.
     *
     * @return Collection<int, array{product: Product, variation: ProductVariation|null}>
     */
    private function stockableItems(): Collection
    {
        return Product::query()
            ->where('status', ProductStatus::Active->value)
            ->with('variations')
            ->get()
            ->flatMap(function (Product $product): array {
                if ($product->type === ProductType::Variable) {
                    return $product->variations
                        ->map(fn (ProductVariation $variation): array => ['product' => $product, 'variation' => $variation])
                        ->all();
                }

                return $product->manage_stock ? [['product' => $product, 'variation' => null]] : [];
            })
            ->values();
    }

    /**
     * Run a callback with "now" set to a moment some days ago, so the records it creates carry
     * that date.
     */
    private function at(int $daysAgo, callable $callback): void
    {
        Carbon::setTestNow(now()->subDays($daysAgo)->setTime(random_int(9, 17), random_int(0, 59)));

        try {
            $callback();
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * Move a share of each item's stock from one warehouse to another.
     *
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function transferShare(Warehouse $from, Warehouse $to, Collection $items, float $share, string $note): void
    {
        $lines = $items
            ->map(fn (array $item): array => [...$item, 'quantity' => (int) floor($this->available($from, $item) * $share)])
            ->filter(fn (array $item): bool => $item['quantity'] > 0)
            ->values()
            ->all();

        if ($lines !== []) {
            $this->inventory->transfer($from, $to, $lines, ['admin' => $this->admin, 'note' => $note]);
        }
    }

    /**
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function supplierDelivery(Warehouse $warehouse, Collection $items, int $sequence): void
    {
        $lines = $items->map(fn (array $item): array => [...$item, 'quantity' => random_int(2, 12) * 5])->values()->all();

        $this->inventory->recordBatch($warehouse, StockMovementType::StockIn, $lines, [
            'admin' => $this->admin,
            'reason' => 'Purchase / supplier delivery',
            'reference' => sprintf('PO-%s-%03d', now()->format('ym'), $sequence),
            'note' => 'Delivery checked and shelved.',
        ]);
    }

    /**
     * Write off one or two units of a few items the warehouse holds.
     *
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function writeOff(Warehouse $warehouse, Collection $items): void
    {
        $lines = $items->shuffle()
            ->filter(fn (array $item): bool => $this->available($warehouse, $item) >= 3)
            ->take(random_int(1, 3))
            ->map(fn (array $item): array => [...$item, 'quantity' => random_int(1, 2)])
            ->values()
            ->all();

        if ($lines === []) {
            return;
        }

        $reason = collect(['Damaged', 'Damaged', 'Sample / promotion', 'Internal use', 'Lost or stolen'])->random();

        $this->inventory->recordBatch($warehouse, StockMovementType::StockOut, $lines, [
            'admin' => $this->admin,
            'reason' => $reason,
            'reference' => sprintf('WO-%s', now()->format('ymd')),
        ]);
    }

    /**
     * A stock count that finds small differences on a few items.
     *
     * @param  Collection<int, array{product: Product, variation: ProductVariation|null}>  $items
     */
    private function stockCount(Warehouse $warehouse, Collection $items): void
    {
        $lines = $items->shuffle()
            ->filter(fn (array $item): bool => $this->available($warehouse, $item) >= 5)
            ->take(4)
            ->map(fn (array $item): array => [...$item, 'quantity' => $this->available($warehouse, $item) + collect([-2, -1, 1, 2])->random()])
            ->values()
            ->all();

        if ($lines === []) {
            return;
        }

        $this->inventory->recordBatch($warehouse, StockMovementType::Adjustment, $lines, [
            'admin' => $this->admin,
            'reason' => 'Stock count',
            'reference' => sprintf('COUNT-%s', now()->format('ymd')),
            'note' => 'Cycle count.',
        ]);
    }

    /**
     * @param  array{product: Product, variation: ProductVariation|null}  $item
     */
    private function available(Warehouse $warehouse, array $item): int
    {
        return $this->inventory->availableIn($warehouse, $item['product'], $item['variation']);
    }
}
