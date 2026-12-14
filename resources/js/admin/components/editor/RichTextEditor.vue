<script setup lang="ts">
import Image from '@tiptap/extension-image';
import { CharacterCount, Placeholder } from '@tiptap/extensions';
import StarterKit from '@tiptap/starter-kit';
import { useHttp } from '@inertiajs/vue3';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import MediaPickerModal from '@admin/components/media/MediaPickerModal.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { validateImageFile } from '@admin/lib/files';
import { useToastStore } from '@admin/stores/toast';
import type { MediaFile } from '@admin/types';

const props = withDefaults(defineProps<{ label?: string; error?: string; placeholder?: string; required?: boolean }>(), {
    placeholder: 'Start writing…',
});

/** HTML produced by the editor. The server sanitizes it again before saving. */
const model = defineModel<string>({ default: '' });

const toast = useToastStore();
const labelId = useId();
const imageInput = ref<HTMLInputElement | null>(null);
const linkInput = ref<HTMLInputElement | null>(null);
/** Non-navigating request (session cookie + CSRF) to the panel's editor-image endpoint. */
const imageUpload = useHttp<{ image: File | null }, { data: { path: string; url: string } }>({ image: null });
const uploadingImage = computed(() => imageUpload.processing);
const linkOpen = ref(false);
const linkUrl = ref('');
const { can } = usePermissions();
const mediaPickerOpen = ref(false);

const editor = useEditor({
    content: model.value,
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3, 4] },
            link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
        }),
        Image.configure({ inline: false }),
        Placeholder.configure({ placeholder: props.placeholder }),
        CharacterCount,
    ],
    editorProps: {
        attributes: {
            class: 'rich-content min-h-80 px-4 py-3 focus:outline-none',
            'aria-labelledby': labelId,
            role: 'textbox',
            'aria-multiline': 'true',
        },
    },
    onUpdate: ({ editor: instance }) => {
        model.value = instance.isEmpty ? '' : instance.getHTML();
    },
});

// Keep the editor in sync when the bound value changes externally (e.g. after loading a post).
watch(model, (value) => {
    const instance = editor.value;

    if (instance && value !== instance.getHTML() && !(value === '' && instance.isEmpty)) {
        instance.commands.setContent(value, { emitUpdate: false });
    }
});

onBeforeUnmount(() => editor.value?.destroy());

const wordCount = computed(() => editor.value?.storage.characterCount.words() ?? 0);

interface ToolbarButton {
    label: string;
    title: string;
    isActive?: () => boolean;
    run: () => void;
    divider?: boolean;
}

const chain = () => editor.value!.chain().focus();

const buttons = computed<ToolbarButton[]>(() => [
    { label: 'B', title: 'Bold (Ctrl+B)', isActive: () => !!editor.value?.isActive('bold'), run: () => chain().toggleBold().run() },
    { label: 'I', title: 'Italic (Ctrl+I)', isActive: () => !!editor.value?.isActive('italic'), run: () => chain().toggleItalic().run() },
    { label: 'U', title: 'Underline (Ctrl+U)', isActive: () => !!editor.value?.isActive('underline'), run: () => chain().toggleUnderline().run() },
    { label: 'S', title: 'Strikethrough', isActive: () => !!editor.value?.isActive('strike'), run: () => chain().toggleStrike().run(), divider: true },
    { label: 'H2', title: 'Heading 2', isActive: () => !!editor.value?.isActive('heading', { level: 2 }), run: () => chain().toggleHeading({ level: 2 }).run() },
    { label: 'H3', title: 'Heading 3', isActive: () => !!editor.value?.isActive('heading', { level: 3 }), run: () => chain().toggleHeading({ level: 3 }).run() },
    { label: 'H4', title: 'Heading 4', isActive: () => !!editor.value?.isActive('heading', { level: 4 }), run: () => chain().toggleHeading({ level: 4 }).run(), divider: true },
    { label: '• List', title: 'Bullet list', isActive: () => !!editor.value?.isActive('bulletList'), run: () => chain().toggleBulletList().run() },
    { label: '1. List', title: 'Numbered list', isActive: () => !!editor.value?.isActive('orderedList'), run: () => chain().toggleOrderedList().run() },
    { label: '❝', title: 'Quote', isActive: () => !!editor.value?.isActive('blockquote'), run: () => chain().toggleBlockquote().run() },
    { label: '</>', title: 'Code block', isActive: () => !!editor.value?.isActive('codeBlock'), run: () => chain().toggleCodeBlock().run() },
    { label: '―', title: 'Horizontal rule', run: () => chain().setHorizontalRule().run(), divider: true },
    { label: 'Link', title: 'Insert or edit link', isActive: () => !!editor.value?.isActive('link'), run: openLinkBar },
    { label: 'Image', title: 'Upload image', run: () => imageInput.value?.click(), divider: !can('media.view') },
    ...(can('media.view') ? [{ label: 'Media', title: 'Insert from the Media Library', run: () => (mediaPickerOpen.value = true), divider: true }] : []),
    { label: '↶', title: 'Undo (Ctrl+Z)', run: () => chain().undo().run() },
    { label: '↷', title: 'Redo (Ctrl+Shift+Z)', run: () => chain().redo().run() },
]);

