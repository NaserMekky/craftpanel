<?php

namespace CraftPanel\Codegen;

use CraftPanel\Plan\FileOperation;
use CraftPanel\Support\Icons;
use Illuminate\Support\Str;

/**
 * Project-level code shared by every stack: permissions seeder, baked
 * navigation and global translations.
 *
 * A stack using this trait must expose `$modules`, `$renderer` and `$stubPath`.
 */
trait BuildsProjectCode
{
    // ── Translations ───────────────────────────────────────────────────────

    /**
     * The `HasTranslations` concern is generated once per project when at
     * least one module declares a translatable field.
     *
     * @return list<FileOperation>
     */
    protected function translationOperations(): array
    {
        foreach ($this->modules as $module) {
            foreach ($module->fields as $field) {
                if (! $field->translatable) {
                    continue;
                }

                return [
                    new FileOperation(
                        path: 'app/Models/Concerns/HasTranslations.php',
                        stub: 'translation-trait.stub',
                        data: [],
                        classification: FileOperation::HYBRID,
                        module: null,
                    ),
                ];
            }
        }

        return [];
    }

    // ── Media ──────────────────────────────────────────────────────────────

    /**
     * The media concern, upload helper and shared partial are generated once
     * per project when at least one module declares an image or file field.
     *
     * @return list<FileOperation>
     */
    protected function mediaOperations(): array
    {
        if (! $this->hasProjectMediaFields()) {
            return [];
        }

        $operations = [
            new FileOperation(
                path: 'app/Models/Concerns/HasMediaFields.php',
                stub: 'media-trait.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
        ];

        if (in_array($this->stack->name(), ['blade', 'livewire'], true)) {
            $operations[] = new FileOperation(
                path: 'app/Support/MediaStore.php',
                stub: 'media-store.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            );

            $operations[] = new FileOperation(
                path: 'resources/views/craft/partials/media.blade.php',
                stub: 'media-partial.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            );
        }

        return $operations;
    }

    protected function hasProjectMediaFields(): bool
    {
        foreach ($this->modules as $module) {
            foreach ($module->fields as $field) {
                if ($field->type->isMedia()) {
                    return true;
                }
            }
        }

        return false;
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

        if ($this->config->reports !== []) {
            $lines[] = "            'report.view',";
        }

        if ($this->config->settings !== []) {
            $lines[] = "            'settings.manage',";
        }

        if ($this->config->activityLog) {
            $lines[] = "            'activity.view',";
        }

        if ($this->config->calendar !== []) {
            $lines[] = "            'calendar.view',";
        }

        if ($this->config->impersonation) {
            $lines[] = "            'impersonation.manage',";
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
        $flat = [];
        $groups = [];
        $moduleKeys = [];

        foreach ($this->modules as $module) {
            $pluralSnake = Str::snake(Str::pluralStudly($module->module));
            $moduleKeys[strtolower($module->module)] = $pluralSnake;
            $moduleKeys[strtolower($pluralSnake)] = $pluralSnake;

            $navigation = $module->navigation ?? [];
            $parent = trim(strval($navigation['parent'] ?? $navigation['group'] ?? ''));
            $icon = strval($navigation['icon'] ?? '');
            $order = isset($navigation['order']) && is_numeric($navigation['order'])
                ? (float) $navigation['order']
                : 1000.0;

            $item = [
                'pluralSnake' => $pluralSnake,
                'label' => "{{ __('craft/{$pluralSnake}.title') }}",
                'icon' => ($icon !== '' && (Icons::has($icon) || Icons::isFaClass($icon))) ? $icon : 'folder',
                'extraClass' => '',
                'order' => $order,
                'parent' => $parent,
                'parentIcon' => trim(strval($navigation['parent_icon'] ?? '')),
            ];

            if ($parent === '') {
                $flat[] = $item;
            } else {
                $groups[$parent][] = $item;
            }
        }

        $usort = static function (array &$items): void {
            usort($items, static function (array $left, array $right): int {
                return [$left['order'], $left['pluralSnake']] <=> [$right['order'], $right['pluralSnake']];
            });
        };

        $usort($flat);

        $entries = [];

        foreach ($flat as $item) {
            $entries[] = [
                'render' => $this->navLink($item),
                'order' => $item['order'],
                'pluralSnake' => $item['pluralSnake'],
            ];
        }

        foreach ($groups as $parent => $children) {
            $usort($children);

            $patterns = array_map(
                static fn (array $child): string => 'craft.'.$child['pluralSnake'].'.*',
                $children,
            );

            $first = $children[0];
            $parentKey = strtolower(strval($parent));
            $parentIcon = '';

            foreach ($children as $child) {
                $candidate = trim(strval($child['parentIcon'] ?? ''));

                if ($candidate !== '' && (Icons::has($candidate) || Icons::isFaClass($candidate))) {
                    $parentIcon = $candidate;
                    break;
                }
            }

            $routeIs = 'request()->routeIs('.implode(', ', array_map(
                static fn (string $pattern): string => var_export($pattern, true),
                $patterns,
            )).')';

            if ($parentIcon === '' && isset($moduleKeys[$parentKey])) {
                $parentIcon = 'folder';
            }

            $rendered = $this->renderer->renderSub($this->stubPath.'/nav-group.stub', [
                'label' => isset($moduleKeys[$parentKey])
                    ? "{{ __('craft/{$moduleKeys[$parentKey]}.title') }}"
                    : '{{ '.var_export(strval($parent), true).' }}',
                'parentIcon' => Icons::svg(($parentIcon !== '' && (Icons::has($parentIcon) || Icons::isFaClass($parentIcon))) ? $parentIcon : 'folder'),
                'expanded' => '{{ '.$routeIs." ? 'true' : 'false' }}",
                'groupClass' => '{{ '.$routeIs." ? 'craft-nav-group-open' : '' }}",
                'links' => implode("\n", array_map(
                    fn (array $child): string => $this->navLink(array_merge($child, [
                        'extraClass' => 'craft-nav-link-child',
                    ])),
                    $children,
                )),
            ]);

            $entries[] = [
                'render' => $rendered,
                'order' => min(array_column($children, 'order')),
                'pluralSnake' => strtolower(strval($parent)),
            ];
        }

        $usort($entries);

        $links = array_column($entries, 'render');

        $special = [];

        if ($this->config->reports !== []) {
            $special[] = ['pluralSnake' => 'reports', 'label' => "{{ __('craft/reports.title') }}", 'icon' => 'chart'];
        }

        if ($this->config->settings !== []) {
            $special[] = ['pluralSnake' => 'settings', 'label' => "{{ __('craft/settings.title') }}", 'icon' => 'cog'];
        }

        if ($this->config->activityLog) {
            $special[] = ['pluralSnake' => 'activity', 'label' => "{{ __('craft/activity.title') }}", 'icon' => 'shield'];
        }

        if ($this->config->calendar !== []) {
            $special[] = ['pluralSnake' => 'calendar', 'label' => "{{ __('craft/calendar.title') }}", 'icon' => 'calendar'];
        }

        if ($this->config->impersonation) {
            $special[] = ['pluralSnake' => 'impersonation', 'label' => "{{ __('craft/impersonation.title') }}", 'icon' => 'users'];
        }

        foreach ($special as $item) {
            $links[] = $this->navLink(array_merge($item, ['extraClass' => '']));
        }

        return [
            'navLinks' => implode("\n", $links),
        ];
    }

    /**
     * @param  array{pluralSnake: string, label: string, icon: string, extraClass?: string}  $item
     */
    protected function navLink(array $item): string
    {
        return $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
            'pluralSnake' => $item['pluralSnake'],
            'label' => $item['label'],
            'icon' => Icons::svg($item['icon']),
            'extraClass' => $item['extraClass'] ?? '',
        ]);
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
                'view' => 'عرض',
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
                'print' => 'طباعة',
                'exportCsv' => 'تصدير CSV',
                'copy' => 'نسخ',
                'columns' => 'الأعمدة',
            ],
            default => [
                'panelTitle' => 'Craft Panel',
                'dashboard' => 'Dashboard',
                'search' => 'Search…',
                'actions' => 'Actions',
                'create' => 'Create',
                'edit' => 'Edit',
                'view' => 'View',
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
                'print' => 'Print',
                'exportCsv' => 'Export CSV',
                'copy' => 'Copy',
                'columns' => 'Columns',
            ],
        };

        return [
            'panelTitle' => $strings['panelTitle'],
            'dashboard' => $strings['dashboard'],
            'search' => $strings['search'],
            'actions' => $strings['actions'],
            'create' => $strings['create'],
            'edit' => $strings['edit'],
            'view' => $strings['view'],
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
            'print' => $strings['print'],
            'exportCsv' => $strings['exportCsv'],
            'copy' => $strings['copy'],
            'columns' => $strings['columns'],
        ];
    }
}
