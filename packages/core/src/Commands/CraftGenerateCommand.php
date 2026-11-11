<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Pipeline\GenerationResult;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\Str;

final class CraftGenerateCommand extends CraftCommand
{
    protected $signature = 'craft:generate
        {module? : Generate only this module}
        {--dry-run : Show what would happen without writing anything}
        {--force : Overwrite conflicting generated files (backups .bak)}';

    protected $description = 'Generate (or safely regenerate) CRUD files from blueprints';

    public function handle(StackRegistry $stacks): int
    {
        $paths = $this->craftPaths();

        $generator = $this->makeGenerator(base_path(), $paths['blueprint'], $paths['modules']);

        try {
            [$config, $modules] = $generator->load();
        } catch (BlueprintException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $stacks->has($config->stack)) {
            $this->components->error(
                "Stack [{$config->stack}] is not installed. Available: ".implode(', ', $stacks->names()).'.',
            );

            return self::FAILURE;
        }

        $only = $this->argument('module');
        $only = $only !== null ? Str::studly($only) : null;

        if ($only !== null && ! isset($modules[$only])) {
            $this->components->error("Module [{$only}] has no blueprint in {$paths['modules']}.");

            return self::FAILURE;
        }

        $operations = $generator->plan($config, $modules, $only, $this->manifestStore());
        $stack = $stacks->get($config->stack);

        if ($this->option('dry-run')) {
            $this->info('Dry run — nothing will be written.');
            $this->table(
                ['Action', 'File', 'Class'],
                array_map(fn ($operation) => [
                    is_file(base_path($operation->path)) ? 'update' : 'create',
                    $operation->path,
                    $operation->classification,
                ], $operations),
            );

            return self::SUCCESS;
        }

        $result = $generator->execute(base_path(), $stack, $operations, $this->manifestStore(), (bool) $this->option('force'));

        $this->report($result);

        if ($result->conflicts !== []) {
            $this->newLine();
            $this->components->warn(
                'Generated files were modified manually. Re-run with --force to overwrite them (a .bak backup is kept), or resolve them by hand.',
            );

            return self::FAILURE;
        }

        $this->newLine();
        $this->line('Next steps:');
        $this->line('  php artisan migrate');
        $this->line('  php artisan db:seed --class=CraftPermissionsSeeder');
        foreach ($stack->installNotes() as $note) {
            $this->line('  '.$note);
        }

        return self::SUCCESS;
    }

    protected function report(GenerationResult $result): void
    {
        $this->info(sprintf(
            'Done — %d created, %d updated, %d skipped, %d conflicts.',
            count($result->created),
            count($result->updated),
            count($result->skipped),
            count($result->conflicts),
        ));

        foreach (['created' => 'green', 'updated' => 'yellow', 'skipped' => 'gray', 'conflicts' => 'red'] as $type => $color) {
            foreach ($result->{$type} as $path) {
                $this->components->twoColumnDetail("<fg={$color}>".strtoupper(substr($type, 0, 8)).'</> '.$path, '');
            }
        }
    }
}
