<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import GalleryEditor from '@admin/components/ecommerce/GalleryEditor.vue';
import ProductPicker from '@admin/components/ecommerce/ProductPicker.vue';
import SeoFieldsCard from '@admin/components/ecommerce/SeoFieldsCard.vue';
import SpecificationsEditor from '@admin/components/ecommerce/SpecificationsEditor.vue';
import TagInput from '@admin/components/ecommerce/TagInput.vue';
import VariationsEditor from '@admin/components/ecommerce/VariationsEditor.vue';
import RichTextEditor from '@admin/components/editor/RichTextEditor.vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormMultiSelect from '@admin/components/ui/FormMultiSelect.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import ImageUpload from '@admin/components/ui/ImageUpload.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { formatMoney, fromDateTimeLocal, toDateTimeLocal } from '@admin/lib/format';
import { isDiscountWindowOpen, previewPrice } from '@admin/lib/pricing';
import type {
    BackorderPolicy,
    CatalogStatus,
    CategoryTreeOption,
    DiscountType,
    Option,
    Product,
    ProductSummary,
    ProductType,
    ProductVariationDraft,
    StockStatus,
} from '@admin/types';

const props = defineProps<{
    product: Product | null;
    categories: CategoryTreeOption[];
    brands: Option[];
    sizes: string[];
    taxClasses: { value: string; label: string }[];
    shippingClasses: { value: number; label: string }[];
    currency: string;
    maxGalleryImages: number;
}>();

const isEditing = computed(() => props.product !== null);
const product = props.product;

const form = useForm({
    type: (product?.type ?? 'simple') as ProductType,
    name: product?.name ?? '',
    slug: product?.slug ?? '',
    sku: product?.sku ?? '',
    barcode: product?.barcode ?? '',
    short_description: product?.short_description ?? '',
    description: product?.description ?? '',
    status: (product?.status ?? 1) as CatalogStatus,
    is_featured: product?.is_featured ?? false,

    featured_image: null as File | null,
    remove_featured_image: false,
    gallery: [] as File[],
    remove_gallery_ids: [] as number[],

    category_ids: product?.category_ids ?? ([] as number[]),
    brand_id: (product?.brand_id ?? '') as number | '',
    tags: product?.tags ?? ([] as string[]),
    related: (product?.related ?? []) as ProductSummary[],
    specifications: (product?.specifications ?? []).map((row) => ({ uid: crypto.randomUUID(), ...row })),

    regular_price: product?.regular_price ?? '',
    cost_price: product?.cost_price ?? '',
    discount_type: (product?.discount_type ?? '') as DiscountType | '',
    discount_value: product?.discount_value ?? '',
    discount_starts_at: toDateTimeLocal(product?.discount_starts_at),
    discount_ends_at: toDateTimeLocal(product?.discount_ends_at),

    variations: (product?.variations ?? []).map(
        (variation): ProductVariationDraft => ({
            uid: crypto.randomUUID(),
            id: variation.id,
            color_name: variation.color_name,
            color_code: variation.color_code,
            size: variation.size,
            sku: variation.sku,
            quantity: variation.quantity,
            price: variation.price,
        }),
    ),

    manage_stock: product?.manage_stock ?? true,
    stock_quantity: product?.stock_quantity ?? 0,
    low_stock_threshold: product?.low_stock_threshold ?? ('' as number | ''),
    backorders: (product?.backorders ?? 'no') as BackorderPolicy,
    stock_status: (product?.stock_status ?? 'in_stock') as StockStatus,

    weight: product?.weight ?? '',
    length: product?.length ?? '',
    width: product?.width ?? '',
    height: product?.height ?? '',
    tax_class: product?.tax_class ?? 'standard',
    shipping_class_id: product?.shipping_class_id ?? null,

    meta_title: product?.meta_title ?? '',
    meta_keyword: product?.meta_keyword ?? '',
    meta_description: product?.meta_description ?? '',
});

const errors = computed(() => form.errors as Record<string, string | undefined>);
const isVariable = computed(() => form.type === 'variable');

type TabKey = 'general' | 'images' | 'organization' | 'pricing' | 'variations' | 'inventory' | 'shipping' | 'seo';

