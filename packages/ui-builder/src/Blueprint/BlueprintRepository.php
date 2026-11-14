<?php

namespace CraftPanel\Builder\Blueprint;

use CraftPanel\Blueprint\ValidationError;
use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Fields\FieldRegistry;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads and writes the YAML blueprints the generator consumes. The builder
 * never keeps state anywhere else: the files on disk stay the source of truth.
 */
final class BlueprintRepository
{
    public function __construct(
        protected readonly string $basePath,
        protected readonly string $blueprintFile = 'craft.yaml',
        protected readonly string $modulesDir = 'craft/modules',
        protected readonly ?FieldRegistry $registry = null,
    ) {}

    public function blueprintPath(): string
    {
        return $this->basePath.DIRECTORY_SEPARATOR.$this->blueprintFile;
    }

    public function modulesPath(): string
    {
        return $this->basePath.DIRECTORY_SEPARATOR.$this->modulesDir;
    }

    /**
     * The project section as a raw array (never null: defaults are filled in).
     *
     * @return array<string, mixed>
     */
    public function project(): array
    {
        $path = $this->blueprintPath();

        if (! is_file($path)) {
            return $this->defaultProject();
        }

        $raw = Yaml::parseFile($path);

        if (! is_array($raw) || array_is_list($raw)) {
            return $this->defaultProject();
        }

        return $raw + $this->defaultProject();
    }

    /**
     * @param  array<string, mixed>  $project
     */
    public function saveProject(array $project): void
    {
        $schema = intval($project['schema'] ?? 1);

        $data = [
            'schema' => $schema > 0 ? $schema : 1,
            'project' => $project['project'] ?? $project,
        ];

        @mkdir(dirname($this->blueprintPath()), 0755, true);

        file_put_contents($this->blueprintPath(), (new YamlWriter)->dump($data));
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        $project = $this->project();
        $locales = array_values(array_filter(array_map(
            'strval',
            (array) ($project['project']['locales'] ?? ['en']),
        )));

        return $locales === [] ? ['en'] : $locales;
    }

    /**
     * All modules, keyed by Studly name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function modules(): array
    {
        $modules = [];

        foreach ($this->moduleFiles() as $file) {
            $raw = Yaml::parseFile($file);

            if (! is_array($raw) || array_is_list($raw) || ! isset($raw['module'])) {
                continue;
            }

            $modules[Str::studly(strval($raw['module']))] = $raw;
        }

        return $modules;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function module(string $name): ?array
    {
        return $this->modules()[Str::studly($name)] ?? null;
    }

    public function fileFor(string $module): ?string
    {
        $module = Str::studly($module);

        foreach ($this->moduleFiles() as $file) {
            $raw = Yaml::parseFile($file);

            if (is_array($raw) && Str::studly(strval($raw['module'] ?? '')) === $module) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Save a module blueprint. Returns the absolute path it was written to.
     *
     * @param  array<string, mixed>  $module
     */
    public function saveModule(array $module, ?string $originalName = null): string
    {
        $module = ModuleDraft::normalize($module, $this->locales());

        $name = strval($module['module']);

        if ($name === '') {
            throw new \InvalidArgumentException('A module blueprint needs a module name.');
        }

        $file = $this->fileFor($originalName ?? $name);

        if ($file === null) {
            $file = $this->modulesPath().DIRECTORY_SEPARATOR.Str::snake($name).'.yaml';
        }

        // Renaming a module moves its YAML file to match the new name.
        if ($originalName !== null && Str::studly($originalName) !== Str::studly($name)) {
            $target = $this->modulesPath().DIRECTORY_SEPARATOR.Str::snake($name).'.yaml';

            if ($file !== $target && ! is_file($target)) {
                @mkdir(dirname($target), 0755, true);
                @rename($file, $target);
                $file = $target;
            }
        }

        // Refuse to silently take over another module's file.
        $owner = $this->moduleNameIn($file);

        if ($owner !== null && Str::studly($owner) !== Str::studly($name) && Str::studly($owner) !== Str::studly((string) $originalName)) {
            throw new \RuntimeException("The file [{$file}] already defines module [{$owner}].");
        }

        @mkdir(dirname($file), 0755, true);

        file_put_contents($file, (new YamlWriter)->dump($module));

        if ($originalName !== null && Str::studly($originalName) !== Str::studly($name)) {
            $previous = $this->fileFor($originalName);

            if ($previous !== null && $previous !== $file) {
                @unlink($previous);
            }
        }

        return $file;
    }

    public function deleteModule(string $name): bool
    {
        $file = $this->fileFor($name);

        if ($file === null) {
            return false;
        }

        return @unlink($file) === true;
    }

    /**
     * Validate the blueprints currently on disk, optionally with a candidate
     * module replacing (or adding to) them.
     *
     * @param  array<string, mixed>|null  $candidate
     * @return list<ValidationError>
     */
    public function validate(?array $candidate = null, ?string $originalName = null): array
    {
        $rawModules = $this->modules();

        if ($candidate !== null) {
            if ($originalName !== null) {
                unset($rawModules[Str::studly($originalName)]);
            }

            $rawModules[Str::studly(strval($candidate['module'] ?? ''))] = $candidate;
        }

        $definitions = [];

        foreach ($rawModules as $key => $raw) {
            $definitions[$key] = ModuleDefinition::fromArray(
                $raw,
                $this->fileFor($key) ?? $this->modulesPath().DIRECTORY_SEPARATOR.Str::snake($key).'.yaml',
            );
        }

        if ($this->registry === null) {
            return [];
        }

        return (new Validator($this->registry))->validate($definitions);
    }

    /**
     * @return list<string>
     */
    public function moduleFiles(): array
    {
        $dir = $this->modulesPath();

        if (! is_dir($dir)) {
            return [];
        }

        return array_values(glob($dir.'/*.yaml') ?: glob($dir.'/*.yml') ?: []);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultProject(): array
    {
        return [
            'schema' => 1,
            'project' => [
                'name' => 'Craft App',
                'stack' => 'livewire',
                'theme' => 'asil',
                'locales' => ['en'],
                'default_locale' => 'en',
            ],
        ];
    }

    protected function moduleNameIn(string $file): ?string
    {
        if (! is_file($file)) {
            return null;
        }

        $raw = Yaml::parseFile($file);

        return is_array($raw) && isset($raw['module']) ? strval($raw['module']) : null;
    }
}
