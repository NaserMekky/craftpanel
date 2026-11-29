<?php

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;
use CraftPanel\Tables\DataTableExtension;

/**
 * Opt-in DataTables: local assets only, visual stacks only, default untouched.
 */
function datatables_panel(string $stack, ?array $tables = null, array $project = []): array
{
    $test = test();

    $overrides = ['stack' => $stack, 'locales' => ['en', 'ar']] + $project;

    if ($tables !== null) {
        $overrides['tables'] = $tables;
    }

    $root = $test->blueprintRoot($overrides, [
        'project.yaml' => $test->baseModule('Project'),
    ]);

    $stacks = app(StackRegistry::class);

    $generator = new Generator(
        new BlueprintLoader($root),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $stacks,
        new StubRenderer,
        [new DataTableExtension],
    );

    [$config, $modules] = $generator->load();

    $output = $test->tempDir('/datatables-'.$stack.'-'.($tables === null ? 'off' : 'on'));
    $manifest = new ManifestStore($output.'/.craft/manifest.json');
    $plan = $generator->plan($config, $modules, null, $manifest);
    $generator->execute($output, $stacks->get($stack), $plan, $manifest);

    return [$output, $config];
}

it('keeps the default generated panel free of DataTables assets', function () {
    [$output] = datatables_panel('livewire');

    expect(is_file($output.'/public/vendor/craft/datatables/dataTables.min.js'))->toBeFalse()
        ->and(is_file($output.'/resources/views/craft/partials/datatables-assets.blade.php'))->toBeFalse()
        ->and((string) file_get_contents($output.'/resources/views/livewire/projects/table.blade.php'))
        ->toContain("@includeIf('craft.partials.datatables-assets')")
        ->not->toContain('new DataTable');
});

it('generates a local DataTables bundle for the livewire stack', function () {
    [$output] = datatables_panel('livewire', ['engine' => 'datatables']);

    $js = (string) file_get_contents($output.'/public/vendor/craft/datatables/dataTables.min.js');
    $css = (string) file_get_contents($output.'/public/vendor/craft/datatables/dataTables.min.css');
    $license = (string) file_get_contents($output.'/public/vendor/craft/datatables/LICENSE.txt');
    $partial = (string) file_get_contents($output.'/resources/views/craft/partials/datatables-assets.blade.php');
    $arabic = (string) file_get_contents($output.'/lang/ar/craft/datatables.php');
    $english = (string) file_get_contents($output.'/lang/en/craft/datatables.php');

    expect($js)->toContain('DataTables 3')
        ->and($css)->toContain('--dt_')
        ->and($license)->toContain('MIT License')
        ->and($partial)
        ->toContain("asset('vendor/craft/datatables/dataTables.min.js')")
        ->toContain("asset('vendor/craft/datatables/dataTables.min.css')")
        ->toContain('new DataTable(table, options)')
        ->toContain("@json(__('craft/datatables'))")
        ->toContain("[dir='rtl'] .dt-container")
        ->toContain("document.addEventListener('livewire:update', destroy)")
        ->toContain("document.addEventListener('livewire:updated', boot)")
        ->toContain('paging: false')
        ->and($arabic)->toContain('لا توجد بيانات متاحة في الجدول')
        ->and($english)->toContain('No data available in table');
});

it('honours table options on the blade stack', function () {
    [$output] = datatables_panel('blade', [
        'engine' => 'datatables',
        'page_length' => 10,
        'searching' => false,
        'ordering' => false,
        'info' => true,
    ]);

    $partial = (string) file_get_contents($output.'/resources/views/craft/partials/datatables-assets.blade.php');
    $view = (string) file_get_contents($output.'/resources/views/craft/projects/index.blade.php');

    expect($partial)
        ->toContain('pageLength: 10')
        ->toContain('searching: false')
        ->toContain('ordering: false')
        ->toContain('info: true')
        ->and($view)->toContain("@includeIf('craft.partials.datatables-assets')");
});

it('ignores the tables block on the headless api stack', function () {
    [$output] = datatables_panel('api', ['engine' => 'datatables']);

    expect(is_file($output.'/public/vendor/craft/datatables/dataTables.min.js'))->toBeFalse()
        ->and(is_file($output.'/resources/views/craft/partials/datatables-assets.blade.php'))->toBeFalse();
});

it('rejects invalid table settings before generating', function (mixed $tables, string $message) {
    $root = test()->blueprintRoot([
        'stack' => 'livewire',
        'tables' => $tables,
    ], [
        'project.yaml' => test()->baseModule('Project'),
    ]);

    $generator = new Generator(
        new BlueprintLoader($root),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        app(StackRegistry::class),
        new StubRenderer,
        [new DataTableExtension],
    );

    expect(fn () => $generator->load())->toThrow(BlueprintException::class, $message);
})->with([
    'not a mapping' => ['datatables', "'project.tables' must be a mapping"],
    'unknown engine' => [['engine' => 'legacy'], 'table engine [legacy] is not supported'],
    'unknown key' => [['engine' => 'datatables', 'cols' => 4], 'uses unknown keys: cols'],
    'bad page length' => [['engine' => 'datatables', 'page_length' => 0], 'must be a positive number'],
]);