const TAB_FIELDS: Record<TabKey, string[]> = {
    general: ['type', 'name', 'slug', 'sku', 'barcode', 'short_description', 'description', 'status'],
    images: ['featured_image', 'gallery', 'remove_gallery_ids'],
    organization: ['category_ids', 'brand_id', 'tags', 'related_ids', 'specifications'],
    pricing: ['regular_price', 'cost_price', 'discount_type', 'discount_value', 'discount_starts_at', 'discount_ends_at'],
    variations: ['variations'],
    inventory: ['manage_stock', 'stock_quantity', 'low_stock_threshold', 'backorders', 'stock_status'],
    shipping: ['weight', 'length', 'width', 'height', 'shipping_class_id', 'tax_class'],
    seo: ['meta_title', 'meta_keyword', 'meta_description'],
};

const tabs = computed(() =>
    (
        [
            { key: 'general', label: 'General' },
            { key: 'images', label: 'Images' },
            { key: 'organization', label: 'Categories & Brand' },
            { key: 'pricing', label: 'Pricing & Discounts' },
            { key: 'variations', label: 'Variations' },
            { key: 'inventory', label: 'Inventory' },
            { key: 'shipping', label: 'Shipping' },
            { key: 'seo', label: 'SEO' },
        ] as { key: TabKey; label: string }[]
    )
        .filter((tab) => tab.key !== 'variations' || isVariable.value)
        .map((tab) => ({ ...tab, errorCount: errorCountFor(tab.key) })),
);

const activeTab = ref<TabKey>('general');

function errorCountFor(tab: TabKey): number {
    return Object.keys(errors.value).filter((field) => TAB_FIELDS[tab].some((prefix) => field === prefix || field.startsWith(`${prefix}.`))).length;
}

/** First error of a list field ("category_ids.2" …). */
function listError(prefix: string): string | undefined {
    return errors.value[prefix] ?? Object.entries(errors.value).find(([field]) => field.startsWith(`${prefix}.`))?.[1];
}

const categoryOptions = computed(() => props.categories.map((category) => ({ value: category.id, label: `${'— '.repeat(category.depth)}${category.name}` })));
const brandOptions = computed(() => [{ value: '' as number | '', label: 'No brand' }, ...props.brands.map((brand) => ({ value: brand.id as number | '', label: brand.name }))]);

const discountWindowOpen = computed(() => isDiscountWindowOpen(fromDateTimeLocal(form.discount_starts_at), fromDateTimeLocal(form.discount_ends_at)));
const discountActive = computed(() => form.discount_type !== '' && Number(form.discount_value) > 0 && discountWindowOpen.value);
const simplePreview = computed(() => previewPrice(form.regular_price, discountActive.value ? form.discount_type : null, form.discount_value));
const marginPreview = computed(() => {
    const cost = Number(form.cost_price);
    const selling = Number(simplePreview.value.final);

    return form.cost_price !== '' && selling > 0 ? { profit: selling - cost, percent: ((selling - cost) / selling) * 100 } : null;
});

const variationStock = computed(() => form.variations.reduce((sum, row) => sum + (Number(row.quantity) || 0), 0));

const money = (value: string | number): string => formatMoney(value, props.currency);

function submit(): void {
    // Files go as multipart (PHP only parses multipart on POST, so updates spoof PUT).
    // Structured lists go as JSON strings so nested values and empty lists survive.
    form.transform((data) => {
        const { related, ...rest } = data;

        return {
            ...rest,
            brand_id: data.brand_id === '' ? '' : data.brand_id,
            category_ids: JSON.stringify(data.category_ids),
            tags: JSON.stringify(data.tags),
            related_ids: JSON.stringify(related.map((item) => item.id)),
            specifications: JSON.stringify(data.specifications.map(({ uid: _uid, ...row }) => row)),
            variations: data.type === 'variable' ? JSON.stringify(data.variations.map(({ uid: _uid, ...row }) => row)) : '',
            remove_gallery_ids: JSON.stringify(data.remove_gallery_ids),
            discount_value: data.discount_type === '' ? '' : data.discount_value,
            discount_starts_at: data.discount_type === '' ? '' : (fromDateTimeLocal(data.discount_starts_at) ?? ''),
            discount_ends_at: data.discount_type === '' ? '' : (fromDateTimeLocal(data.discount_ends_at) ?? ''),
            ...(props.product ? { _method: 'put' } : {}),
        };
    }).post(props.product ? `/admin/products/${props.product.id}` : '/admin/products', {
        preserveScroll: 'errors',
        onError: () => {
            const firstTab = tabs.value.find((tab) => tab.errorCount > 0);

            if (firstTab) {
                activeTab.value = firstTab.key;
            }
        },
    });
}
</script>

