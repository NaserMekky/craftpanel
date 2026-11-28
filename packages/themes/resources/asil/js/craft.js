/*
    Asil — CraftPanel default theme (MIT).
    Published into your app as resources/js/craft.js — it is yours now.

    Dependency-free progressive enhancement:
    - opens/closes the mobile sidebar (works on every stack, no Alpine needed),
    - dismisses flash messages and removes them from the DOM after 4s,
    - exposes a tiny `craft:*` event surface for app-specific scripts.

    The panel is fully usable if this file is removed; only the mobile
    sidebar toggle and flash auto-dismiss are lost.
*/
(() => {
    'use strict';

    const sidebar = document.querySelector('[data-craft-sidebar]');
    const backdrop = document.querySelector('[data-craft-sidebar-backdrop]');
    const toggles = document.querySelectorAll('[data-craft-sidebar-toggle]');

    const setSidebarOpen = (open) => {
        if (!sidebar) {
            return;
        }

        sidebar.classList.toggle('craft-sidebar-open', open);
        backdrop?.classList.toggle('craft-sidebar-open', open);

        toggles.forEach((toggle) => {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.documentElement.classList.toggle('craft-sidebar-is-open', open);
    };

    toggles.forEach((toggle) => {
        toggle.addEventListener('click', () => {
            setSidebarOpen(!sidebar?.classList.contains('craft-sidebar-open'));
        });
    });

    backdrop?.addEventListener('click', () => setSidebarOpen(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setSidebarOpen(false);
        }
    });

    // A same-document navigation (Livewire, bfcache) must not leave the
    // mobile drawer open on top of the next page.
    window.addEventListener('pageshow', () => setSidebarOpen(false));

    // Parent/child navigation: the first render comes from Blade (so the
    // active group is open without JS), then clicks toggle it locally.
    document.querySelectorAll('[data-craft-nav-toggle]').forEach((toggle) => {
        const group = toggle.closest('[data-craft-nav-group]');

        const setOpen = (open) => {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            group?.classList.toggle('craft-nav-group-open', open);
        };

        setOpen(toggle.getAttribute('aria-expanded') === 'true');

        toggle.addEventListener('click', () => {
            setOpen(toggle.getAttribute('aria-expanded') !== 'true');
        });
    });

    document.querySelectorAll('[data-craft-flash]').forEach((flash) => {
        let timer;

        const dismiss = () => {
            window.clearTimeout(timer);

            flash.style.transition = 'opacity 250ms ease, transform 250ms ease';
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-0.25rem)';

            window.setTimeout(() => flash.remove(), 260);
        };

        flash.querySelector('[data-craft-flash-close]')?.addEventListener('click', dismiss);

        timer = window.setTimeout(dismiss, 4000);
    });

    document.dispatchEvent(new CustomEvent('craft:ready'));
})();
