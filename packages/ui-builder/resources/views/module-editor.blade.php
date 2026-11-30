<div>
    <div class="page-head">
        <div>
            <p class="crumb">
                <a href="{{ route('craft-builder.modules') }}">Modules</a> /
                {{ $module['module'] !== '' ? $module['module'] : 'Untitled' }}
            </p>
            <h1 class="page-title">{{ $module['module'] !== '' ? $module['module'] : 'Untitled module' }}</h1>
            <p class="page-sub">
                {{ $file !== null ? str_replace(base_path().DIRECTORY_SEPARATOR, '', $file) : 'Not saved yet' }}
            </p>
        </div>

        <div class="toolbar">
            <button
                type="button"
                class="btn"
                wire:click="reload"
                wire:confirm="Discard unsaved changes and reload from disk?"
            >
                <i class="fa-solid fa-rotate-left"></i> Reload
            </button>
            <button type="button" class="btn" wire:click="save" wire:loading.attr="disabled">
                <i class="fa-solid fa-floppy-disk"></i> Save
            </button>
            <button type="button" class="btn btn-primary" wire:click="saveAndGenerate" wire:loading.attr="disabled">
                <i class="fa-solid fa-bolt"></i> Save &amp; generate
            </button>
            <button
                type="button"
                class="btn btn-danger"
                wire:click="delete"
                wire:confirm="Delete this module, its generated files, permissions and database table?"
            >
                <i class="fa-solid fa-trash"></i> Delete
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

    @if ($output !== '')
        <div class="card">
            <div class="card-head"><h2>Generator output</h2></div>
            <div class="card-body"><pre class="code">{{ $output }}</pre></div>
        </div>
    @endif

    <div class="grid grid-2">
        <div>
            <section class="card">
                <div class="card-head">
                    <h2><i class="fa-solid fa-sliders"></i> Module</h2>
                    <span class="muted">YAML keys at the top level</span>
                </div>
                <div class="card-body">
                    <div class="field-grid">
                        <div class="field">
                            <label>Name</label>
                            <input
                                class="input"
                                type="text"
                                wire:model="module.module"
                            >
                            <span class="muted">
                                {{ $original !== null ? 'Renaming moves the YAML file and regenerates under the new name.' : 'StudlyCase singular, e.g. Project' }}
                            </span>
                        </div>

                        <div class="field">
                            <label>Table (optional)</label>
                            <input class="input" type="text" wire:model="module.table" placeholder="projects">
                        </div>

                        @foreach ($locales as $locale)
                            <div class="field">
                                <label>Singular label ({{ $locale }})</label>
                                <input
                                    class="input"
                                    type="text"
                                    wire:model="module.label.{{ $locale }}"
                                    placeholder="{{ $locale === 'ar' ? 'مشروع' : 'project' }}"
                                >
                                <span class="muted">Used in “Add …” / “Edit …” headings.</span>
                            </div>
                        @endforeach

                        <div class="field">
                            <label>Permissions</label>
                            <div class="checks" style="margin-top: 0;">
                                @foreach ($permissions as $permission)
                                    <label>
                                        <input type="checkbox" value="{{ $permission }}" wire:model="module.permissions">
                                        {{ $permission }}
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="field">
                            <label>Behaviour</label>
                            <div class="checks" style="margin-top: 0;">
                                <label>
                                    <input type="checkbox" wire:model.live="module.softDeletes">
                                    softDeletes
                                </label>
                                <label>
                                    <input type="checkbox" wire:model="module.timestamps">
                                    timestamps
                                </label>
                            </div>
                        </div>
                    </div>

                    <p class="hint">
                        Enabling <strong>softDeletes</strong> adds the <code>restore</code> permission automatically.
                    </p>
                </div>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2><i class="fa-solid fa-bars"></i> Navigation</h2>
                    <span class="muted">Icons and parent/child sidebar groups</span>
                </div>
                <div class="card-body">
                    <div class="field-grid">
                        <div class="field">
                            <label>Parent group</label>
                            <select class="select" wire:model.live="module.navigation.parent">
                                <option value="">Top level</option>
                                @foreach ($parents as $parent)
                                    <option value="{{ $parent }}">{{ $parent }}</option>
                                @endforeach
                                @if (! in_array(($module['navigation']['parent'] ?? ''), $parents, true) && ($module['navigation']['parent'] ?? '') !== '')
                                    <option value="{{ $module['navigation']['parent'] }}">{{ $module['navigation']['parent'] }}</option>
                                @endif
                                <option value="__new">New parent…</option>
                            </select>
                        </div>

                        @if (($module['navigation']['parent'] ?? '') === '__new')
                            <div class="field">
                                <label>New parent name</label>
                                <div style="display: flex; gap: .5rem;">
                                    <input class="input" type="text" wire:model="newParent" placeholder="e.g. Work">
                                    <button type="button" class="btn" wire:click="useNewParent">
                                        <i class="fa-solid fa-check"></i> Use
                                    </button>
                                </div>
                            </div>
                        @endif

                        @php
                            $moduleFa = (string) ($module['navigation']['fa_icon'] ?? '');
                            $parentFa = (string) ($module['navigation']['parent_fa_icon'] ?? '');
                        @endphp

                        <div class="field">
                            <label>Module icon</label>
                            <button type="button" class="icon-choice" data-icon-open="icon">
                                <i class="{{ CraftPanel\Builder\Support\BuilderIcons::classes((string) ($module['navigation']['icon'] ?? ''), $moduleFa !== '' ? $moduleFa : null) }}"></i>
                                <span>{{ $moduleFa !== '' ? $moduleFa : (($module['navigation']['icon'] ?? '') !== '' ? $module['navigation']['icon'] : 'Default (folder)') }}</span>
                                <i class="fa-solid fa-chevron-down icon-choice-caret"></i>
                            </button>
                            @if ($moduleFa !== '' || ($module['navigation']['icon'] ?? '') !== '')
                                <button type="button" class="btn btn-sm" wire:click="clearIcon('icon')">
                                    <i class="fa-solid fa-xmark"></i> Clear
                                </button>
                            @endif
                        </div>

                        <div class="field">
                            <label>Parent icon</label>
                            <button type="button" class="icon-choice" data-icon-open="parent_icon">
                                <i class="{{ CraftPanel\Builder\Support\BuilderIcons::classes((string) ($module['navigation']['parent_icon'] ?? ''), $parentFa !== '' ? $parentFa : null) }}"></i>
                                <span>{{ $parentFa !== '' ? $parentFa : (($module['navigation']['parent_icon'] ?? '') !== '' ? $module['navigation']['parent_icon'] : 'Default (folder)') }}</span>
                                <i class="fa-solid fa-chevron-down icon-choice-caret"></i>
                            </button>
                            @if ($parentFa !== '' || ($module['navigation']['parent_icon'] ?? '') !== '')
                                <button type="button" class="btn btn-sm" wire:click="clearIcon('parent_icon')">
                                    <i class="fa-solid fa-xmark"></i> Clear
                                </button>
                            @endif
                        </div>

                        <div class="field">
                            <label>Order</label>
                            <input class="input" type="number" wire:model="module.navigation.order" placeholder="10">
                        </div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2><i class="fa-solid fa-table-columns"></i> Fields</h2>
                    <span class="muted">{{ count($module['fields']) }} column(s)</span>
                </div>
                <div class="card-body">
                    @foreach ($module['fields'] as $index => $field)
                        <div class="field-row" wire:key="field-{{ $index }}">
                            <div class="field-row-head">
                                <span class="pill">#{{ $index + 1 }}</span>
                                <div class="actions">
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        wire:click="moveField({{ $index }}, -1)"
                                        @disabled($index === 0)
                                    ><i class="fa-solid fa-arrow-up"></i></button>
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        wire:click="moveField({{ $index }}, 1)"
                                        @disabled($index === count($module['fields']) - 1)
                                    ><i class="fa-solid fa-arrow-down"></i></button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-danger"
                                        wire:click="removeField({{ $index }})"
                                        wire:confirm="Remove this field from the blueprint?"
                                    ><i class="fa-solid fa-trash"></i> Remove</button>
                                </div>
                            </div>

                            <div class="field-grid">
                                <div class="field">
                                    <label>Name</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.name" placeholder="name">
                                </div>

                                <div class="field">
                                    <label>Type</label>
                                    <select class="select" wire:model.live="module.fields.{{ $index }}.type">
                                        @foreach ($types as $type)
                                            <option value="{{ $type }}">{{ $type }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="field">
                                    <label>Rules</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.rules" placeholder="required, max:120">
                                </div>

                                <div class="field">
                                    <label>Column span</label>
                                    <select class="select" wire:model="module.fields.{{ $index }}.colSpan">
                                        <option value="4">4 / 12</option>
                                        <option value="6">6 / 12</option>
                                        <option value="12">12 / 12</option>
                                    </select>
                                </div>

                                <div class="field">
                                    <label>Options (enum/select)</label>
                                    <input
                                        class="input"
                                        type="text"
                                        wire:model="module.fields.{{ $index }}.options"
                                        placeholder="draft, active, done"
                                        @if (! in_array($field['type'], ['enum', 'select'], true)) disabled @endif
                                    >
                                </div>

                                <div class="field">
                                    <label>Default</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.default" placeholder="optional">
                                </div>

                                <div class="field">
                                    <label>Length</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.length" placeholder="255">
                                </div>

                                <div class="field">
                                    <label>Precision / scale</label>
                                    <div class="row" style="gap: 6px; flex-wrap: nowrap;">
                                        <input class="input" type="text" wire:model="module.fields.{{ $index }}.precision" placeholder="12">
                                        <input class="input" type="text" wire:model="module.fields.{{ $index }}.scale" placeholder="2">
                                    </div>
                                </div>

                                <div class="field">
                                    <label>Help text</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.help" placeholder="shown below the input">
                                </div>

                                <div class="field">
                                    <label>Placeholder</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.placeholder" placeholder="optional">
                                </div>

                                <div class="field">
                                    <label>Textarea rows</label>
                                    <input class="input" type="text" wire:model="module.fields.{{ $index }}.rows" placeholder="5">
                                </div>
                            </div>

                            <div class="checks">
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.nullable"> nullable</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.unique"> unique</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.translatable"> translatable</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.multiple"> multiple (media)</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.show"> show in table</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.searchable"> searchable</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.sortable"> sortable</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.badge"> badge</label>
                                <label><input type="checkbox" wire:model="module.fields.{{ $index }}.filter"> filter</label>
                            </div>

                            <div class="field-grid labels">
                                @foreach ($locales as $locale)
                                    <div class="field">
                                        <label>Label ({{ $locale }})</label>
                                        <input class="input" type="text" wire:model="module.fields.{{ $index }}.labels.{{ $locale }}">
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <button type="button" class="btn" wire:click="addField">
                        <i class="fa-solid fa-plus"></i> Add field
                    </button>
                </div>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2><i class="fa-solid fa-link"></i> Relations</h2>
                    <span class="muted">{{ count($module['relations']) }} relation(s)</span>
                </div>
                <div class="card-body">
                    @forelse ($module['relations'] as $index => $relation)
                        <div class="field-row" wire:key="relation-{{ $index }}">
                            <div class="field-row-head">
                                <span class="pill">{{ $relation['type'] }}</span>
                                <div class="actions">
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        wire:click="moveRelation({{ $index }}, -1)"
                                        @disabled($index === 0)
                                    ><i class="fa-solid fa-arrow-up"></i></button>
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        wire:click="moveRelation({{ $index }}, 1)"
                                        @disabled($index === count($module['relations']) - 1)
                                    ><i class="fa-solid fa-arrow-down"></i></button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-danger"
                                        wire:click="removeRelation({{ $index }})"
                                        wire:confirm="Remove this relation from the blueprint?"
                                    ><i class="fa-solid fa-trash"></i> Remove</button>
                                </div>
                            </div>

                            <div class="field-grid">
                                <div class="field">
                                    <label>Type</label>
                                    <select class="select" wire:model.live="module.relations.{{ $index }}.type">
                                        @foreach ($relationTypes as $type)
                                            <option value="{{ $type }}">{{ $type }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                @if ($relation['type'] !== 'morphTo')
                                    <div class="field">
                                        <label>Related module</label>
                                        <select class="select" wire:model="module.relations.{{ $index }}.related">
                                            <option value="">—</option>
                                            @foreach ($modules as $related)
                                                <option value="{{ $related }}">{{ $related }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    @if (in_array($relation['type'], ['belongsTo', 'belongsToMany', 'morphToMany', 'morphedByMany'], true))
                                        <div class="field">
                                            <label>Display field</label>
                                            <input class="input" type="text" wire:model="module.relations.{{ $index }}.display" placeholder="name">
                                        </div>
                                    @endif

                                    <div class="field">
                                        <label>Foreign key (optional)</label>
                                        <input class="input" type="text" wire:model="module.relations.{{ $index }}.foreignKey" placeholder="client_id">
                                    </div>

                                    @if ($relation['type'] === 'belongsTo')
                                        <div class="field">
                                            <label>Quick add</label>
                                            <div class="checks" style="margin-top: 0;">
                                                <label>
                                                    <input type="checkbox" wire:model="module.relations.{{ $index }}.quickCreate">
                                                    Show a + button to create the related record
                                                </label>
                                            </div>
                                        </div>
                                    @endif
                                @endif

                                @if (in_array($relation['type'], ['morphTo', 'morphOne', 'morphMany', 'morphToMany', 'morphedByMany'], true))
                                    <div class="field">
                                        <label>Morph name</label>
                                        <input class="input" type="text" wire:model="module.relations.{{ $index }}.name" placeholder="commentable">
                                    </div>
                                @endif

                                @if (in_array($relation['type'], ['hasOneThrough', 'hasManyThrough'], true))
                                    <div class="field">
                                        <label>Through module</label>
                                        <select class="select" wire:model="module.relations.{{ $index }}.through">
                                            <option value="">—</option>
                                            @foreach ($modules as $through)
                                                <option value="{{ $through }}">{{ $through }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif

                                <div class="field">
                                    <label>On delete</label>
                                    <select class="select" wire:model="module.relations.{{ $index }}.onDelete">
                                        <option value="">—</option>
                                        <option value="cascade">cascade</option>
                                        <option value="restrict">restrict</option>
                                        <option value="set null">set null</option>
                                    </select>
                                </div>
                            </div>

                            @if (in_array($relation['type'], ['belongsToMany', 'morphToMany', 'morphedByMany'], true))
                                <div class="divider"></div>
                                <div class="muted" style="margin-bottom: 8px;">Pivot columns</div>

                                @foreach ($relation['pivot'] as $pivotIndex => $pivot)
                                    <div class="row" style="margin-bottom: 8px;" wire:key="pivot-{{ $index }}-{{ $pivotIndex }}">
                                        <div class="field grow">
                                            <input class="input" type="text" wire:model="module.relations.{{ $index }}.pivot.{{ $pivotIndex }}.name" placeholder="note">
                                        </div>
                                        <div class="field" style="width: 160px;">
                                            <input class="input" type="text" wire:model="module.relations.{{ $index }}.pivot.{{ $pivotIndex }}.type" placeholder="string">
                                        </div>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-danger"
                                            wire:click="removePivotField({{ $index }}, {{ $pivotIndex }})"
                                        ><i class="fa-solid fa-trash"></i> Remove</button>
                                    </div>
                                @endforeach

                                <button type="button" class="btn btn-sm" wire:click="addPivotField({{ $index }})">
                                    <i class="fa-solid fa-plus"></i> Add pivot column
                                </button>
                            @endif
                        </div>
                    @empty
                        <p class="empty">No relations yet.</p>
                    @endforelse

                    <button type="button" class="btn" wire:click="addRelation">
                        <i class="fa-solid fa-plus"></i> Add relation
                    </button>
                </div>
            </section>
        </div>

        <div>
            <section class="card">
                <div class="card-head">
                    <h2><i class="fa-solid fa-file-code"></i> YAML preview</h2>
                    <span class="muted">what Save writes</span>
                </div>
                <div class="card-body">
                    <pre class="code code-tall">{{ $preview }}</pre>
                    <p class="hint">
                        The blueprint files stay the source of truth. Saving rewrites this file in the
                        canonical hand-written style — comments are not preserved.
                    </p>
                </div>
            </section>

            @php
                $keySnippets = [
                    'module: Project',
                    'table: projects',
                    'softDeletes: true',
                    'permissions: [view, create, update, delete]',
                    'navigation: {parent: Work, icon: folder, order: 10}',
                    '  - name: name',
                    '    type: string',
                    '    rules: [required, max:120]',
                    '    list: {show: true, searchable: true, sortable: true}',
                    '    form: {colSpan: 6, placeholder: Name}',
                    '  - type: belongsTo',
                    '    related: Client',
                    '    display: name',
                ];

                $keyOptions = [
                    'module', 'table', 'model', 'softDeletes', 'timestamps', 'permissions',
                    'navigation', 'label', 'fields', 'relations', 'name', 'type', 'rules',
                    'options', 'default', 'nullable', 'unique', 'translatable', 'list',
                    'form', 'show', 'searchable', 'sortable', 'badge', 'filter', 'colSpan',
                ];
            @endphp

            <section class="card">
                <div class="card-head">
                    <h2><i class="fa-solid fa-book"></i> Blueprint key reference</h2>
                    <span class="muted">click to copy</span>
                </div>
                <div class="card-body">
                    <div class="key-reference">
                        <p>Keys accepted by the local Validator. Click a chip to copy a snippet.</p>
                        <div class="key-chips">
                            @foreach ($keySnippets as $snippet)
                                <button
                                    type="button"
                                    class="key-chip"
                                    data-copy="{{ $snippet }}"
                                    title="Copy {{ trim($snippet) }}"
                                ><i class="fa-solid fa-copy"></i><code>{{ $snippet }}</code></button>
                            @endforeach
                        </div>
                        <datalist id="craft-blueprint-keys">
                            @foreach ($keyOptions as $option)
                                <option value="{{ $option }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <p class="hint">
                        Validation runs on save: invalid keys, field types or relation targets are reported and the
                        YAML file is left untouched.
                    </p>
                </div>
            </section>

            <section class="card">
                <div class="card-head"><h2><i class="fa-solid fa-circle-check"></i> After saving</h2></div>
                <div class="card-body">
                    <p class="muted" style="margin-top: 0;">
                        <code>Save</code> only writes the YAML. <code>Save &amp; generate</code> also runs
                        <code>php artisan craft:generate {module}</code>.
                    </p>
                    <pre class="code">php artisan craft:validate
php artisan craft:diff
php artisan craft:generate
php artisan migrate</pre>
                </div>
            </section>
        </div>
    </div>

    @include('craft-builder::partials.icon-picker')
</div>
