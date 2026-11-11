<?php

namespace CraftPanel\Stacks\Livewire;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

/**
 * Project-level files: the permissions seeder, the baked navigation, the
 * test helper and the global translation files.
 */
final class ProjectFileSet
{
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
        ];
    }

    // ── Permissions seeder ────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function seederData(): array
    {
        $lines = [];

        foreach ($this->modules as $module) {
            foreach ($module->permissions as $ability) {
                $lines[] = '            '.var_export(Str::snake($module->module).'.'.$ability, true).',';
            }
        }

        return [
            'permissionLines' => implode("\n", $lines),
        ];
    }

    // ── Navigation ────────────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function navigationData(): array
    {
        $links = [];

        foreach ($this->modules as $module) {
            $pluralSnake = Str::snake(Str::pluralStudly($module->module));

            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => $pluralSnake,
                'label' => "{{ __('craft/{$pluralSnake}.title') }}",
            ]);
        }

        return [
            'navLinks' => implode("\n", $links),
        ];
    }

    // ── Global translations ────────────────────────────────────────────────

    /**
     * @return array<string, string>
     */
    protected function globalLangData(string $locale): array
    {
        $strings = match ($locale) {
            'ar' => [
                'panelTitle' => 'لوحة الإدارة',
                'dashboard' => 'الرئيسية',
                'search' => 'بحث…',
                'actions' => 'إجراءات',
                'create' => 'إضافة',
                'edit' => 'تعديل',
                'save' => 'حفظ',
                'cancel' => 'إلغاء',
                'delete' => 'حذف',
                'restore' => 'استعادة',
                'trashed' => 'محذوف',
                'showTrashed' => 'عرض المحذوفة',
                'showActive' => 'عرض النشطة',
                'confirmDelete' => 'هل أنت متأكد من الحذف؟',
                'empty' => 'لا توجد نتائج.',
                'logout' => 'تسجيل الخروج',
                'noResults' => 'لا توجد نتائج مطابقة.',
            ],
            default => [
                'panelTitle' => 'Craft Panel',
                'dashboard' => 'Dashboard',
                'search' => 'Search…',
                'actions' => 'Actions',
                'create' => 'Create',
                'edit' => 'Edit',
                'save' => 'Save',
                'cancel' => 'Cancel',
                'delete' => 'Delete',
                'restore' => 'Restore',
                'trashed' => 'Deleted',
                'showTrashed' => 'Show deleted',
                'showActive' => 'Show active',
                'confirmDelete' => 'Are you sure you want to delete this?',
                'empty' => 'Nothing here yet.',
                'logout' => 'Log out',
                'noResults' => 'No results found.',
            ],
        };

        return [
            'panelTitle' => $strings['panelTitle'],
            'dashboard' => $strings['dashboard'],
            'search' => $strings['search'],
            'actions' => $strings['actions'],
            'create' => $strings['create'],
            'edit' => $strings['edit'],
            'save' => $strings['save'],
            'cancel' => $strings['cancel'],
            'delete' => $strings['delete'],
            'restore' => $strings['restore'],
            'trashed' => $strings['trashed'],
            'showTrashed' => $strings['showTrashed'],
            'showActive' => $strings['showActive'],
            'confirmDelete' => $strings['confirmDelete'],
            'empty' => $strings['empty'],
            'logout' => $strings['logout'],
            'noResults' => $strings['noResults'],
        ];
    }
}
