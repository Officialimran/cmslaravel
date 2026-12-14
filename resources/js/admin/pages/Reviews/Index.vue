<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppBadge from '@admin/components/ui/AppBadge.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppModal from '@admin/components/ui/AppModal.vue';
import DataPagination from '@admin/components/ui/DataPagination.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import TableState from '@admin/components/ui/TableState.vue';
import { useFilters } from '@admin/composables/useFilters';
import { usePermissions } from '@admin/composables/usePermissions';
import { formatDateTime } from '@admin/lib/format';
import { reviewStatusColor } from '@admin/lib/orders';
import { useConfirmStore } from '@admin/stores/confirm';
import type { Paginated, ProductReview, ReviewStatus } from '@admin/types';

const props = defineProps<{
    reviews: Paginated<ProductReview>;
    filters: Record<string, string> | unknown[];
    counts: Partial<Record<ReviewStatus, number>> | unknown[];
    statuses: { value: ReviewStatus; label: string }[];
}>();

const { can } = usePermissions();
const confirm = useConfirmStore();
const { filters, goTo } = useFilters({ search: '', status: '', rating: '', verified: '', replied: '', product_id: '' }, props.filters, { only: ['reviews', 'filters', 'counts'] });

const hasFilters = computed(() => Object.values(filters).some((value) => value !== ''));
const count = (status: ReviewStatus): number => (Array.isArray(props.counts) ? 0 : (props.counts[status] ?? 0));
const ratings = [5, 4, 3, 2, 1].map((stars) => ({ value: String(stars), label: `${stars} ${stars === 1 ? 'star' : 'stars'}` }));

function resetFilters(): void {
    Object.keys(filters).forEach((key) => (filters[key as keyof typeof filters] = ''));
}

/* Selection and bulk actions ------------------------------------------------------------------ */

const selected = ref<number[]>([]);
const allSelected = computed(() => props.reviews.data.length > 0 && props.reviews.data.every((review) => selected.value.includes(review.id)));

watch(
    () => props.reviews.data,
    () => (selected.value = []),
);

function toggleAll(): void {
    selected.value = allSelected.value ? [] : props.reviews.data.map((review) => review.id);
}

async function bulk(action: 'approve' | 'reject' | 'delete', ids: number[] = selected.value): Promise<void> {
    if (ids.length === 0) {
        return;
    }

    if (action === 'delete' && !(await confirm.ask({ title: 'Delete reviews', message: `Delete ${ids.length} ${ids.length === 1 ? 'review' : 'reviews'} permanently?`, confirmLabel: 'Delete' }))) {
        return;
    }

    router.post('/admin/reviews/bulk', { action, ids }, { preserveScroll: true });
}

/* Replies ------------------------------------------------------------------------------------- */

const replying = ref<ProductReview | null>(null);
const replyForm = useForm({ reply: '' });

function openReply(review: ProductReview): void {
    replyForm.clearErrors();
    replyForm.defaults({ reply: review.reply ?? '' });
    replyForm.reset();
    replying.value = review;
}

const replyOpen = computed({
    get: () => replying.value !== null,
    set: (value: boolean) => {
        if (!value) {
            replying.value = null;
        }
    },
});

function saveReply(): void {
    replyForm.put(`/admin/reviews/${replying.value?.id}/reply`, { preserveScroll: true, onSuccess: () => (replying.value = null) });
}
</script>

