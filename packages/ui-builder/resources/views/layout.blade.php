<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'fa', 'he', 'ps', 'sd', 'ur', 'yi'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CraftPanel Builder</title>
    <link rel="stylesheet" href="{{ route('craft-builder.assets', 'css/all.min.css') }}">
    @livewireStyles
    <script>
        // Applied before paint so the saved theme never flashes light.
        (function () {
            var KEY = 'craft-builder-theme';

            function apply(theme) {
                document.documentElement.setAttribute('data-theme', theme);

                var button = document.getElementById('craft-builder-theme-toggle');
                if (!button) {
                    return;
                }

                button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');

                var label = button.querySelector('[data-theme-label]');
                if (label) {
                    label.textContent = theme === 'dark' ? 'Light mode' : 'Dark mode';
                }

                var icon = button.querySelector('[data-theme-icon]');
                if (icon) {
                    icon.className = theme === 'dark' ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
                }
            }

            var saved = null;
            try {
                saved = localStorage.getItem(KEY);
            } catch (error) {
                saved = null;
            }

            var initial = saved === 'dark' || saved === 'light'
                ? saved
                : ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');

            apply(initial);
            document.addEventListener('DOMContentLoaded', function () { apply(initial); });

            document.addEventListener('click', function (event) {
                var target = event.target;
                var toggle = target && target.closest ? target.closest('#craft-builder-theme-toggle') : null;

                if (!toggle) {
                    return;
                }

                event.preventDefault();

                var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';

                try {
                    localStorage.setItem(KEY, next);
                } catch (error) {
                    // Private browsing can block storage; the toggle still works.
                }

                apply(next);
            });

            document.addEventListener('livewire:navigated', function () {
                apply(document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
            });
        })();
    </script>
    <style>
        :root {
            --bg: #f6f7f9;
            --surface: #ffffff;
            --border: #e3e6eb;
            --text: #17202c;
            --muted: #697586;
            --accent: #4f46e5;
            --accent-soft: #eef2ff;
            --danger: #dc2626;
            --ok: #047857;
            --radius: 10px;
            --field-bg: #ffffff;
            --field-bg-soft: #fcfcfd;
            --flash-border: #c7d2fe;
            --flash-bg: var(--accent-soft);
            --flash-text: #3730a3;
            --danger-soft: #fef2f2;
            --warn-soft: #fffbeb;
            --ok-soft: #ecfdf5;
            --code-bg: #0f172a;
            --code-text: #e2e8f0;
        }

        :root[data-theme="dark"] {
            --bg: #0f172a;
            --surface: #172033;
            --border: #2b3a52;
            --text: #e7eef9;
            --muted: #a2b1c7;
            --accent: #a5b4fc;
            --accent-soft: #26315a;
            --danger: #f87171;
            --ok: #34d399;
            --field-bg: #111b2c;
            --field-bg-soft: #131e31;
            --flash-border: #3b4a86;
            --flash-bg: #1e2b4e;
            --flash-text: #dbeafe;
            --danger-soft: #3b1d24;
            --warn-soft: #3b2d17;
            --ok-soft: #14352e;
            --code-bg: #0b1220;
            --code-text: #cbd5e1;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: var(--bg);
            color: var(--text);
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            font-size: 14px;
            line-height: 1.5;
        }

        a { color: var(--accent); text-decoration: none; }
        a:hover { text-decoration: underline; }
        code, pre { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }

        .topbar {
            display: flex;
            align-items: center;
            gap: 24px;
            padding: 0 24px;
            height: 56px;
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .brand { font-weight: 700; font-size: 15px; color: var(--text); letter-spacing: -0.01em; white-space: nowrap; }
        .brand span { color: var(--accent); }
        .topbar nav { display: flex; gap: 4px; }
        .topbar nav a {
            padding: 6px 10px;
            border-radius: 6px;
            color: var(--muted);
            font-weight: 500;
            white-space: nowrap;
        }
        .topbar nav a:hover { background: var(--bg); text-decoration: none; }
        .topbar nav a.active { background: var(--accent-soft); color: var(--accent); }
        .env { margin-inline-start: auto; color: var(--muted); font-size: 12px; }
        .btn i, .topbar nav a i, .card-head h2 i { color: var(--accent); }
        .btn-danger i { color: var(--danger); }

        .theme-toggle { gap: 5px; }
        .theme-toggle i { font-size: 12px; }

        .shell { max-width: 1240px; margin: 0 auto; padding: 24px; }

        .page-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        .page-title { margin: 0; font-size: 24px; letter-spacing: -0.02em; }
        .page-sub { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
        .crumb { margin: 0 0 4px; color: var(--muted); font-size: 12px; }
        .toolbar { display: flex; gap: 8px; flex-wrap: wrap; }

        .grid { display: grid; gap: 20px; }
        .grid-2 { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); }
        .template-grid { grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); align-items: start; }
        @media (max-width: 900px) { .grid-2 { grid-template-columns: 1fr; } }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
        }
        .card-head h2 { margin: 0; font-size: 14px; font-weight: 600; }
        .card-body { padding: 16px; }

        .muted { color: var(--muted); font-size: 12px; }
        .empty { color: var(--muted); text-align: center; padding: 24px 0; margin: 0; }
        .divider { height: 1px; background: var(--border); margin: 16px 0; }

        .module-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 0;
            border-bottom: 1px solid var(--border);
        }
        .module-row:last-child { border-bottom: 0; padding-bottom: 0; }
        .module-row:first-child { padding-top: 0; }
        .module-name { font-weight: 600; color: var(--text); }
        .actions { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 7px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            font: inherit;
            font-weight: 500;
            cursor: pointer;
            white-space: nowrap;
        }
        .btn:hover { background: var(--bg); text-decoration: none; }
        .btn:disabled { opacity: .5; cursor: not-allowed; }
        .btn-primary { background: var(--accent); border-color: var(--accent); color: #fff; }
        .btn-primary:hover { background: var(--accent); filter: brightness(.94); }
        .btn-danger { color: var(--danger); border-color: #fecaca; background: var(--surface); }
        .btn-danger:hover { background: var(--danger-soft); }
        .btn-sm { padding: 4px 9px; font-size: 12px; }

        .field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
        .field.grow { flex: 1; }
        .label, .field > label { font-size: 12px; font-weight: 600; color: var(--muted); }
        .input, .select, .textarea {
            width: 100%;
            padding: 7px 10px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: var(--field-bg);
            color: var(--text);
            font: inherit;
            font-size: 13px;
        }
        .input:focus, .select:focus, .textarea:focus {
            outline: 2px solid var(--accent-soft);
            border-color: var(--accent);
        }
        .input:disabled { background: var(--bg); color: var(--muted); }
        .error { color: var(--danger); font-size: 12px; }

        .row { display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; }
        .field-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
        }
        @media (max-width: 900px) { .field-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .field-grid.labels { margin-top: 10px; }

        .checks { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 10px; }
        .checks label { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; color: var(--muted); }

        .field-row {
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 10px;
            background: var(--field-bg-soft);
        }
        .field-row-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 999px;
            background: var(--bg);
            color: var(--muted);
            font-size: 11px;
            font-weight: 600;
        }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; }
        .badge.ok { background: var(--ok-soft); color: var(--ok); }
        .badge.bad { background: var(--danger-soft); color: var(--danger); }
        .badge.warn { background: var(--warn-soft); color: #b45309; }
        .badge.where { background: var(--bg); color: var(--muted); text-transform: uppercase; }

        .status-checks .card-body { display: grid; gap: 10px; }
        .check-row { border: 1px solid var(--border); border-radius: 10px; padding: 10px 12px; }
        .check-title { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
        .check-fix { margin-top: 6px; font-size: 12px; }
        .cap-head { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-size: 13px; }
        .cap-list { margin: 0 0 14px; padding-inline-start: 20px; color: var(--muted); font-size: 12px; }

        .flash {
            border: 1px solid var(--flash-border);
            background: var(--flash-bg);
            color: var(--flash-text);
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 13px;
        }
        .flash-error { border-color: var(--danger); background: var(--danger-soft); color: var(--danger); }
        .flash ul { margin: 0; padding-inline-start: 18px; }
        .flash li { margin: 2px 0; }

        .code {
            margin: 0;
            padding: 12px;
            background: var(--code-bg);
            color: var(--code-text);
            border-radius: 8px;
            font-size: 12px;
            line-height: 1.55;
            overflow: auto;
            max-height: 420px;
            white-space: pre;
            direction: ltr;
            text-align: left;
        }
        .code-tall { max-height: 640px; }

        .meta { display: grid; grid-template-columns: 80px 1fr; gap: 6px 12px; margin: 0; font-size: 13px; }
        .meta dt { color: var(--muted); }
        .meta dd { margin: 0; }

        .hint { margin: 10px 0 0; color: var(--muted); font-size: 12px; }

        /* Local template gallery */
        .template-description { margin: 0 0 12px; color: var(--muted); font-size: 13px; }
        .template-fields { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px; }
        .template-fields li { display: inline-flex; align-items: center; gap: 6px; }
        .template-preview { margin-top: 14px; font-size: 12px; color: var(--muted); }
        .template-preview summary { cursor: pointer; margin-bottom: 8px; }

        /* Blueprint key reference panel */
        .key-reference { border: 1px dashed var(--border); border-radius: 8px; padding: 12px; background: var(--field-bg-soft); }
        .key-reference p { margin: 0 0 8px; color: var(--muted); font-size: 12px; }
        .key-chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .key-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 8px;
            border: 1px solid var(--border);
            border-radius: 999px;
            background: var(--surface);
            color: var(--text);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 11px;
            cursor: pointer;
        }
        .key-chip:hover { border-color: var(--accent); background: var(--accent-soft); }
        .key-chip i { color: var(--accent); font-size: 10px; }

        .builder-toast {
            position: fixed;
            inset-block-end: 20px;
            inset-inline-end: 20px;
            z-index: 50;
            padding: 8px 14px;
            border-radius: 8px;
            background: var(--text);
            color: var(--surface);
            font-size: 12px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, .18);
        }

        /* Local Font Awesome icon picker (builder only). */
        .icon-choice {
            display: flex;
            align-items: center;
            gap: 8px;
            width: 100%;
            padding: 8px 10px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            background: var(--field-bg);
            color: var(--text);
            font: inherit;
            text-align: start;
            cursor: pointer;
        }
        .icon-choice:hover { border-color: var(--accent); }
        .icon-choice > i:first-child { color: var(--accent); width: 20px; text-align: center; }
        .icon-choice > span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .icon-choice-caret { color: var(--muted); font-size: 11px; }

        body.icon-modal-open { overflow: hidden; }
        .icon-modal[hidden] { display: none !important; }
        .icon-modal {
            position: fixed;
            inset: 0;
            z-index: 100;
            display: grid;
            place-items: center;
            padding: 16px;
        }
        .icon-modal-backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, .62); }
        .icon-modal-panel {
            position: relative;
            display: flex;
            flex-direction: column;
            width: min(760px, 100%);
            max-height: min(78vh, 720px);
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: 0 24px 70px rgba(0, 0, 0, .35);
            overflow: hidden;
        }
        .icon-modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border);
        }
        .icon-modal-head h2 { margin: 0; font-size: 16px; }
        .icon-modal-tools { padding: 12px 16px 6px; display: grid; gap: 10px; }
        .icon-modal-tools .hint { margin: 0; }
        .icon-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
        .icon-tab {
            border: 1px solid var(--border);
            background: var(--field-bg);
            color: var(--muted);
            border-radius: 999px;
            padding: 5px 12px;
            font: inherit;
            font-size: 12px;
            cursor: pointer;
        }
        .icon-tab.is-active { background: var(--accent-soft); color: var(--text); border-color: var(--accent); }
        .icon-tab span { opacity: .7; }
        .icon-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(88px, 1fr));
            gap: 6px;
            padding: 10px 16px 18px;
            overflow-y: auto;
        }
        .icon-tile {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
            min-width: 0;
            padding: 10px 4px;
            border: 1px solid transparent;
            border-radius: 8px;
            background: var(--field-bg-soft);
            color: var(--text);
            font: inherit;
            font-size: 10px;
            cursor: pointer;
        }
        .icon-tile:hover, .icon-tile:focus { border-color: var(--accent); background: var(--accent-soft); }
        .icon-tile[hidden] { display: none !important; }
        .icon-tile > i { font-size: 19px; color: var(--accent); }
        .icon-tile > span { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .icon-tile[data-mapped="1"] > i::after {
            content: "";
            display: inline-block;
            width: 5px;
            height: 5px;
            margin-inline-start: 3px;
            border-radius: 50%;
            background: var(--ok);
            vertical-align: top;
        }

        @media print {
            @page { margin: 14mm; }

            :root, :root[data-theme="dark"] {
                --bg: #ffffff;
                --surface: #ffffff;
                --border: #cccccc;
                --text: #111111;
                --muted: #555555;
                --field-bg: #ffffff;
                --field-bg-soft: #ffffff;
                --code-bg: #ffffff;
                --code-text: #111111;
                --accent: #111111;
                --accent-soft: #f2f2f2;
            }

            body { background: #ffffff !important; color: #111111 !important; font-size: 11pt; }
            .topbar, .toolbar, .btn, .actions, .flash, .theme-toggle, .key-chip, .builder-toast, .icon-modal { display: none !important; }
            .shell { max-width: none; margin: 0; padding: 0; }
            .page-head { margin-bottom: 10px; }
            .grid, .grid-2, .template-grid { display: block; }
            .card { break-inside: avoid; page-break-inside: avoid; border: 1px solid #cccccc; margin-bottom: 12px; }
            .card-head { border-bottom: 1px solid #cccccc; }
            .code, pre {
                max-height: none !important;
                overflow: visible !important;
                white-space: pre-wrap !important;
                word-break: break-word;
                background: #ffffff !important;
                color: #111111 !important;
                border: 1px solid #cccccc;
            }
            details.template-preview > * { display: block !important; }
            a { color: #111111 !important; text-decoration: none; }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <a class="brand" href="{{ route('craft-builder.modules') }}">
            <i class="fa-solid fa-hat-cowboy-side"></i> CraftPanel <span>Builder</span>
        </a>
        <nav>
            <a href="{{ route('craft-builder.modules') }}" class="{{ request()->routeIs('craft-builder.modules*') ? 'active' : '' }}">
                <i class="fa-solid fa-cubes"></i> Modules
            </a>
            @if (\Illuminate\Support\Facades\Route::has('craft-builder.templates'))
                <a href="{{ route('craft-builder.templates') }}" class="{{ request()->routeIs('craft-builder.templates') ? 'active' : '' }}">
                    <i class="fa-solid fa-file-lines"></i> Templates
                </a>
            @endif
            <a href="{{ route('craft-builder.settings') }}" class="{{ request()->routeIs('craft-builder.settings') ? 'active' : '' }}">
                <i class="fa-solid fa-gear"></i> Project
            </a>
            <a href="{{ route('craft-builder.status') }}" class="{{ request()->routeIs('craft-builder.status') ? 'active' : '' }}">
                <i class="fa-solid fa-circle-check"></i> Status
            </a>
            @if (\Illuminate\Support\Facades\Route::has('craft-builder.backups'))
                <a href="{{ route('craft-builder.backups') }}" class="{{ request()->routeIs('craft-builder.backups') ? 'active' : '' }}">
                    <i class="fa-solid fa-clock-rotate-left"></i> Backups
                </a>
            @endif
        </nav>
        <button
            type="button"
            id="craft-builder-theme-toggle"
            class="btn btn-sm theme-toggle"
            aria-label="Toggle light and dark theme"
            aria-pressed="false"
            title="Toggle light/dark theme"
        >
            <i class="fa-solid fa-moon" data-theme-icon></i>
            <span data-theme-label>Dark mode</span>
        </button>
        <span class="env"><i class="fa-solid fa-house-laptop"></i> local tool · writes YAML</span>
    </header>

    <main class="shell">
        @if (session('craft-builder.flash'))
            <div class="flash">{{ session('craft-builder.flash') }}</div>
        @endif

        {{ $slot }}
    </main>

    <script src="{{ route('craft-builder.assets', ['file' => 'js/builder-editor.js']) }}" defer></script>
    @livewireScripts
</body>
</html>
