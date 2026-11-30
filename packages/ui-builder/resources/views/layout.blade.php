<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CraftPanel Builder</title>
    <link rel="stylesheet" href="{{ route('craft-builder.assets', 'css/all.min.css') }}">
    @livewireStyles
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

        .brand { font-weight: 700; font-size: 15px; color: var(--text); letter-spacing: -0.01em; }
        .brand span { color: var(--accent); }
        .topbar nav { display: flex; gap: 4px; }
        .topbar nav a {
            padding: 6px 10px;
            border-radius: 6px;
            color: var(--muted);
            font-weight: 500;
        }
        .topbar nav a:hover { background: var(--bg); text-decoration: none; }
        .topbar nav a.active { background: var(--accent-soft); color: var(--accent); }
        .env { margin-left: auto; color: var(--muted); font-size: 12px; }
        .btn i, .topbar nav a i, .card-head h2 i { color: var(--accent); }
        .btn-danger i { color: var(--danger); }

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
        .btn-primary:hover { background: #4338ca; }
        .btn-danger { color: var(--danger); border-color: #fecaca; background: #fff; }
        .btn-danger:hover { background: #fef2f2; }
        .btn-sm { padding: 4px 9px; font-size: 12px; }

        .field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
        .field.grow { flex: 1; }
        .label, .field > label { font-size: 12px; font-weight: 600; color: var(--muted); }
        .input, .select, .textarea {
            width: 100%;
            padding: 7px 10px;
            border: 1px solid var(--border);
            border-radius: 7px;
            background: #fff;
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
            background: #fcfcfd;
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
        .badge.ok { background: #ecfdf5; color: var(--ok); }
        .badge.bad { background: #fef2f2; color: var(--danger); }
        .badge.warn { background: #fffbeb; color: #b45309; }
        .badge.where { background: var(--bg); color: var(--muted); text-transform: uppercase; }

        .status-checks .card-body { display: grid; gap: 10px; }
        .check-row { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; }
        .check-title { display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; }
        .check-fix { margin-top: 6px; font-size: 12px; }
        .cap-head { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-size: 13px; }
        .cap-list { margin: 0 0 14px; padding-left: 20px; color: var(--muted); font-size: 12px; }

        .flash {
            border: 1px solid #c7d2fe;
            background: var(--accent-soft);
            color: #3730a3;
            border-radius: 8px;
            padding: 10px 14px;
            margin-bottom: 16px;
            font-size: 13px;
        }
        .flash-error { border-color: #fecaca; background: #fef2f2; color: #991b1b; }
        .flash ul { margin: 0; padding-left: 18px; }
        .flash li { margin: 2px 0; }

        .code {
            margin: 0;
            padding: 12px;
            background: #0f172a;
            color: #e2e8f0;
            border-radius: 8px;
            font-size: 12px;
            line-height: 1.55;
            overflow: auto;
            max-height: 420px;
            white-space: pre;
        }
        .code-tall { max-height: 640px; }

        .meta { display: grid; grid-template-columns: 80px 1fr; gap: 6px 12px; margin: 0; font-size: 13px; }
        .meta dt { color: var(--muted); }
        .meta dd { margin: 0; }

        .hint { margin: 10px 0 0; color: var(--muted); font-size: 12px; }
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
            <a href="{{ route('craft-builder.settings') }}" class="{{ request()->routeIs('craft-builder.settings') ? 'active' : '' }}">
                <i class="fa-solid fa-gear"></i> Project
            </a>
            <a href="{{ route('craft-builder.status') }}" class="{{ request()->routeIs('craft-builder.status') ? 'active' : '' }}">
                <i class="fa-solid fa-circle-check"></i> Status
            </a>
        </nav>
        <span class="env"><i class="fa-solid fa-house-laptop"></i> local tool · writes YAML</span>
    </header>

    <main class="shell">
        @if (session('craft-builder.flash'))
            <div class="flash">{{ session('craft-builder.flash') }}</div>
        @endif

        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
