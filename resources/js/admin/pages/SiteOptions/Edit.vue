<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import NotificationEmailsEditor from '@admin/components/site-options/NotificationEmailsEditor.vue';
import SocialLinksEditor from '@admin/components/site-options/SocialLinksEditor.vue';
import AppButton from '@admin/components/ui/AppButton.vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import type { IconName } from '@admin/components/ui/icons';
import FormInput from '@admin/components/ui/FormInput.vue';
import FormTextarea from '@admin/components/ui/FormTextarea.vue';
import ImageUpload from '@admin/components/ui/ImageUpload.vue';
import PageHeader from '@admin/components/ui/PageHeader.vue';
import { usePermissions } from '@admin/composables/usePermissions';
import { FAVICON_TYPES } from '@admin/lib/files';
import type { NotificationEmailDraft, SiteOptions, SocialLinkDraft } from '@admin/types';

const props = defineProps<{
    options: SiteOptions;
    platforms: { value: string; label: string }[];
    limits: { maxSocialLinks: number; maxNotificationEmails: number };
    defaultCopyright: string;
}>();

const page = usePage();
const { can } = usePermissions();
const canUpdate = computed(() => can('settings.update'));

type SectionId = 'branding' | 'contact' | 'addresses' | 'map' | 'social' | 'footer' | 'notifications';

const sections: { id: SectionId; label: string; icon: IconName }[] = [
    { id: 'branding', label: 'Branding', icon: 'photo' },
    { id: 'contact', label: 'Contact details', icon: 'user' },
    { id: 'addresses', label: 'Addresses', icon: 'home' },
    { id: 'map', label: 'Google Maps', icon: 'navigation' },
    { id: 'social', label: 'Social links', icon: 'link' },
    { id: 'footer', label: 'Footer', icon: 'document' },
    { id: 'notifications', label: 'Notification emails', icon: 'envelope' },
];

/** Form fields from the saved options; files start empty (null = keep the current image). */
function formValues(options: SiteOptions) {
    return {
        primary_logo: null as File | null,
        secondary_logo: null as File | null,
        footer_logo: null as File | null,
        favicon: null as File | null,
        remove_primary_logo: false,
        remove_secondary_logo: false,
        remove_footer_logo: false,
        remove_favicon: false,
        footer_content: options.footer_content ?? '',
        copyright_text: options.copyright_text ?? '',
        phone_1: options.phone_1 ?? '',
        phone_2: options.phone_2 ?? '',
        email_1: options.email_1 ?? '',
        email_2: options.email_2 ?? '',
        notification_emails: options.notification_emails.map((email, index): NotificationEmailDraft => ({ key: `saved-${index}`, email })),
        general_address: options.general_address ?? '',
        office_address: options.office_address ?? '',
        corporate_office_address: options.corporate_office_address ?? '',
        google_maps_address: options.google_maps_address ?? '',
        social_links: options.social_links.map(
            (link): SocialLinkDraft => ({
                key: link.id,
                id: link.id,
                platform: link.platform,
                label: link.label ?? '',
                url: link.url,
                is_active: link.is_active,
                icon: null,
                remove_icon: false,
                icon_url: link.icon_url,
            }),
        ),
    };
}

const form = useForm(formValues(props.options));

/** Sections with validation errors, so their tabs can be flagged. */
const sectionErrors = computed(() => {
    const fields = Object.keys(form.errors);
    const has = (...prefixes: string[]) => fields.some((field) => prefixes.some((prefix) => field.startsWith(prefix)));

    return {
        branding: has('primary_logo', 'secondary_logo', 'footer_logo', 'favicon'),
        contact: has('phone_1', 'phone_2', 'email_1', 'email_2'),
        addresses: has('general_address', 'office_address', 'corporate_office_address'),
        map: has('google_maps_address'),
        social: has('social_links'),
        footer: has('footer_content', 'copyright_text'),
        notifications: has('notification_emails'),
    } as Record<SectionId, boolean>;
});

/*
 * Tabs. The open tab is kept in the URL hash (#social), so a reload or shared link opens the
 * same tab. Every panel stays mounted (only hidden), so unsaved input survives tab switches.
 */
