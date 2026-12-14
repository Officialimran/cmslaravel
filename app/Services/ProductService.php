<?php

namespace App\Services;

use App\Enums\BackorderPolicy;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Admin;
use App\Models\Product;
use App\Models\ProductTag;
use App\Models\ProductVariation;
use App\Services\Concerns\PersistsModelImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Product authoring rules.
 *
 * - A product and everything attached to it (categories, tags, specifications, related products,
 *   gallery and variations) is saved in one database transaction.
 * - Variations are synced by id: rows that keep their id are updated in place, rows without an id
 *   are created and rows that are no longer submitted are deleted. No duplicates are ever created.
 * - A variable product keeps stock and price on its variations only; its own price and stock are
 *   cleared so nothing is duplicated on the parent.
 * - Quantities entered on the form never overwrite stock directly: the difference to the current
 *   total is recorded by the InventoryService as an adjustment in the default warehouse, and stock of
 *   removed variations is cleared through the ledger before they are deleted.
 * - Stock status is derived from quantities whenever stock is managed.
 * - Rich text is sanitized; uploaded images are removed again if saving fails.
 */
class ProductService
{
    use PersistsModelImages;

    /**
     * Image attributes managed by this service: column => [upload field, remove flag, directory].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const IMAGE_FIELDS = [
        'featured_image_path' => ['featured_image', 'remove_featured_image', 'products'],
    ];

    /**
     * @var list<string>
     */
    private const ATTRIBUTES = [
        'brand_id', 'type', 'name', 'slug', 'sku', 'barcode', 'short_description', 'description', 'is_featured',
        'regular_price', 'cost_price', 'discount_type', 'discount_value', 'discount_starts_at', 'discount_ends_at',
        'manage_stock', 'low_stock_threshold', 'backorders', 'stock_status',
        'weight', 'length', 'width', 'height', 'shipping_class_id', 'tax_class',
        'meta_title', 'meta_keyword', 'meta_description', 'status',
    ];

    public function __construct(
        private readonly ContentSanitizer $sanitizer,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?Admin $author = null): Product
    {
        $product = new Product($this->attributes($data));
        $product->author()->associate($author);

        $this->persist($product, $data, $author);

        return $product;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data, ?Admin $actor = null): Product
    {
        $product->fill($this->attributes($data));

        $this->persist($product, $data, $actor);

        return $product;
    }

    /**
     * Soft-delete the product. Its images, variations and assignments are kept so it can be
     * restored and so historical orders keep resolving.
     */
    public function delete(Product $product): void
    {
        $product->delete();
    }

    /**
     * Apply one action to many products. Returns the number of products affected.
     *
     * @param  list<int>  $ids
     */
    public function bulk(string $action, array $ids): int
    {
        $query = Product::query()->whereKey($ids);

        return match ($action) {
            'activate' => $query->update(['status' => ProductStatus::Active]),
            'deactivate' => $query->update(['status' => ProductStatus::Inactive]),
            'feature' => $query->update(['is_featured' => true]),
            'unfeature' => $query->update(['is_featured' => false]),
            'delete' => DB::transaction(fn (): int => $query->get()->each->delete()->count()),
        };
    }

