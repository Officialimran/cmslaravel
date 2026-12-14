/**
 * Website navigation behaviour (markup: resources/views/navigation).
 *
 * The menus work without this script — submenus open on hover/focus and the
 * mobile list uses native <details>. It adds click/keyboard toggles for
 * dropdowns and mega menus, and opens/closes the mobile menu.
 */
function initSiteNavigation(root) {
    const drawer = root.querySelector('[data-nav-drawer]');
    const backdrop = root.querySelector('[data-nav-backdrop]');
    const drawerToggles = root.querySelectorAll('[data-nav-drawer-toggle]');
    const desktop = window.matchMedia('(min-width: 64rem)');

    function setOpen(item, open) {
        item.toggleAttribute('data-open', open);
        item.querySelectorAll(':scope > [data-nav-toggle], :scope > * > [data-nav-toggle]').forEach((toggle) => {
            toggle.setAttribute('aria-expanded', String(open));
        });

        if (!open) {
            item.querySelectorAll('[data-nav-item][data-open]').forEach((nested) => setOpen(nested, false));
        }
    }

    function closeSubmenus() {
        root.querySelectorAll('[data-nav-item][data-open]').forEach((item) => setOpen(item, false));
    }

    function setDrawerOpen(open) {
        if (!drawer) {
            return;
        }

        drawer.hidden = !open;

        if (backdrop) {
            backdrop.hidden = !open;
        }

        drawerToggles.forEach((toggle) => toggle.setAttribute('aria-expanded', String(open)));

        // The off-canvas drawer covers the page, so the page behind it must not scroll.
        document.documentElement.style.overflow = open ? 'hidden' : '';
    }

    root.addEventListener('click', (event) => {
        const drawerToggle = event.target.closest('[data-nav-drawer-toggle]');

        if (drawerToggle) {
            setDrawerOpen(drawer?.hidden ?? false);

            return;
        }

        if (event.target.closest('[data-nav-backdrop]')) {
            setDrawerOpen(false);

            return;
        }

        const toggle = event.target.closest('[data-nav-toggle]');

        if (!toggle) {
            return;
        }

        const item = toggle.closest('[data-nav-item]');
        const willOpen = !item.hasAttribute('data-open');

        // Only one branch is open at a time: close the item's open siblings first.
        item.parentElement.querySelectorAll(':scope > [data-nav-item][data-open]').forEach((sibling) => setOpen(sibling, false));
        setOpen(item, willOpen);
    });

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target)) {
            closeSubmenus();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        const openItem = root.querySelector('[data-nav-item][data-open]');

        closeSubmenus();
        setDrawerOpen(false);

        // Also collapse hover/focus-opened panels and return focus to where the user was.
        if (openItem) {
            openItem.querySelector('[data-nav-toggle]')?.focus();
        } else if (root.contains(document.activeElement)) {
            document.activeElement.blur();
        }
    });

    // Leaving the mobile layout while the menu is open would otherwise leave the page scroll-locked.
    desktop.addEventListener('change', (event) => {
        if (event.matches) {
            setDrawerOpen(false);
        }
    });
}

document.querySelectorAll('[data-site-nav]').forEach(initSiteNavigation);
