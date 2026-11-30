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

    function init() {
        document.addEventListener('click', onClick);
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
