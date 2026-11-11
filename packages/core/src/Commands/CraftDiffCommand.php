<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use Illuminate\Support\Str;

final class CraftDiffCommand extends CraftCommand
{
    protected $signature = 'craft:diff {module?}';

    protected $description = 'Preview planned generation without writing anything (dry run)';

    public function handle(): int
    {
        $paths = $this->craftPaths();

        $generator = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$config, $modules] = $generator->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $only = $this->argument('module');
        $only = $only !== null ? Str::studly($only) : null;

        $operations = $generator->plan($config, $modules, $only, $this->manifestStore());

        if ($operations === []) {
            $this->warn('Nothing to generate.');

            return self::SUCCESS;
        }

        $this->table(
            ['Action', 'File', 'Class', 'Module'],
            array_map(fn ($operation) => [
                is_file(base_path($operation->path)) ? 'update' : 'create',
                $operation->path,
                $operation->classification,
                $operation->module ?? '—',
            ], $operations),
        );

        return self::SUCCESS;
    }
}
