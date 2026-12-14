<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import ImageUpload from '@admin/components/ui/ImageUpload.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatMoneyWith, type MoneyFormat } from '@admin/lib/format';
import type { MoneySeparator, StoreSettings } from '@admin/types';

const props = defineProps<{
    settings: StoreSettings;
    logoUrl: string | null;
    currencyPositions: { value: MoneyFormat['position']; label: string }[];
    separators: { value: MoneySeparator; label: string }[];
    taxBases: { value: StoreSettings['tax_based_on']; label: string }[];
    taxClasses: { value: string; label: string }[];
    currency: string;
    invoiceGeneration: { value: StoreSettings['invoice_generation']; label: string }[];
    notificationEvents: { key: `email_${string}`; label: string; staff: boolean }[];
}>();

const { can } = usePermissions();
const form = useForm<StoreSettings & { logo: File | null; remove_logo: boolean }>({ ...props.settings, logo: null, remove_logo: false });

const SEPARATOR_CHARACTERS: Record<MoneySeparator, string> = { comma: ',', dot: '.', space: ' ', apostrophe: "'", none: '' };

/** How a price will look with the currency settings in the form. */
const moneyPreview = computed<string>(() => {
    try {
        return formatMoneyWith(1234567.5, {
            code: form.currency.toUpperCase(),
            symbol: form.currency_symbol,
            position: form.currency_position,
            decimals: Number(form.price_decimals) || 0,
            thousand_separator: SEPARATOR_CHARACTERS[form.thousand_separator],
            decimal_separator: SEPARATOR_CHARACTERS[form.decimal_separator],
        });
    } catch {
        return '—';
    }
});

const decimalSeparators = computed(() => props.separators.filter((option) => option.value === 'dot' || option.value === 'comma'));

function save(): void {
    // POST with _method=PUT so a logo upload can be sent as multipart form data.
    form.transform((data) => ({ ...data, _method: 'put' })).post('/admin/store-settings', {
        preserveScroll: true,
        onSuccess: () => form.reset('logo', 'remove_logo'),
    });
}
</script>

