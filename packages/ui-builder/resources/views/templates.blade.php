<div>
    <div class="page-head">
        <div>
            <p class="crumb"><a href="{{ route('craft-builder.modules') }}">Modules</a> / Templates</p>
            <h1 class="page-title">Local templates</h1>
            <p class="page-sub">
                Bundled blueprints from the builder package · no network, no install step
            </p>
        </div>

        <div class="toolbar">
            <a class="btn" href="{{ route('craft-builder.modules') }}">
                <i class="fa-solid fa-arrow-left"></i> Back to modules
            </a>
        </div>
    </div>

    @if ($flash !== '')
        <div class="flash">{{ $flash }}</div>
    @endif

    <p class="hint" style="margin-top: 0;">
        Importing writes a new blueprint to <code>craft/modules/{name}.yaml</code>. Existing modules are never
        overwritten — rename the module first if you want to replace one.
    </p>

    <div class="grid template-grid">
        @forelse ($templates as $template)
            <section class="card" wire:key="template-{{ $template['slug'] }}">
                <div class="card-head">
                    <h2><i class="fa-solid fa-file-lines"></i> {{ $template['title'] }}</h2>
                    <span class="pill">{{ $template['slug'] }}</span>
                </div>
                <div class="card-body">
                    <p class="template-description">{{ $template['description'] }}</p>

                    <dl class="meta">
                        <dt>Module</dt>
                        <dd><code>{{ $template['module'] }}</code></dd>
                        <dt>Writes</dt>
                        <dd><code>{{ $template['writes'] }}</code></dd>
                    </dl>

                    <div class="divider"></div>

                    <div class="muted" style="margin-bottom: 6px;">Fields preview</div>
                    <ul class="template-fields">
                        @forelse ($template['fields'] as $field)
                            <li>
                                <code>{{ $field['name'] }}</code>
                                <span class="pill">{{ $field['type'] }}</span>
                            </li>
                        @empty
                            <li class="muted">No fields declared.</li>
                        @endforelse
                    </ul>

                    <details class="template-preview">
                        <summary>Preview YAML</summary>
                        <pre class="code">{{ $template['preview'] }}</pre>
                    </details>

                    <div class="toolbar" style="margin-top: 14px;">
                        <button
                            type="button"
                            class="btn btn-primary"
                            wire:click="use('{{ $template['slug'] }}')"
                            wire:confirm="Create {{ $template['module'] }} from the {{ $template['slug'] }} template?"
                            wire:loading.attr="disabled"
                        >
                            <i class="fa-solid fa-file-import"></i> Use template
                        </button>
                    </div>
                </div>
            </section>
        @empty
            <section class="card">
                <div class="card-body"><p class="empty">No local templates were found.</p></div>
            </section>
        @endforelse
    </div>
</div>