async function openLinkBar(): Promise<void> {
    linkUrl.value = (editor.value?.getAttributes('link').href as string | undefined) ?? '';
    linkOpen.value = true;
    await nextTick();
    linkInput.value?.focus();
}

function applyLink(): void {
    const url = linkUrl.value.trim();

    if (url === '') {
        chain().extendMarkRange('link').unsetLink().run();
    } else if (/^(https?:\/\/|mailto:|\/)/i.test(url)) {
        chain().extendMarkRange('link').setLink({ href: url }).run();
    } else {
        // Treat bare domains ("example.com") as https links; anything else (e.g. javascript:) is refused.
        if (/^[a-z][a-z0-9+.-]*:/i.test(url)) {
            toast.error('Only http, https and mailto links are allowed.');

            return;
        }
        chain().extendMarkRange('link').setLink({ href: `https://${url}` }).run();
    }

    linkOpen.value = false;
}

/** Insert a Media Library file: images are embedded, any other file becomes a link to it. */
function insertMedia(file: MediaFile): void {
    if (file.type === 'image') {
        chain().setImage({ src: file.url, alt: file.name }).run();
    } else {
        chain()
            .insertContent({ type: 'text', text: file.name, marks: [{ type: 'link', attrs: { href: file.url } }] })
            .run();
    }
}

async function onImageSelected(event: Event): Promise<void> {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    target.value = '';

    if (!file) {
        return;
    }

    const problem = validateImageFile(file, 5, ['image/jpeg', 'image/png', 'image/webp', 'image/gif']);

    if (problem) {
        toast.error(problem);

        return;
    }

    imageUpload.image = file;

    try {
        const response = await imageUpload.post('/admin/media/images');
        chain().setImage({ src: response.data.url, alt: file.name.replace(/\.[^.]+$/, '') }).run();
    } catch {
        toast.error(imageUpload.errors.image ?? 'The image could not be uploaded.');
    } finally {
        imageUpload.reset();
    }
}
</script>

<template>
    <div>
        <span v-if="label" :id="labelId" class="form-label">
            {{ label }}<span v-if="required" class="text-rose-500"> *</span>
        </span>

        <div :class="['overflow-hidden rounded-lg border bg-white shadow-sm focus-within:ring-2', error ? 'border-rose-400 focus-within:ring-rose-500/20' : 'border-slate-300 focus-within:border-indigo-500 focus-within:ring-indigo-500/20']">
            <div class="flex flex-wrap items-center gap-0.5 border-b border-slate-200 bg-slate-50 px-2 py-1.5" role="toolbar" aria-label="Formatting">
                <template v-for="button in buttons" :key="button.title">
                    <button
                        type="button"
                        :title="button.title"
                        :aria-label="button.title"
                        :aria-pressed="button.isActive ? button.isActive() : undefined"
                        :disabled="!editor || (button.label === 'Image' && uploadingImage)"
                        :class="[
                            'min-w-8 rounded px-2 py-1 text-xs font-semibold transition disabled:opacity-40',
                            button.isActive?.() ? 'bg-indigo-100 text-indigo-700' : 'text-slate-600 hover:bg-slate-200',
                        ]"
                        @mousedown.prevent
                        @click="button.run"
                    >
                        {{ button.label === 'Image' && uploadingImage ? 'Uploading…' : button.label }}
                    </button>
                    <span v-if="button.divider" class="mx-1 h-5 w-px bg-slate-300" aria-hidden="true" />
                </template>
            </div>

            <form v-if="linkOpen" class="flex items-center gap-2 border-b border-slate-200 bg-indigo-50/50 px-3 py-2" @submit.prevent="applyLink">
                <input
                    ref="linkInput"
                    v-model="linkUrl"
                    type="text"
                    placeholder="https://example.com — leave empty to remove the link"
                    class="form-control py-1"
                    aria-label="Link URL"
                    @keydown.esc.prevent="linkOpen = false"
                />
                <button type="submit" class="rounded-md bg-indigo-600 px-3 py-1 text-xs font-medium text-white hover:bg-indigo-500">Apply</button>
                <button type="button" class="rounded-md px-2 py-1 text-xs text-slate-600 hover:bg-slate-200" @click="linkOpen = false">Cancel</button>
            </form>

            <EditorContent :editor="editor" />

            <div class="border-t border-slate-100 px-4 py-1.5 text-right text-xs text-slate-400">{{ wordCount }} words</div>
        </div>

        <input ref="imageInput" type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif" @change="onImageSelected" />

        <p v-if="error" class="form-error">{{ error }}</p>

        <MediaPickerModal v-model:open="mediaPickerOpen" @select="insertMedia" />
    </div>
</template>
