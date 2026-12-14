<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProductPicker from '@admin/components/ecommerce/ProductPicker.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormMultiSelect from '@admin/components/ui/FormMultiSelect.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { fromDateTimeLocal, toDateTimeLocal } from '@admin/lib/format';
import type { Coupon, CouponType, ProductSummary } from '@admin/types';

const props = defineProps<{
    coupon: Coupon | null;
    types: { value: CouponType; label: string }[];
    categories: { value: number; label: string }[];
    currency: string;
}>();

const coupon = props.coupon;

const form = useForm({
    code: coupon?.code ?? '',
    description: coupon?.description ?? '',
    type: (coupon?.type ?? 'percentage') as CouponType,
    amount: coupon?.amount ?? '',
    max_discount: coupon?.max_discount ?? '',
    min_order_amount: coupon?.min_order_amount ?? '',
    exclude_sale_items: coupon?.exclude_sale_items ?? false,
    usage_limit: coupon?.usage_limit ?? ('' as number | ''),
    usage_limit_per_customer: coupon?.usage_limit_per_customer ?? ('' as number | ''),
    starts_at: toDateTimeLocal(coupon?.starts_at),
    expires_at: toDateTimeLocal(coupon?.expires_at),
    is_active: coupon?.is_active ?? true,
    products: (coupon?.products ?? []) as ProductSummary[],
    category_ids: (coupon?.categories ?? []).map((category) => category.id),
});

/** Errors for submitted keys that differ from the form's own fields (products → product_ids). */
const errors = computed(() => form.errors as Record<string, string | undefined>);
const amountLabel = computed(() => (form.type === 'percentage' ? 'Discount (%)' : `Discount (${props.currency})`));

function nullable(value: string | number | null): string | number | null {
    return value === '' ? null : value;
}

function submit(): void {
    form.transform((data) => ({
        code: data.code,
        description: data.description || null,
        type: data.type,
        amount: data.type === 'free_shipping' ? null : nullable(data.amount),
        max_discount: data.type === 'percentage' ? nullable(data.max_discount) : null,
        min_order_amount: nullable(data.min_order_amount),
        exclude_sale_items: data.exclude_sale_items,
        usage_limit: nullable(data.usage_limit),
        usage_limit_per_customer: nullable(data.usage_limit_per_customer),
        starts_at: fromDateTimeLocal(data.starts_at),
        expires_at: fromDateTimeLocal(data.expires_at),
        is_active: data.is_active,
        product_ids: data.products.map((product) => product.id),
        category_ids: data.category_ids,
    }));

    if (coupon) {
        form.put(`/admin/coupons/${coupon.id}`);
    } else {
        form.post('/admin/coupons');
    }
}
</script>

<template>
    <Head :title="coupon ? `Edit ${coupon.code}` : 'New coupon'" />
    <PageHeader :title="coupon ? `Edit coupon ${coupon.code}` : 'New coupon'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/coupons">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card grid gap-4 p-5 sm:grid-cols-2">
                <FormInput v-model="form.code" label="Code" hint="Customers type this at checkout. Letters, numbers, - and _." :error="form.errors.code" required />
                <FormSelect v-model="form.type" label="Type" :options="types" :error="form.errors.type" />
                <FormInput v-model="form.description" label="Description" class="sm:col-span-2" :error="form.errors.description" />
                <template v-if="form.type !== 'free_shipping'">
                    <FormInput v-model="form.amount" type="number" :label="amountLabel" :error="form.errors.amount" required />
                    <FormInput
                        v-if="form.type === 'percentage'"
                        v-model="form.max_discount"
                        type="number"
                        :label="`Maximum discount (${currency})`"
                        hint="Leave blank for no cap."
                        :error="form.errors.max_discount"
                    />
                </template>
                <p v-else class="text-sm text-slate-600 sm:col-span-2">
                    Unlocks free shipping methods set to need a coupon. Add one to a shipping zone if you have not already.
                </p>
            </div>

            <div class="card space-y-4 p-5">
                <h2 class="text-sm font-semibold text-slate-900">Applies to</h2>
                <p class="text-xs text-slate-500">Leave both empty to apply to every product. Otherwise the coupon applies to the listed products and to products in the listed categories.</p>
                <ProductPicker v-model="form.products" label="Products" :max="200" :error="errors.product_ids" />
                <FormMultiSelect v-model="form.category_ids" label="Categories" :options="categories" placeholder="Any category" :error="form.errors.category_ids" />
                <FormCheckbox v-model="form.exclude_sale_items" label="Exclude sale items" description="Products that already have a discount are not discounted again." />
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card space-y-4 p-5">
                <h2 class="text-sm font-semibold text-slate-900">Limits</h2>
                <FormInput v-model="form.min_order_amount" type="number" :label="`Minimum order (${currency})`" :error="form.errors.min_order_amount" />
                <FormInput v-model="form.usage_limit" type="number" label="Total uses" hint="Blank for unlimited." :error="form.errors.usage_limit" />
                <FormInput v-model="form.usage_limit_per_customer" type="number" label="Uses per customer" hint="Counted by account or email." :error="form.errors.usage_limit_per_customer" />
                <FormInput v-model="form.starts_at" type="datetime-local" label="Starts" :error="form.errors.starts_at" />
                <FormInput v-model="form.expires_at" type="datetime-local" label="Expires" :error="form.errors.expires_at" />
                <FormCheckbox v-model="form.is_active" label="Active" description="Inactive coupons cannot be used." />
                <p v-if="coupon" class="text-xs text-slate-500">Used {{ coupon.used_count }} times so far.</p>
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ coupon ? 'Save changes' : 'Create coupon' }}</AppButton>
        </div>
    </form>
</template>
