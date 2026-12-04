<?php

namespace CraftPanel\Pipeline;

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\ProtectedRegions;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\RelationGraph;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\Stack;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The generation pipeline: Load → Validate → Resolve → Plan → Diff → Render.
 */
final class Generator
{
    public function __construct(
        protected readonly BlueprintLoader $loader,
        protected readonly FieldRegistry $fields,
        protected readonly Resolver $resolver,
        protected readonly StackRegistry $stacks,
        protected readonly StubRenderer $renderer,
        /** @var list<Extension> */
        protected readonly array $extensions = [],
    ) {}

    /**
     * @return array{ProjectConfig, array<string, ModuleDefinition>}
     *
     * @throws BlueprintException
     */
    public function load(): array
    {
        [$config, $modules] = $this->loader->load();

        $validator = new Validator($this->fields);

        $errors = array_merge(
            $validator->validate($modules),
            $validator->validateModuleLabels($config, $modules),
            $validator->validateReports($config, $modules, $this->loader->blueprintPath()),
            $validator->validateSettings($config, $modules, $this->loader->blueprintPath()),
            $validator->validateActivityLog($config, $modules, $this->loader->blueprintPath()),
            $validator->validateCalendar($config, $modules, $this->loader->blueprintPath()),
            $validator->validateImpersonation($config, $modules, $this->loader->blueprintPath()),
            $validator->validateTables($config, $modules, $this->loader->blueprintPath()),
        );

        foreach ($this->extensions as $extension) {
            $errors = array_merge($errors, $extension->validate($config, $modules));
        }

        if ($errors !== []) {
            throw BlueprintException::validation($errors);
        }

        return [$config, $modules];
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return array<string, ResolvedModule>
     */
    public function resolve(array $modules): array
    {
        return $this->resolver->resolveAll($modules);
    }

    /**
     * Plan every file operation for the whole project (or one module).
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<FileOperation>
     */
    public function plan(ProjectConfig $config, array $modules, ?string $only = null, ?ManifestStore $manifest = null): array
    {
        $resolved = $this->resolve($modules);

        $stack = $this->stacks->get($config->stack);

        $order = RelationGraph::order($modules);

        $operations = [];

        $counter = new MigrationCounter;

        // Reuse previously written migration paths so regenerating on a
        // later day never forks a second migration for the same table.
        $previous = $manifest !== null ? $manifest->read()['files'] : [];

        foreach ($order as $key) {
            if ($only !== null && Str::lower($key) !== Str::lower($only)) {
                continue;
            }

            foreach ($stack->moduleFiles($resolved[$key], $config) as $operation) {
                $operations[] = $this->withMigrationTimestamp($operation, $counter, $previous);
            }
        }

        foreach ($stack->projectFiles($resolved, $config) as $operation) {
            $operations[] = $this->withMigrationTimestamp($operation, $counter, $previous);
        }

        foreach ($this->extensions as $extension) {
            foreach ($extension->files($resolved, $config) as $operation) {
                $operations[] = $this->withMigrationTimestamp($operation, $counter, $previous);
            }
        }

        return $operations;
    }

    /**
     * @param  array<string, array{class: string, hash: string, module: string|null}>  $previous
     */
    protected function withMigrationTimestamp(FileOperation $operation, MigrationCounter $counter, array $previous = []): FileOperation
    {
        if (! str_starts_with($operation->path, 'database/migrations/')) {
            return $operation;
        }

        $suffix = preg_replace(
            '/^database\/migrations\/\d{4}_\d{2}_\d{2}_\d{6}_/',
            '',
            $operation->path,
        ) ?? $operation->path;

        foreach ($previous as $path => $entry) {
            if (str_ends_with(str_replace('\\', '/', strval($path)), $suffix)) {
                return new FileOperation(
                    path: strval($path),
                    stub: $operation->stub,
                    data: $operation->data,
                    classification: $operation->classification,
                    module: $operation->module,
                );
            }
        }

        $path = preg_replace(
            '/^database\/migrations\/\d{4}_\d{2}_\d{2}_\d{6}_/',
            'database/migrations/'.$counter->next().'_',
            $operation->path,
        ) ?? $operation->path;

        return new FileOperation(
            path: $path,
            stub: $operation->stub,
            data: $operation->data,
            classification: $operation->classification,
            module: $operation->module,
        );
    }

    protected function isAbsoluteStub(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1;
    }

    /**
     * Execute the plan against the filesystem.
     *
     * @param  list<FileOperation>  $operations
     */
    public function execute(string $basePath, Stack $stack, array $operations, ManifestStore $manifest, bool $force = false): GenerationResult
    {
        $previous = $manifest->read();

        $result = new GenerationResult;

        $files = [];

        foreach ($operations as $operation) {
            $target = $basePath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $operation->path);

            $stub = $this->isAbsoluteStub($operation->stub) || is_file($operation->stub)
                ? $operation->stub
                : $stack->stubPath().DIRECTORY_SEPARATOR.$operation->stub;

            $rendered = $this->renderer->render($stub, $operation->data);

            if (! is_file($target)) {
                @mkdir(dirname($target), 0755, true);
                file_put_contents($target, $rendered);
                $result->created[] = $operation->path;
                $files[$operation->path] = [
                    'class' => $operation->classification,
                    'hash' => ManifestStore::hashContent(
                        $operation->classification === FileOperation::HYBRID
                            ? ProtectedRegions::normalize($rendered)
                            : $rendered,
                    ),
                    'module' => $operation->module,
                ];

                continue;
            }

            $existing = (string) file_get_contents($target);
            $previousEntry = $previous['files'][$operation->path] ?? null;

            if ($operation->classification === FileOperation::USER_OWNED) {
                $result->skipped[] = $operation->path;
                $files[$operation->path] = $previousEntry ?? [
                    'class' => FileOperation::USER_OWNED,
                    'hash' => ManifestStore::hashContent($existing),
                    'module' => $operation->module,
                ];

                continue;
            }

            if ($operation->classification === FileOperation::HYBRID) {
                // Compare hashes with the preserved-region contents blanked
                // out: custom edits are expected, edits to generated code are
                // not. A file with no manifest entry was created elsewhere.
                $existingHash = ManifestStore::hashContent(ProtectedRegions::normalize($existing));
                $untouched = $previousEntry !== null && $existingHash === $previousEntry['hash'];

                if ($untouched || $force) {
                    if (! $untouched) {
                        copy($target, $target.'.bak');
                    }

                    $merged = ProtectedRegions::merge($rendered, $existing);
                    file_put_contents($target, $merged);

                    $result->updated[] = $untouched
                        ? $operation->path
                        : $operation->path.' (manual edits — backed up)';

                    $files[$operation->path] = [
                        'class' => FileOperation::HYBRID,
                        'hash' => ManifestStore::hashContent(ProtectedRegions::normalize($merged)),
                        'module' => $operation->module,
                    ];

                    continue;
                }

                $result->conflicts[] = $operation->path;
                $files[$operation->path] = $previousEntry ?? [
                    'class' => FileOperation::HYBRID,
                    'hash' => $existingHash,
                    'module' => $operation->module,
                ];

                continue;
            }

            // Generated file: safe overwrite when untouched since the last run…
            if ($previousEntry === null) {
                if ($force) {
                    copy($target, $target.'.bak');
                    file_put_contents($target, $rendered);
                    $result->updated[] = $operation->path.' (foreign file — backed up)';
                    $files[$operation->path] = [
                        'class' => FileOperation::GENERATED,
                        'hash' => ManifestStore::hashContent($rendered),
                        'module' => $operation->module,
                    ];
                } else {
                    $result->conflicts[] = $operation->path;
                    $files[$operation->path] = [
                        'class' => FileOperation::GENERATED,
                        'hash' => ManifestStore::hashContent($existing),
                        'module' => $operation->module,
                    ];
                }

                continue;
            }

            $existingHash = ManifestStore::hashContent($existing);

            if ($existingHash === $previousEntry['hash'] || $force) {
                if ($existingHash !== $previousEntry['hash'] && $force) {
                    copy($target, $target.'.bak');
                    $result->updated[] = $operation->path.' (manual edits — backed up)';
                } else {
                    $result->updated[] = $operation->path;
                }

                file_put_contents($target, $rendered);
                $files[$operation->path] = [
                    'class' => FileOperation::GENERATED,
                    'hash' => ManifestStore::hashContent($rendered),
                    'module' => $operation->module,
                ];

                continue;
            }

            $result->conflicts[] = $operation->path;
            $files[$operation->path] = $previousEntry;
        }

        // Keep files from modules that were not part of this run, preserving
        // the previous manifest order and appending newly written files.
        $merged = $previous['files'];

        foreach ($files as $path => $entry) {
            $merged[$path] = $entry;
        }

        $files = $merged;

        $manifest->write($stack->name(), $stack->theme(), $files);

        return $result;
    }
}

final class GenerationResult
{
    /** @var list<string> */
    public array $created = [];

    /** @var list<string> */
    public array $updated = [];

    /** @var list<string> */
    public array $skipped = [];

    /** @var list<string> */
    public array $conflicts = [];
}

final class MigrationCounter
{
    protected int $sequence = 0;

    public function __construct(protected readonly ?string $date = null) {}

    public function next(): string
    {
        $date = $this->date ?? Carbon::now()->format('Y_m_d');

        $this->sequence++;

        return $date.'_'.str_pad((string) $this->sequence, 6, '0', STR_PAD_LEFT);
    }
}
