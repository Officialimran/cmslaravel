import { createInertiaApp, router } from '@inertiajs/vue3';
import { createPinia } from 'pinia';
import { createApp, h, type DefineComponent } from 'vue';
import ConfirmDialog from './components/ConfirmDialog.vue';
import ToastContainer from './components/ToastContainer.vue';
import AdminLayout from './layouts/AdminLayout.vue';
import GuestLayout from './layouts/GuestLayout.vue';
import { setMoneyFormat } from './lib/format';
import { useToastStore } from './stores/toast';
import './types';

const appName = import.meta.env.VITE_APP_NAME || 'CMS';
const pages = import.meta.glob<DefineComponent>('./pages/**/*.vue');
const pinia = createPinia();

// Server-side flashes (Inertia::flash('toast', ...)) become toasts, including on the first page load.
router.on('flash', (event) => {
    const toast = event.detail.flash.toast;

    if (toast) {
        useToastStore(pinia)[toast.type](toast.message);
    }
});

// Money in the store currency is displayed as configured in Store settings.
router.on('navigate', (event) => {
    setMoneyFormat(event.detail.page.props.store?.currency);
});

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appName} Admin` : `${appName} Admin`),

    resolve: async (name) => {
        const page = pages[`./pages/${name}.vue`];

        if (!page) {
            throw new Error(`Inertia page not found: ${name}`);
        }

        return page();
    },

    // Persistent layouts: the sidebar is not re-mounted between page visits.
    layout: (name, page) => {
        if (name.startsWith('Auth/')) {
            return GuestLayout;
        }

        // Print views render on a blank page.
        if (name.endsWith('/Print')) {
            return undefined;
        }

        return name === 'Error' && !page.props.auth ? undefined : AdminLayout;
    },

    setup({ el, App, props, plugin }) {
        setMoneyFormat(props.initialPage.props.store?.currency);

        createApp({ render: () => [h(App, props), h(ToastContainer), h(ConfirmDialog)] })
            .use(plugin)
            .use(pinia)
            .mount(el);
    },

    progress: { color: '#6366f1' },
});
