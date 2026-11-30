<div>
    <div class="page-head">
        <div>
            <h1 class="page-title">Blueprints</h1>
            <p class="page-sub">
                {{ count($modules) }} module(s) · {{ implode(' / ', $locales) }} · files under
                <code>craft/modules/</code>
            </p>
        </div>

        <div class="toolbar">
            <button type="button" class="btn" wire:click="validateBlueprints" wire:loading.attr="disabled">
                <i class="fa-solid fa-check-to-slot"></i> Validate
            </button>
            <button type="button" class="btn btn-primary" wire:click="generate" wire:loading.attr="disabled">
                <i class="fa-solid fa-bolt"></i> Generate panel
            </button>
            <button
                type="button"
                class="btn"
                wire:click="syncDatabase"
                wire:confirm="Rebuild Craft tables from the blueprints? Common rows are preserved."
                wire:loading.attr="disabled"
            >
                <i class="fa-solid fa-database"></i> Sync database
            </button>
        </div>
    </div>

    @if ($flash !== '')
        <div class="flash">{{ $flash }}</div>
    @endif

    @if ($blueprintErrors !== [])
        <div class="flash flash-error">
            <ul>
                @foreach ($blueprintErrors as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head">
                <h2>Modules</h2>
                <span class="muted">{{ count($modules) }} blueprint(s)</span>
            </div>
            <div class="card-body">
                @forelse ($modules as $key => $module)
                    <div class="module-row" wire:key="module-{{ $key }}">
                        <div>
                            @php
                                $navIcon = (string) ($module['navigation']['icon'] ?? '');
                                $navFa = (string) ($module['navigation']['fa_icon'] ?? '');
                            @endphp
                            <a class="module-name" href="{{ route('craft-builder.modules.edit', \Illuminate\Support\Str::snake($key)) }}">
                                @if ($navIcon !== '' || $navFa !== '')
                                    <i class="{{ CraftPanel\Builder\Support\BuilderIcons::classes($navIcon, $navFa !== '' ? $navFa : null) }}" style="margin-inline-end:6px;color:var(--accent)"></i>
                                @endif
                                {{ $module['module'] ?? $key }}
                            </a>
                            <div class="muted">
                                {{ count($module['fields'] ?? []) }} field(s) ·
                                {{ count($module['relations'] ?? []) }} relation(s)
                                @if (! empty($module['softDeletes']))
                                    · soft deletes
                                @endif
                            </div>
                        </div>

                        <div class="actions">
                            <a class="btn btn-sm" href="{{ route('craft-builder.modules.edit', \Illuminate\Support\Str::snake($key)) }}">
                                <i class="fa-solid fa-pen"></i> Edit
                            </a>
                            <button
                                type="button"
                                class="btn btn-sm btn-danger"
                                wire:click="delete('{{ $key }}')"
                                wire:confirm="Delete the {{ $key }} blueprint, generated files, sidebar link, permissions and database table?"
                            >
                                <i class="fa-solid fa-trash"></i> Delete
                            </button>
                        </div>
                    </div>
                @empty
                    <p class="empty">No modules yet — create your first one on the right.</p>
                @endforelse
            </div>
        </section>

        <div>
            <section class="card">
                <div class="card-head">
                    <h2>New module</h2>
                </div>
                <div class="card-body">
                    <form wire:submit="create" class="row">
                        <div class="field grow">
                            <label for="new-module">Module name</label>
                            <input
                                id="new-module"
                                class="input"
                                type="text"
                                wire:model="newModule"
                                placeholder="Project"
                                autocomplete="off"
                            >
                            @error('newModule')
                                <span class="error">{{ $message }}</span>
                            @enderror
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Create</button>
                        @if (\Illuminate\Support\Facades\Route::has('craft-builder.templates'))
                            <a class="btn" href="{{ route('craft-builder.templates') }}">
                                <i class="fa-solid fa-file-lines"></i> Templates
                            </a>
                        @endif
                    </form>
                    <p class="hint">
                        Creates <code>craft/modules/{module}.yaml</code> with one starter field, then opens the editor.
                        Or start from a bundled local template — imports never overwrite existing modules.
                    </p>
                </div>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Project</h2>
                    <span class="actions">
                        <a class="btn btn-sm" href="{{ route('craft-builder.status') }}">Status</a>
                        <a class="btn btn-sm" href="{{ route('craft-builder.settings') }}">Edit</a>
                    </span>
                </div>
                <div class="card-body">
                    <dl class="meta">
                        <dt>Name</dt>
                        <dd>{{ $project['name'] ?? '—' }}</dd>
                        <dt>Stack</dt>
                        <dd>{{ $project['stack'] ?? '—' }}</dd>
                        <dt>Theme</dt>
                        <dd>{{ $project['theme'] ?? '—' }}</dd>
                        <dt>Locales</dt>
                        <dd>{{ implode(', ', $locales) }}</dd>
                    </dl>
                </div>
            </section>

            @if ($output !== '')
                <section class="card">
                    <div class="card-head">
                        <h2>Generator output</h2>
                        <span class="badge {{ $generated ? 'ok' : 'bad' }}">
                            {{ $generated ? 'success' : 'conflicts' }}
                        </span>
                    </div>
                    <div class="card-body">
                        <pre class="code">{{ $output }}</pre>
                    </div>
                </section>
            @endif
        </div>
    </div>
</div>
