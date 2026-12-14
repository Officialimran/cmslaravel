<?php

namespace App\Models;

use App\Enums\BackorderPolicy;
use App\Enums\DiscountType;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\StockStatus;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'brand_id', 'type', 'name', 'slug', 'sku', 'barcode', 'short_description', 'description', 'is_featured',
    'regular_price', 'cost_price', 'discount_type', 'discount_value', 'discount_starts_at', 'discount_ends_at',
    'manage_stock', 'stock_quantity', 'low_stock_threshold', 'backorders', 'stock_status',
    'weight', 'length', 'width', 'height', 'shipping_class_id', 'tax_class',
    'meta_title', 'meta_keyword', 'meta_description', 'status',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Columns a list may be sorted by (query value => column).
     *
     * @var array<string, string>
     */
    public const SORTABLE = [
        'id' => 'id',
        'name' => 'name',
        'sku' => 'sku',
        'regular_price' => 'regular_price',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * Query parameters understood by the filter scope.
     *
     * @var list<string>
     */
    public const FILTERS = ['search', 'status', 'type', 'category_id', 'category', 'brand_id', 'brand', 'stock_status', 'is_featured', 'on_sale', 'min_price', 'max_price'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'discount_type' => DiscountType::class,
            'stock_status' => StockStatus::class,
            'rating_average' => 'decimal:2',
            'rating_count' => 'integer',
            'backorders' => BackorderPolicy::class,
            'is_featured' => 'boolean',
            'manage_stock' => 'boolean',
            'stock_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'regular_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_starts_at' => 'datetime',
            'discount_ends_at' => 'datetime',
            'weight' => 'decimal:3',
            'length' => 'decimal:2',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
        ];
    }

    public function isVariable(): bool
    {
        return $this->type === ProductType::Variable;
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsToMany<ProductCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ProductCategory::class, 'product_category_product')->withTimestamps();
    }

    /**
     * @return BelongsTo<ShippingClass, $this>
     */
    public function shippingClass(): BelongsTo
    {
        return $this->belongsTo(ShippingClass::class);
    }

    /**
     * @return HasMany<ProductVariation, $this>
     */
    public function variations(): HasMany
    {
        return $this->hasMany(ProductVariation::class)->orderBy('id');
    }

    /**
     * @return HasMany<ProductReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    /**
     * Stock per warehouse (product-level rows for simple products, one row per variation and
     * warehouse for variable products).
     *
     * @return HasMany<Inventory, $this>
     */
    public function inventory(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return BelongsToMany<ProductTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ProductTag::class);
    }

    /**
     * @return HasMany<ProductAttribute, $this>
     */
    public function specifications(): HasMany
    {
        return $this->hasMany(ProductAttribute::class)->orderBy('position');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function related(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_related', 'product_id', 'related_product_id');
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function featuredImageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->featured_image_path
            ? Storage::disk(config('cms.media_disk'))->url($this->featured_image_path)
            : null);
    }

    /**
     * Units available to sell: the product's own stock for a simple product, the sum of its
     * variations for a variable product (stock is never duplicated on the parent).
     */
    public function availableQuantity(): int
    {
        if (! $this->isVariable()) {
            return $this->stock_quantity;
        }

        if (array_key_exists('variations_sum_quantity', $this->attributes)) {
            return (int) $this->attributes['variations_sum_quantity'];
        }

        return (int) ($this->relationLoaded('variations') ? $this->variations->sum('quantity') : $this->variations()->reorder()->sum('quantity'));
    }

    /**
     * Minimum stock alert level for this product.
     */
    public function lowStockThreshold(): int
    {
        return $this->low_stock_threshold ?? (int) config('ecommerce.low_stock_threshold');
    }

    /**
     * Product list filters shared by the API and the admin panel. Unknown or malformed values are ignored.
     *
     * - search: name, SKU, barcode or a variation SKU
     * - status: 1 | 0, type: simple | variable, stock_status: in_stock | out_of_stock | on_backorder | low_stock
     * - category_id / category (slug): includes products of sub-categories
     * - brand_id / brand (slug), is_featured: 1 | 0, on_sale: 1 (discount active now)
     * - min_price / max_price: base price range (variation prices for variable products)
     *
     * @param  Builder<Product>  $query
     * @param  array<string, mixed>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        $filters = array_filter($filters, is_scalar(...));
        $status = ProductStatus::tryFrom(in_array($filters['status'] ?? null, ['0', '1', 0, 1], true) ? (int) $filters['status'] : -1);
        $category = $this->resolveCategory($filters);

        $query
            ->when(trim((string) ($filters['search'] ?? '')), fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('barcode', $search)
                    ->orWhereHas('variations', fn (Builder $query) => $query->where('sku', 'like', "%{$search}%"));
            }))
            ->when($status, fn (Builder $query, ProductStatus $status) => $query->where('status', $status))
            ->when(ProductType::tryFrom((string) ($filters['type'] ?? '')), fn (Builder $query, ProductType $type) => $query->where('type', $type))
            ->when($category, fn (Builder $query, ProductCategory $category) => $query->whereHas(
                'categories',
                fn (Builder $query) => $query->whereIn('product_categories.id', $category->selfAndDescendantIds()),
            ))
            ->when((int) ($filters['brand_id'] ?? 0), fn (Builder $query, int $brandId) => $query->where('brand_id', $brandId))
            ->when(trim((string) ($filters['brand'] ?? '')), fn (Builder $query, string $slug) => $query->whereRelation('brand', 'slug', $slug))
            ->when(($filters['stock_status'] ?? '') === 'low_stock', fn (Builder $query) => $query->lowStock())
            ->when(StockStatus::tryFrom((string) ($filters['stock_status'] ?? '')), fn (Builder $query, StockStatus $stock) => $query->where('stock_status', $stock))
            ->when(filled($filters['on_sale'] ?? null) && filter_var($filters['on_sale'], FILTER_VALIDATE_BOOLEAN), fn (Builder $query) => $query->onSale())
            ->when(is_numeric($filters['min_price'] ?? null), fn (Builder $query) => $query->priceAtLeast((float) $filters['min_price']))
            ->when(is_numeric($filters['max_price'] ?? null), fn (Builder $query) => $query->priceAtMost((float) $filters['max_price']));

        $featured = filter_var($filters['is_featured'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($featured !== null && filled($filters['is_featured'] ?? null)) {
            $query->where('is_featured', $featured);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function resolveCategory(array $filters): ?ProductCategory
    {
        if ((int) ($filters['category_id'] ?? 0) > 0) {
            return ProductCategory::query()->find((int) $filters['category_id']);
        }

        $slug = trim((string) ($filters['category'] ?? ''));

        return $slug !== '' ? ProductCategory::query()->where('slug', $slug)->first() : null;
    }

    /**
     * Order by a whitelisted column: "name" ascending, "-name" descending.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function sorted(Builder $query, mixed $sort, string $default = '-id'): void
    {
        $sort = is_string($sort) && isset(self::SORTABLE[ltrim($sort, '-')]) ? $sort : $default;
        $column = self::SORTABLE[ltrim($sort, '-')];

        $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');

        if ($column !== 'id') {
            $query->orderBy('id', 'desc');
        }
    }

    /**
     * Products visible on the storefront.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', ProductStatus::Active);
    }

    /**
     * Products whose discount window is open right now.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function onSale(Builder $query): void
    {
        $now = now();

        $query->whereNotNull('discount_type')
            ->where('discount_value', '>', 0)
            ->where(fn (Builder $query) => $query->whereNull('discount_starts_at')->orWhere('discount_starts_at', '<=', $now))
            ->where(fn (Builder $query) => $query->whereNull('discount_ends_at')->orWhere('discount_ends_at', '>=', $now));
    }

    /**
     * Managed-stock products at or below their minimum stock alert (but not yet out of stock).
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function lowStock(Builder $query): void
    {
        $default = (int) config('ecommerce.low_stock_threshold');

        $query->where('stock_status', StockStatus::InStock)->where(function (Builder $query) use ($default): void {
            $query->where(fn (Builder $query) => $query
                ->where('type', ProductType::Simple)
                ->where('manage_stock', true)
                ->whereRaw('stock_quantity <= COALESCE(low_stock_threshold, ?)', [$default]))
                ->orWhere(fn (Builder $query) => $query
                    ->where('type', ProductType::Variable)
                    ->whereRaw('(SELECT COALESCE(SUM(quantity), 0) FROM product_variations WHERE product_variations.product_id = products.id) <= COALESCE(low_stock_threshold, ?)', [$default]));
        });
    }

    /**
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function priceAtLeast(Builder $query, float $amount): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('type', ProductType::Simple)->where('regular_price', '>=', $amount))
            ->orWhere(fn (Builder $query) => $query->where('type', ProductType::Variable)->whereHas('variations', fn (Builder $query) => $query->where('price', '>=', $amount))));
    }

    /**
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function priceAtMost(Builder $query, float $amount): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('type', ProductType::Simple)->where('regular_price', '<=', $amount))
            ->orWhere(fn (Builder $query) => $query->where('type', ProductType::Variable)->whereHas('variations', fn (Builder $query) => $query->where('price', '<=', $amount))));
    }
}
