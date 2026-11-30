<?php

namespace CraftPanel\Builder\Livewire;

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
