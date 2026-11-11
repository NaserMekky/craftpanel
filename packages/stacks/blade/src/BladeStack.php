<?php

namespace CraftPanel\Stacks\Blade;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Support\Stack;

/**
 * The classic server-rendered stack: controllers, FormRequests and Blade
 * views. No JavaScript framework is required to use the generated panel.
 */
class BladeStack implements Stack
{
    public function __construct(
        protected readonly string $stubPath,
        protected readonly string $theme = 'asil',
    ) {}

    public function name(): string
    {
        return 'blade';
    }

    public function stubPath(): string
    {
        return $this->stubPath;
    }

    public function theme(): string
    {
        return $this->theme;
    }

    /**
     * Every file this stack generates for a single module.
     *
     * @return list<FileOperation>
     */
    public function moduleFiles(ResolvedModule $module, ProjectConfig $config): array
    {
        return ModuleFileSet::build($module, $config, $this);
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function projectFiles(array $modules, ProjectConfig $config): array
    {
        return ProjectFileSet::build($modules, $config, $this);
    }

    public function installNotes(): array
    {
        return [
            'npm run build  (compile Tailwind assets for the generated panel)',
        ];
    }
}
