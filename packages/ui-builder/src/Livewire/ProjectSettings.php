<?php

namespace CraftPanel\Builder\Livewire;

use CraftPanel\Audit\AuditLog;
use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Support\StackRegistry;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

#[Layout('craft-builder::layout')]
class ProjectSettings extends Component
{
    /** @var array<string, string> */
    public array $project = [
        'name' => '',
        'stack' => '',
        'theme' => '',
        'locales' => '',
        'default_locale' => '',
        'tables_engine' => 'builtin',
    ];

    public string $flash = '';

    public function mount(BlueprintRepository $repository): void
    {
        $project = $repository->project()['project'] ?? [];

        $this->project = [
            'name' => strval($project['name'] ?? 'Craft App'),
            'stack' => strval($project['stack'] ?? 'livewire'),
            'theme' => strval($project['theme'] ?? 'asil'),
            'locales' => implode(', ', array_map('strval', (array) ($project['locales'] ?? ['en']))),
            'default_locale' => strval($project['default_locale'] ?? 'en'),
            'tables_engine' => strval(((array) ($project['tables'] ?? []))['engine'] ?? 'builtin'),
        ];
    }

    public function save(BlueprintRepository $repository, StackRegistry $stacks): void
    {
        $name = trim($this->project['name']);
        $stack = trim($this->project['stack']);
        $theme = trim($this->project['theme']);
        $locales = array_values(array_unique(array_filter(array_map(
            'trim',
            preg_split('/[,\s]+/', $this->project['locales']) ?: [],
        ))));
        $default = trim($this->project['default_locale']);
        $tablesEngine = trim($this->project['tables_engine']);

        if ($name === '') {
            $this->addError('project.name', 'The project needs a name.');
        }

        if (! $stacks->has($stack)) {
            $this->addError('project.stack', "Stack [{$stack}] is not installed. Available: ".implode(', ', $stacks->names()).'.');
        }

        if ($theme === '') {
            $this->addError('project.theme', 'Pick a theme.');
        }

        if ($locales === []) {
            $this->addError('project.locales', 'Add at least one locale.');
        }

        if ($default === '' || ! in_array($default, $locales, true)) {
            $this->addError('project.default_locale', 'The default locale must be one of the listed locales.');
        }

        if (! in_array($tablesEngine, ['builtin', 'datatables'], true)) {
            $this->addError('project.tables_engine', 'Pick a supported table engine: builtin or datatables.');
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        // Preserve project keys the settings form does not edit (reports,
        // navigation, auth, …) instead of dropping them from craft.yaml.
        $existing = $repository->project();
        $existingProject = (array) ($existing['project'] ?? []);
        $tables = (array) ($existingProject['tables'] ?? []);
        $tables['engine'] = $tablesEngine;

        $repository->saveProject([
            'schema' => intval($existing['schema'] ?? 1),
            'project' => array_merge($existingProject, [
                'name' => $name,
                'stack' => $stack,
                'theme' => $theme,
                'locales' => $locales,
                'default_locale' => $default,
                'tables' => $tables,
            ]),
        ]);

        $this->project['locales'] = implode(', ', $locales);
        $this->flash = 'Project settings saved to craft.yaml.';

        $this->audit('settings.save', 'craft.yaml', [
            'name' => $name,
            'stack' => $stack,
            'theme' => $theme,
        ]);
    }

    public function render(StackRegistry $stacks): View
    {
        return view('craft-builder::settings', [
            'stacks' => $stacks->names(),
        ]);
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
            // Auditing is best-effort; it never changes the save outcome.
        }
    }
}
