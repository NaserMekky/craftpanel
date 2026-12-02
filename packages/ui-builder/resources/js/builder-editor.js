/*
 * CraftPanel Builder — local editor helpers.
 *
 * No CDN, no npm, no build step. This file is served by the builder's own
 * assets route and only enhances the Blade views already rendered by Livewire.
 */
(function () {
    'use strict';

    var TOAST_ID = 'builder-editor-toast';

    function syncThemeButton() {
        var button = document.getElementById('craft-builder-theme-toggle');

        if (!button) {
            return;
        }

        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        var label = button.querySelector('[data-theme-label]');
        var icon = button.querySelector('[data-theme-icon]');

        button.setAttribute('aria-pressed', dark ? 'true' : 'false');

        if (label) {
            label.textContent = dark ? 'Light mode' : 'Dark mode';
        }

        if (icon) {
            icon.className = dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
        }
    }

    function notify(message) {
        var existing = document.getElementById(TOAST_ID);

        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }

        var toast = document.createElement('div');
        toast.id = TOAST_ID;
        toast.className = 'builder-toast';
        toast.setAttribute('role', 'status');
        toast.textContent = message;
        document.body.appendChild(toast);

        window.setTimeout(function () {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 1800);
    }

    function legacyCopy(text) {
        return new Promise(function (resolve, reject) {
            var area = document.createElement('textarea');
            var active = document.activeElement;

            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();

            try {
                var copied = document.execCommand('copy');
                document.body.removeChild(area);

                if (active && typeof active.focus === 'function') {
                    active.focus();
                }

                if (copied) {
                    resolve();
                } else {
                    reject(new Error('copy command was unavailable'));
                }
            } catch (error) {
                if (area.parentNode) {
                    area.parentNode.removeChild(area);
                }

                reject(error);
            }
        });
    }

    function copy(text) {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(text);
        }

        return legacyCopy(text);
    }

    function onClick(event) {
        var target = event.target;
        var chip = target && target.closest ? target.closest('[data-copy]') : null;

        if (!chip) {
            return;
        }

        event.preventDefault();

        var text = chip.getAttribute('data-copy') || '';
        var name = chip.getAttribute('title') || 'Snippet';

        copy(text).then(function () {
            notify('Copied: ' + name);
        }).catch(function () {
            notify('Copy unavailable — select the text manually.');
        });
    }

    // ── Local Font Awesome icon picker ──────────────────────────────────────
    var ICON_TARGET = null;
    var ICON_TILES = [];
    var ICON_SEARCH = null;
    var ICON_TAB = 'solid';

    function filterIcons() {
        var query = ICON_SEARCH ? ICON_SEARCH.value.trim().toLowerCase() : '';

        ICON_TILES.forEach(function (tile) {
            var haystack = (tile.getAttribute('data-icon-name') || '') + ' ' + (tile.getAttribute('data-icon-class') || '');
            var matchesText = query === '' || haystack.indexOf(query) !== -1;
            var matchesTab = query !== '' || tile.getAttribute('data-icon-style') === ICON_TAB;

            tile.hidden = !(matchesText && matchesTab);
        });
    }

    function closeIconPicker() {
        var modal = document.querySelector('[data-icon-modal]');

        if (modal) {
            modal.hidden = true;
        }

        document.body.classList.remove('icon-modal-open');
        ICON_TARGET = null;
    }

    function openIconPicker(field, button) {
        var modal = document.querySelector('[data-icon-modal]');

        if (!modal) {
            return;
        }

        ICON_TARGET = field;
        ICON_TILES = Array.prototype.slice.call(modal.querySelectorAll('[data-icon-tile]'));
        ICON_SEARCH = modal.querySelector('[data-icon-search]');
        ICON_TAB = 'solid';

        modal.querySelectorAll('[data-icon-tab]').forEach(function (tab) {
            tab.classList.toggle('is-active', tab.getAttribute('data-icon-tab') === ICON_TAB);
        });

        if (ICON_SEARCH) {
            ICON_SEARCH.value = '';
        }

        filterIcons();
        modal.hidden = false;
        document.body.classList.add('icon-modal-open');

        if (ICON_SEARCH) {
            ICON_SEARCH.focus();
        }

        if (button) {
            button.blur();
        }
    }

    function onIconPickerClick(event) {
        var opener = event.target.closest ? event.target.closest('[data-icon-open]') : null;

        if (opener) {
            openIconPicker(opener.getAttribute('data-icon-open'), opener);

            return;
        }

        var closer = event.target.closest ? event.target.closest('[data-icon-close]') : null;

        if (closer) {
            closeIconPicker();

            return;
        }

        var tab = event.target.closest ? event.target.closest('[data-icon-tab]') : null;

        if (tab) {
            ICON_TAB = tab.getAttribute('data-icon-tab');

            document.querySelectorAll('[data-icon-tab]').forEach(function (item) {
                item.classList.toggle('is-active', item === tab);
            });

            filterIcons();

            return;
        }

        var tile = event.target.closest ? event.target.closest('[data-icon-tile]') : null;

        if (tile && ICON_TARGET) {
            var field = ICON_TARGET;
            var icon = tile.getAttribute('data-icon-class') || '';
            var root = tile.closest('[wire\\:id]');

            if (root && window.Livewire && window.Livewire.find) {
                window.Livewire.find(root.getAttribute('wire:id')).call('chooseIcon', field, icon);
            } else if (window.Livewire && window.Livewire.dispatch) {
                window.Livewire.dispatch('craft-icon-chosen', { field: field, icon: icon });
            }

            closeIconPicker();
        }
    }

    function onIconPickerInput(event) {
        if (event.target.matches && event.target.matches('[data-icon-search]')) {
            filterIcons();
        }
    }

    function onIconPickerKey(event) {
        if (event.key === 'Escape' && !document.querySelector('[data-icon-modal][hidden]')) {
            closeIconPicker();
        }
    }

    function init() {
        document.addEventListener('click', onClick);
        document.addEventListener('click', onIconPickerClick);
        document.addEventListener('input', onIconPickerInput);
        document.addEventListener('keydown', onIconPickerKey);
        document.addEventListener('livewire:navigated', syncThemeButton);
        document.addEventListener('livewire:load', syncThemeButton);
        syncThemeButton();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
