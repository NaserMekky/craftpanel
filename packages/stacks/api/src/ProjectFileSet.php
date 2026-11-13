<?php

namespace CraftPanel\Stacks\Api;

use CraftPanel\Codegen\BuildsProjectCode;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedModule;

/**
 * Project-level files for the API stack: the permissions seeder and the test
 * helper. There is no navigation, no global translations and no Blade views.
 */
final class ProjectFileSet
{
    use BuildsProjectCode;

    protected StubRenderer $renderer;

    protected string $stubPath;

    /**
     * @param  array<string, ResolvedModule>  $modules
     */
    public function __construct(
        protected readonly array $modules,
        protected readonly ProjectConfig $config,
        protected readonly ApiStack $stack,
    ) {
        $this->renderer = new StubRenderer;
        $this->stubPath = $stack->stubPath();
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public static function build(array $modules, ProjectConfig $config, ApiStack $stack): array
    {
        return (new self($modules, $config, $stack))->operations();
    }

    /**
     * @return list<FileOperation>
     */
    public function operations(): array
    {
        return [
            new FileOperation(
                path: 'database/seeders/CraftPermissionsSeeder.php',
                stub: 'seeder.stub',
                data: $this->seederData(),
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Craft/CraftTestSupport.php',
                stub: 'test-support.stub',
                data: [],
                classification: FileOperation::USER_OWNED,
                module: null,
            ),
            ...$this->translationOperations(),
            ...$this->mediaOperations(),
        ];
    }
}
