<div>
    @php
        $settings = (array) ($report['settings'] ?? []);
        $environment = (array) ($report['environment'] ?? []);
        $published = (array) ($report['published'] ?? []);
        $theme = (array) ($published['theme'] ?? []);
        $vite = (array) ($published['vite'] ?? []);
        $datatables = (array) ($published['datatables'] ?? []);
        $checks = (array) ($report['checks'] ?? []);
        $capabilities = (array) ($report['capabilities'] ?? []);
    @endphp

    <div class="page-head">
        <div>
            <p class="crumb"><a href="{{ route('craft-builder.modules') }}">Modules</a> / Status</p>
            <h1 class="page-title">Status &amp; diagnostics</h1>
            <p class="page-sub">
                Configured in <code>craft.yaml</code> vs. what is generated and published right now.
            </p>
        </div>

        <div class="toolbar">
            <button type="button" class="btn" wire:click="refresh" wire:loading.attr="disabled">
                <i class="fa-solid fa-rotate"></i> Refresh
            </button>
            <a class="btn" href="{{ route('craft-builder.settings') }}">
                <i class="fa-solid fa-gear"></i> Project settings
            </a>
            <a class="btn btn-primary" href="{{ route('craft-builder.modules') }}">
                <i class="fa-solid fa-cubes"></i> Modules
            </a>
        </div>
    </div>

    @if ($error !== '')
        <div class="flash flash-error">{{ $error }}</div>
    @endif

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head">
                <h2><i class="fa-solid fa-sliders"></i> Configured settings</h2>
                <span class="muted">{{ $settings['blueprint'] ?? 'craft.yaml' }}</span>
            </div>
            <div class="card-body">
                <dl class="meta">
                    <dt>Name</dt>
                    <dd>{{ $settings['name'] ?? '—' }}</dd>

                    <dt>Stack</dt>
                    <dd>
                        {{ $settings['stack'] ?? '—' }}
                        <span class="muted">(installed: {{ implode(', ', (array) ($report['installed_stacks'] ?? [])) }})</span>
                    </dd>

                    <dt>Theme</dt>
                    <dd>
                        {{ $settings['theme'] ?? '—' }}
                        <span class="badge {{ ($theme['matches'] ?? false) ? 'ok' : 'warn' }}">
                            active: {{ $theme['detected'] ?? 'unknown' }}
                        </span>
                    </dd>

                    <dt>Locales</dt>
                    <dd>{{ implode(', ', (array) ($settings['locales'] ?? [])) }}</dd>

                    <dt>Default</dt>
                    <dd>{{ $settings['default_locale'] ?? '—' }}</dd>

                    <dt>Tables</dt>
                    <dd>{{ $settings['tables_engine'] ?? 'builtin' }}</dd>

                    <dt>PRO</dt>
                    <dd>
                        {{ ($settings['pro_enabled'] ?? false) ? 'enabled' : 'off' }}
                        @if ($settings['tenancy_enabled'] ?? false)
                            · tenancy on
                        @endif
                    </dd>
                </dl>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2><i class="fa-solid fa-server"></i> Environment</h2>
                <span class="muted">{{ $environment['app_env'] ?? '—' }}</span>
            </div>
            <div class="card-body">
                <dl class="meta">
                    <dt>PHP</dt>
                    <dd>{{ $environment['php'] ?? '—' }}</dd>

                    <dt>Laravel</dt>
                    <dd>{{ $environment['laravel'] ?? '—' }}</dd>

                    <dt>Builder</dt>
                    <dd>
                        {{ ($environment['builder_enabled'] ?? false) ? 'enabled' : 'disabled' }}
                        <code>{{ $environment['builder_url'] ?? '/craft-builder' }}</code>
                    </dd>

                    <dt>Provider</dt>
                    <dd>{{ ($environment['provider_registered'] ?? false) ? 'registered' : 'missing' }}</dd>

                    <dt>Routes</dt>
                    <dd>
                        {{ $environment['route_files'] ?? 0 }} web ·
                        {{ $environment['api_route_files'] ?? 0 }} api
                    </dd>

                    <dt>Storage</dt>
                    <dd>{{ ($published['storage_link'] ?? false) ? 'linked' : 'not linked' }}</dd>
                </dl>
            </div>
        </section>
    </div>

    <section class="card status-checks">
        <div class="card-head">
            <h2><i class="fa-solid fa-circle-check"></i> Checks &amp; conflicts</h2>
            <span class="muted">{{ count($checks) }} check(s)</span>
        </div>
        <div class="card-body">
            @forelse ($checks as $check)
                @php
                    $ok = (bool) ($check['ok'] ?? false);
                    $severity = strval($check['severity'] ?? 'warning');
                    $badge = $ok ? 'ok' : ($severity === 'error' ? 'bad' : 'warn');
                @endphp
                <div class="check-row">
                    <div>
                        <div class="check-title">
                            <span class="badge {{ $badge }}">{{ $ok ? 'ok' : $severity }}</span>
                            {{ $check['label'] ?? '' }}
                            <span class="badge where">{{ strtoupper(strval($check['where'] ?? 'terminal')) }}</span>
                        </div>
                        <div class="muted">
                            expected: <code>{{ $check['expected'] ?? '—' }}</code>
                            · actual: <code>{{ $check['actual'] ?? '—' }}</code>
                        </div>
                        @if (! empty($check['note']))
                            <div class="muted">{{ $check['note'] }}</div>
                        @endif
                        @if (! $ok && ! empty($check['fix']))
                            <div class="check-fix"><code>{{ $check['fix'] }}</code></div>
                        @endif
                    </div>
                </div>
            @empty
                <p class="empty">No checks available. Fix the blueprint error above, then refresh.</p>
            @endforelse
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head">
                <h2><i class="fa-solid fa-palette"></i> Published assets</h2>
            </div>
            <div class="card-body">
                <dl class="meta">
                    <dt>Theme</dt>
                    <dd>{{ $theme['detected'] ?? 'unknown' }}</dd>

                    <dt>Files</dt>
                    <dd>
                        @php
                            $files = array_filter([
                                ($theme['files']['layout'] ?? false) ? 'layout' : null,
                                ($theme['files']['css'] ?? false) ? 'css' : null,
                                ($theme['files']['js'] ?? false) ? 'js' : null,
                            ]);
                        @endphp
                        {{ $files === [] ? 'none' : implode(', ', $files) }}
                    </dd>

                    <dt>Vite</dt>
                    <dd>
                        {{ $vite['config'] ?? 'no vite.config.*' }} ·
                        CSS {{ ($vite['css_input'] ?? false) ? 'ok' : 'missing' }} ·
                        JS {{ ($vite['js_input'] ?? false) ? 'ok' : 'missing' }}
                    </dd>

                    <dt>AdminLTE</dt>
                    <dd>{{ ($published['assets']['adminlte4'] ?? false) ? 'assets present' : 'not published' }}</dd>

                    <dt>DataTables</dt>
                    <dd>
                        {{ ($datatables['enabled'] ?? false) ? 'enabled' : 'built-in' }}
                        @if ($datatables['ignored'] ?? false)
                            · ignored by API
                        @endif
                        · partial {{ ($datatables['partial'] ?? false) ? 'ok' : 'missing' }}
                        · assets {{ ($datatables['js'] ?? false) && ($datatables['css'] ?? false) ? 'ok' : 'missing' }}
                    </dd>
                </dl>

                @if (! empty($theme['evidence']))
                    <p class="hint">{{ implode(' · ', array_map('strval', (array) $theme['evidence'])) }}</p>
                @endif
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2><i class="fa-solid fa-list-check"></i> Where fixes happen</h2>
            </div>
            <div class="card-body">
                @foreach ($capabilities as $group)
                    <p class="cap-head">
                        <span class="badge {{ $group['where'] === 'ui' ? 'ok' : ($group['where'] === 'terminal' ? 'bad' : 'warn') }}">
                            {{ strtoupper(strval($group['where'])) }}
                        </span>
                        <strong>{{ $group['label'] ?? '' }}</strong>
                    </p>
                    <ul class="cap-list">
                        @foreach ((array) ($group['actions'] ?? []) as $action)
                            <li>{{ $action }}</li>
                        @endforeach
                    </ul>
                @endforeach

                <p class="hint">
                    Read the full scenarios in <code>docs/ar/README.md</code> / <code>docs/en/README.md</code>, section 19.
                </p>
            </div>
        </section>
    </div>
</div>
