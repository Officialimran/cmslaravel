<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { useConfirmStore } from '@admin/stores/confirm';
import type { TaxClass, TaxRate } from '@admin/types';

defineProps<{ classes: TaxClass[]; productCounts: Record<string, number> }>();

const { can } = usePermissions();
const confirm = useConfirmStore();

const classOpen = ref(false);
const editingClass = ref<TaxClass | null>(null);
const classForm = useForm({ name: '', slug: '' });

const rateOpen = ref(false);
const editingRate = ref<TaxRate | null>(null);
const rateForm = useForm({ tax_class_id: 0, name: '', country: '', region: '', rate: '', applies_to_shipping: true, is_active: true });

function openClass(taxClass: TaxClass | null): void {
    editingClass.value = taxClass;
    classForm.clearErrors();
    classForm.defaults({ name: taxClass?.name ?? '', slug: taxClass?.slug ?? '' });
    classForm.reset();
    classOpen.value = true;
}

function saveClass(): void {
    const options = { preserveScroll: true, onSuccess: () => (classOpen.value = false) };

    if (editingClass.value) {
        classForm.transform(({ name }) => ({ name })).put(`/admin/tax/classes/${editingClass.value.id}`, options);
    } else {
        classForm.transform((data) => data).post('/admin/tax/classes', options);
    }
}

async function removeClass(taxClass: TaxClass): Promise<void> {
    if (await confirm.ask({ title: 'Delete tax class', message: `Delete "${taxClass.name}" and its rates?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/tax/classes/${taxClass.id}`, { preserveScroll: true });
    }
}

function openRate(taxClass: TaxClass, rate: TaxRate | null): void {
    editingRate.value = rate;
    rateForm.clearErrors();
    rateForm.defaults({
        tax_class_id: taxClass.id,
        name: rate?.name ?? '',
        country: rate?.country ?? 'BD',
        region: rate?.region ?? '',
        rate: rate ? String(Number(rate.rate)) : '',
        applies_to_shipping: rate?.applies_to_shipping ?? true,
        is_active: rate?.is_active ?? true,
    });
    rateForm.reset();
    rateOpen.value = true;
}

function saveRate(): void {
    const options = { preserveScroll: true, onSuccess: () => (rateOpen.value = false) };
    rateForm.transform((data) => ({ ...data, country: data.country.trim().toUpperCase() || null, region: data.region.trim() || null }));

    if (editingRate.value) {
        rateForm.put(`/admin/tax/rates/${editingRate.value.id}`, options);
    } else {
        rateForm.post('/admin/tax/rates', options);
    }
}

async function removeRate(rate: TaxRate): Promise<void> {
    if (await confirm.ask({ title: 'Delete tax rate', message: `Delete "${rate.name}"?`, confirmLabel: 'Delete' })) {
        router.delete(`/admin/tax/rates/${rate.id}`, { preserveScroll: true });
    }
}

function place(rate: TaxRate): string {
    if (!rate.country) {
        return 'Everywhere else';
    }

    return rate.region ? `${rate.region}, ${rate.country}` : `All of ${rate.country}`;
}
</script>

<template>
    <Head title="Tax rates" />
    <PageHeader title="Tax rates" description="Each product has a tax class. For an address, the rate for its region beats one for its country, which beats a rate for everywhere.">
        <template #actions>
            <Link href="/admin/store-settings" class="text-sm text-indigo-600 hover:underline">Tax settings</Link>
            <AppButton v-if="can('tax.update')" icon="plus" @click="openClass(null)">New tax class</AppButton>
        </template>
    </PageHeader>

    <div class="space-y-4">
        <div v-for="taxClass in classes" :key="taxClass.id" class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-3">
                <div>
                    <h2 class="font-semibold text-slate-900">{{ taxClass.name }}</h2>
                    <p class="text-xs text-slate-500">{{ taxClass.slug }} · {{ productCounts[taxClass.slug] ?? 0 }} products</p>
                </div>
                <div v-if="can('tax.update')" class="flex gap-1">
                    <AppButton size="sm" variant="secondary" icon="plus" @click="openRate(taxClass, null)">Add rate</AppButton>
                    <AppButton size="sm" variant="ghost" icon="pencil" @click="openClass(taxClass)">Rename</AppButton>
                    <AppButton size="sm" variant="ghost" icon="trash" class="text-rose-600 hover:text-rose-700" @click="removeClass(taxClass)">Delete</AppButton>
                </div>
            </div>
            <table v-if="taxClass.rates.length" class="min-w-full divide-y divide-slate-200 text-sm">
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="rate in taxClass.rates" :key="rate.id">
                        <td class="table-td font-medium text-slate-900">{{ rate.name }}</td>
                        <td class="table-td text-slate-600">{{ place(rate) }}</td>
                        <td class="table-td text-right tabular-nums">{{ Number(rate.rate) }}%</td>
                        <td class="table-td text-xs text-slate-500">{{ rate.applies_to_shipping ? 'Also on shipping' : 'Items only' }}</td>
                        <td class="table-td"><AppBadge :color="rate.is_active ? 'green' : 'gray'">{{ rate.is_active ? 'Active' : 'Off' }}</AppBadge></td>
                        <td class="table-td">
                            <div v-if="can('tax.update')" class="flex justify-end gap-1">
                                <AppButton size="sm" variant="ghost" icon="pencil" @click="openRate(taxClass, rate)">Edit</AppButton>
                                <AppButton size="sm" variant="ghost" icon="trash" class="text-rose-600 hover:text-rose-700" @click="removeRate(rate)">Delete</AppButton>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="px-5 py-4 text-sm text-slate-500">No rates: products in this class are not taxed.</p>
        </div>
    </div>

    <AppModal v-model:open="classOpen" :title="editingClass ? 'Rename tax class' : 'New tax class'">
        <form class="space-y-4" novalidate @submit.prevent="saveClass">
            <FormInput v-model="classForm.name" label="Name" :error="classForm.errors.name" required />
            <FormInput v-if="!editingClass" v-model="classForm.slug" label="Slug" hint="Leave blank to generate. Cannot be changed later." :error="classForm.errors.slug" />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="classOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="classForm.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>

    <AppModal v-model:open="rateOpen" :title="editingRate ? 'Edit tax rate' : 'Add tax rate'">
        <form class="space-y-4" novalidate @submit.prevent="saveRate">
            <FormInput v-model="rateForm.name" label="Name on receipts" placeholder="e.g. VAT 15%" :error="rateForm.errors.name" required />
            <div class="grid gap-4 sm:grid-cols-3">
                <FormInput v-model="rateForm.rate" type="number" label="Rate (%)" :error="rateForm.errors.rate" required />
                <FormInput v-model="rateForm.country" label="Country" hint="Blank: everywhere" :error="rateForm.errors.country" />
                <FormInput v-model="rateForm.region" label="Region" hint="Blank: whole country" :error="rateForm.errors.region" />
            </div>
            <FormCheckbox v-model="rateForm.applies_to_shipping" label="Also tax shipping" description="Used when this class is the shipping tax class in Store Settings." />
            <FormCheckbox v-model="rateForm.is_active" label="Active" />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="rateOpen = false">Cancel</AppButton>
                <AppButton type="submit" :loading="rateForm.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>
</template>