<template>
    <Head title="Reviews" />
    <PageHeader title="Product reviews" description="Approve reviews before they appear in the shop, reply to customers and remove spam." />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <button v-for="status in statuses" :key="status.value" type="button" class="card p-4 text-left transition hover:ring-indigo-300" @click="filters.status = status.value">
            <p class="text-xs font-medium text-slate-500 uppercase">{{ status.label }}</p>
            <p class="mt-1 text-xl font-semibold tabular-nums" :class="{ 'text-amber-600': status.value === 'pending', 'text-emerald-600': status.value === 'approved', 'text-rose-600': status.value === 'rejected' }">
                {{ count(status.value) }}
            </p>
        </button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-200 p-4 sm:grid-cols-2 lg:grid-cols-6">
            <input v-model="filters.search" type="search" placeholder="Product, customer or text…" class="form-control lg:col-span-2" aria-label="Search reviews" />
            <FormSelect v-model="filters.status" :options="[{ value: '', label: 'Any status' }, ...statuses]" aria-label="Filter by status" />
            <FormSelect v-model="filters.rating" :options="[{ value: '', label: 'Any rating' }, ...ratings]" aria-label="Filter by rating" />
            <FormSelect
                v-model="filters.verified"
                :options="[
                    { value: '', label: 'All reviewers' },
                    { value: '1', label: 'Verified buyers' },
                    { value: '0', label: 'Not verified' },
                ]"
                aria-label="Filter by verified purchase"
            />
            <FormSelect
                v-model="filters.replied"
                :options="[
                    { value: '', label: 'Replied or not' },
                    { value: '0', label: 'Not replied' },
                    { value: '1', label: 'Replied' },
                ]"
                aria-label="Filter by reply"
            />
        </div>
        <div v-if="hasFilters || selected.length" class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-2">
            <AppButton v-if="hasFilters" variant="ghost" size="sm" @click="resetFilters">Clear filters</AppButton>
            <template v-if="selected.length">
                <span class="text-sm text-slate-600">{{ selected.length }} selected</span>
                <AppButton v-if="can('reviews.update')" size="sm" @click="bulk('approve')">Approve</AppButton>
                <AppButton v-if="can('reviews.update')" size="sm" variant="secondary" @click="bulk('reject')">Reject</AppButton>
                <AppButton v-if="can('reviews.delete')" size="sm" variant="danger" @click="bulk('delete')">Delete</AppButton>
            </template>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="table-th w-10"><input type="checkbox" class="rounded border-slate-300" :checked="allSelected" aria-label="Select all reviews on this page" @change="toggleAll" /></th>
                        <th class="table-th">Review</th>
                        <th class="table-th">Product</th>
                        <th class="table-th">Status</th>
                        <th class="table-th text-right"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <TableState :colspan="5" :empty="reviews.data.length === 0" empty-text="No reviews match these filters." />
                    <tr v-for="review in reviews.data" :key="review.id" class="align-top hover:bg-slate-50">
                        <td class="table-td"><input v-model="selected" type="checkbox" :value="review.id" class="rounded border-slate-300" :aria-label="`Select review by ${review.author_name}`" /></td>
                        <td class="table-td max-w-xl">
                            <p class="flex items-center gap-2">
                                <span class="text-amber-500" :aria-label="`${review.rating} out of 5 stars`">{{ '★'.repeat(review.rating) }}<span class="text-slate-300">{{ '★'.repeat(5 - review.rating) }}</span></span>
                                <span v-if="review.title" class="font-medium text-slate-900">{{ review.title }}</span>
                            </p>
                            <p class="mt-1 text-sm whitespace-pre-line text-slate-700">{{ review.body }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ review.author_name }}<template v-if="review.author_email"> · {{ review.author_email }}</template> · {{ formatDateTime(review.created_at) }}
                                <AppBadge v-if="review.is_verified_purchase" color="green" class="ml-1">Verified purchase</AppBadge>
                                <template v-if="review.order"> · <Link :href="`/admin/orders/${review.order.id}`" class="text-indigo-600 hover:underline">{{ review.order.order_number }}</Link></template>
                            </p>
                            <div v-if="review.reply" class="mt-2 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700">
                                <p class="text-xs font-medium text-slate-500">Shop reply<template v-if="review.reply_by"> · {{ review.reply_by }}</template></p>
                                <p class="whitespace-pre-line">{{ review.reply }}</p>
                            </div>
                        </td>
                        <td class="table-td">
                            <Link v-if="review.product" :href="`/admin/products/${review.product.id}/edit`" class="text-sm font-medium text-slate-900 hover:underline">{{ review.product.name }}</Link>
                        </td>
                        <td class="table-td"><AppBadge :color="reviewStatusColor[review.status]">{{ review.status_label }}</AppBadge></td>
                        <td class="table-td text-right whitespace-nowrap">
                            <template v-if="can('reviews.update')">
                                <AppButton v-if="review.status !== 'approved'" size="sm" variant="ghost" @click="bulk('approve', [review.id])">Approve</AppButton>
                                <AppButton v-if="review.status !== 'rejected'" size="sm" variant="ghost" @click="bulk('reject', [review.id])">Reject</AppButton>
                                <AppButton size="sm" variant="ghost" @click="openReply(review)">{{ review.reply ? 'Edit reply' : 'Reply' }}</AppButton>
                            </template>
                            <AppButton v-if="can('reviews.delete')" size="sm" variant="ghost" icon="trash" class="text-rose-600 hover:text-rose-700" :aria-label="`Delete review by ${review.author_name}`" @click="bulk('delete', [review.id])" />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <DataPagination :meta="reviews.meta" @change="goTo" />
    </div>

    <AppModal v-model:open="replyOpen" title="Reply to review">
        <form class="space-y-4" novalidate @submit.prevent="saveReply">
            <blockquote v-if="replying" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600">
                <span class="text-amber-500">{{ '★'.repeat(replying.rating) }}</span> {{ replying.body }}
            </blockquote>
            <FormTextarea v-model="replyForm.reply" label="Your reply (shown publicly under the review)" :rows="4" :error="replyForm.errors.reply" />
            <p class="text-xs text-slate-500">Leave empty and save to remove the reply.</p>
            <div class="flex justify-end gap-2">
                <AppButton variant="secondary" @click="replying = null">Cancel</AppButton>
                <AppButton type="submit" :loading="replyForm.processing">Save reply</AppButton>
            </div>
        </form>
    </AppModal>
</template>
