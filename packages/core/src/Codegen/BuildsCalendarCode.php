<?php

namespace CraftPanel\Codegen;

use CraftPanel\Definitions\CalendarDefinition;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;
use Illuminate\Support\Str;

/**
 * Project-level Calendar code shared by the Blade and Livewire stacks: one
 * month grid that aggregates events from date fields across modules, a route
 * file, translations and a generated feature test.
 *
 * A stack using this trait must expose `$modules`, `$config`, `$renderer`,
 * `$stubPath` and a stack instance with `name()`.
 */
trait BuildsCalendarCode
{
    /** @var list<string> */
    protected array $calendarPalette = [
        '#4f46e5', '#0ea5e9', '#10b981', '#f59e0b',
        '#ef4444', '#8b5cf6', '#ec4899', '#14b8a6',
    ];

    /**
     * @return list<FileOperation>
     */
    protected function calendarOperations(): array
    {
        if ($this->config->calendar === [] || ! in_array($this->stack->name(), ['livewire', 'blade'], true)) {
            return [];
        }

        return [
            new FileOperation(
                path: 'app/Http/Controllers/CalendarController.php',
                stub: 'calendar-controller.stub',
                data: $this->calendarControllerData(),
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'resources/views/craft/calendar/index.blade.php',
                stub: 'calendar-view.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'routes/craft/calendar.php',
                stub: 'calendar-route.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/CalendarTest.php',
                stub: 'calendar-test.stub',
                data: $this->calendarTestData(),
                classification: FileOperation::GENERATED,
                module: null,
            ),
            ...array_map(
                fn (string $locale): FileOperation => new FileOperation(
                    path: 'lang/'.$locale.'/craft/calendar.php',
                    stub: 'lang-calendar.stub',
                    data: $this->calendarLangData($locale),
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
    protected function calendarControllerData(): array
    {
        $sources = [];

        foreach ($this->config->calendar as $index => $source) {
            $module = $this->modules[$source->module] ?? null;

            if ($module === null) {
                continue;
            }

            $labels = $source->label;

            if (! isset($labels['en'])) {
                $labels['en'] = $source->labelFor('en');
            }

            $sources[] = [
                'model' => $module->modelFqn,
                'module' => $module->module,
                'route' => 'craft.'.Str::snake(Str::pluralStudly($module->module)).'.'.$this->calendarRouteAction(),
                'date_field' => $source->dateField,
                'end_field' => $source->endField,
                'title_field' => $this->calendarTitleField($module, $source),
                'color' => $source->color ?? $this->calendarPalette[$index % count($this->calendarPalette)],
                'labels' => $labels,
            ];
        }

        return [
            'calendarSources' => var_export($sources, true),
        ];
    }

    /**
     * The Livewire stack has no show route, so events link to the edit form;
     * the Blade stack links to the read-only show page.
     */
    protected function calendarRouteAction(): string
    {
        return $this->stack->name() === 'livewire' ? 'edit' : 'show';
    }

    protected function calendarTitleField(ResolvedModule $module, CalendarDefinition $source): string
    {
        if ($source->titleField !== null && $source->titleField !== '') {
            return $source->titleField;
        }

        foreach (['name', 'title', 'label', 'subject'] as $candidate) {
            if ($module->field($candidate) !== null) {
                return $candidate;
            }
        }

        foreach ($module->fields as $field) {
            if (in_array($field->definition->type, ['string', 'text', 'email', 'phone', 'url', 'enum', 'select'], true)) {
                return $field->definition->name;
            }
        }

        return 'id';
    }

    /**
     * @return array<string, string>
     */
    protected function calendarTestData(): array
    {
        $source = null;
        $module = null;

        foreach ($this->config->calendar as $candidate) {
            $resolved = $this->modules[$candidate->module] ?? null;

            if ($resolved !== null) {
                $source = $candidate;
                $module = $resolved;

                break;
            }
        }

        if ($source === null || $module === null) {
            return [
                'imports' => '',
                'seedLine' => '',
                'assertion' => '',
            ];
        }

        $titleField = $this->calendarTitleField($module, $source);
        $titleValue = $titleField === 'id' ? null : 'Calendar smoke event';
        $payload = [$source->dateField => '2026-05-15'];

        if ($titleValue !== null) {
            $payload[$titleField] = $titleValue;
        }

        $payloadCode = var_export($payload, true);

        return [
            'imports' => 'use App\\Models\\'.$module->module.';',
            'seedLine' => $module->module.'::factory()->create('.$payloadCode.');',
            'assertion' => $titleValue === null
                ? ''
                : "\n        ->assertSee(".var_export($titleValue, true).')',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function calendarLangData(string $locale): array
    {
        $weekdays = $locale === 'ar'
            ? ['mon' => 'الإثنين', 'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة', 'sat' => 'السبت', 'sun' => 'الأحد']
            : ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];

        $strings = match ($locale) {
            'ar' => [
                'title' => 'التقويم',
                'subtitle' => 'مواعيد الموديولات في عرض شهري واحد.',
                'today' => 'اليوم',
                'previous' => 'الشهر السابق',
                'next' => 'الشهر التالي',
                'no_events' => 'لا توجد أحداث في هذا الشهر.',
                'all_day' => 'طوال اليوم',
                'legend' => 'المصادر',
            ],
            default => [
                'title' => 'Calendar',
                'subtitle' => 'Module dates in one monthly view.',
                'today' => 'Today',
                'previous' => 'Previous month',
                'next' => 'Next month',
                'no_events' => 'No events this month.',
                'all_day' => 'All day',
                'legend' => 'Sources',
            ],
        };

        return [
            'title' => $strings['title'],
            'subtitle' => $strings['subtitle'],
            'today' => $strings['today'],
            'previous' => $strings['previous'],
            'next' => $strings['next'],
            'no_events' => $strings['no_events'],
            'all_day' => $strings['all_day'],
            'legend' => $strings['legend'],
            'weekdays' => var_export($weekdays, true),
        ];
    }
}
