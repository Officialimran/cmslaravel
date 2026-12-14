<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import AppIcon from '@admin/components/ui/AppIcon.vue';
import { formatDateTime } from '@admin/lib/format';
import type { NavSection } from '@admin/types';

const page = usePage();
const sidebarOpen = ref(false);

const appName = computed(() => page.props.app.name);
const auth = computed(() => page.props.auth);
/** Already filtered by the admin's permissions on the server. */
const navigation = computed(() => page.props.navigation);

/** Headings of the dropdown sections the admin has expanded, remembered between visits. */
const OPEN_SECTIONS_KEY = 'admin.sidebar.open-sections';
const openSections = ref<Set<string>>(new Set(readOpenSections()));

function readOpenSections(): string[] {
    try {
        const stored = JSON.parse(localStorage.getItem(OPEN_SECTIONS_KEY) ?? '[]');

        return Array.isArray(stored) ? stored.filter((heading): heading is string => typeof heading === 'string') : [];
    } catch {
        return [];
    }
}

function sectionIsActive(section: NavSection): boolean {
    return section.items.some((item) => item.active);
}

function sectionIsOpen(section: NavSection): boolean {
    return section.heading !== null && openSections.value.has(section.heading);
}

function toggleSection(section: NavSection): void {
    if (section.heading === null) {
        return;
    }

    const next = new Set(openSections.value);

    if (!next.delete(section.heading)) {
        next.add(section.heading);
    }

    openSections.value = next;
    localStorage.setItem(OPEN_SECTIONS_KEY, JSON.stringify([...next]));
}

/** Tighter spacing between consecutive dropdowns, the usual gap before anything else. */
function sectionSpacing(index: number): string | undefined {
    const previous = navigation.value[index - 1];

    if (previous === undefined) {
        return undefined;
    }

    return navigation.value[index]?.collapsible && previous.collapsible ? 'mt-1' : 'mt-6';
}

// Always reveal the dropdown holding the current page, including after client-side navigation.
watch(
    navigation,
    (sections) => {
        const active = sections.filter((section) => section.collapsible && section.heading !== null && sectionIsActive(section) && !sectionIsOpen(section));

        if (active.length > 0) {
            openSections.value = new Set([...openSections.value, ...active.map((section) => section.heading as string)]);
        }
    },
    { immediate: true },
);
const notifications = computed(() => page.props.notifications);
const bellOpen = ref(false);
const bell = ref<HTMLElement | null>(null);

function closeBellOnOutsideClick(event: MouseEvent): void {
    if (bell.value && !bell.value.contains(event.target as Node)) {
        bellOpen.value = false;
    }
}

onMounted(() => document.addEventListener('click', closeBellOnOutsideClick));
onBeforeUnmount(() => document.removeEventListener('click', closeBellOnOutsideClick));

// Close the mobile sidebar after each navigation (the layout persists between pages).
const stopListening = router.on('navigate', () => {
    sidebarOpen.value = false;
    bellOpen.value = false;
});
onBeforeUnmount(stopListening);
</script>

