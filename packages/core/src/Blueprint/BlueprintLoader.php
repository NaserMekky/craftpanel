<?php

namespace CraftPanel\Blueprint;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

final class BlueprintLoader
{
    public function __construct(
        protected readonly string $baseDir,
        protected readonly ?string $blueprintFile = null,
        protected readonly ?string $modulesDir = null,
    ) {}

    public function blueprintPath(): string
    {
        return $this->baseDir.DIRECTORY_SEPARATOR.($this->blueprintFile ?? 'craft.yaml');
    }

    public function modulesPath(): string
    {
        return $this->baseDir.DIRECTORY_SEPARATOR.($this->modulesDir ?? 'craft/modules');
    }

    /**
     * @return array{0: ProjectConfig, 1: array<string, ModuleDefinition>}
     *
     * @throws BlueprintException
     */
    public function load(): array
    {
        $config = $this->loadConfig();
        $modules = $this->loadModules();

        return [$config, $modules];
    }

    /**
     * @throws BlueprintException
     */
    public function loadConfig(): ProjectConfig
    {
        $path = $this->blueprintPath();

        if (! is_file($path)) {
            throw BlueprintException::missingFile($path);
        }

        $raw = Yaml::parseFile($path);

        if (! is_array($raw) || array_is_list($raw)) {
            throw BlueprintException::invalidYaml($path, 'the file must contain a YAML mapping.');
        }

        return ProjectConfig::fromArray($raw);
    }

    /**
     * @return array<string, ModuleDefinition> keyed by Studly module name
     *
     * @throws BlueprintException
     */
    public function loadModules(): array
    {
        $dir = $this->modulesPath();

        if (! is_dir($dir)) {
            throw BlueprintException::missingDirectory($dir);
        }

        /** @var array<string, ModuleDefinition> $modules */
        $modules = [];

        foreach (glob($dir.'/*.yaml') ?: glob($dir.'/*.yml') ?: [] as $file) {
            $raw = Yaml::parseFile($file);

            if (! is_array($raw) || array_is_list($raw)) {
                throw BlueprintException::invalidYaml($file, 'the file must contain a YAML mapping.');
            }

            $definition = ModuleDefinition::fromArray($raw, (string) realpath($file));

            if ($definition->module === '') {
                throw BlueprintException::invalidYaml($file, "missing required key 'module'.");
            }

            $key = Str::studly($definition->module);

            if (isset($modules[$key])) {
                throw BlueprintException::invalidYaml($file, "duplicate module [{$key}] — already defined elsewhere.");
            }

            $modules[$key] = $definition;
        }

        return $modules;
    }
}
