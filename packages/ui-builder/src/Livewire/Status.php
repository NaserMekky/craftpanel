<?php

namespace CraftPanel\Builder\Livewire;

use CraftPanel\Audit\AuditLog;
use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Diagnostics\ProjectInspector;
use CraftPanel\Manifest\ManifestStore;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

#[Layout('craft-builder::layout')]
final class Status extends Component
{
    /** @var array<string, mixed> */
    public array $report = [];

    public string $error = '';

    public string $flash = '';

    public string $output = '';

    public function mount(
        BlueprintRepository $repository,
        ProjectInspector $inspector,
        ManifestStore $manifest,
    ): void {
        $this->load($repository, $inspector, $manifest);
    }

    public function refresh(
        BlueprintRepository $repository,
        ProjectInspector $inspector,
        ManifestStore $manifest,
    ): void {
        $this->load($repository, $inspector, $manifest);
    }

    public function render(): View
    {
        return view('craft-builder::status', [
            'report' => $this->report,
        ]);
    }

    /**
     * Republish the configured theme without touching the blueprints.
     */
    public function fixTheme(): void
    {
        $settings = $this->installSettings();
        $stack = $settings['stack'];
        $theme = $settings['theme'];

        $exit = Artisan::call('craft:install', [
            '--stack' => $stack,
            '--theme' => $theme,
            '--force' => true,
        ]);

        $this->output = trim(Artisan::output());
        $this->flash = $exit === 0
            ? "Theme [{$theme}] republished for stack [{$stack}]."
            : 'Theme republish finished with errors — see the output below.';

        $this->audit('status.fix.theme', $theme, [
            'stack' => $stack,
            'force' => true,
            'exit' => $exit,
        ]);

        $this->reloadReport();
    }

    /**
     * Generate from the current blueprints. Force is opt-in because it
     * overwrites conflicting generated files (keeping .bak backups).
     */
    public function fixGenerate(bool $force = false): void
    {
        $parameters = $force ? ['--force' => true] : [];

        $exit = Artisan::call('craft:generate', $parameters);

        $this->output = trim(Artisan::output());
        $this->flash = $exit === 0
            ? ($force
                ? 'Panel regenerated with backups — see the output below.'
                : 'Panel generated from the current blueprints.')
            : 'Generation finished with conflicts — see the output below.';

        $this->audit('status.fix.generate', 'craft.yaml', [
            'force' => $force,
            'exit' => $exit,
        ]);

        $this->reloadReport();
    }

    public function fixStorage(): void
    {
        $exit = Artisan::call('storage:link');

        $this->output = trim(Artisan::output());
        $this->flash = $exit === 0
            ? 'Public storage link created.'
            : 'storage:link finished with warnings — see the output below.';

        $this->audit('status.fix.storage', 'storage', ['exit' => $exit]);

        $this->reloadReport();
    }

    /**
     * Re-publish the stack (including the Vite setup). Building assets stays in
     * the terminal: the UI must never assume npm is available.
     */
    public function fixVite(): void
    {
        $settings = $this->installSettings();
        $stack = $settings['stack'];

        $exit = Artisan::call('craft:install', [
            '--stack' => $stack,
            '--force' => true,
        ]);

        $this->output = trim(Artisan::output());
        $this->flash = ($exit === 0
            ? "Stack [{$stack}] reinstalled."
            : 'Stack reinstall finished with errors — see the output below.')
            .' Run `npm install && npm run build` in the terminal to rebuild assets.';

        $this->audit('status.fix.vite', $stack, [
            'force' => true,
            'exit' => $exit,
        ]);

        $this->reloadReport();
    }

    private function reloadReport(): void
    {
        $this->load(
            app(BlueprintRepository::class),
            app(ProjectInspector::class),
            app(ManifestStore::class),
        );
    }

    /**
     * @return array{stack: string, theme: string}
     */
    private function installSettings(): array
    {
        $settings = (array) ($this->report['settings'] ?? []);
        $stack = trim(strval($settings['stack'] ?? ''));
        $theme = trim(strval($settings['theme'] ?? ''));

        if ($stack === '' || $theme === '') {
            $project = (array) (app(BlueprintRepository::class)->project()['project'] ?? []);
            $stack = $stack === '' ? strval($project['stack'] ?? 'livewire') : $stack;
            $theme = $theme === '' ? strval($project['theme'] ?? 'asil') : $theme;
        }

        return ['stack' => $stack, 'theme' => $theme];
    }

    /**
     * Audit is optional: the builder works unchanged when the log class is not
     * installed (for example in a generated app without the dev packages).
     *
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
            // A full or unwritable audit log must not break a fix action.
        }
    }

    private function load(
        BlueprintRepository $repository,
        ProjectInspector $inspector,
        ManifestStore $manifest,
    ): void {
        $this->error = '';

        try {
            $config = ProjectConfig::fromArray($repository->project());
            $status = [];

            $exit = Artisan::call('craft:status', ['--json' => true]);
            $output = trim(Artisan::output());

            if ($exit === 0) {
                $decoded = json_decode($output, true);
                $status = is_array($decoded) ? $decoded : [];
            }

            $this->report = $inspector->inspect($config, $manifest->read(), $status);
            $this->report['status_available'] = $exit === 0 && $status !== [];

            if ($exit !== 0) {
                $this->error = trim($output) !== ''
                    ? trim($output)
                    : 'craft:status could not run; the checks below still show the published state.';
            }
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();
            $this->report = [];
        }
    }
}
