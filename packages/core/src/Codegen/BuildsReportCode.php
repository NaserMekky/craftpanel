<?php

namespace CraftPanel\Codegen;

use CraftPanel\Definitions\ReportDefinition;
use CraftPanel\Plan\FileOperation;
use Illuminate\Support\Str;

/**
 * Project-level Reports Lite code shared by the Blade and Livewire stacks:
 * one dashboard controller, one view, one route file and translations.
 *
 * A stack using this trait must expose `$modules`, `$config`, `$renderer`
 * and `$stubPath`.
 */
trait BuildsReportCode
{
    /**
     * @return list<FileOperation>
     */
    protected function reportOperations(): array
    {
        if ($this->config->reports === []) {
            return [];
        }

        return [
            new FileOperation(
                path: 'app/Http/Controllers/ReportController.php',
                stub: 'report-controller.stub',
                data: $this->reportControllerData(),
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'resources/views/craft/reports/index.blade.php',
                stub: 'report-view.stub',
                data: [],
                classification: FileOperation::HYBRID,
                module: null,
            ),
            new FileOperation(
                path: 'routes/craft/reports.php',
                stub: 'report-route.stub',
                data: [],
                classification: FileOperation::GENERATED,
                module: null,
            ),
            new FileOperation(
                path: 'tests/Feature/Craft/ReportsTest.php',
                stub: 'report-test.stub',
                data: $this->reportTestData(),
                classification: FileOperation::GENERATED,
                module: null,
            ),
            ...array_map(
                fn (string $locale): FileOperation => new FileOperation(
                    path: 'lang/'.$locale.'/craft/reports.php',
                    stub: 'lang-reports.stub',
                    data: $this->reportLangData($locale),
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
    protected function reportControllerData(): array
    {
        $definitions = [];

        foreach ($this->config->reports as $report) {
            $definitions[] = $this->reportDefinitionData($report);
        }

        return [
            'reportDefinitions' => var_export($definitions, true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function reportDefinitionData(ReportDefinition $report): array
    {
        $module = $this->modules[Str::studly($report->module)] ?? null;

        $fieldType = null;

        if ($module !== null && $report->groupBy !== null) {
            foreach ($module->fields as $field) {
                if ($field->definition->name === $report->groupBy) {
                    $fieldType = $field->definition->type;

                    break;
                }
            }
        }

        $isDate = in_array($report->groupBy, ReportDefinition::TIMESTAMP_COLUMNS, true)
            || in_array($fieldType, ['date', 'datetime'], true);

        $granularity = $report->dateGranularity;

        if ($granularity === null && $isDate) {
            $granularity = $fieldType === 'date' ? 'day' : 'month';
        }

        $labels = $report->label;

        if (! isset($labels['en'])) {
            $labels['en'] = $report->labelFor('en');
        }

        return [
            'name' => $report->name,
            'model' => 'App\\Models\\'.Str::studly($report->module),
            'type' => $report->type,
            'group_by' => $report->groupBy,
            'aggregate' => $report->aggregate,
            'field' => $report->field,
            'date_granularity' => $granularity,
            'limit' => $report->limit,
            'labels' => $labels,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function reportTestData(): array
    {
        $models = [];

        foreach ($this->config->reports as $report) {
            $models[Str::studly($report->module)] = true;
        }

        $imports = [];
        $seeds = [];

        foreach (array_keys($models) as $model) {
            $imports[] = 'use App\\Models\\'.$model.';';
            $seeds[] = '    '.$model.'::factory()->count(3)->create();';
        }

        return [
            'imports' => implode("\n", $imports),
            'seedLines' => implode("\n", $seeds),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function reportLangData(string $locale): array
    {
        $strings = match ($locale) {
            'ar' => [
                'title' => 'التقارير',
                'subtitle' => 'نظرة سريعة على بيانات لوحتك.',
                'empty' => 'لا توجد تقارير معرّفة بعد — أضفها تحت project.reports في craft.yaml.',
                'no_data' => 'لا توجد بيانات لعرضها.',
                'total' => 'الإجمالي',
                'count' => 'العدد',
                'sum' => 'المجموع',
                'avg' => 'المتوسط',
                'min' => 'الأدنى',
                'max' => 'الأعلى',
                'table_label' => 'القيمة',
                'rows' => 'الصفوف',
            ],
            default => [
                'title' => 'Reports',
                'subtitle' => 'A quick read on the data behind your panel.',
                'empty' => 'No reports defined yet — add them under project.reports in craft.yaml.',
                'no_data' => 'No data to display.',
                'total' => 'Total',
                'count' => 'Count',
                'sum' => 'Sum',
                'avg' => 'Average',
                'min' => 'Minimum',
                'max' => 'Maximum',
                'table_label' => 'Value',
                'rows' => 'Rows',
            ],
        };

        return $strings;
    }
}
