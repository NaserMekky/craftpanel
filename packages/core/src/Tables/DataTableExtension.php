<?php

namespace CraftPanel\Tables;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Pipeline\Extension;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Support\DataTableConfig;

/**
 * Opt-in DataTables enhancement for the two visual stacks.
 *
 * Nothing is emitted by default. When `project.tables.engine` is
 * `datatables`, the generator copies a local MIT-licensed DataTables bundle
 * into the app and adds a small Blade partial to the generated table views.
 * The generated app keeps working with CraftPanel uninstalled; the API stack
 * ignores this block entirely.
 */
final class DataTableExtension implements Extension
{
    protected string $stubPath;

    protected string $assetPath;

    public function __construct(?string $root = null)
    {
        $root ??= dirname(__DIR__, 2);

        $this->stubPath = $root.'/stubs';
        $this->assetPath = $root.'/resources/datatables';
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<string>
     */
    public function validate(ProjectConfig $config, array $modules): array
    {
        // The blueprint Validator owns these messages so it can point at the
        // offending YAML line. This hook stays empty for direct generator use.
        return [];
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function files(array $modules, ProjectConfig $config): array
    {
        if (! DataTableConfig::enabled($config)) {
            return [];
        }

        $operations = [
            $this->asset('public/vendor/craft/datatables/dataTables.min.js', 'dataTables.min.js'),
            $this->asset('public/vendor/craft/datatables/dataTables.min.css', 'dataTables.dataTables.min.css'),
            $this->asset('public/vendor/craft/datatables/LICENSE.txt', 'LICENSE.txt'),
        ];

        $operations[] = new FileOperation(
            path: 'resources/views/craft/partials/datatables-assets.blade.php',
            stub: $this->stubPath.'/datatables-assets.stub',
            data: [
                'pageLength' => strval(DataTableConfig::pageLength($config)),
                'searching' => DataTableConfig::searching($config) ? 'true' : 'false',
                'ordering' => DataTableConfig::ordering($config) ? 'true' : 'false',
                'info' => DataTableConfig::info($config) ? 'true' : 'false',
            ],
        );

        foreach ($config->locales as $locale) {
            $lines = [];

            foreach ($this->langData($locale) as $key => $value) {
                $lines[] = '    '.var_export($key, true).' => '.var_export($value, true).',';
            }

            $operations[] = new FileOperation(
                path: 'lang/'.$locale.'/craft/datatables.php',
                stub: $this->stubPath.'/lang-datatables.stub',
                data: ['keys' => implode("\n", $lines)],
            );
        }

        return $operations;
    }

    protected function asset(string $path, string $file): FileOperation
    {
        return new FileOperation(
            path: $path,
            stub: $this->assetPath.'/'.$file,
            data: [],
        );
    }

    /**
     * DataTables language strings. Unknown locales fall back to English.
     *
     * @return array<string, mixed>
     */
    protected function langData(string $locale): array
    {
        $english = [
            'emptyTable' => 'No data available in table',
            'info' => 'Showing _START_ to _END_ of _TOTAL_ entries',
            'infoEmpty' => 'Showing 0 to 0 of 0 entries',
            'infoFiltered' => ' (filtered from _MAX_ total entries)',
            'lengthMenu' => 'Show _MENU_ entries',
            'loadingRecords' => 'Loading...',
            'processing' => 'Processing...',
            'search' => 'Search:',
            'searchPlaceholder' => 'Search the table...',
            'zeroRecords' => 'No matching records found',
            'paginate' => [
                'first' => 'First',
                'last' => 'Last',
                'next' => 'Next',
                'previous' => 'Previous',
            ],
        ];

        if ($locale !== 'ar') {
            return $english;
        }

        return [
            'emptyTable' => 'لا توجد بيانات متاحة في الجدول',
            'info' => 'عرض _START_ إلى _END_ من أصل _TOTAL_ سجل',
            'infoEmpty' => 'عرض 0 إلى 0 من أصل 0 سجل',
            'infoFiltered' => ' (تصفية من أصل _MAX_ سجل)',
            'lengthMenu' => 'عرض _MENU_ سجل',
            'loadingRecords' => 'جارٍ التحميل...',
            'processing' => 'جارٍ المعالجة...',
            'search' => 'بحث:',
            'searchPlaceholder' => 'ابحث في الجدول...',
            'zeroRecords' => 'لا توجد سجلات مطابقة',
            'paginate' => [
                'first' => 'الأول',
                'last' => 'الأخير',
                'next' => 'التالي',
                'previous' => 'السابق',
            ],
        ];
    }
}
