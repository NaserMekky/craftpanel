<?php

namespace CraftPanel\Stacks\Api;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Support\Stack;

/**
 * The headless JSON API stack: API controllers, API Resources, Sanctum
 * authentication and feature tests. No Blade views, navigation or translations
 * are generated — the panel is consumed by any HTTP client.
 */
class ApiStack implements Stack
{
    public function __construct(
        protected readonly string $stubPath,
        protected readonly string $theme = 'asil',
    ) {}

    public function name(): string
    {
        return 'api';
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
            'php artisan migrate && php artisan db:seed --class=CraftPermissionsSeeder',
            'API routes are served under /api/craft/{resource} and use Sanctum bearer tokens',
        ];
    }
}
