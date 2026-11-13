<?php

namespace CraftPanel\Codegen;

use CraftPanel\Plan\FileOperation;

/**
 * Project-level Activity Log code shared by the Blade and Livewire stacks:
 * a `craft_activity_log` table, an Activity model, a LogsActivity trait
 * injected into every generated model, one read-only page, a route file and
 * translations.
 *
 * A stack using this trait must expose `$modules`, `$config`, `$renderer`,
 * `$stubPath` and a stack instance with `name()`.
 */
trait BuildsActivityCode
{
    /**
     * @return list<FileOperation>
     */
    protected function activityOperations(): array
    {
        if (! $this->config->activityLog || ! in_array($this->stack->name(), ['livewire', 'blade'], true)) {
            return [];
        }

        return [
            new FileOperation(
                path: 'database/migrations/0000_00_00_000000_create_craft_activity_log_table.php',
                stub: 'activity-migration.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'app/Models/Activity.php',
                stub: 'activity-model.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'app/Models/Concerns/LogsActivity.php',
                stub: 'activity-trait.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'app/Http/Controllers/ActivityController.php',
                stub: 'activity-controller.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'resources/views/craft/activity/index.blade.php',
                stub: 'activity-view.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'routes/craft/activity.php',
                stub: 'activity-route.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/ActivityLogTest.php',
                stub: 'activity-test.stub',
                data: $this->activityTestData(),
                classification: FileOperation::GENERATED,
                module: null,
            ),
            ...array_map(
                fn (string $locale): FileOperation => new FileOperation(
                    path: 'lang/'.$locale.'/craft/activity.php',
                    stub: 'lang-activity.stub',
                    data: $this->activityLangData($locale),
                    classification: FileOperation::GENERATED,
                    module: null,
                ),
                $this->config->locales,
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function activityTestData(): array
    {
        $module = $this->modules === [] ? null : $this->modules[array_key_first($this->modules)];

        if ($module === null) {
            return [
                'imports' => '',
                'recordingTest' => '',
            ];
        }

        $model = $module->module;

        $recordingTest = <<<PHP
it('records created and deleted activity', function () {
    \$subject = {$model}::factory()->create();

    expect(Activity::query()
        ->where('subject_type', {$model}::class)
        ->where('subject_id', \$subject->getKey())
        ->where('event', 'created')
        ->exists())->toBeTrue();

    \$subject->delete();

    expect(Activity::query()
        ->where('subject_type', {$model}::class)
        ->where('subject_id', \$subject->getKey())
        ->where('event', 'deleted')
        ->exists())->toBeTrue();
});
PHP;

        return [
            'imports' => 'use App\\Models\\'.$model.';',
            'recordingTest' => $recordingTest,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function activityLangData(string $locale): array
    {
        return match ($locale) {
            'ar' => [
                'title' => 'سجل النشاط',
                'subtitle' => 'آخر التغييرات التي أُجريت على بيانات اللوحة.',
                'empty' => 'لا يوجد نشاط مسجّل بعد.',
                'when' => 'الوقت',
                'user' => 'المستخدم',
                'event' => 'الحدث',
                'subject' => 'العنصر',
                'changes' => 'الحقول المتغيرة',
                'search' => 'بحث في السجل…',
                'all_events' => 'كل الأحداث',
                'created' => 'إنشاء',
                'updated' => 'تعديل',
                'deleted' => 'حذف',
                'restored' => 'استعادة',
                'system' => 'النظام',
            ],
            default => [
                'title' => 'Activity log',
                'subtitle' => 'The latest changes made to your panel data.',
                'empty' => 'No activity recorded yet.',
                'when' => 'When',
                'user' => 'User',
                'event' => 'Event',
                'subject' => 'Subject',
                'changes' => 'Changed fields',
                'search' => 'Search the log…',
                'all_events' => 'All events',
                'created' => 'Created',
                'updated' => 'Updated',
                'deleted' => 'Deleted',
                'restored' => 'Restored',
                'system' => 'System',
            ],
        };
    }
}
