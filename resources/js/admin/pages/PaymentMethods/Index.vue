<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatMoney } from '@admin/lib/format';
import type { PaymentMethod } from '@admin/types';

const props = defineProps<{ methods: PaymentMethod[]; gateways: { value: string; label: string }[]; currency: string }>();

const { can } = usePermissions();
const open = ref(false);
const editing = ref<PaymentMethod | null>(null);
const form = useForm({
    code: '',
    gateway: 'offline',
    name: '',
    description: '',
    instructions: '',
    customer_reference: false,
    collect_on_delivery: false,
    min_order_amount: '',
    max_order_amount: '',
    is_active: true,
    position: 0 as number | '',
});

function openForm(method: PaymentMethod | null): void {
    editing.value = method;
    form.clearErrors();
    form.defaults({
        code: method?.code ?? '',
        gateway: method?.gateway ?? props.gateways[0]?.value ?? 'offline',
        name: method?.name ?? '',
        description: method?.description ?? '',
        instructions: method?.instructions ?? '',
        customer_reference: method?.customer_reference ?? false,
        collect_on_delivery: method?.collect_on_delivery ?? false,
        min_order_amount: method?.min_order_amount ?? '',
        max_order_amount: method?.max_order_amount ?? '',
        is_active: method?.is_active ?? true,
        position: method?.position ?? '',
    });
    form.reset();
    open.value = true;
}

function save(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    form.transform(({ code, gateway, ...data }) => ({
        ...(editing.value ? {} : { code, gateway }),
        ...data,
        min_order_amount: data.min_order_amount === '' ? null : data.min_order_amount,
        max_order_amount: data.max_order_amount === '' ? null : data.max_order_amount,
        position: data.position === '' ? null : data.position,
    }));

    if (editing.value) {
        form.put(`/admin/payment-methods/${editing.value.id}`, options);
    } else {
        form.post('/admin/payment-methods', options);
    }
}

function limits(method: PaymentMethod): string {
    const parts = [
        method.min_order_amount ? `from ${formatMoney(method.min_order_amount, props.currency)}` : null,
        method.max_order_amount ? `up to ${formatMoney(method.max_order_amount, props.currency)}` : null,
    ].filter(Boolean);

    return parts.length ? `Orders ${parts.join(' ')}` : 'Any order total';
}
</script>

<template>
    <Head title="Payment methods" />
    <PageHeader title="Payment methods" description="Ways customers can pay at checkout, in the order shown. Switch a method off instead of deleting it; orders refer to it.">
        <template #actions>
            <AppButton v-if="can('payment-methods.update')" icon="plus" @click="openForm(null)">Add method</AppButton>
        </template>
    </PageHeader>

    <div class="grid gap-4 lg:grid-cols-2">
        <div v-for="method in methods" :key="method.id" class="card space-y-3 p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="flex items-center gap-2 font-semibold text-slate-900">
                        {{ method.name }}
                        <AppBadge :color="method.is_active ? 'green' : 'gray'">{{ method.is_active ? 'Active' : 'Off' }}</AppBadge>
                    </h2>
                    <p class="text-xs text-slate-500">{{ method.code }} · {{ gateways.find((gateway) => gateway.value === method.gateway)?.label ?? method.gateway }}</p>
                </div>
                <AppButton v-if="can('payment-methods.update')" variant="ghost" size="sm" icon="pencil" @click="openForm(method)">Edit</AppButton>
            </div>
            <p v-if="method.description" class="text-sm text-slate-600">{{ method.description }}</p>
            <div class="flex flex-wrap gap-2 text-xs">
                <AppBadge color="gray">{{ limits(method) }}</AppBadge>
                <AppBadge v-if="method.customer_reference" color="sky">Customer sends transaction ID</AppBadge>
                <AppBadge v-if="method.collect_on_delivery" color="indigo">Paid on delivery</AppBadge>
                <AppBadge color="gray">{{ method.payments_count ?? 0 }} transactions</AppBadge>
            </div>
        </div>
    </div>

    <AppModal v-model:open="open" :title="editing ? `Edit ${editing.name}` : 'Add payment method'">
        <form class="space-y-4" novalidate @submit.prevent="save">
            <div v-if="!editing" class="grid gap-4 sm:grid-cols-2">
                <FormInput v-model="form.code" label="Code" hint="e.g. rocket. Cannot be changed later." :error="form.errors.code" />
                <FormSelect v-model="form.gateway" label="Gateway" :options="gateways" :error="form.errors.gateway" />
            </div>
            <FormInput v-model="form.name" label="Name shown at checkout" :error="form.errors.name" required />
            <FormTextarea v-model="form.description" label="Description" :rows="2" :error="form.errors.description" />
            <FormTextarea v-model="form.instructions" label="Instructions after checkout" :rows="3" placeholder="Use {order_number} for the order number." :error="form.errors.instructions" />
            <div class="grid gap-4 sm:grid-cols-3">
                <FormInput v-model="form.min_order_amount" type="number" :label="`Min. order (${currency})`" :error="form.errors.min_order_amount" />
                <FormInput v-model="form.max_order_amount" type="number" :label="`Max. order (${currency})`" :error="form.errors.max_order_amount" />
                <FormInput v-model="form.position" type="number" label="Position" :error="form.errors.position" />
            </div>
            <FormCheckbox v-model="form.customer_reference" label="Ask the customer for a transaction ID" description="For transfers: the customer submits the reference and staff confirm it." />
            <FormCheckbox v-model="form.collect_on_delivery" label="Paid on delivery" description="When the order is delivered, the balance is recorded as paid (if enabled in Store Settings)." />
            <FormCheckbox v-model="form.is_active" label="Offer at checkout" />
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="open = false">Cancel</AppButton>
                <AppButton type="submit" :loading="form.processing">Save</AppButton>
            </div>
        </form>
    </AppModal>
</template>
