<?php

namespace CraftPanel\Builder\Livewire;

use CraftPanel\Audit\AuditLog;
use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Builder\Blueprint\ModuleDraft;
use CraftPanel\Builder\Blueprint\YamlWriter;
use CraftPanel\Builder\Support\BuilderIcons;
use CraftPanel\Builder\Support\FontAwesomeCatalog;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Support\Icons;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

#[Layout('craft-builder::layout')]
class ModuleEditor extends Component
{
    public ?string $original = null;

    /** @var array<string, mixed> */
    public array $module = [];

    public string $flash = '';

    public string $output = '';

    public string $newParent = '';

    /** @var list<string> */
    public array $blueprintErrors = [];

    public function mount(?string $name, BlueprintRepository $repository): void
    {
        $raw = $name !== null ? $repository->module($name) : null;

        if ($raw === null) {
            abort(404, 'Blueprint not found.');
        }

        $this->original = strval($raw['module']);
        $this->module = ModuleDraft::toEditorState($raw, $repository->locales());
    }

    public function updatedModuleSoftDeletes(bool $value): void
    {
        if ($value && ! in_array('restore', $this->module['permissions'], true)) {
            $this->module['permissions'][] = 'restore';
        }
    }

    public function useNewParent(): void
    {
        $parent = trim($this->newParent);

        if ($parent === '') {
            $this->addError('newParent', 'Enter a parent group name.');

            return;
        }

        $this->module['navigation']['parent'] = $parent;
        $this->newParent = '';
    }

    /**
     * Called by the local Font Awesome picker with a class such as
     * `fa-solid fa-horse`. The builder can display any bundled glyph; when the
     * glyph also has an inline SVG twin, we keep that twin in the blueprint so
     * the generated panel stays dependency-free.
     */
    #[On('craft-icon-chosen')]
    public function chooseIcon(string $field, string $icon): void
    {
        if (! in_array($field, ['icon', 'parent_icon'], true)) {
            return;
        }

        $class = BuilderIcons::normalize($icon);

        if ($class === '') {
            return;
        }

        $faKey = $field === 'icon' ? 'fa_icon' : 'parent_fa_icon';
        $this->module['navigation'][$faKey] = $class;

        $core = BuilderIcons::coreFor($class);

        if ($core !== null) {
            $this->module['navigation'][$field] = $core;
            $this->flash = 'Icon selected — the generated panel uses its bundled SVG twin.';
        } else {
            $this->flash = 'Icon selected for the builder only — the generated panel keeps its SVG icon.';
        }
    }

    public function clearIcon(string $field): void
    {
        if (! in_array($field, ['icon', 'parent_icon'], true)) {
            return;
        }

        $faKey = $field === 'icon' ? 'fa_icon' : 'parent_fa_icon';

        unset($this->module['navigation'][$field], $this->module['navigation'][$faKey]);
    }

    public function addField(): void
    {
        $this->module['fields'][] = [
            'name' => '',
            'type' => 'string',
            'rules' => '',
            'nullable' => false,
            'unique' => false,
            'translatable' => false,
            'multiple' => false,
            'default' => '',
            'options' => '',
            'length' => '',
            'precision' => '',
            'scale' => '',
            'show' => true,
            'searchable' => false,
            'sortable' => false,
            'badge' => false,
            'filter' => false,
            'colSpan' => '6',
            'help' => '',
            'placeholder' => '',
            'rows' => '',
            'labels' => [],
        ];
    }

    public function removeField(int $index): void
    {
        unset($this->module['fields'][$index]);
        $this->module['fields'] = array_values($this->module['fields']);
    }

    public function moveField(int $index, int $direction): void
    {
        $this->move('fields', $index, $direction);
    }

    public function addRelation(): void
    {
        $this->module['relations'][] = [
            'type' => 'belongsTo',
            'related' => '',
            'display' => '',
            'name' => '',
            'foreignKey' => '',
            'quickCreate' => false,
            'through' => '',
            'onDelete' => '',
            'pivot' => [],
        ];
    }

    public function removeRelation(int $index): void
    {
        unset($this->module['relations'][$index]);
        $this->module['relations'] = array_values($this->module['relations']);
    }

    public function moveRelation(int $index, int $direction): void
    {
        $this->move('relations', $index, $direction);
    }

    public function addPivotField(int $relation): void
    {
        $this->module['relations'][$relation]['pivot'][] = ['name' => '', 'type' => 'string'];
    }

    public function removePivotField(int $relation, int $index): void
    {
        unset($this->module['relations'][$relation]['pivot'][$index]);
        $this->module['relations'][$relation]['pivot'] = array_values($this->module['relations'][$relation]['pivot']);
    }

