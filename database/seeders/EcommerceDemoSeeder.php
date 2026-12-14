<?php

namespace Database\Seeders;

use App\Enums\BackorderPolicy;
use App\Enums\DiscountType;
use App\Enums\ProductStatus;
use App\Enums\StockMovementType;
use App\Enums\StockStatus;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductTag;
use App\Models\ProductVariation;
use App\Services\InventoryService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sample eCommerce catalog for local development: a category tree, brands and products that
 * cover every pricing and stock scenario (running, scheduled and expired discounts, percentage
 * and fixed discounts, variable products, low and out-of-stock items, inactive products).
 *
 * Skipped when products already exist, so it is safe to run repeatedly.
 */
class EcommerceDemoSeeder extends Seeder
{
    /**
     * Parent category => sub-categories.
     *
     * @var array<string, list<string>>
     */
    private const CATEGORIES = [
        "Men's Fashion" => ['T-Shirts', 'Shirts', 'Jeans & Pants', 'Panjabi'],
        "Women's Fashion" => ['Saree', 'Kurti & Tops', 'Salwar Kameez'],
        'Kids' => ['Boys Clothing', 'Girls Clothing'],
        'Footwear' => ['Sneakers', 'Sandals'],
        'Electronics' => ['Mobile Accessories', 'Audio', 'Smart Watches'],
        'Home & Living' => ['Kitchen', 'Bedding'],
    ];

    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const BRANDS = [
        'Urban Thread' => ['Everyday menswear built for city life.', 'https://urbanthread.example.com'],
        'Nakshi Craft' => ['Handcrafted ethnic wear inspired by traditional nakshi work.', 'https://nakshicraft.example.com'],
        'Deshi Weave' => ['Handloom sarees and fabrics from local weavers.', 'https://deshiweave.example.com'],
        'Little Sprouts' => ['Soft, durable clothing for growing kids.', 'https://littlesprouts.example.com'],
        'StepUp' => ['Comfortable footwear for every day.', 'https://stepup.example.com'],
        'VoltEdge' => ['Chargers, cables and power banks that last.', 'https://voltedge.example.com'],
        'SoundWave' => ['Headphones and speakers with honest sound.', 'https://soundwave.example.com'],
        'HomeNest' => ['Kitchen and bedding essentials for a cosy home.', 'https://homenest.example.com'],
    ];

    private const COLORS = [
        'Black' => '#111827', 'White' => '#f9fafb', 'Navy' => '#1e3a8a', 'Red' => '#dc2626', 'Blue' => '#2563eb',
        'Olive' => '#4d7c0f', 'Maroon' => '#7f1d1d', 'Grey' => '#6b7280', 'Pink' => '#ec4899', 'Beige' => '#e7d8b8',
        'Green' => '#16a34a', 'Yellow' => '#eab308', 'Sky' => '#38bdf8',
    ];

    public function __construct(private readonly InventoryService $inventory) {}

    public function run(): void
    {
        if (Product::withTrashed()->exists()) {
            $this->command?->warn('Products already exist; skipping the eCommerce demo catalog.');

            return;
        }

        DB::transaction(function (): void {
            $categories = $this->seedCategories();
            $brands = $this->seedBrands();
            $author = Admin::query()->orderBy('id')->first();

            foreach ($this->catalog() as $item) {
                $this->seedProduct($item, $categories, $brands, $author);
            }

            $this->linkRelatedProducts(Product::query()->with('categories:id,parent_id')->get());
        });

        $this->command?->info('eCommerce demo catalog seeded: '.Product::query()->count().' products.');
    }