const tabList = ref<HTMLElement | null>(null);
const tabButtons = ref<HTMLButtonElement[]>([]);
const activeTab = ref<SectionId>(tabFromHash());
const indicator = ref({ left: 0, width: 0, ready: false });
let resizeObserver: ResizeObserver | undefined;

function tabFromHash(): SectionId {
    const hash = window.location.hash.slice(1);

    return sections.find((section) => section.id === hash)?.id ?? 'branding';
}

function selectTab(id: SectionId, focus = false): void {
    activeTab.value = id;
    window.history.replaceState(window.history.state, '', `#${id}`);

    const button = tabButtons.value[sections.findIndex((section) => section.id === id)];
    button?.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });

    if (focus) {
        button?.focus();
    }
}

/** Arrow keys, Home and End move between tabs (WAI-ARIA tabs pattern). */
function onTabKeydown(event: KeyboardEvent, index: number): void {
    const last = sections.length - 1;
    const target = { ArrowRight: index === last ? 0 : index + 1, ArrowLeft: index === 0 ? last : index - 1, Home: 0, End: last }[event.key];
    const section = target === undefined ? undefined : sections[target];

    if (section) {
        event.preventDefault();
        selectTab(section.id, true);
    }
}

/** Slide the underline under the active tab. */
function moveIndicator(): void {
    const button = tabButtons.value[sections.findIndex((section) => section.id === activeTab.value)];

    if (button) {
        indicator.value = { left: button.offsetLeft, width: button.offsetWidth, ready: true };
    }
}

watch(activeTab, () => nextTick(moveIndicator));

onMounted(() => {
    moveIndicator();
    resizeObserver = new ResizeObserver(moveIndicator);
    if (tabList.value) {
        resizeObserver.observe(tabList.value);
    }
});

onBeforeUnmount(() => resizeObserver?.disconnect());

function submit(): void {
    // Files are sent as multipart; PHP only parses multipart on POST, so the update spoofs PUT.
    // Multipart cannot carry an empty array, so an empty list is sent as an empty value.
    form.transform((data) => ({
        ...data,
        social_links: data.social_links.length > 0 ? data.social_links.map(({ key: _key, icon_url: _iconUrl, ...link }) => link) : '',
        notification_emails: data.notification_emails.length > 0 ? data.notification_emails.map((row) => row.email) : '',
        _method: 'put',
    })).post('/admin/site-options', {
        preserveScroll: true,
        onSuccess: () => {
            // Pick up new image URLs and the ids assigned to new social links.
            form.defaults(formValues(props.options));
            form.reset();
        },
        onError: () => {
            // Errors may sit on a tab that is not open: show the first one that has errors.
            const withErrors = sections.find((section) => sectionErrors.value[section.id]);

            if (withErrors && !sectionErrors.value[activeTab.value]) {
                selectTab(withErrors.id);
            }
        },
    });
}

const copyrightPreview = computed(() =>
    (form.copyright_text.trim() || props.defaultCopyright)
        .replaceAll('{year}', String(new Date().getFullYear()))
        .replaceAll('{site}', page.props.app.name),
);

/*
 * Live map preview, mirroring App\Services\SiteOptionService::map(): an embed link is used
 * as given, a plain address is shown through Google's keyless embed. Debounced so the
 * iframe does not reload on every keystroke.
 */
const MAP_EMBED_URL = /^https:\/\/(www\.|maps\.)?google\.[a-z]{2,3}(\.[a-z]{2})?\/maps\/embed[/?]/i;
const mapPreviewUrl = ref<string | null>(null);
let mapTimer: ReturnType<typeof setTimeout> | undefined;

function mapEmbedUrl(value: string): string | null {
    let address = value.trim();
    const iframeSrc = /<iframe/i.test(address) ? address.match(/\ssrc\s*=\s*["']([^"']+)["']/i)?.[1] : undefined;

    if (iframeSrc) {
        address = iframeSrc.replaceAll('&amp;', '&');
    }

    if (!address) {
        return null;
    }

    if (/^https?:\/\//i.test(address)) {
        return MAP_EMBED_URL.test(address) ? address : null;
    }

    return `https://maps.google.com/maps?q=${encodeURIComponent(address.replace(/\s+/g, ' '))}&output=embed`;
}

