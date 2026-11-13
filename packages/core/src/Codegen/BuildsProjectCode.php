<?php

namespace CraftPanel\Codegen;

use CraftPanel\Plan\FileOperation;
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
        $links = [];

        foreach ($this->modules as $module) {
            $pluralSnake = Str::snake(Str::pluralStudly($module->module));

            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => $pluralSnake,
                'label' => "{{ __('craft/{$pluralSnake}.title') }}",
            ]);
        }

        if ($this->config->reports !== []) {
            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => 'reports',
                'label' => "{{ __('craft/reports.title') }}",
            ]);
        }

        if ($this->config->settings !== []) {
            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => 'settings',
                'label' => "{{ __('craft/settings.title') }}",
            ]);
        }

        if ($this->config->activityLog) {
            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => 'activity',
                'label' => "{{ __('craft/activity.title') }}",
            ]);
        }

        if ($this->config->calendar !== []) {
            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => 'calendar',
                'label' => "{{ __('craft/calendar.title') }}",
            ]);
        }

        if ($this->config->impersonation) {
            $links[] = $this->renderer->renderSub($this->stubPath.'/nav-link.stub', [
                'pluralSnake' => 'impersonation',
                'label' => "{{ __('craft/impersonation.title') }}",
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
        ];
    }
}
