<?php

namespace CraftPanel\Stacks\Livewire;

use CraftPanel\Codegen\BuildsActivityCode;
use CraftPanel\Codegen\BuildsCalendarCode;
use CraftPanel\Codegen\BuildsImpersonationCode;
use CraftPanel\Codegen\BuildsProjectCode;
use CraftPanel\Codegen\BuildsReportCode;
use CraftPanel\Codegen\BuildsSettingsCode;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedModule;

/**
 * Project-level files: the permissions seeder, the baked navigation, the
 * test helper and the global translation files.
 */
final class ProjectFileSet
{
    use BuildsActivityCode;
    use BuildsCalendarCode;
    use BuildsImpersonationCode;
    use BuildsProjectCode;
    use BuildsReportCode;
    use BuildsSettingsCode;

    protected StubRenderer $renderer;

    protected string $stubPath;

    /**
     * @param  array<string, ResolvedModule>  $modules
     */
    public function __construct(
        protected readonly array $modules,
        protected readonly ProjectConfig $config,
        protected readonly LivewireStack $stack,
    ) {
        $this->renderer = new StubRenderer;
        $this->stubPath = $stack->stubPath();
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public static function build(array $modules, ProjectConfig $config, LivewireStack $stack): array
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
                path: 'resources/views/craft/navigation.blade.php',
                stub: 'navigation.stub',
                data: $this->navigationData(),
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Craft/CraftTestSupport.php',
                stub: 'test-support.stub',
                data: [],
                classification: FileOperation::USER_OWNED,
                module: null,
            ),
            ...array_map(
                fn (string $locale): FileOperation => new FileOperation(
                    path: 'lang/'.$locale.'/craft/global.php',
                    stub: 'lang-global.stub',
                    data: $this->globalLangData($locale),
                    classification: FileOperation::GENERATED,
                    module: null,
                ),
                $this->config->locales,
            ),
            ...$this->reportOperations(),
            ...$this->settingsOperations(),
            ...$this->activityOperations(),
            ...$this->calendarOperations(),
            ...$this->impersonationOperations(),
            ...$this->translationOperations(),
            ...$this->mediaOperations(),
        ];
    }
}