watch(
    () => form.google_maps_address,
    (value) => {
        clearTimeout(mapTimer);
        mapTimer = setTimeout(() => (mapPreviewUrl.value = mapEmbedUrl(value)), mapPreviewUrl.value === null ? 0 : 700);
    },
    { immediate: true },
);

onBeforeUnmount(() => clearTimeout(mapTimer));
</script>

<template>
    <Head title="Site Options" />
    <PageHeader title="Site Options" description="Global website settings: logos, contact details, addresses, social links and footer." />

    <div v-if="!canUpdate" class="mb-6 flex items-start gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
        <AppIcon name="info" />
        <p>You can view the site options but not change them. Ask an administrator for the <strong>settings.update</strong> permission.</p>
    </div>

    <form novalidate @submit.prevent="submit">
        <div class="card overflow-hidden">
            <div class="border-b border-slate-200">
                <div
                    ref="tabList"
                    role="tablist"
                    aria-label="Site option sections"
                    class="relative flex overflow-x-auto px-2 [scrollbar-width:none] sm:px-4 [&::-webkit-scrollbar]:hidden"
                >
                    <button
                        v-for="(section, index) in sections"
                        :id="`tab-${section.id}`"
                        :ref="(el) => (tabButtons[index] = el as HTMLButtonElement)"
                        :key="section.id"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === section.id"
                        :aria-controls="`panel-${section.id}`"
                        :tabindex="activeTab === section.id ? 0 : -1"
                        :class="[
                            'group flex shrink-0 items-center gap-2 px-3 py-3.5 text-sm font-medium whitespace-nowrap transition-colors duration-200 focus:outline-none focus-visible:rounded-md focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-inset sm:px-4',
                            activeTab === section.id ? 'text-indigo-600' : 'text-slate-500 hover:text-slate-800',
                        ]"
                        @click="selectTab(section.id)"
                        @keydown="onTabKeydown($event, index)"
                    >
                        <AppIcon
                            :name="section.icon"
                            :class="['hidden transition-colors duration-200 sm:block', activeTab === section.id ? 'text-indigo-500' : 'text-slate-400 group-hover:text-slate-500']"
                        />
                        {{ section.label }}
                        <span v-if="sectionErrors[section.id]" class="size-2 rounded-full bg-rose-500" title="Has errors" />
                        <span v-if="sectionErrors[section.id]" class="sr-only">(has errors)</span>
                    </button>

                    <span
                        aria-hidden="true"
                        :class="['pointer-events-none absolute bottom-0 left-0 h-0.5 rounded-full bg-indigo-600', indicator.ready ? 'transition-all duration-300 ease-out' : 'opacity-0']"
                        :style="{ transform: `translateX(${indicator.left}px)`, width: `${indicator.width}px` }"
                    />
                </div>
            </div>

            <fieldset :disabled="!canUpdate || form.processing" class="min-w-0 p-5 sm:p-6">
                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section v-show="activeTab === 'branding'" id="panel-branding" role="tabpanel" aria-labelledby="tab-branding" tabindex="0" class="focus:outline-none">
                        <h2 class="text-base font-semibold text-slate-900">Branding</h2>
                        <p class="mt-1 text-sm text-slate-500">Logos shown in the website header and footer, and the browser tab icon.</p>

                        <div class="mt-5 grid gap-6 sm:grid-cols-2">
                            <ImageUpload
                                v-model:file="form.primary_logo"
                                v-model:removed="form.remove_primary_logo"
                                label="Primary logo (header)"
                                aspect="aspect-[3/1]"
                                fit="contain"
                                :current-url="options.primary_logo_url"
                                hint="Shown in the site header. Transparent PNG or WebP works best. Up to 2 MB."
                                :error="form.errors.primary_logo"
                            />
                            <ImageUpload
                                v-model:file="form.secondary_logo"
                                v-model:removed="form.remove_secondary_logo"
                                label="Secondary logo"
                                aspect="aspect-[3/1]"
                                fit="contain"
                                :current-url="options.secondary_logo_url"
                                hint="Alternate version for dark backgrounds (used in dark mode). Up to 2 MB."
                                :error="form.errors.secondary_logo"
                            />
                            <ImageUpload
                                v-model:file="form.footer_logo"
                                v-model:removed="form.remove_footer_logo"
                                label="Footer logo"
                                aspect="aspect-[3/1]"
                                fit="contain"
                                :current-url="options.footer_logo_url"
                                hint="Shown at the top of the footer. Falls back to the primary logo. Up to 2 MB."
                                :error="form.errors.footer_logo"
                            />
                            <ImageUpload
                                v-model:file="form.favicon"
                                v-model:removed="form.remove_favicon"
                                label="Favicon"
                                aspect="aspect-[3/1]"
                                fit="contain"
                                :types="FAVICON_TYPES"
                                :max-size-mb="0.5"
                                :current-url="options.favicon_url"
                                hint="Browser tab icon. Square PNG or ICO, at least 48×48 px. Up to 512 KB."
                                :error="form.errors.favicon"
                            />
                        </div>
                    </section>
                </Transition>

                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section v-show="activeTab === 'contact'" id="panel-contact" role="tabpanel" aria-labelledby="tab-contact" tabindex="0" class="focus:outline-none">
                        <h2 class="text-base font-semibold text-slate-900">Contact details</h2>
                        <p class="mt-1 text-sm text-slate-500">Shown in the footer as clickable phone and email links. Leave a field empty to hide it.</p>

                        <div class="mt-5 grid gap-4 sm:grid-cols-2">
                            <FormInput v-model="form.phone_1" label="Phone number 1" type="tel" autocomplete="off" placeholder="+1 (555) 010-0000" :error="form.errors.phone_1" />
                            <FormInput v-model="form.phone_2" label="Phone number 2" type="tel" autocomplete="off" placeholder="Optional" :error="form.errors.phone_2" />
                            <FormInput v-model="form.email_1" label="Email 1" type="email" autocomplete="off" placeholder="hello@example.com" :error="form.errors.email_1" />
                            <FormInput v-model="form.email_2" label="Email 2" type="email" autocomplete="off" placeholder="Optional" :error="form.errors.email_2" />
                        </div>
                    </section>
                </Transition>

                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section v-show="activeTab === 'addresses'" id="panel-addresses" role="tabpanel" aria-labelledby="tab-addresses" tabindex="0" class="focus:outline-none">
                        <h2 class="text-base font-semibold text-slate-900">Addresses</h2>
                        <p class="mt-1 text-sm text-slate-500">Line breaks are kept on the website. Leave an address empty to hide it.</p>

                        <div class="mt-5 grid gap-4 md:grid-cols-3">
                            <FormTextarea v-model="form.general_address" label="General address" :rows="4" :error="form.errors.general_address" />
                            <FormTextarea v-model="form.office_address" label="Office address" :rows="4" :error="form.errors.office_address" />
                            <FormTextarea v-model="form.corporate_office_address" label="Corporate office address" :rows="4" :error="form.errors.corporate_office_address" />
                        </div>
                    </section>
                </Transition>

                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section v-show="activeTab === 'map'" id="panel-map" role="tabpanel" aria-labelledby="tab-map" tabindex="0" class="focus:outline-none">
                        <h2 class="text-base font-semibold text-slate-900">Google Maps</h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Enter the address to pin, or paste the link (or full &lt;iframe&gt; code) from Google Maps → Share → Embed a map.
                        </p>

                        <div class="mt-5 grid gap-4 lg:grid-cols-2">
                            <FormTextarea
                                v-model="form.google_maps_address"
                                label="Google Maps address"
                                :rows="5"
                                placeholder="e.g. 100 Example Street, Springfield"
                                :error="form.errors.google_maps_address"
                            />
                            <div>
                                <span class="form-label">Preview</span>
                                <div class="aspect-video overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                                    <iframe
                                        v-if="mapPreviewUrl"
                                        :src="mapPreviewUrl"
                                        title="Map preview"
                                        class="size-full"
                                        loading="lazy"
                                        referrerpolicy="no-referrer-when-downgrade"
                                    />
                                    <div v-else class="flex size-full flex-col items-center justify-center gap-1 p-4 text-center text-sm text-slate-500">
                                        <AppIcon name="navigation" class="text-slate-400" />
                                        <span>{{ form.google_maps_address.trim() ? 'Not a Google Maps embed link.' : 'No map — the website hides the map section.' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </Transition>

                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section v-show="activeTab === 'social'" id="panel-social" role="tabpanel" aria-labelledby="tab-social" tabindex="0" class="focus:outline-none">
                        <h2 class="text-base font-semibold text-slate-900">Social links</h2>
                        <p class="mt-1 mb-5 text-sm text-slate-500">Shown in this order in the website footer. Switch a link off to hide it without deleting it.</p>

                        <SocialLinksEditor
                            v-model="form.social_links"
                            :platforms="platforms"
                            :errors="form.errors as Record<string, string | undefined>"
                            :max="limits.maxSocialLinks"
                            :disabled="!canUpdate || form.processing"
                        />
                    </section>
                </Transition>

                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section v-show="activeTab === 'footer'" id="panel-footer" role="tabpanel" aria-labelledby="tab-footer" tabindex="0" class="focus:outline-none">
                        <h2 class="text-base font-semibold text-slate-900">Footer</h2>
                        <p class="mt-1 text-sm text-slate-500">The short text under the footer logo, and the copyright line at the very bottom.</p>

                        <div class="mt-5 space-y-4">
                            <FormTextarea v-model="form.footer_content" label="Footer content" :rows="4" :error="form.errors.footer_content" />
                            <div>
                                <FormInput v-model="form.copyright_text" label="Copyright text" :placeholder="defaultCopyright" :error="form.errors.copyright_text" />
                                <p v-if="!form.errors.copyright_text" class="mt-1 text-xs text-slate-500">
                                    <code class="rounded bg-slate-100 px-1">{year}</code> and <code class="rounded bg-slate-100 px-1">{site}</code> are replaced
                                    automatically. Preview: <span class="font-medium text-slate-700">{{ copyrightPreview }}</span>
                                </p>
                            </div>
                        </div>
                    </section>
                </Transition>

                <Transition enter-active-class="transition duration-300 ease-out" enter-from-class="translate-y-1 opacity-0">
                    <section
                        v-show="activeTab === 'notifications'"
                        id="panel-notifications"
                        role="tabpanel"
                        aria-labelledby="tab-notifications"
                        tabindex="0"
                        class="focus:outline-none"
                    >
                        <h2 class="text-base font-semibold text-slate-900">Notification emails</h2>
                        <p class="mt-1 mb-5 text-sm text-slate-500">
                            Addresses that receive an email whenever a form on the website is submitted. They are kept private and never shown on the website.
                        </p>

                        <NotificationEmailsEditor
                            v-model="form.notification_emails"
                            :errors="form.errors as Record<string, string | undefined>"
                            :max="limits.maxNotificationEmails"
                            :disabled="!canUpdate || form.processing"
                        />
                    </section>
                </Transition>
            </fieldset>
        </div>

        <div
            v-if="canUpdate"
            class="sticky bottom-0 z-10 -mx-4 mt-6 flex flex-col gap-3 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:mx-0 sm:flex-row sm:items-center sm:justify-between sm:rounded-xl sm:border sm:shadow-lg"
        >
            <p class="text-sm" :class="form.isDirty ? 'font-medium text-amber-700' : 'text-slate-500'">
                {{ form.isDirty ? 'You have unsaved changes.' : 'All changes saved.' }}
            </p>
            <div class="flex items-center gap-3">
                <div v-if="form.progress" class="h-1.5 w-28 overflow-hidden rounded-full bg-slate-200">
                    <div class="h-full bg-indigo-500 transition-all" :style="{ width: `${form.progress.percentage ?? 0}%` }" />
                </div>
                <AppButton type="submit" :loading="form.processing">Save options</AppButton>
            </div>
        </div>
    </form>
</template>