<template>
    <div class="min-h-full">
        <div v-if="sidebarOpen" class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" @click="sidebarOpen = false" />

        <aside
            :class="[
                'fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-slate-900 text-slate-300 transition-transform lg:translate-x-0',
                sidebarOpen ? 'translate-x-0' : '-translate-x-full',
            ]"
        >
            <div class="flex h-16 items-center gap-3 px-5">
                <div class="flex size-8 items-center justify-center rounded-lg bg-indigo-500 font-bold text-white">{{ appName.charAt(0) }}</div>
                <span class="font-semibold text-white">{{ appName }}</span>
            </div>

            <nav class="flex-1 overflow-y-auto overscroll-contain scroll-smooth px-3 py-4 [scrollbar-none] [&::-webkit-scrollbar]:hidden" aria-label="Main">
                <div v-for="(section, index) in navigation" :key="section.heading ?? index" :class="sectionSpacing(index)">
                    <template v-if="section.collapsible && section.heading">
                        <button
                            type="button"
                            :id="`nav-section-${index}`"
                            :aria-expanded="sectionIsOpen(section)"
                            :aria-controls="`nav-section-${index}-items`"
                            :class="[
                                'group flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm font-medium transition-colors duration-200 hover:bg-slate-800/60 hover:text-white focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:outline-none',
                                sectionIsActive(section) || sectionIsOpen(section) ? 'text-white' : '',
                            ]"
                            @click="toggleSection(section)"
                        >
                            <span
                                :class="[
                                    'flex size-5 items-center justify-center transition-colors duration-200',
                                    sectionIsActive(section) ? 'text-indigo-400' : 'text-slate-400 group-hover:text-white',
                                ]"
                            >
                                <AppIcon v-if="section.icon" :name="section.icon" />
                            </span>
                            <span class="flex-1 truncate">{{ section.heading }}</span>
                            <span
                                v-if="sectionIsActive(section) && !sectionIsOpen(section)"
                                class="size-1.5 rounded-full bg-indigo-400"
                                aria-hidden="true"
                            />
                            <span
                                :class="[
                                    'text-slate-500 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:text-slate-300 motion-reduce:transition-none [&>svg]:size-4',
                                    sectionIsOpen(section) ? 'rotate-180' : '',
                                ]"
                            >
                                <AppIcon name="chevronDown" />
                            </span>
                        </button>
                        <div
                            :id="`nav-section-${index}-items`"
                            role="region"
                            :aria-labelledby="`nav-section-${index}`"
                            :inert="!sectionIsOpen(section)"
                            :class="[
                                'grid transition-[grid-template-rows,opacity] duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none',
                                sectionIsOpen(section) ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0',
                            ]"
                        >
                            <div class="min-h-0 overflow-hidden">
                                <ul
                                    :class="[
                                        'mt-1 ml-5 space-y-0.5 border-l border-slate-800 pl-3 transition-transform duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none',
                                        sectionIsOpen(section) ? 'translate-y-0' : '-translate-y-1',
                                    ]"
                                >
                                    <li v-for="item in section.items" :key="item.href" class="relative">
                                        <span
                                            v-if="item.active"
                                            class="absolute top-1/2 -left-3.25 h-5 w-0.5 -translate-y-1/2 rounded-full bg-indigo-400"
                                            aria-hidden="true"
                                        />
                                        <Link
                                            :href="item.href"
                                            :aria-current="item.active ? 'page' : undefined"
                                            :class="[
                                                'flex items-center gap-3 rounded-lg px-3 py-1.5 text-sm font-medium transition-colors duration-200 [&>svg]:size-4',
                                                item.active ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-800/60 hover:text-white',
                                            ]"
                                        >
                                            <AppIcon :name="item.icon" />
                                            {{ item.label }}
                                        </Link>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <p v-if="section.heading" class="mb-2 px-3 text-xs font-semibold tracking-wider text-slate-500 uppercase">
                            {{ section.heading }}
                        </p>
                        <ul class="space-y-1">
                            <li v-for="item in section.items" :key="item.href">
                                <Link
                                    :href="item.href"
                                    :aria-current="item.active ? 'page' : undefined"
                                    :class="[
                                        'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition',
                                        item.active ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white',
                                    ]"
                                >
                                    <AppIcon :name="item.icon" />
                                    {{ item.label }}
                                </Link>
                            </li>
                        </ul>
                    </template>
                </div>
            </nav>

            <div class="border-t border-slate-800 p-3">
                <Link href="/admin/profile" class="flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-slate-800/60">
                    <div class="flex size-8 items-center justify-center rounded-full bg-slate-700 text-sm font-semibold text-white">
                        {{ auth?.admin.name.charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-white">{{ auth?.admin.name }}</p>
                        <p class="truncate text-xs text-slate-400">{{ auth?.roles.join(', ') || 'No role' }}</p>
                    </div>
                </Link>
            </div>
        </aside>

        <div class="lg:pl-64">
            <header class="sticky top-0 z-20 flex h-16 items-center gap-4 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
                <button type="button" class="rounded-md p-2 text-slate-500 hover:bg-slate-100 lg:hidden" aria-label="Open navigation" @click="sidebarOpen = true">
                    <AppIcon name="menu" />
                </button>
                <div class="flex-1" />
                <div v-if="notifications" ref="bell" class="relative">
                    <button
                        type="button"
                        class="relative rounded-lg p-2 text-slate-600 hover:bg-slate-100"
                        :aria-label="notifications.unread ? `Notifications, ${notifications.unread} unread` : 'Notifications'"
                        :aria-expanded="bellOpen"
                        @click="bellOpen = !bellOpen"
                    >
                        <AppIcon name="bell" />
                        <span
                            v-if="notifications.unread"
                            class="absolute -top-0.5 -right-0.5 flex min-w-5 items-center justify-center rounded-full bg-rose-500 px-1 text-[11px] leading-5 font-semibold text-white"
                        >
                            {{ notifications.unread > 99 ? '99+' : notifications.unread }}
                        </span>
                    </button>
                    <div v-if="bellOpen" class="absolute right-0 mt-2 w-80 overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-slate-200">
                        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-2.5">
                            <p class="text-sm font-semibold text-slate-900">Notifications</p>
                            <Link v-if="notifications.unread" href="/admin/notifications/read" method="post" as="button" preserve-scroll class="text-xs text-indigo-600 hover:underline">
                                Mark all read
                            </Link>
                        </div>
                        <ul class="max-h-96 divide-y divide-slate-100 overflow-y-auto">
                            <li v-if="notifications.latest.length === 0" class="px-4 py-6 text-center text-sm text-slate-500">No notifications yet.</li>
                            <li v-for="notification in notifications.latest" :key="notification.id">
                                <Link :href="`/admin/notifications/${notification.id}`" class="flex gap-2 px-4 py-3 hover:bg-slate-50">
                                    <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="notification.read ? 'bg-transparent' : 'bg-indigo-500'" />
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm" :class="notification.read ? 'text-slate-700' : 'font-semibold text-slate-900'">{{ notification.title }}</span>
                                        <span class="line-clamp-2 block text-xs text-slate-500">{{ notification.message }}</span>
                                        <span class="block text-[11px] text-slate-400">{{ formatDateTime(notification.created_at) }}</span>
                                    </span>
                                </Link>
                            </li>
                        </ul>
                        <Link href="/admin/notifications" class="block border-t border-slate-200 px-4 py-2.5 text-center text-sm font-medium text-indigo-600 hover:bg-slate-50">See all notifications</Link>
                    </div>
                </div>
                <Link
                    href="/admin/logout"
                    method="post"
                    as="button"
                    class="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100"
                >
                    <AppIcon name="logout" />
                    <span class="hidden sm:inline">Sign out</span>
                </Link>
            </header>

            <main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <slot />
            </main>
        </div>
    </div>
</template>
