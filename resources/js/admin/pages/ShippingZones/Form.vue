<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import type { FreeShippingRequirement, ShippingMethod, ShippingMethodType, ShippingZone } from '@admin/types';

const props = defineProps<{
    zone: ShippingZone | null;
    methodTypes: { value: ShippingMethodType; label: string }[];
    requirements: { value: FreeShippingRequirement; label: string }[];
    shippingClasses: { id: number; name: string }[];
    currency: string;
}>();

const zone = props.zone;

type MethodDraft = Omit<ShippingMethod, 'class_costs'> & { class_costs: Record<string, string> };

function blankMethod(type: ShippingMethodType = 'flat_rate'): MethodDraft {
    return {
        type,
        name: props.methodTypes.find((option) => option.value === type)?.label ?? '',
        description: null,
        delivery_estimate: null,
        cost: '0',
        class_costs: {},
        free_shipping_requirement: type === 'free_shipping' ? 'min_amount' : null,
        min_amount: null,
        is_taxable: type !== 'free_shipping',
        is_active: true,
    };
}

const form = useForm({
    name: zone?.name ?? '',
    is_active: zone?.is_active ?? true,
    locations: (zone?.locations ?? [{ country: 'BD', region: null }]).map((location) => ({ country: location.country, region: location.region ?? '' })),
    methods: zone ? zone.methods.map((method): MethodDraft => ({ ...method, class_costs: { ...(method.class_costs ?? {}) } })) : [blankMethod()],
});

const errors = computed(() => form.errors as Record<string, string | undefined>);

function needsMinimum(requirement: FreeShippingRequirement | null): boolean {
    return requirement === 'min_amount' || requirement === 'min_amount_or_coupon';
}

function changeType(index: number, type: ShippingMethodType): void {
    const method = form.methods[index];

    if (method) {
        form.methods[index] = { ...blankMethod(type), id: method.id, name: method.name || blankMethod(type).name };
    }
}

function submit(): void {
    form.transform((data) => ({
        ...data,
        locations: data.locations.map((location) => ({ country: location.country.toUpperCase(), region: location.region || null })),
    }));

    if (zone) {
        form.put(`/admin/shipping-zones/${zone.id}`);
    } else {
        form.post('/admin/shipping-zones');
    }
}
</script>

<template>
    <Head :title="zone ? `Edit ${zone.name}` : 'New shipping zone'" />
    <PageHeader :title="zone ? `Edit ${zone.name}` : 'New shipping zone'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/shipping-zones">Back</AppButton>
        </template>
    </PageHeader>

    <form class="space-y-6" novalidate @submit.prevent="submit">
        <div class="card grid gap-4 p-5 sm:grid-cols-2">
            <FormInput v-model="form.name" label="Zone name" placeholder="e.g. Inside Dhaka" :error="form.errors.name" required />
            <div class="flex items-end">
                <FormCheckbox v-model="form.is_active" label="Active" description="Inactive zones are skipped." />
            </div>
        </div>

        <div class="card space-y-3 p-5">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Locations</h2>
                <p class="text-xs text-slate-500">A country code (BD, IN, US…), optionally narrowed to a district, state or city. Leave the region empty for the whole country.</p>
            </div>
            <p v-if="errors.locations" class="text-sm text-rose-600">{{ errors.locations }}</p>
            <div v-for="(location, index) in form.locations" :key="index" class="grid gap-3 sm:grid-cols-[8rem_1fr_auto]">
                <FormInput v-model="location.country" placeholder="BD" aria-label="Country code" :error="errors[`locations.${index}.country`]" />
                <FormInput v-model="location.region" placeholder="Whole country" aria-label="Region" :error="errors[`locations.${index}.region`]" />
                <AppButton variant="ghost" icon="trash" class="text-rose-600" :disabled="form.locations.length === 1" @click="form.locations.splice(index, 1)">Remove</AppButton>
            </div>
            <AppButton variant="secondary" size="sm" icon="plus" @click="form.locations.push({ country: 'BD', region: '' })">Add location</AppButton>
        </div>

        <div class="card space-y-4 p-5">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Delivery options</h2>
                <p class="text-xs text-slate-500">Shown to the customer in this order. Costs are entered without tax.</p>
            </div>
            <div v-for="(method, index) in form.methods" :key="index" class="space-y-4 rounded-lg border border-slate-200 p-4">
                <div class="grid gap-4 sm:grid-cols-3">
                    <FormSelect
                        :model-value="method.type"
                        label="Type"
                        :options="methodTypes"
                        :error="errors[`methods.${index}.type`]"
                        @update:model-value="(value) => value && changeType(index, value)"
                    />
                    <FormInput v-model="method.name" label="Name shown to customers" :error="errors[`methods.${index}.name`]" required />
                    <FormInput v-model="method.delivery_estimate" label="Delivery estimate" placeholder="e.g. 1–2 days" :error="errors[`methods.${index}.delivery_estimate`]" />
                </div>
                <FormInput v-model="method.description" label="Description" :error="errors[`methods.${index}.description`]" />

                <div v-if="method.type !== 'free_shipping'" class="grid gap-4 sm:grid-cols-3">
                    <FormInput v-model="method.cost" type="number" :label="`Cost (${currency})`" :error="errors[`methods.${index}.cost`]" />
                    <template v-if="method.type === 'flat_rate'">
                        <FormInput
                            v-for="shippingClass in shippingClasses"
                            :key="shippingClass.id"
                            v-model="method.class_costs[String(shippingClass.id)]"
                            type="number"
                            :label="`+ per ${shippingClass.name} item`"
                            :error="errors[`methods.${index}.class_costs.${shippingClass.id}`]"
                        />
                    </template>
                </div>
                <div v-else class="grid gap-4 sm:grid-cols-2">
                    <FormSelect v-model="method.free_shipping_requirement" label="Requires" :options="requirements" :error="errors[`methods.${index}.free_shipping_requirement`]" />
                    <FormInput
                        v-if="needsMinimum(method.free_shipping_requirement)"
                        v-model="method.min_amount"
                        type="number"
                        :label="`Minimum order after coupon (${currency})`"
                        :error="errors[`methods.${index}.min_amount`]"
                    />
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-6">
                        <FormCheckbox v-model="method.is_active" label="Offered" />
                        <FormCheckbox v-if="method.type !== 'free_shipping'" v-model="method.is_taxable" label="Charge tax on this cost" />
                    </div>
                    <AppButton variant="ghost" size="sm" icon="trash" class="text-rose-600" @click="form.methods.splice(index, 1)">Remove option</AppButton>
                </div>
            </div>
            <AppButton variant="secondary" size="sm" icon="plus" @click="form.methods.push(blankMethod())">Add delivery option</AppButton>
        </div>

        <div class="flex justify-end">
            <AppButton type="submit" :loading="form.processing">{{ zone ? 'Save zone' : 'Create zone' }}</AppButton>
        </div>
    </form>
</template>
