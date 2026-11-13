<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Fields\FieldRegistry;
use Illuminate\Support\Str;

final class CraftValidateCommand extends CraftCommand
{
    protected $signature = 'craft:validate';

    protected $description = 'Validate all CraftPanel blueprints and report friendly errors';

    public function handle(): int
    {
        $paths = $this->craftPaths();

        try {
            [$config, $modules] = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules'])->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('✔ Blueprints are valid.');

        $this->table(
            ['Module', 'Table', 'Fields', 'Relations'],
            collect($modules)->map(fn ($module) => [
                $module->module,
                $module->table ?? Str::snake(Str::pluralStudly($module->module)),
                count($module->fields),
                count($module->relations),
            ])->all(),
        );

        $registry = $this->laravel->make(FieldRegistry::class);

        if ($config->reports !== []) {
            $this->newLine();
            $this->line('Reports ('.count($config->reports).'):');

            $this->table(
                ['Report', 'Module', 'Type', 'Group by', 'Aggregate'],
                collect($config->reports)->map(fn ($report) => [
                    $report->name,
                    $report->module,
                    $report->type,
                    $report->groupBy.($report->dateGranularity ? ' ('.$report->dateGranularity.')' : ''),
                    $report->aggregate.($report->field ? ' · '.$report->field : ''),
                ])->all(),
            );
        }

        if ($config->settings !== []) {
            $this->newLine();
            $this->line('Settings ('.count($config->settings).'):');

            $this->table(
                ['Key', 'Type', 'Default', 'Required'],
                collect($config->settings)->map(fn ($setting) => [
                    $setting->key,
                    $setting->type,
                    $setting->defaultValue() === '' ? '—' : $setting->defaultValue(),
                    $setting->required ? 'yes' : 'no',
                ])->all(),
            );
        }

        if ($config->activityLog) {
            $this->newLine();
            $this->line('Activity log: enabled (craft_activity_log)');
        }

        if ($config->calendar !== []) {
            $this->newLine();
            $this->line('Calendar ('.count($config->calendar).'):');

            $this->table(
                ['Module', 'Date field', 'End field', 'Title field'],
                collect($config->calendar)->map(fn ($source) => [
                    $source->module,
                    $source->dateField,
                    $source->endField ?? '—',
                    $source->titleField ?? 'auto',
                ])->all(),
            );
        }

        if ($config->impersonation) {
            $this->newLine();
            $this->line('Impersonation: enabled (craft/impersonation)');
        }

        $this->newLine();
        $this->line('Available field types: '.implode(', ', $registry->names()));

        return self::SUCCESS;
    }
}
