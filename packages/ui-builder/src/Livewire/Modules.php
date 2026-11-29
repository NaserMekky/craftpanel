<?php

namespace CraftPanel\Builder\Livewire;

use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Builder\Blueprint\ModuleDraft;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('craft-builder::layout')]
class Modules extends Component
{
    public string $newModule = '';

    public string $flash = '';

    public string $output = '';

    public ?bool $generated = null;

    /** @var list<string> */
    public array $blueprintErrors = [];

    public function create(BlueprintRepository $repository): void
    {
        $name = Str::studly(trim($this->newModule));

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            $this->addError('newModule', 'Use a singular StudlyCase name, e.g. Project.');

            return;
        }

        if ($repository->module($name) !== null) {
            $this->addError('newModule', "A blueprint for [{$name}] already exists.");

            return;
        }

        $file = $repository->saveModule(ModuleDraft::starter($name, $repository->locales()));

        session()->flash('craft-builder.flash', "Created {$name} ({$this->relative($file)}).");

        $this->redirectRoute('craft-builder.modules.edit', ['name' => Str::snake($name)]);
    }

    public function delete(string $module, BlueprintRepository $repository): void
    {
        $name = Str::studly($module);

        // Delete the blueprint through the command so the manifest, sidebar,
        // permissions, database table and craft.yaml references go with it.
        $exit = Artisan::call('craft:delete-module', [
            'module' => $name,
            '--force' => true,
        ]);

        $output = trim(Artisan::output());

        $this->flash = $exit === 0
            ? "Deleted {$name} and its generated files, sidebar links, permissions and database table."
            : "Deletion of {$name} finished with warnings: ".$output;
    }

    public function validateBlueprints(BlueprintRepository $repository): void
    {
        $this->blueprintErrors = array_map(
            static fn ($error): string => strval($error),
            $repository->validate(),
        );

        $this->flash = $this->blueprintErrors === []
            ? 'All blueprints are valid.'
            : count($this->blueprintErrors).' validation error(s) found.';
    }

    public function generate(BlueprintRepository $repository): void
    {
        $this->output = '';
        $this->generated = null;

        // Validate first so the output explains the problem instead of the
        // generator failing on a broken blueprint.
        $this->blueprintErrors = array_map(
            static fn ($error): string => strval($error),
            $repository->validate(),
        );

        if ($this->blueprintErrors !== []) {
            $this->flash = 'Fix the validation errors before generating.';

            return;
        }

        $exit = Artisan::call('craft:generate');

        $this->output = trim(Artisan::output());
        $this->generated = $exit === 0;
        $this->flash = $exit === 0
            ? 'Panel generated. Sync the database to apply schema changes.'
            : 'Generation finished with conflicts — see the output below.';
    }

    public function syncDatabase(): void
    {
        $this->output = '';
        $this->generated = null;

        $exit = Artisan::call('craft:schema', ['--force' => true]);

        $this->output = trim(Artisan::output());
        $this->generated = $exit === 0;

        $this->flash = $exit === 0
            ? 'Database schema synced with the blueprints.'
            : 'Schema sync finished with errors — see the output below.';
    }

    public function render(BlueprintRepository $repository): View
    {
        return view('craft-builder::modules', [
            'modules' => $repository->modules(),
            'project' => $repository->project()['project'] ?? [],
            'locales' => $repository->locales(),
        ]);
    }

    protected function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
