/*
    AdminLTE 4 — CraftPanel theme (MIT).
    Published into your app as resources/js/craft.js — it is yours now.

    Dependency-free progressive enhancement:
    - toggles the sidebar on mobile through body.sidebar-open and on desktop
      through body.sidebar-collapse (works without AdminLTE's own JS),
    - dismisses flash messages and removes them from the DOM after 4s,
    - exposes a tiny `craft:*` event surface for app-specific scripts.

    The panel is fully usable if this file is removed; only the sidebar
    toggle and flash auto-dismiss are lost.
*/
(() => {
    'use strict';

    const toggles = document.querySelectorAll('[data-craft-sidebar-toggle]');
    const backdrop = document.querySelector('[data-craft-sidebar-backdrop]');

    const breakpoints = { sm: 576, md: 768, lg: 992, xl: 1200, xxl: 1400 };

    const sidebarBreakpoint = () => {
        const match = document.body.className.match(/sidebar-expand-(sm|md|lg|xl|xxl)/);

        return match ? breakpoints[match[1]] : 992;
    };

    const isMobile = () => window.innerWidth < sidebarBreakpoint();

    const isOpen = () => isMobile()
        ? document.body.classList.contains('sidebar-open')
        : !document.body.classList.contains('sidebar-collapse');

    const syncAria = () => {
        const open = isOpen();

        toggles.forEach((toggle) => {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        document.documentElement.classList.toggle('craft-sidebar-is-open', open);
    };

    const setSidebarOpen = (open) => {
        if (isMobile()) {
            document.body.classList.toggle('sidebar-open', open);
            document.body.classList.remove('sidebar-collapse');
        } else {
            document.body.classList.toggle('sidebar-collapse', !open);
            document.body.classList.remove('sidebar-open');
        }

        syncAria();
    };

    toggles.forEach((toggle) => {
        toggle.addEventListener('click', () => setSidebarOpen(!isOpen()));
    });

    backdrop?.addEventListener('click', () => setSidebarOpen(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.body.classList.contains('sidebar-open')) {
            setSidebarOpen(false);
        }
    });

    // A same-document navigation (Livewire, bfcache) must not leave the
    // mobile drawer open on top of the next page.
    window.addEventListener('pageshow', () => {
        document.body.classList.remove('sidebar-open');
        syncAria();
    });

    window.addEventListener('resize', syncAria);
    syncAria();

    // Tapping a module link on a phone should close the drawer.
    document.querySelectorAll('[data-craft-sidebar] a[href]').forEach((link) => {
        link.addEventListener('click', () => {
            if (isMobile()) {
                setSidebarOpen(false);
            }
        });
    });

    // Parent/child navigation: the first render comes from Blade (so the
    // active group is open without JS), then clicks toggle it locally.
    document.querySelectorAll('[data-craft-nav-toggle]').forEach((toggle) => {
        const group = toggle.closest('[data-craft-nav-group]');

        const setOpen = (open) => {
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            group?.classList.toggle('craft-nav-group-open', open);
        };

        // Older generated views echoed a boolean (1 / empty); accept those too.
        const initial = toggle.getAttribute('aria-expanded');
        setOpen(initial === 'true' || initial === '1' || group?.classList.contains('craft-nav-group-open') === true);

        toggle.addEventListener('click', () => {
            setOpen(toggle.getAttribute('aria-expanded') !== 'true');
        });
    });

    // Quick-create modals: Blade renders hidden dialogs, the button reveals
    // the matching one. Livewire renders its dialog only while it is open.
    const setModalOpen = (modal, open) => {
        if (!modal) {
            return;
        }

        modal.hidden = !open;
        modal.classList.toggle('craft-modal-open', open);

        if (open) {
            modal.querySelector('input, select, textarea')?.focus();
        }
    };

    // Delegated so quick-create buttons inserted after boot (Livewire morphs,
    // Turbo visits, bfcache restores) keep working.
    document.addEventListener('click', (event) => {
        const opener = event.target.closest?.('[data-craft-quick-open]');

        if (opener) {
            const modal = document.getElementById(opener.getAttribute('aria-controls') || '');
            setModalOpen(modal, true);

            return;
        }

        const closer = event.target.closest?.('[data-craft-modal-close]');

        if (closer) {
            setModalOpen(closer.closest('[data-craft-modal]'), false);

            return;
        }

        if (event.target.matches?.('[data-craft-modal]')) {
            setModalOpen(event.target, false);
        }
    });

    // A failed Blade quick-create POST redirects back with field errors.
    // Reopen the affected dialog so the user can correct them in place.
    document.querySelectorAll('[data-craft-quick-modal]').forEach((modal) => {
        if (modal.querySelector('.craft-error')) {
            setModalOpen(modal, true);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('[data-craft-quick-modal]').forEach((modal) => setModalOpen(modal, false));
        }
    });

    // Built-in table tools: print, CSV export, copy and column visibility.
    // Everything works on the generated DOM — no DataTables, jQuery or CDN.
    const tableCellText = (cell) => (cell.innerText || cell.textContent || '').trim().replace(/\s+/g, ' ');

    const tableRows = () => {
        const rows = [];

        document.querySelectorAll('[data-craft-table]').forEach((table) => {
            const header = Array.from(table.querySelectorAll('thead th'))
                .filter((cell) => !cell.hidden)
                .map(tableCellText);

            rows.push(header);

            table.querySelectorAll('tbody tr').forEach((row) => {
                const cells = Array.from(row.children)
                    .filter((cell) => !cell.hidden)
                    .map(tableCellText);

                if (cells.length > 0) {
                    rows.push(cells);
                }
            });
        });

        return rows;
    };

    const copyToClipboard = async (text) => {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(text);

            return;
        }

        const input = document.createElement('textarea');
        input.value = text;
        input.style.position = 'fixed';
        input.style.opacity = '0';
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        input.remove();
    };

    document.querySelectorAll('[data-craft-print]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });

    document.querySelectorAll('[data-craft-copy-table]').forEach((button) => {
        button.addEventListener('click', () => {
            copyToClipboard(tableRows().map((row) => row.join('\t')).join('\n'));
        });
    });

    document.querySelectorAll('[data-craft-export-csv]').forEach((button) => {
        button.addEventListener('click', () => {
            const csv = tableRows()
                .map((row) => row.map((cell) => '"'.concat(cell.replace(/"/g, '""'), '"')).join(','))
                .join('\r\n');
            const url = URL.createObjectURL(new Blob(['\uFEFF'.concat(csv)], { type: 'text/csv;charset=utf-8;' }));
            const link = document.createElement('a');
            link.href = url;
            link.download = (document.title || 'craft-table').replace(/[^\w\-]+/g, '-').toLowerCase().concat('.csv');
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
        });
    });

    document.querySelectorAll('[data-craft-columns-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const menu = document.querySelector('[data-craft-column-menu]');

            if (!menu) {
                return;
            }

            menu.hidden = !menu.hidden;
            button.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
        });
    });

    document.querySelectorAll('[data-craft-column-toggle]').forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            const index = Number(checkbox.dataset.craftColumnToggle);

            document.querySelectorAll('[data-craft-table]').forEach((table) => {
                table.querySelectorAll('thead th, tbody td').forEach((cell) => {
                    if (cell.cellIndex === index) {
                        cell.hidden = !checkbox.checked;
                    }
                });
            });
        });
    });

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-craft-column-picker]')) {
            return;
        }

        const menu = document.querySelector('[data-craft-column-menu]');

        if (menu && !menu.hidden) {
            menu.hidden = true;
            document.querySelector('[data-craft-columns-toggle]')?.setAttribute('aria-expanded', 'false');
        }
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