    /**
     * @return Collection<string, ProductCategory>
     */
    private function seedCategories(): Collection
    {
        $all = collect();
        $position = 0;

        foreach (self::CATEGORIES as $parentName => $children) {
            $parent = ProductCategory::factory()->create($this->categoryAttributes($parentName, $position++));
            $all->put($parentName, $parent);

            foreach ($children as $childPosition => $childName) {
                $all->put($childName, ProductCategory::factory()->childOf($parent)->create($this->categoryAttributes($childName, $childPosition)));
            }
        }

        ProductCategory::factory()->inactive()->create($this->categoryAttributes('Seasonal Clearance', 99));

        return $all;
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryAttributes(string $name, int $position): array
    {
        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => "Shop the latest {$name} at the best prices.",
            'meta_title' => "{$name} | Buy Online",
            'meta_keyword' => Str::lower("{$name}, buy {$name} online, {$name} bangladesh"),
            'meta_description' => "Discover our {$name} collection with fast delivery across Bangladesh.",
            'position' => $position,
        ];
    }

    /**
     * @return Collection<string, Brand>
     */
    private function seedBrands(): Collection
    {
        return collect(self::BRANDS)->map(fn (array $brand, string $name) => Brand::factory()->create([
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $brand[0],
            'website_url' => $brand[1],
            'meta_title' => "{$name} Official Products",
            'meta_keyword' => Str::lower("{$name}, {$name} products"),
            'meta_description' => $brand[0],
        ]));
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  Collection<string, ProductCategory>  $categories
     * @param  Collection<string, Brand>  $brands
     */
    private function seedProduct(array $item, Collection $categories, Collection $brands, ?Admin $author): Product
    {
        $isVariable = isset($item['colors']);
        $discount = $this->discountAttributes($item['discount'] ?? null);

        $factory = Product::factory();
        $factory = $isVariable ? $factory->variable() : $factory;

        $product = $factory->create([
            'admin_id' => $author?->id,
            'brand_id' => $brands->get($item['brand'])?->id,
            'name' => $item['name'],
            'slug' => Str::slug($item['name']),
            'sku' => $item['sku'],
            'short_description' => '<p>'.$item['summary'].'</p>',
            'description' => '<p>'.$item['summary'].'</p><p>'.implode('</p><p>', fake()->paragraphs(2)).'</p>',
            'regular_price' => $isVariable ? null : $item['price'],
            'cost_price' => round($item['price'] * ($item['cost_ratio'] ?? 0.6), 2),
            'stock_quantity' => $isVariable ? 0 : ($item['stock'] ?? 40),
            'low_stock_threshold' => $item['low_stock'] ?? 5,
            'backorders' => $item['backorders'] ?? BackorderPolicy::No,
            'stock_status' => StockStatus::InStock,
            'is_featured' => $item['featured'] ?? false,
            'status' => ($item['active'] ?? true) ? ProductStatus::Active : ProductStatus::Inactive,
            'meta_title' => "{$item['name']} | Best Price",
            'meta_keyword' => Str::lower(implode(', ', $item['tags'])),
            'meta_description' => $item['summary'],
            ...$discount,
        ]);

        if ($isVariable) {
            $this->seedVariations($product, $item);
        }

        $product->categories()->sync($categories->only($item['categories'])->pluck('id')->all());
        $product->tags()->sync(collect($item['tags'])->map(fn (string $tag) => ProductTag::query()->firstOrCreate(['slug' => Str::slug($tag)], ['name' => $tag])->id)->all());

        foreach ($item['specs'] ?? [] as $position => [$name, $value]) {
            $product->specifications()->create(['name' => $name, 'value' => $value, 'position' => $position]);
        }

        $this->recordOpeningStock($product->refresh());

        return $product;
    }

    /**
     * Put the seeded quantities into the default warehouse through the stock ledger, so every
     * unit is backed by an inventory row and an "opening balance" movement.
     */
    private function recordOpeningStock(Product $product): void
    {
        $warehouse = $this->inventory->defaultWarehouse();
        $context = ['reason' => 'Opening balance', 'reference' => 'OPENING'];
        $items = $product->isVariable()
            ? $product->variations->map(fn (ProductVariation $variation): array => [$variation, $variation->quantity])
            : collect([[null, $product->stock_quantity]]);

        foreach ($items as [$variation, $quantity]) {
            $variation?->forceFill(['quantity' => 0])->saveQuietly();

            $quantity > 0
                ? $this->inventory->record($warehouse, $product, $variation, $quantity, StockMovementType::Initial, $context)
                : $this->inventory->setCount($warehouse, $product, $variation, 0, $context);
        }

        $this->inventory->refreshStockStatus($product);
    }

    /**
     * One variation per color / size; bigger sizes cost a little more, stock varies per row.
     *
     * @param  array<string, mixed>  $item
     */
    private function seedVariations(Product $product, array $item): void
    {
        $prefix = $item['sku'];
        $stock = $item['variation_stock'] ?? null;

        foreach ($item['colors'] as $color) {
            foreach ($item['sizes'] as $index => $size) {
                $product->variations()->create([
                    'color_name' => $color,
                    'color_code' => self::COLORS[$color],
                    'size' => $size,
                    'sku' => Str::upper("{$prefix}-".Str::slug($color, '')."-{$size}"),
                    'quantity' => $stock ?? fake()->numberBetween(0, 25),
                    'price' => $item['price'] + ($index * ($item['size_step'] ?? 50)),
                ]);
            }
        }
    }

    /**
     * @param  array{0: string, 1: int|float, 2?: string}|null  $discount  [type, value, window: running|scheduled|expired|open]
     * @return array<string, mixed>
     */
    private function discountAttributes(?array $discount): array
    {
        if ($discount === null) {
            return ['discount_type' => null, 'discount_value' => null, 'discount_starts_at' => null, 'discount_ends_at' => null];
        }

        [$starts, $ends] = match ($discount[2] ?? 'running') {
            'scheduled' => [now()->addDays(7)->startOfDay(), now()->addDays(21)->endOfDay()],
            'expired' => [now()->subDays(40)->startOfDay(), now()->subDays(10)->endOfDay()],
            'open' => [null, null],
            default => [now()->subDays(5)->startOfDay(), now()->addDays(25)->endOfDay()],
        };

        return [
            'discount_type' => DiscountType::from($discount[0]),
            'discount_value' => $discount[1],
            'discount_starts_at' => $starts,
            'discount_ends_at' => $ends,
        ];
    }

    /**
     * Each product is related to up to four others from the same top-level category.
     *
     * @param  EloquentCollection<int, Product>  $products
     */
    private function linkRelatedProducts(EloquentCollection $products): void
    {
        foreach ($products as $product) {
            $categoryIds = $product->categories->pluck('parent_id')->filter()->all();

            $related = $products
                ->reject(fn (Product $other) => $other->is($product))
                ->filter(fn (Product $other) => $other->categories->pluck('parent_id')->intersect($categoryIds)->isNotEmpty())
                ->take(4)
                ->pluck('id')
                ->all();

            $product->related()->sync($related);
        }
    }

    /**
     * The demo catalog. Variable products define colors + sizes; simple products a price and stock.
     *
     * @return list<array<string, mixed>>
     */
    private function catalog(): array
    {
        $apparel = ['S', 'M', 'L', 'XL'];

        return [
            // Men's Fashion.
            ['name' => 'Classic Cotton Crew Neck T-Shirt', 'sku' => 'UT-TEE01', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'T-Shirts'], 'price' => 500, 'colors' => ['Red', 'Blue', 'Black'], 'sizes' => $apparel, 'discount' => ['percentage', 20], 'featured' => true, 'summary' => '100% combed cotton tee with a relaxed fit and reinforced collar.', 'tags' => ['Cotton', 'Summer', 'Casual'], 'specs' => [['Material', '100% Combed Cotton'], ['Fit', 'Regular'], ['GSM', '180']]],
            ['name' => 'Oversized Graphic Street Tee', 'sku' => 'UT-TEE02', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'T-Shirts'], 'price' => 650, 'colors' => ['Black', 'White'], 'sizes' => ['M', 'L', 'XL', 'XXL'], 'summary' => 'Drop-shoulder oversized tee with a screen-printed graphic.', 'tags' => ['Streetwear', 'Oversized'], 'specs' => [['Material', 'Cotton Jersey'], ['Fit', 'Oversized']]],
            ['name' => 'Slim Fit Polo Shirt', 'sku' => 'UT-POLO01', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'T-Shirts'], 'price' => 850, 'colors' => ['Navy', 'White', 'Olive'], 'sizes' => $apparel, 'discount' => ['fixed', 150], 'summary' => 'Pique cotton polo with a two-button placket.', 'tags' => ['Polo', 'Smart Casual'], 'specs' => [['Material', 'Pique Cotton'], ['Collar', 'Ribbed']]],
            ['name' => 'Oxford Button-Down Shirt', 'sku' => 'UT-SHRT01', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'Shirts'], 'price' => 1450, 'colors' => ['White', 'Sky'], 'sizes' => $apparel, 'size_step' => 0, 'summary' => 'Crisp oxford weave shirt for office and weekends.', 'tags' => ['Formal', 'Office'], 'specs' => [['Material', 'Oxford Cotton'], ['Sleeve', 'Full']]],
            ['name' => 'Linen Blend Casual Shirt', 'sku' => 'UT-SHRT02', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'Shirts'], 'price' => 1650, 'colors' => ['Beige', 'Olive'], 'sizes' => ['M', 'L', 'XL'], 'discount' => ['percentage', 15, 'scheduled'], 'summary' => 'Breathable linen-cotton shirt for hot days.', 'tags' => ['Linen', 'Summer'], 'specs' => [['Material', '55% Linen, 45% Cotton']]],
            ['name' => 'Stretch Denim Slim Jeans', 'sku' => 'UT-JEAN01', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'Jeans & Pants'], 'price' => 1950, 'colors' => ['Blue', 'Black'], 'sizes' => ['30', '32', '34', '36'], 'size_step' => 0, 'discount' => ['percentage', 10, 'expired'], 'summary' => 'Mid-rise slim jeans with comfort stretch.', 'tags' => ['Denim', 'Jeans'], 'specs' => [['Material', '98% Cotton, 2% Elastane'], ['Rise', 'Mid']]],
            ['name' => 'Chino Trousers', 'sku' => 'UT-CHINO01', 'brand' => 'Urban Thread', 'categories' => ["Men's Fashion", 'Jeans & Pants'], 'price' => 1550, 'colors' => ['Beige', 'Navy', 'Olive'], 'sizes' => ['30', '32', '34'], 'size_step' => 0, 'variation_stock' => 3, 'summary' => 'Tailored chinos in a soft brushed twill.', 'tags' => ['Chinos', 'Smart Casual'], 'specs' => [['Material', 'Cotton Twill']]],
            ['name' => 'Embroidered Eid Panjabi', 'sku' => 'NC-PNJ01', 'brand' => 'Nakshi Craft', 'categories' => ["Men's Fashion", 'Panjabi'], 'price' => 2800, 'colors' => ['White', 'Maroon', 'Navy'], 'sizes' => ['M', 'L', 'XL', 'XXL'], 'size_step' => 100, 'discount' => ['fixed', 300], 'featured' => true, 'summary' => 'Cotton panjabi with hand-finished neck embroidery.', 'tags' => ['Eid', 'Ethnic', 'Panjabi'], 'specs' => [['Material', 'Premium Cotton'], ['Work', 'Hand Embroidery']]],
            ['name' => 'Printed Cotton Panjabi', 'sku' => 'NC-PNJ02', 'brand' => 'Nakshi Craft', 'categories' => ["Men's Fashion", 'Panjabi'], 'price' => 1900, 'colors' => ['Grey', 'Black'], 'sizes' => ['M', 'L', 'XL'], 'variation_stock' => 0, 'summary' => 'Block-printed panjabi for festive evenings.', 'tags' => ['Ethnic', 'Panjabi'], 'specs' => [['Material', 'Cotton']]],

            // Women's Fashion.
            ['name' => 'Handloom Tant Saree', 'sku' => 'DW-SAR01', 'brand' => 'Deshi Weave', 'categories' => ["Women's Fashion", 'Saree'], 'price' => 3200, 'stock' => 18, 'discount' => ['percentage', 25], 'featured' => true, 'summary' => 'Lightweight tant saree woven on traditional handlooms.', 'tags' => ['Handloom', 'Saree', 'Festive'], 'specs' => [['Fabric', 'Tant Cotton'], ['Length', '5.5 m with blouse piece']]],
            ['name' => 'Jamdani Silk Saree', 'sku' => 'DW-SAR02', 'brand' => 'Deshi Weave', 'categories' => ["Women's Fashion", 'Saree'], 'price' => 12500, 'stock' => 4, 'low_stock' => 5, 'summary' => 'Fine half-silk jamdani with intricate motifs.', 'tags' => ['Jamdani', 'Silk', 'Wedding'], 'specs' => [['Fabric', 'Half Silk'], ['Weave', 'Jamdani']]],
            ['name' => 'Floral Print Kurti', 'sku' => 'NC-KRT01', 'brand' => 'Nakshi Craft', 'categories' => ["Women's Fashion", 'Kurti & Tops'], 'price' => 1250, 'colors' => ['Pink', 'Yellow', 'Sky'], 'sizes' => ['S', 'M', 'L', 'XL'], 'discount' => ['percentage', 30], 'summary' => 'Viscose kurti with an all-over floral print.', 'tags' => ['Kurti', 'Floral', 'Summer'], 'specs' => [['Fabric', 'Viscose'], ['Length', 'Knee Length']]],
            ['name' => 'Embroidered Georgette Top', 'sku' => 'NC-TOP01', 'brand' => 'Nakshi Craft', 'categories' => ["Women's Fashion", 'Kurti & Tops'], 'price' => 1450, 'colors' => ['White', 'Black'], 'sizes' => ['S', 'M', 'L'], 'summary' => 'Flowy georgette top with thread embroidery.', 'tags' => ['Tops', 'Party'], 'specs' => [['Fabric', 'Georgette']]],
            ['name' => 'Three-Piece Lawn Salwar Kameez', 'sku' => 'NC-SK01', 'brand' => 'Nakshi Craft', 'categories' => ["Women's Fashion", 'Salwar Kameez'], 'price' => 2650, 'colors' => ['Green', 'Maroon'], 'sizes' => ['M', 'L', 'XL'], 'size_step' => 0, 'discount' => ['fixed', 400], 'summary' => 'Unstitched lawn three-piece with printed dupatta.', 'tags' => ['Three Piece', 'Lawn', 'Eid'], 'specs' => [['Fabric', 'Lawn Cotton'], ['Pieces', 'Kameez, Salwar, Dupatta']]],

            // Kids.
            ['name' => 'Kids Dino Print T-Shirt', 'sku' => 'LS-KTEE01', 'brand' => 'Little Sprouts', 'categories' => ['Kids', 'Boys Clothing'], 'price' => 390, 'colors' => ['Green', 'Blue'], 'sizes' => ['2-3Y', '4-5Y', '6-7Y'], 'size_step' => 20, 'summary' => 'Soft cotton tee with a playful dinosaur print.', 'tags' => ['Kids', 'Cotton'], 'specs' => [['Material', 'Cotton']]],
            ['name' => 'Girls Tiered Party Frock', 'sku' => 'LS-FRK01', 'brand' => 'Little Sprouts', 'categories' => ['Kids', 'Girls Clothing'], 'price' => 1150, 'colors' => ['Pink', 'Yellow'], 'sizes' => ['2-3Y', '4-5Y', '6-7Y', '8-9Y'], 'size_step' => 50, 'discount' => ['percentage', 15], 'featured' => true, 'summary' => 'Twirl-ready tiered frock with a satin bow.', 'tags' => ['Kids', 'Party'], 'specs' => [['Fabric', 'Net with Cotton Lining']]],
            ['name' => 'Boys Denim Shorts', 'sku' => 'LS-SHRT01', 'brand' => 'Little Sprouts', 'categories' => ['Kids', 'Boys Clothing'], 'price' => 550, 'colors' => ['Blue'], 'sizes' => ['4-5Y', '6-7Y', '8-9Y'], 'size_step' => 0, 'active' => false, 'summary' => 'Easy pull-on denim shorts with an elastic waist.', 'tags' => ['Kids', 'Denim'], 'specs' => [['Material', 'Cotton Denim']]],

            // Footwear.
            ['name' => 'Everyday Canvas Sneakers', 'sku' => 'SU-SNK01', 'brand' => 'StepUp', 'categories' => ['Footwear', 'Sneakers'], 'price' => 1850, 'colors' => ['White', 'Black'], 'sizes' => ['40', '41', '42', '43', '44'], 'size_step' => 0, 'discount' => ['fixed', 250], 'summary' => 'Vulcanised canvas sneakers with a cushioned insole.', 'tags' => ['Sneakers', 'Casual'], 'specs' => [['Upper', 'Canvas'], ['Sole', 'Rubber']]],
            ['name' => 'Running Mesh Sports Shoes', 'sku' => 'SU-RUN01', 'brand' => 'StepUp', 'categories' => ['Footwear', 'Sneakers'], 'price' => 3450, 'colors' => ['Grey', 'Navy'], 'sizes' => ['40', '41', '42', '43'], 'size_step' => 0, 'featured' => true, 'summary' => 'Lightweight breathable runners with EVA midsole.', 'tags' => ['Sports', 'Running'], 'specs' => [['Upper', 'Engineered Mesh'], ['Midsole', 'EVA']]],
            ['name' => 'Leather Comfort Sandals', 'sku' => 'SU-SND01', 'brand' => 'StepUp', 'categories' => ['Footwear', 'Sandals'], 'price' => 1350, 'colors' => ['Black', 'Beige'], 'sizes' => ['39', '40', '41', '42'], 'size_step' => 0, 'discount' => ['percentage', 12, 'open'], 'summary' => 'Genuine leather straps on a soft footbed.', 'tags' => ['Sandals', 'Leather'], 'specs' => [['Material', 'Genuine Leather']]],

            // Electronics (simple products).
            ['name' => '20W USB-C Fast Charger', 'sku' => 'VE-CHG20', 'brand' => 'VoltEdge', 'categories' => ['Electronics', 'Mobile Accessories'], 'price' => 1290, 'stock' => 120, 'discount' => ['percentage', 10], 'summary' => 'Compact PD charger that fills most phones to 50% in 30 minutes.', 'tags' => ['Charger', 'USB-C'], 'specs' => [['Output', '20W PD'], ['Port', 'USB-C'], ['Warranty', '1 Year']]],
            ['name' => 'Braided USB-C to USB-C Cable 1.5m', 'sku' => 'VE-CBL15', 'brand' => 'VoltEdge', 'categories' => ['Electronics', 'Mobile Accessories'], 'price' => 450, 'stock' => 300, 'summary' => 'Nylon-braided 60W cable rated for 10,000 bends.', 'tags' => ['Cable', 'USB-C'], 'specs' => [['Length', '1.5 m'], ['Power', '60W']]],
            ['name' => '10000mAh Slim Power Bank', 'sku' => 'VE-PB10K', 'brand' => 'VoltEdge', 'categories' => ['Electronics', 'Mobile Accessories'], 'price' => 2200, 'stock' => 3, 'low_stock' => 10, 'discount' => ['fixed', 200], 'featured' => true, 'summary' => 'Pocket-size power bank with 22.5W fast charging.', 'tags' => ['Power Bank', 'Travel'], 'specs' => [['Capacity', '10000 mAh'], ['Output', '22.5W']]],
            ['name' => 'Wireless Earbuds Pro', 'sku' => 'SW-EB01', 'brand' => 'SoundWave', 'categories' => ['Electronics', 'Audio'], 'price' => 3990, 'stock' => 45, 'discount' => ['percentage', 25], 'featured' => true, 'summary' => 'ANC earbuds with 30-hour battery life and low-latency mode.', 'tags' => ['Earbuds', 'Bluetooth', 'ANC'], 'specs' => [['Bluetooth', '5.3'], ['Battery', '30 h with case'], ['Water Resistance', 'IPX5']]],
            ['name' => 'Over-Ear Studio Headphones', 'sku' => 'SW-HP01', 'brand' => 'SoundWave', 'categories' => ['Electronics', 'Audio'], 'price' => 5490, 'stock' => 0, 'summary' => 'Closed-back headphones with 40mm drivers.', 'tags' => ['Headphones', 'Studio'], 'specs' => [['Driver', '40 mm'], ['Connection', '3.5 mm / Bluetooth']]],
            ['name' => 'Portable Bluetooth Speaker', 'sku' => 'SW-SPK01', 'brand' => 'SoundWave', 'categories' => ['Electronics', 'Audio'], 'price' => 2750, 'stock' => 0, 'backorders' => BackorderPolicy::Notify, 'discount' => ['percentage', 15, 'scheduled'], 'summary' => 'Splash-proof speaker with 12-hour playtime.', 'tags' => ['Speaker', 'Bluetooth'], 'specs' => [['Output', '10W'], ['Battery', '12 h']]],
            ['name' => 'Fitness Smart Watch', 'sku' => 'VE-SW01', 'brand' => 'VoltEdge', 'categories' => ['Electronics', 'Smart Watches'], 'price' => 4500, 'colors' => ['Black', 'Pink'], 'sizes' => ['M', 'L'], 'size_step' => 0, 'discount' => ['fixed', 500], 'summary' => 'AMOLED smart watch with heart-rate and SpO2 tracking.', 'tags' => ['Smart Watch', 'Fitness'], 'specs' => [['Display', '1.43" AMOLED'], ['Battery', 'Up to 10 days']]],

            // Home & Living.
            ['name' => 'Non-Stick Frying Pan 26cm', 'sku' => 'HN-PAN26', 'brand' => 'HomeNest', 'categories' => ['Home & Living', 'Kitchen'], 'price' => 1650, 'stock' => 60, 'summary' => 'Granite-coated pan, induction compatible.', 'tags' => ['Cookware', 'Kitchen'], 'specs' => [['Diameter', '26 cm'], ['Coating', 'Granite Non-Stick']]],
            ['name' => 'Stainless Steel Water Bottle 1L', 'sku' => 'HN-BTL1L', 'brand' => 'HomeNest', 'categories' => ['Home & Living', 'Kitchen'], 'price' => 890, 'stock' => 8, 'discount' => ['percentage', 5], 'summary' => 'Double-wall insulated bottle keeps drinks cold for 24 hours.', 'tags' => ['Bottle', 'Eco'], 'specs' => [['Capacity', '1 L'], ['Material', '304 Stainless Steel']]],
            ['name' => 'Cotton Bedsheet Set (King)', 'sku' => 'HN-BED01', 'brand' => 'HomeNest', 'categories' => ['Home & Living', 'Bedding'], 'price' => 2450, 'colors' => ['White', 'Grey', 'Sky'], 'sizes' => ['Queen', 'King'], 'size_step' => 300, 'discount' => ['percentage', 18], 'summary' => '200-thread-count cotton sheet with two pillow covers.', 'tags' => ['Bedding', 'Cotton'], 'specs' => [['Thread Count', '200'], ['Includes', '1 Sheet, 2 Pillow Covers']]],
            ['name' => 'Microfiber Comforter', 'sku' => 'HN-CMF01', 'brand' => 'HomeNest', 'categories' => ['Home & Living', 'Bedding'], 'price' => 3600, 'stock' => 15, 'active' => false, 'summary' => 'All-season comforter with hypoallergenic fill.', 'tags' => ['Bedding', 'Winter'], 'specs' => [['Fill', 'Microfiber']]],
        ];
    }
}
