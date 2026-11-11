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

        $this->newLine();
        $this->line('Available field types: '.implode(', ', $registry->names()));

        return self::SUCCESS;
    }
}