<template>
    <Head title="Store settings" />
    <PageHeader title="Store settings" description="Store details, currency, checkout, stock, shipping, tax, payments, invoices, returns, reviews and emails." />

    <form class="max-w-3xl space-y-6" novalidate @submit.prevent="save">
        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Store details</legend>
            <h2 class="text-sm font-semibold text-slate-900">Store details</h2>
            <p class="text-xs text-slate-500">Shown on invoices, packing slips and reports. Empty contact fields fall back to the contact details in Site Options.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormInput v-model="form.store_name" label="Store name" required :error="form.errors.store_name" />
                <FormInput v-model="form.store_email" type="email" label="Email" :error="form.errors.store_email" />
                <FormInput v-model="form.store_phone" label="Phone" :error="form.errors.store_phone" />
                <FormInput
                    v-model="form.default_country"
                    label="Store country"
                    maxlength="2"
                    :error="form.errors.default_country"
                    hint="Two-letter code (BD, US …). Used for tax and shipping before the customer enters an address."
                />
            </div>
            <FormTextarea v-model="form.store_address" label="Address" :rows="3" :error="form.errors.store_address" />
            <ImageUpload
                v-model:file="form.logo"
                v-model:removed="form.remove_logo"
                label="Store logo"
                aspect="aspect-[3/1]"
                fit="contain"
                :max-size-mb="2"
                :current-url="logoUrl"
                hint="PNG, JPG or WebP up to 2 MB."
                :error="form.errors.logo"
                class="sm:w-80"
            />
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Currency</legend>
            <div class="flex items-center justify-between gap-4">
                <h2 class="text-sm font-semibold text-slate-900">Currency</h2>
                <span class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium text-slate-700 tabular-nums">{{ moneyPreview }}</span>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormInput v-model="form.currency" label="Currency code" maxlength="3" required :error="form.errors.currency" hint="ISO code, e.g. BDT or USD." />
                <FormInput v-model="form.currency_symbol" label="Symbol" maxlength="5" :error="form.errors.currency_symbol" hint="Leave empty for the usual symbol." />
                <FormSelect v-model="form.currency_position" label="Symbol position" :options="currencyPositions" :error="form.errors.currency_position" />
                <FormSelect v-model="form.thousand_separator" label="Thousands separator" :options="separators" :error="form.errors.thousand_separator" />
                <FormSelect v-model="form.decimal_separator" label="Decimal separator" :options="decimalSeparators" :error="form.errors.decimal_separator" />
                <FormSelect
                    v-model="form.price_decimals"
                    label="Decimals shown"
                    :options="[
                        { value: '0', label: 'None (1,235)' },
                        { value: '1', label: 'One (1,234.5)' },
                        { value: '2', label: 'Two (1,234.50)' },
                    ]"
                    :error="form.errors.price_decimals"
                />
            </div>
            <p class="text-xs text-slate-500">
                Changing the currency does not convert any prices; existing orders keep the currency they were placed in. Amounts are always stored with two decimals.
            </p>
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Checkout</legend>
            <h2 class="text-sm font-semibold text-slate-900">Checkout</h2>
            <FormCheckbox v-model="form.guest_checkout" label="Allow guest checkout" description="Customers can order without creating an account." />
            <FormInput
                v-model="form.order_prefix"
                label="Order number prefix"
                :error="form.errors.order_prefix"
                hint="For example ORD- gives ORD-000123. Only new orders get the new prefix."
                class="sm:w-64"
            />
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Stock</legend>
            <h2 class="text-sm font-semibold text-slate-900">Stock</h2>
            <FormInput
                v-model="form.low_stock_threshold"
                type="number"
                label="Low stock alert at (units)"
                :error="form.errors.low_stock_threshold"
                hint="Used for products without their own alert level. Stock is tracked per warehouse under Inventory."
                class="sm:w-64"
            />
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Shipping</legend>
            <h2 class="text-sm font-semibold text-slate-900">Shipping</h2>
            <FormCheckbox v-model="form.shipping_enabled" label="Charge for shipping" description="When off, no delivery option is asked for and shipping is free." />
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Tax</legend>
            <h2 class="text-sm font-semibold text-slate-900">Tax</h2>
            <FormCheckbox v-model="form.tax_enabled" label="Calculate tax" description="Uses the rates under Tax Rates." />
            <FormCheckbox
                v-model="form.prices_include_tax"
                label="Product prices include tax"
                :description="form.prices_include_tax ? 'The price on the product page is what the customer pays; tax is shown as included.' : 'Tax is added on top of product prices at checkout.'"
            />
            <div class="grid gap-4 sm:grid-cols-2">
                <FormSelect v-model="form.tax_based_on" label="Tax rate is based on" :options="taxBases" :error="form.errors.tax_based_on" />
                <FormSelect v-model="form.shipping_tax_class" label="Tax class for shipping" :options="taxClasses" :error="form.errors.shipping_tax_class" />
            </div>
            <p class="text-xs text-slate-500">Shipping costs are entered without tax; tax on shipping is added when the delivery option is taxable.</p>
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Payments</legend>
            <h2 class="text-sm font-semibold text-slate-900">Payments</h2>
            <FormCheckbox
                v-model="form.cod_paid_on_delivery"
                label="Mark cash on delivery orders as paid when delivered"
                description="Records the collected balance automatically when the order (or its last parcel) is delivered."
            />
            <p class="text-xs text-slate-500">
                Payment options customers can choose are managed under
                <Link href="/admin/payment-methods" class="text-indigo-600 hover:text-indigo-500">Payment Methods</Link>; delivery areas and rates under
                <Link href="/admin/shipping-zones" class="text-indigo-600 hover:text-indigo-500">Shipping Zones</Link>.
            </p>
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Invoices</legend>
            <h2 class="text-sm font-semibold text-slate-900">Invoices</h2>
            <FormSelect v-model="form.invoice_generation" label="Create invoices automatically" :options="invoiceGeneration" :error="form.errors.invoice_generation" />
            <div class="grid gap-4 sm:grid-cols-2">
                <FormInput v-model="form.invoice_prefix" label="Invoice number prefix" :error="form.errors.invoice_prefix" hint="For example INV- gives INV-000123." />
                <FormInput v-model="form.credit_note_prefix" label="Credit note number prefix" :error="form.errors.credit_note_prefix" />
            </div>
            <FormTextarea v-model="form.invoice_footer" label="Footer text" :rows="2" :error="form.errors.invoice_footer" />
            <p class="text-xs text-slate-500">Numbers keep counting from where they are; changing a prefix only affects new documents.</p>
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Returns</legend>
            <h2 class="text-sm font-semibold text-slate-900">Returns</h2>
            <FormCheckbox v-model="form.returns_enabled" label="Customers can ask for returns from their account" description="Staff can always open a return from the order page." />
            <FormInput
                v-model="form.return_window_days"
                type="number"
                label="Return period (days after delivery)"
                :error="form.errors.return_window_days"
                hint="0 means no time limit."
                class="sm:w-64"
            />
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Reviews</legend>
            <h2 class="text-sm font-semibold text-slate-900">Reviews</h2>
            <FormCheckbox v-model="form.reviews_enabled" label="Customers can review products" />
            <FormCheckbox v-model="form.reviews_require_approval" label="Approve reviews before they are shown" />
            <FormCheckbox v-model="form.reviews_verified_only" label="Only customers who received the product can review it" />
        </fieldset>

        <fieldset class="card space-y-4 p-5" :disabled="!can('store-settings.update')">
            <legend class="sr-only">Email notifications</legend>
            <h2 class="text-sm font-semibold text-slate-900">Email notifications</h2>
            <p class="text-xs text-slate-500">Staff always see notifications in the admin panel (bell icon), and signed-in customers in their account. These switches control the emails.</p>
            <div class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
                <div>
                    <p class="mb-2 text-xs font-semibold text-slate-500 uppercase">To staff</p>
                    <div class="space-y-3">
                        <FormCheckbox v-for="event in notificationEvents.filter((item) => item.staff)" :key="event.key" v-model="form[event.key]" :label="event.label.replace(' (to staff)', '')" />
                    </div>
                </div>
                <div>
                    <p class="mb-2 text-xs font-semibold text-slate-500 uppercase">To customers</p>
                    <div class="space-y-3">
                        <FormCheckbox v-for="event in notificationEvents.filter((item) => !item.staff)" :key="event.key" v-model="form[event.key]" :label="event.label.replace(' (to customer)', '')" />
                    </div>
                </div>
            </div>
        </fieldset>

        <div v-if="can('store-settings.update')" class="flex justify-end">
            <AppButton type="submit" :loading="form.processing">Save settings</AppButton>
        </div>
    </form>
</template>