    /**
     * Recalculate the stored stock status from current quantities (see InventoryService).
     */
    public function refreshStockStatus(Product $product): void
    {
        $this->inventory->refreshStockStatus($product);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persist(Product $product, array $data, ?Admin $actor): void
    {
        $newGalleryPaths = [];
        $removedGalleryPaths = [];

        try {
            foreach ($data['gallery'] ?? [] as $upload) {
                if ($upload instanceof UploadedFile) {
                    $newGalleryPaths[] = MediaStorage::store($upload, 'products/gallery');
                }
            }

            $this->saveWithImages($product, $data, self::IMAGE_FIELDS, function () use ($product, $data, $actor, $newGalleryPaths, &$removedGalleryPaths): void {
                if (array_key_exists('category_ids', $data)) {
                    $product->categories()->sync(array_unique($data['category_ids'] ?? []));
                }

                if (array_key_exists('tags', $data)) {
                    $this->syncTags($product, $data['tags'] ?? []);
                }

                if (array_key_exists('related_ids', $data)) {
                    $product->related()->sync(array_values(array_diff(array_unique($data['related_ids'] ?? []), [$product->id])));
                }

                if (array_key_exists('specifications', $data)) {
                    $this->syncSpecifications($product, $data['specifications'] ?? []);
                }

                $removedGalleryPaths = $this->syncGallery($product, $newGalleryPaths, $data['remove_gallery_ids'] ?? [], $data['gallery_order'] ?? null);

                $context = ['admin' => $actor, 'reason' => 'Product edit', 'reference' => $product->sku];

                if ($product->isVariable()) {
                    $this->inventory->clearItem($product, null, [...$context, 'reason' => 'Product changed to variable']);

                    if (array_key_exists('variations', $data)) {
                        $this->syncVariations($product, $data['variations'] ?? [], $context);
                    }
                } else {
                    foreach ($product->variations()->get() as $variation) {
                        $this->inventory->clearItem($product, $variation, [...$context, 'reason' => 'Product changed to simple']);
                        $variation->delete();
                    }

                    if ($product->manage_stock && array_key_exists('stock_quantity', $data)) {
                        $this->setStock($product, null, (int) $data['stock_quantity'], $context, 'stock_quantity');
                    }
                }

                $this->refreshStockStatus($product);
            });
        } catch (Throwable $exception) {
            $this->mediaDisk()->delete($newGalleryPaths);

            throw $exception;
        }

        $this->mediaDisk()->delete($removedGalleryPaths);
    }

    /**
     * Update, create and delete variations so the product ends up with exactly the submitted rows.
     *
     * Rows are deleted first and rows whose SKU or color / size changes are parked on placeholder
     * values, so SKUs and color + size combinations can move between rows (e.g. a swap) without
     * tripping the unique indexes half-way through.
     *
     * Quantities are applied afterwards through the inventory ledger.
     *
     * @param  list<array{id?: int|null, color_name: string, color_code: string, size: string, sku: string, quantity: int, price: string|int|float}>  $rows
     * @param  array<string, mixed>  $context
     */
    private function syncVariations(Product $product, array $rows, array $context): void
    {
        $existing = $product->variations()->get()->keyBy('id');
        $keptIds = array_values(array_filter(array_map(fn (array $row): int => (int) ($row['id'] ?? 0), $rows), fn (int $id): bool => $existing->has($id)));

        foreach ($existing->except($keptIds) as $removed) {
            $this->inventory->clearItem($product, $removed, [...$context, 'reason' => 'Variation removed']);
            $removed->delete();
        }

        $updates = [];

        foreach ($rows as $row) {
            $attributes = Arr::only($row, ['color_name', 'color_code', 'size', 'sku', 'price']);
            $attributes['color_code'] = Str::lower($attributes['color_code']);
            $variation = $existing->get((int) ($row['id'] ?? 0));

            if ($variation instanceof ProductVariation) {
                $updates[] = [$variation, $attributes];
            } else {
                $updates[] = [null, $attributes];
            }
        }

        foreach ($updates as [$variation, $attributes]) {
            if ($variation && ($variation->sku !== $attributes['sku'] || $variation->color_name !== $attributes['color_name'] || $variation->size !== $attributes['size'])) {
                $variation->forceFill(['sku' => "__tmp_{$variation->id}", 'color_name' => "__tmp_{$variation->id}"])->saveQuietly();
            }
        }

        foreach ($updates as $index => [$variation, $attributes]) {
            if ($variation) {
                $variation->update($attributes);
            } else {
                $variation = $product->variations()->create($attributes);
            }

            $this->setStock($product, $variation, (int) $rows[$index]['quantity'], $context, "variations.{$index}.quantity");
        }
    }

    /**
     * Bring an item's total stock to the quantity entered on the form, reporting a shortfall in the
     * default warehouse as a validation error on the given field.
     *
     * @param  array<string, mixed>  $context
     */
    private function setStock(Product $product, ?ProductVariation $variation, int $quantity, array $context, string $field): void
    {
        try {
            $this->inventory->setTotal($product, $variation, $quantity, $context);
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages([
                $field => "{$exception->getMessage()} Stock is held in other warehouses; reduce it from Inventory instead.",
            ]);
        }
    }

    /**
     * Attach the given tag names, creating tags that do not exist yet.
     *
     * @param  list<string>  $names
     */
    private function syncTags(Product $product, array $names): void
    {
        $ids = [];

        foreach (array_unique(array_filter(array_map('trim', $names))) as $name) {
            $slug = Str::slug($name);

            if ($slug !== '') {
                $ids[] = ProductTag::query()->firstOrCreate(['slug' => $slug], ['name' => $name])->id;
            }
        }

        $product->tags()->sync(array_unique($ids));
    }

    /**
     * @param  list<array{name: string, value: string}>  $rows
     */
    private function syncSpecifications(Product $product, array $rows): void
    {
        $product->specifications()->delete();

        foreach (array_values($rows) as $position => $row) {
            $product->specifications()->create(['name' => $row['name'], 'value' => $row['value'], 'position' => $position]);
        }
    }

    /**
     * Add newly stored gallery images, remove deleted ones and apply the submitted order.
     * Returns the paths of removed images so they can be deleted after the commit.
     *
     * @param  list<string>  $newPaths
     * @param  list<int>  $removeIds
     * @param  list<int>|null  $order  Existing image ids in display order.
     * @return list<string>
     */
    private function syncGallery(Product $product, array $newPaths, array $removeIds, ?array $order): array
    {
        $removed = $product->images()->whereKey($removeIds)->get();
        $product->images()->whereKey($removed->modelKeys())->delete();

        foreach (array_values($order ?? []) as $position => $id) {
            $product->images()->whereKey($id)->update(['position' => $position]);
        }

        $position = (int) $product->images()->reorder()->max('position');

        foreach ($newPaths as $path) {
            $product->images()->create(['path' => $path, 'position' => ++$position]);
        }

        return $removed->pluck('path')->all();
    }

    /**
     * Fillable product attributes: sanitized rich text, and the type-specific clean-up that keeps
     * variable products from duplicating price or stock at the parent level.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $attributes = Arr::only($data, self::ATTRIBUTES);

        foreach (['short_description', 'description'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $attributes[$field] = filled($attributes[$field]) ? $this->sanitizer->sanitize((string) $attributes[$field]) : null;
            }
        }

        if (empty($attributes['discount_type'])) {
            $attributes['discount_type'] = null;
            $attributes['discount_value'] = null;
            $attributes['discount_starts_at'] = null;
            $attributes['discount_ends_at'] = null;
        }

        $attributes['backorders'] ??= BackorderPolicy::No->value;

        if (($attributes['type'] ?? null) === ProductType::Variable->value) {
            $attributes['regular_price'] = null;
            $attributes['manage_stock'] = true;
        } else {
            $attributes['stock_status'] ??= StockStatus::InStock->value;
        }

        return $attributes;
    }
}
