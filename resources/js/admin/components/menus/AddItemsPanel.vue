<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import { type BuilderItem, createItem } from '@admin/lib/menuTree';
import type { Option } from '@admin/types';

const props = defineProps<{
    /** Most recent posts matching `postSearch` (server-side search). */
    postOptions: Option[];
    postSearch: string;
    categoryOptions: Option[];
    disabled?: boolean;
}>();

const emit = defineEmits<{ add: [items: BuilderItem[]] }>();

type Section = 'custom' | 'posts' | 'categories' | 'heading';

const openSection = ref<Section>('custom');
const sections: { key: Section; title: string }[] = [
    { key: 'custom', title: 'Custom link' },
    { key: 'posts', title: 'Posts' },
    { key: 'categories', title: 'Categories' },
    { key: 'heading', title: 'Heading / mega menu column' },
];

const customUrl = ref('');
const customLabel = ref('');
const headingLabel = ref('');
const selectedPosts = ref<number[]>([]);
const selectedCategories = ref<number[]>([]);
const categorySearch = ref('');
const postSearchTerm = ref(props.postSearch);
/** Titles of ticked posts, kept so a selection survives searching for other posts. */
const postTitles = new Map<number, string>();

watch(
    () => props.postOptions,
    (options) => options.forEach((option) => postTitles.set(option.id, option.name)),
    { immediate: true },
);

const filteredCategories = computed(() => {
    const term = categorySearch.value.trim().toLowerCase();

    return term ? props.categoryOptions.filter((category) => category.name.toLowerCase().includes(term)) : props.categoryOptions;
});

// Posts are searched on the server (there can be thousands); only the option list is reloaded.
let searchTimer: number | undefined;

watch(postSearchTerm, (term) => {
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(() => {
        router.reload({ data: { post_search: term || undefined }, only: ['postOptions', 'postSearch'] });
    }, 300);
});

onBeforeUnmount(() => window.clearTimeout(searchTimer));

function addCustom(): void {
    const url = customUrl.value.trim();
    const label = customLabel.value.trim();

    if (url === '' || label === '') {
        return;
    }

    emit('add', [createItem({ type: 'custom', label, url })]);
    customUrl.value = '';
    customLabel.value = '';
}

function addHeading(): void {
    const label = headingLabel.value.trim();

    if (label === '') {
        return;
    }

    emit('add', [createItem({ type: 'heading', label })]);
    headingLabel.value = '';
}

function addPosts(): void {
    emit(
        'add',
        selectedPosts.value.map((id) => {
            const title = postTitles.get(id) ?? 'Post';

            return createItem({ type: 'post', reference_id: id, label: title, reference: { title, exists: true, is_public: true } });
        }),
    );
    selectedPosts.value = [];
}

function addCategories(): void {
    emit(
        'add',
        props.categoryOptions
            .filter((category) => selectedCategories.value.includes(category.id))
            .map((category) =>
                createItem({
                    type: 'category',
                    reference_id: category.id,
                    label: category.name,
                    reference: { title: category.name, exists: true, is_public: true },
                }),
            ),
    );
    selectedCategories.value = [];
}
</script>

<template>
    <div class="card divide-y divide-slate-200 overflow-hidden">
        <div class="px-4 py-3">
            <h2 class="font-semibold text-slate-900">Add menu items</h2>
            <p class="mt-0.5 text-xs text-slate-500">New items are added to the end of the menu. Drag them into place afterwards.</p>
        </div>

        <section v-for="section in sections" :key="section.key">
            <h3>
                <button
                    type="button"
                    class="flex w-full items-center justify-between px-4 py-3 text-left text-sm font-medium text-slate-800 hover:bg-slate-50"
                    :aria-expanded="openSection === section.key"
                    @click="openSection = section.key"
                >
                    {{ section.title }}
                    <span class="text-slate-400" aria-hidden="true">{{ openSection === section.key ? '−' : '+' }}</span>
                </button>
            </h3>

            <div v-if="openSection === section.key" class="space-y-3 px-4 pb-4">
                <form v-if="section.key === 'custom'" class="space-y-3" novalidate @submit.prevent="addCustom">
                    <FormInput v-model="customUrl" label="URL" placeholder="https://example.com or /about" />
                    <FormInput v-model="customLabel" label="Link text" placeholder="About us" />
                    <AppButton type="submit" variant="secondary" size="sm" icon="plus" :disabled="disabled || !customUrl.trim() || !customLabel.trim()">
                        Add to menu
                    </AppButton>
                </form>

                <template v-else-if="section.key === 'posts'">
                    <input v-model="postSearchTerm" type="search" placeholder="Search posts…" class="form-control" aria-label="Search posts" />
                    <ul class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-2">
                        <li v-if="postOptions.length === 0" class="px-1 py-2 text-sm text-slate-500">No posts found.</li>
                        <li v-for="post in postOptions" :key="post.id">
                            <label class="flex items-start gap-2 rounded px-1 py-1 text-sm text-slate-700 hover:bg-slate-50">
                                <input v-model="selectedPosts" type="checkbox" :value="post.id" class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600" />
                                <span class="min-w-0 break-words">{{ post.name }}</span>
                            </label>
                        </li>
                    </ul>
                    <AppButton variant="secondary" size="sm" icon="plus" :disabled="disabled || selectedPosts.length === 0" @click="addPosts">
                        Add {{ selectedPosts.length || '' }} to menu
                    </AppButton>
                </template>

                <template v-else-if="section.key === 'categories'">
                    <input v-model="categorySearch" type="search" placeholder="Filter categories…" class="form-control" aria-label="Filter categories" />
                    <ul class="max-h-56 space-y-1 overflow-y-auto rounded-lg border border-slate-200 p-2">
                        <li v-if="filteredCategories.length === 0" class="px-1 py-2 text-sm text-slate-500">No categories found.</li>
                        <li v-for="category in filteredCategories" :key="category.id">
                            <label class="flex items-start gap-2 rounded px-1 py-1 text-sm text-slate-700 hover:bg-slate-50">
                                <input v-model="selectedCategories" type="checkbox" :value="category.id" class="mt-0.5 size-4 rounded border-slate-300 text-indigo-600" />
                                <span class="min-w-0 break-words">{{ category.name }}</span>
                            </label>
                        </li>
                    </ul>
                    <AppButton variant="secondary" size="sm" icon="plus" :disabled="disabled || selectedCategories.length === 0" @click="addCategories">
                        Add {{ selectedCategories.length || '' }} to menu
                    </AppButton>
                </template>

                <form v-else class="space-y-3" novalidate @submit.prevent="addHeading">
                    <p class="text-xs text-slate-500">
                        A label without a link. Use it as a dropdown parent, or nest it under a mega menu item to create a column.
                    </p>
                    <FormInput v-model="headingLabel" label="Label" placeholder="Products" />
                    <AppButton type="submit" variant="secondary" size="sm" icon="plus" :disabled="disabled || !headingLabel.trim()">Add to menu</AppButton>
                </form>
            </div>
        </section>
    </div>
</template>
