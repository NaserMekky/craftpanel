<div>
    <div class="page-head">
        <div>
            <p class="crumb"><a href="{{ route('craft-builder.modules') }}">Modules</a> / Project</p>
            <h1 class="page-title">Project settings</h1>
            <p class="page-sub">Written to <code>craft.yaml</code></p>
        </div>
    </div>

    @if ($flash !== '')
        <div class="flash">{{ $flash }}</div>
    @endif

    <section class="card" style="max-width: 720px;">
        <div class="card-head"><h2>craft.yaml</h2></div>
        <div class="card-body">
            <form wire:submit="save">
                <div class="field-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                    <div class="field">
                        <label for="project-name">Project name</label>
                        <input id="project-name" class="input" type="text" wire:model="project.name">
                        @error('project.name') <span class="error">{{ $message }}</span> @enderror
                    </div>

                    <div class="field">
                        <label for="project-stack">Stack</label>
                        <select id="project-stack" class="select" wire:model="project.stack">
                            @foreach ($stacks as $stack)
                                <option value="{{ $stack }}">{{ $stack }}</option>
                            @endforeach
                        </select>
                        @error('project.stack') <span class="error">{{ $message }}</span> @enderror
                    </div>

                    <div class="field">
                        <label for="project-theme">Theme</label>
                        <input id="project-theme" class="input" type="text" wire:model="project.theme" placeholder="asil">
                        @error('project.theme') <span class="error">{{ $message }}</span> @enderror
                    </div>

                    <div class="field">
                        <label for="project-locales">Locales (comma separated)</label>
                        <input id="project-locales" class="input" type="text" wire:model="project.locales" placeholder="en, ar">
                        @error('project.locales') <span class="error">{{ $message }}</span> @enderror
                    </div>

                    <div class="field">
                        <label for="project-default-locale">Default locale</label>
                        <input id="project-default-locale" class="input" type="text" wire:model="project.default_locale" placeholder="en">
                        @error('project.default_locale') <span class="error">{{ $message }}</span> @enderror
                    </div>

                    <div class="field">
                        <label for="project-tables-engine">Table engine</label>
                        <select id="project-tables-engine" class="select" wire:model="project.tables_engine">
                            <option value="builtin">Built-in (no dependencies)</option>
                            <option value="datatables">DataTables (local bundle)</option>
                        </select>
                        @error('project.tables_engine') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="divider"></div>

                <div class="toolbar">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Save settings</button>
                    <a class="btn" href="{{ route('craft-builder.modules') }}">Back to modules</a>
                </div>
            </form>
        </div>
    </section>

    <p class="hint">
        Changing the stack or theme affects future generation and installs — run
        <code>php artisan craft:install --stack=… --theme=… --force</code> to publish a new theme.
        Choosing DataTables copies a local MIT bundle into
        <code>public/vendor/craft/datatables/</code> on the next generate; the API stack ignores it.
    </p>
</div>
