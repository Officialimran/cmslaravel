<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import RichTextEditor from '@admin/components/editor/RichTextEditor.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import FormCheckbox from '@admin/components/ui/FormCheckbox.vue';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormMultiSelect from '@admin/components/ui/FormMultiSelect.vue';
import FormSelect from '@admin/components/ui/FormSelect.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import ImageUpload from '@admin/components/ui/ImageUpload.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import WidgetPicker from '@admin/components/widgets/WidgetPicker.vue';
import WidgetsEditor from '@admin/components/widgets/WidgetsEditor.vue';
import { fromDateTimeLocal, toDateTimeLocal } from '@admin/lib/format';
import { newWidget, widgetDraft } from '@admin/lib/widgets';
import type { Option, Service, ServiceStatus, WidgetDraft, WidgetTypeDefinition } from '@admin/types';

const props = defineProps<{ service: Service | null; categories: Option[]; widgetTypes: WidgetTypeDefinition[] }>();

const isEditing = computed(() => props.service !== null);

const form = useForm({
    title: props.service?.title ?? '',
    subheading: props.service?.subheading ?? '',
    slug: props.service?.slug ?? '',
    excerpt: props.service?.excerpt ?? '',
    content: props.service?.content ?? '',
    category_ids: props.service?.category_ids ?? ([] as number[]),
    published_at: toDateTimeLocal(props.service?.published_at),
    is_featured: props.service?.is_featured ?? false,
    is_trending: props.service?.is_trending ?? false,
    is_home: props.service?.is_home ?? false,
    status: props.service?.status ?? (0 as ServiceStatus),
    thumbnail: null as File | null,
    cover: null as File | null,
    remove_thumbnail: false,
    remove_cover: false,
    widgets: (props.service?.widgets ?? []).map((widget) => widgetDraft(widget, props.widgetTypes.find((type) => type.key === widget.type))) as WidgetDraft[],
});

const errors = computed(() => form.errors as Record<string, string | undefined>);

/** At most this many widgets per service (as validated on the server). */
const maxWidgets = 50;

function addWidget(type: WidgetTypeDefinition): void {
    form.widgets = [...form.widgets, newWidget(type)];
}

const statusOptions: { value: ServiceStatus; label: string }[] = [
    { value: 1, label: 'Active' },
    { value: 0, label: 'Inactive' },
];

/** The first validation error among the selected categories ("category_ids.0", …), if any. */
const categoriesError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.category_ids ?? Object.entries(errors).find(([field]) => field.startsWith('category_ids.'))?.[1];
});

function submit(): void {
    // Files are sent as multipart; PHP only parses multipart on POST, so updates spoof PUT.
    // Multipart cannot carry an empty array, so "no categories" is sent as an empty value.
    // Widgets are sent as JSON, which keeps their nested values (numbers, booleans, nulls, empty lists) intact.
    form.transform((data) => ({
        ...data,
        category_ids: data.category_ids.length > 0 ? data.category_ids : '',
        widgets: JSON.stringify(data.widgets.map(({ uid: _uid, image_url: _imageUrl, ...widget }) => widget)),
        published_at: fromDateTimeLocal(data.published_at),
        ...(props.service ? { _method: 'put' } : {}),
    })).post(props.service ? `/admin/services/${props.service.id}` : '/admin/services');
}
</script>

<template>
    <Head :title="isEditing ? 'Edit service' : 'New service'" />
    <PageHeader :title="isEditing ? 'Edit service' : 'New service'">
        <template #actions>
            <AppButton variant="secondary" href="/admin/services">Back</AppButton>
        </template>
    </PageHeader>

    <form class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
        <div class="min-w-0 space-y-6 lg:col-span-2">
            <div class="card space-y-4 p-5">
                <FormInput v-model="form.title" label="Title" :error="form.errors.title" required />
                <FormInput v-model="form.subheading" label="Subheading" :error="form.errors.subheading" />
                <FormInput v-model="form.slug" label="Slug" hint="Leave blank to generate from the title." :error="form.errors.slug" />
                <FormTextarea v-model="form.excerpt" label="Excerpt" :rows="3" :error="form.errors.excerpt" />
                <RichTextEditor v-model="form.content" label="Content" :error="form.errors.content" required />
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-semibold text-slate-900">Widgets</h2>
                <p class="mb-4 mt-1 text-xs text-slate-500">Content blocks shown with the service, built from your widget types. Drag to change their order.</p>
                <WidgetsEditor v-model="form.widgets" :types="widgetTypes" :errors="errors" />
            </div>
        </div>

        <div class="min-w-0 space-y-6">
            <div class="card p-5">
                <h2 class="text-sm font-semibold text-slate-900">Widgets</h2>
                <p class="mb-3 mt-1 text-xs text-slate-500">Add testimonials, FAQs, galleries and more to the service.</p>
                <WidgetPicker :types="widgetTypes" :disabled="form.widgets.length >= maxWidgets" @pick="addWidget" />
            </div>

            <div class="card space-y-4 p-5">
                <FormSelect v-model="form.status" label="Status" :options="statusOptions" :error="form.errors.status" />
                <FormInput
                    v-model="form.published_at"
                    label="Published date"
                    type="datetime-local"
                    hint="Defaults to now when the service is Active. A future date schedules it."
                    :error="form.errors.published_at"
                />
                <FormMultiSelect
                    v-model="form.category_ids"
                    label="Categories"
                    placeholder="No categories"
                    :options="categories.map((c) => ({ value: c.id, label: c.name }))"
                    :error="categoriesError"
                />
            </div>

            <div class="card space-y-4 p-5">
                <FormCheckbox v-model="form.is_featured" label="Featured" description="Highlight this service in featured sections." />
                <FormCheckbox v-model="form.is_trending" label="Trending" description="List this service among trending services." />
                <FormCheckbox v-model="form.is_home" label="Show on homepage" description="Include this service on the website homepage." />
            </div>

            <div class="card space-y-5 p-5">
                <ImageUpload
                    v-model:file="form.thumbnail"
                    v-model:removed="form.remove_thumbnail"
                    label="Thumbnail"
                    aspect="aspect-[4/3]"
                    :max-size-mb="2"
                    :current-url="service?.thumbnail_url"
                    hint="Shown in service lists and cards. Up to 2 MB."
                    :error="form.errors.thumbnail"
                />
                <ImageUpload
                    v-model:file="form.cover"
                    v-model:removed="form.remove_cover"
                    label="Cover"
                    aspect="aspect-[21/9]"
                    :max-size-mb="3"
                    :current-url="service?.cover_url"
                    hint="Banner at the top of the service page. Up to 3 MB."
                    :error="form.errors.cover"
                />
            </div>

            <div v-if="form.progress" class="h-1.5 overflow-hidden rounded-full bg-slate-200">
                <div class="h-full bg-indigo-500 transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
            </div>
            <AppButton type="submit" class="w-full" :loading="form.processing">{{ isEditing ? 'Save changes' : 'Create service' }}</AppButton>
        </div>
    </form>
</template>