    public function save(BlueprintRepository $repository): void
    {
        $this->persist($repository);
    }

    public function saveAndGenerate(BlueprintRepository $repository): void
    {
        if (! $this->persist($repository)) {
            return;
        }

        $exit = Artisan::call('craft:generate', ['module' => $this->original]);

        $this->output = trim(Artisan::output());
        $this->flash = $exit === 0
            ? 'Saved and generated. Run `php artisan migrate` if the table is new.'
            : 'Saved, but generation reported conflicts — see the output below.';

        $this->audit('module.generate', strval($this->original), ['exit' => $exit]);
    }

    public function reload(BlueprintRepository $repository): void
    {
        $raw = $repository->module($this->original ?? '');

        if ($raw !== null) {
            $this->module = ModuleDraft::toEditorState($raw, $repository->locales());
            $this->blueprintErrors = [];
            $this->flash = 'Reloaded from disk — unsaved changes were discarded.';
        }
    }

    public function delete(BlueprintRepository $repository): void
    {
        $name = strval($this->original);

        $exit = Artisan::call('craft:delete-module', [
            'module' => $name,
            '--force' => true,
        ]);

        if ($exit !== 0) {
            $this->flash = 'Deletion finished with warnings: '.trim(Artisan::output());

            $this->audit('module.delete', $name, ['exit' => $exit]);

            return;
        }

        $this->audit('module.delete', $name, ['exit' => $exit]);

        session()->flash('craft-builder.flash', "Deleted {$name} and all generated files, permissions and table data.");
        $this->redirectRoute('craft-builder.modules');
    }

    public function render(BlueprintRepository $repository, FieldRegistry $registry): View
    {
        $locales = $repository->locales();
        $raw = ModuleDraft::fromEditorState($this->module, $locales, $registry);

        $types = array_values(array_filter(
            $registry->names(),
            static fn (string $type): bool => $type !== 'relation',
        ));

        $parents = [];

        foreach ($repository->modules() as $name => $blueprint) {
            $parents[] = $name;
            $navigation = is_array($blueprint['navigation'] ?? null) ? $blueprint['navigation'] : [];
            $parent = strval($navigation['parent'] ?? $navigation['group'] ?? '');

            if ($parent !== '') {
                $parents[] = $parent;
            }
        }

        $parents = array_values(array_unique($parents));
        sort($parents);

        return view('craft-builder::module-editor', [
            'locales' => $locales,
            'types' => $types,
            'icons' => Icons::names(),
            'iconGroups' => (new FontAwesomeCatalog)->grouped(),
            'mappedIcons' => BuilderIcons::mappedClasses(),
            'parents' => $parents,
            'permissions' => ModuleDraft::PERMISSIONS,
            'relationTypes' => RelationDefinition::TYPES,
            'modules' => array_keys($repository->modules()),
            'preview' => (new YamlWriter)->dump($raw),
            'file' => $this->original !== null ? $repository->fileFor($this->original) : null,
        ]);
    }

    protected function persist(BlueprintRepository $repository): bool
    {
        $this->blueprintErrors = [];
        $this->output = '';

        $raw = ModuleDraft::fromEditorState($this->module, $repository->locales(), app(FieldRegistry::class));

        $errors = $repository->validate($raw, $this->original);

        if ($errors !== []) {
            $this->blueprintErrors = array_map(static fn ($error): string => strval($error), $errors);
            $this->flash = 'Nothing was written — fix the errors below.';

            $this->audit('blueprint.validate', strval($raw['module']), [
                'errors' => count($errors),
            ]);

            return false;
        }

        $original = $this->original;
        $name = strval($raw['module']);
        $file = $repository->saveModule($raw, $original);

        if ($original !== null && $original !== '' && $original !== $name) {
            $this->audit('module.rename', $name, ['from' => $original]);
        }

        $this->audit('module.save', $name, [
            'file' => str_replace(base_path().DIRECTORY_SEPARATOR, '', $file),
        ]);

        $this->original = $name;
        $this->module = ModuleDraft::toEditorState($raw, $repository->locales());
        $this->flash = 'Saved '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $file).'.';

        return true;
    }

    protected function move(string $key, int $index, int $direction): void
    {
        $items = $this->module[$key] ?? [];
        $target = $index + $direction;

        if (! isset($items[$index]) || ! isset($items[$target])) {
            return;
        }

        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];

        $this->module[$key] = array_values($items);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function audit(string $action, string $target, array $details = []): void
    {
        if (! class_exists(AuditLog::class)) {
            return;
        }

        try {
            (new AuditLog)->record($action, $target, $details);
        } catch (Throwable) {
            // Auditing is best-effort; it never changes the editor's result.
        }
    }
}