<template>
    <Head :title="isEditing ? `Edit ${product?.name}` : 'New product'" />
    <PageHeader :title="isEditing ? 'Edit product' : 'New product'" :description="isEditing ? product?.name : 'Add a simple product or one with color and size variations.'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/products">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 xl:grid-cols-4" novalidate @submit.prevent="submit">
        <div class="min-w-0 xl:col-span-3">
            <nav class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200" aria-label="Product sections">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    type="button"
                    class="-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition"
                    :class="activeTab === tab.key ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-slate-500 hover:text-slate-800'"
                    :aria-current="activeTab === tab.key ? 'page' : undefined"
                    @click="activeTab = tab.key"
                >
                    {{ tab.label }}
                    <span v-if="tab.errorCount" class="rounded-full bg-rose-100 px-1.5 text-xs text-rose-700">{{ tab.errorCount }}</span>
                </button>
            </nav>

            <!-- 1. General -->
            <div v-show="activeTab === 'general'" class="card space-y-4 p-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormSelect
                        v-model="form.type"
                        label="Product type"
                        :options="[
                            { value: 'simple', label: 'Simple product' },
                            { value: 'variable', label: 'Variable product (colors & sizes)' },
                        ]"
                        :error="form.errors.type"
                    />
                    <FormInput v-model="form.name" label="Product name" :error="form.errors.name" required />
                    <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the name." :error="form.errors.slug" />
                    <FormInput v-model="form.sku" label="SKU" :hint="isVariable ? 'Also used as the prefix of generated variation SKUs.' : undefined" :error="form.errors.sku" />
                    <FormInput v-model="form.barcode" label="Barcode (EAN / UPC)" :error="form.errors.barcode" />
                </div>
                <RichTextEditor v-model="form.short_description" label="Short description" :error="form.errors.short_description" />
                <RichTextEditor v-model="form.description" label="Full description" :error="form.errors.description" />
            </div>

            <!-- 2. Images -->
            <div v-show="activeTab === 'images'" class="space-y-6">
                <div class="card p-5">
                    <div class="max-w-sm">
                        <ImageUpload
                            v-model:file="form.featured_image"
                            v-model:removed="form.remove_featured_image"
                            label="Featured image"
                            aspect="aspect-square"
                            :max-size-mb="3"
                            :current-url="product?.featured_image_url"
                            hint="Main image in listings and at the top of the product page. Up to 3 MB."
                            :error="form.errors.featured_image"
                        />
                    </div>
                </div>
                <div class="card p-5">
                    <h2 class="mb-3 text-sm font-semibold text-slate-900">Gallery</h2>
                    <GalleryEditor
                        v-model:files="form.gallery"
                        v-model:removed-ids="form.remove_gallery_ids"
                        :existing="product?.images ?? []"
                        :max="maxGalleryImages"
                        :error="listError('gallery') ?? listError('remove_gallery_ids')"
                    />
                </div>
            </div>

            <!-- 3. Categories & brand -->
            <div v-show="activeTab === 'organization'" class="space-y-6">
                <div class="card grid gap-4 p-5 sm:grid-cols-2">
                    <FormMultiSelect v-model="form.category_ids" label="Categories" placeholder="No categories" :options="categoryOptions" :error="listError('category_ids')" />
                    <FormSelect v-model="form.brand_id" label="Brand" :options="brandOptions" :error="form.errors.brand_id" />
                    <div class="sm:col-span-2">
                        <TagInput v-model="form.tags" label="Tags" :error="listError('tags')" />
                    </div>
                </div>
                <div class="card p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Attributes</h2>
                    <p class="mt-1 mb-4 text-xs text-slate-500">Specifications shown on the product page.</p>
                    <SpecificationsEditor v-model="form.specifications" :errors="errors" />
                </div>
                <div class="card p-5">
                    <ProductPicker v-model="form.related" label="Related products" :exclude-id="product?.id ?? null" :error="listError('related_ids')" />
                </div>
            </div>

            <!-- 4. Pricing & discounts -->
            <div v-show="activeTab === 'pricing'" class="space-y-6">
                <div class="card space-y-4 p-5">
                    <h2 class="text-sm font-semibold text-slate-900">Price</h2>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormInput v-if="!isVariable" v-model="form.regular_price" type="number" label="Regular price" :error="form.errors.regular_price" required />
                        <div v-else class="rounded-lg bg-slate-50 p-3 text-sm text-slate-600 sm:col-span-1">Each variation has its own price. Set prices on the Variations tab.</div>
                        <FormInput v-model="form.cost_price" type="number" label="Cost price" hint="Used for profit reports. Never shown to customers." :error="form.errors.cost_price" />
                    </div>
                </div>

                <div class="card space-y-4 p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Product discount</h2>
                            <p class="mt-1 text-xs text-slate-500">
                                Applied automatically while the dates are valid{{ isVariable ? ', to every variation based on its own price' : '' }}.
                            </p>
                        </div>
                        <AppBadge v-if="form.discount_type && Number(form.discount_value) > 0" :color="discountActive ? 'green' : 'amber'">
                            {{ discountActive ? 'Active now' : 'Not active now' }}
                        </AppBadge>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <FormSelect
                            v-model="form.discount_type"
                            label="Discount type"
                            :options="[
                                { value: '', label: 'No discount' },
                                { value: 'percentage', label: 'Percentage (%)' },
                                { value: 'fixed', label: `Fixed amount (${currency})` },
                            ]"
                            :error="form.errors.discount_type"
                        />
                        <FormInput
                            v-model="form.discount_value"
                            type="number"
                            :label="form.discount_type === 'percentage' ? 'Discount (%)' : 'Discount amount'"
                            :disabled="form.discount_type === ''"
                            :error="form.errors.discount_value"
                        />
                        <FormInput v-model="form.discount_starts_at" type="datetime-local" label="Starts" hint="Leave blank to start now." :disabled="form.discount_type === ''" :error="form.errors.discount_starts_at" />
                        <FormInput v-model="form.discount_ends_at" type="datetime-local" label="Ends" hint="Leave blank for no end date." :disabled="form.discount_type === ''" :error="form.errors.discount_ends_at" />
                    </div>

                    <dl v-if="!isVariable && form.regular_price !== ''" class="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-4 text-sm sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-slate-500">Regular price</dt>
                            <dd class="font-medium text-slate-900">{{ money(simplePreview.base) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Discount</dt>
                            <dd class="font-medium text-rose-600">−{{ money(simplePreview.discount) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Selling price</dt>
                            <dd class="font-semibold text-emerald-700">{{ money(simplePreview.final) }}</dd>
                        </div>
                        <div v-if="marginPreview">
                            <dt class="text-xs text-slate-500">Profit per unit</dt>
                            <dd class="font-medium" :class="marginPreview.profit >= 0 ? 'text-slate-900' : 'text-rose-600'">
                                {{ money(marginPreview.profit) }} ({{ marginPreview.percent.toFixed(1) }}%)
                            </dd>
                        </div>
                    </dl>
                    <p class="text-xs text-slate-500">Prices shown here are a preview; the store always recalculates them on the server.</p>
                </div>
            </div>

            <!-- 5. Variations -->
            <div v-if="isVariable" v-show="activeTab === 'variations'" class="card p-5">
                <VariationsEditor
                    v-model="form.variations"
                    :sizes="sizes"
                    :sku-prefix="form.sku || form.name.slice(0, 8)"
                    :currency="currency"
                    :discount-type="form.discount_type"
                    :discount-value="form.discount_value"
                    :discount-active="discountActive"
                    :errors="errors"
                    :max="200"
                />
            </div>

            <!-- 6. Inventory -->
            <div v-show="activeTab === 'inventory'" class="card space-y-4 p-5">
                <template v-if="isVariable">
                    <div class="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                        Stock is tracked on each variation. Total across variations: <span class="font-semibold text-slate-900">{{ variationStock }}</span> units.
                    </div>
                </template>
                <template v-else>
                    <FormCheckbox v-model="form.manage_stock" label="Track stock quantity" description="Stock goes down as orders are placed and the stock status updates automatically." />
                    <FormInput v-if="form.manage_stock" v-model="form.stock_quantity" type="number" label="Stock quantity" :error="form.errors.stock_quantity" required />
                    <FormSelect
                        v-else
                        v-model="form.stock_status"
                        label="Stock status"
                        :options="[
                            { value: 'in_stock', label: 'In stock' },
                            { value: 'out_of_stock', label: 'Out of stock' },
                            { value: 'on_backorder', label: 'On backorder' },
                        ]"
                        :error="form.errors.stock_status"
                    />
                </template>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormInput v-model="form.low_stock_threshold" type="number" label="Low stock alert at" hint="Leave blank to use the store default." :error="form.errors.low_stock_threshold" />
                    <FormSelect
                        v-model="form.backorders"
                        label="Allow backorders?"
                        :options="[
                            { value: 'no', label: 'Do not allow' },
                            { value: 'notify', label: 'Allow, but notify the customer' },
                            { value: 'yes', label: 'Allow' },
                        ]"
                        :error="form.errors.backorders"
                    />
                </div>
                <div v-if="isVariable || form.manage_stock" class="rounded-lg border border-slate-200 p-3 text-xs text-slate-500">
                    Quantities are totals across all warehouses. A change made here is recorded as a stock adjustment in the default warehouse. To receive, remove or move
                    stock in a particular warehouse, use
                    <Link href="/admin/stock-movements/create" class="text-indigo-600 hover:underline">Stock entry</Link>
                    or
                    <Link href="/admin/stock-transfers/create" class="text-indigo-600 hover:underline">Stock transfers</Link>.
                    <Link v-if="product" :href="`/admin/stock-movements?product_id=${product.id}`" class="mt-1 block text-indigo-600 hover:underline">View stock history</Link>
                </div>
            </div>

            <!-- 7. Shipping -->
            <div v-show="activeTab === 'shipping'" class="card space-y-4 p-5">
                <div class="grid gap-4 sm:grid-cols-4">
                    <FormInput v-model="form.weight" type="number" label="Weight (kg)" :error="form.errors.weight" />
                    <FormInput v-model="form.length" type="number" label="Length (cm)" :error="form.errors.length" />
                    <FormInput v-model="form.width" type="number" label="Width (cm)" :error="form.errors.width" />
                    <FormInput v-model="form.height" type="number" label="Height (cm)" :error="form.errors.height" />
                </div>
                <div class="grid max-w-xl gap-4 sm:grid-cols-2">
                    <FormSelect
                        v-model="form.shipping_class_id"
                        label="Shipping class"
                        :options="shippingClasses"
                        placeholder="No shipping class"
                        :error="form.errors.shipping_class_id"
                    />
                    <FormSelect v-model="form.tax_class" label="Tax class" :options="taxClasses" :error="form.errors.tax_class" />
                </div>
                <p class="text-xs text-slate-500">Shipping classes let flat-rate methods charge extra for bulky items; tax classes pick the VAT rate. Manage both under Store Setup.</p>
            </div>

            <!-- 8. SEO -->
            <div v-show="activeTab === 'seo'">
                <SeoFieldsCard
                    v-model:meta-title="form.meta_title"
                    v-model:meta-keyword="form.meta_keyword"
                    v-model:meta-description="form.meta_description"
                    :title-placeholder="form.name"
                    :errors="form.errors"
                />
            </div>
        </div>

        <aside class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <FormSelect
                    v-model="form.status"
                    label="Status"
                    :options="[
                        { value: 1, label: 'Active' },
                        { value: 0, label: 'Inactive' },
                    ]"
                    :error="form.errors.status"
                />
                <FormCheckbox v-model="form.is_featured" label="Featured product" description="Highlight in featured sections of the store." />
            </div>

            <div v-if="product" class="card space-y-2 p-5 text-sm">
                <div class="flex justify-between">
                    <span class="text-slate-500">Stock status</span>
                    <AppBadge :color="product.stock_status === 'in_stock' ? 'green' : product.stock_status === 'on_backorder' ? 'amber' : 'red'">
                        {{ product.stock_status.replaceAll('_', ' ') }}
                    </AppBadge>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Available</span>
                    <span class="font-medium text-slate-900">{{ product.available_quantity ?? '—' }}</span>
                </div>
                <div v-if="product.price_range" class="flex justify-between">
                    <span class="text-slate-500">Selling price</span>
                    <span class="font-medium text-slate-900">
                        {{ money(product.price_range.min.final_price) }}<template v-if="product.price_range.min.final_price !== product.price_range.max.final_price"> – {{ money(product.price_range.max.final_price) }}</template>
                    </span>
                </div>
                <p class="pt-1 text-xs text-slate-400">Saved values; refreshed after each save.</p>
            </div>

            <div v-if="form.progress" class="h-1.5 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full bg-indigo-500 transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
            </div>
            <p v-if="Object.keys(form.errors).length" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700">Please fix the highlighted fields. Tabs with problems show a red count.</p>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create product' }}</AppButton>
        </aside>
    </form>
</template>
