<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\Stack;
use CraftPanel\Support\StackRegistry;
use CraftPanel\Tests\Pipeline\FakeStack;

/**
 * Build a Generator wired to the given stack (bypassing Laravel's container).
 */
function craft_generator(Stack $stack): Generator
{
    $registry = new StackRegistry;

    $registry->register($stack);

    return new Generator(
        new BlueprintLoader(sys_get_temp_dir()),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $registry,
        new StubRenderer,
    );
}

/**
 * A plan input: one fake module with the given operations.
 *
 * @param  list<FileOperation>  $operations
 * @return array{0: ProjectConfig, 1: array<string, mixed>}
 */
function craft_plan_input(array $operations): array
{
    $config = new ProjectConfig(name: 'Fake', stack: 'fake');

    $module = ModuleDefinition::fromArray([
        'module' => 'Thing',
        'fields' => [['name' => 'title', 'type' => 'string', 'rules' => ['required']]],
    ], 'craft/modules/thing.yaml');

    $stack = new FakeStack(test()->stubs, $operations);

    return [$config, $module, $stack];
}

beforeEach(function () {
    $this->stubs = $this->tempDir('/stubs');

    file_put_contents($this->stubs.'/thing.stub', "<?php\n\n// generated for {{ value }}\n\n// @craft:custom start\n// placeholder\n// @craft:custom end\n");

    file_put_contents($this->stubs.'/plain.stub', "<?php\n\n// generated for {{ value }}\n");

    $this->root = $this->tempDir('/target');
});

it('creates files and records them in the manifest', function () {
    $operations = [
        new FileOperation(
            path: 'app/Models/Thing.php',
            stub: 'thing.stub',
            data: ['value' => 'v1'],
            classification: FileOperation::HYBRID,
            module: 'thing',
        ),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $plan = craft_generator($stack)->plan($config, ['Thing' => $module], null, $manifest);

    $result = craft_generator($stack)->execute($this->root, $stack, $plan, $manifest);

    expect($result->created)->toBe(['app/Models/Thing.php'])
        ->and($result->conflicts)->toBe([])
        ->and(is_file($this->root.'/app/Models/Thing.php'))->toBeTrue();

    $recorded = $manifest->read();

    expect($recorded['stack'])->toBe('fake')
        ->and($recorded['theme'])->toBe('testing')
        ->and(array_keys($recorded['files']))->toBe(['app/Models/Thing.php'])
        ->and($recorded['files']['app/Models/Thing.php']['class'])->toBe(FileOperation::HYBRID)
        ->and($recorded['files']['app/Models/Thing.php']['module'])->toBe('thing');
});

it('regenerates untouched files without conflicts and stays idempotent', function () {
    $operations = [
        new FileOperation('app/Models/Thing.php', 'thing.stub', ['value' => 'v1'], FileOperation::HYBRID, 'thing'),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    $first = file_get_contents($this->root.'/app/Models/Thing.php');

    $result = $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    expect($result->created)->toBe([])
        ->and($result->conflicts)->toBe([])
        ->and($result->updated)->toBe(['app/Models/Thing.php'])
        ->and(file_get_contents($this->root.'/app/Models/Thing.php'))->toBe($first);
});

it('reports conflicts instead of clobbering hand-edited generated files', function () {
    $operations = [
        new FileOperation('app/Models/Thing.php', 'thing.stub', ['value' => 'v1'], FileOperation::GENERATED, 'thing'),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    file_put_contents($this->root.'/app/Models/Thing.php', '// hand edit');

    $result = $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    expect($result->conflicts)->toBe(['app/Models/Thing.php'])
        ->and(file_get_contents($this->root.'/app/Models/Thing.php'))->toBe('// hand edit')
        ->and(is_file($this->root.'/app/Models/Thing.php.bak'))->toBeFalse();
});

it('backs up and overwrites hand-edited files when forced', function () {
    $operations = [
        new FileOperation('app/Models/Thing.php', 'thing.stub', ['value' => 'v2'], FileOperation::GENERATED, 'thing'),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $seedOperations = [
        new FileOperation('app/Models/Thing.php', 'thing.stub', ['value' => 'v1'], FileOperation::GENERATED, 'thing'),
    ];

    [$seedConfig, $seedModule, $seedStack] = craft_plan_input($seedOperations);

    $generator->execute($this->root, $seedStack, $generator->plan($seedConfig, ['Thing' => $seedModule], null, $manifest), $manifest);

    file_put_contents($this->root.'/app/Models/Thing.php', '// hand edit');

    $result = $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest, force: true);

    expect($result->conflicts)->toBe([])
        ->and(file_get_contents($this->root.'/app/Models/Thing.php'))->toContain('// generated for v2')
        ->and(file_get_contents($this->root.'/app/Models/Thing.php.bak'))->toBe('// hand edit');
});

it('flags foreign files that exist without a manifest entry', function () {
    @mkdir($this->root.'/app/Models', 0777, true);

    file_put_contents($this->root.'/app/Models/Thing.php', 'foreign content');

    $operations = [
        new FileOperation('app/Models/Thing.php', 'thing.stub', ['value' => 'v1'], FileOperation::GENERATED, 'thing'),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $result = $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    expect($result->conflicts)->toBe(['app/Models/Thing.php'])
        ->and(file_get_contents($this->root.'/app/Models/Thing.php'))->toBe('foreign content');
});

it('never overwrites user-owned files after their first generation', function () {
    $operations = [
        new FileOperation('tests/Craft/Helpers.php', 'plain.stub', ['value' => 'first'], FileOperation::USER_OWNED, null),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    file_put_contents($this->root.'/tests/Craft/Helpers.php', '// my own helpers');

    $changed = [
        new FileOperation('tests/Craft/Helpers.php', 'plain.stub', ['value' => 'second'], FileOperation::USER_OWNED, null),
    ];

    [$newConfig, $newModule, $newStack] = craft_plan_input($changed);

    $result = craft_generator($newStack)->execute($this->root, $newStack, craft_generator($newStack)->plan($newConfig, ['Thing' => $newModule], null, $manifest), $manifest);

    expect($result->skipped)->toBe(['tests/Craft/Helpers.php'])
        ->and(file_get_contents($this->root.'/tests/Craft/Helpers.php'))->toBe('// my own helpers');
});

it('preserves custom regions of hybrid files across regenerations', function () {
    $operations = [
        new FileOperation('app/Models/Thing.php', 'thing.stub', ['value' => 'v1'], FileOperation::HYBRID, 'thing'),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    $model = $this->root.'/app/Models/Thing.php';

    file_put_contents($model, str_replace(
        '// placeholder',
        'public function secret(): bool { return true; }',
        (string) file_get_contents($model),
    ));

    $generator->execute($this->root, $stack, $generator->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    expect(file_get_contents($model))->toContain('public function secret(): bool { return true; }')
        ->and(file_get_contents($model))->not->toContain('// placeholder');
});

it('keeps manifest entries for files outside the current run', function () {
    $other = [
        new FileOperation('app/Models/Other.php', 'plain.stub', ['value' => 'other'], FileOperation::GENERATED, 'other'),
    ];

    [$otherConfig, $otherModule, $otherStack] = craft_plan_input($other);

    $generator = craft_generator($otherStack);

    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    $generator->execute($this->root, $otherStack, $generator->plan($otherConfig, ['Thing' => $otherModule], null, $manifest), $manifest);

    $thing = [
        new FileOperation('app/Models/Thing.php', 'plain.stub', ['value' => 'thing'], FileOperation::GENERATED, 'thing'),
    ];

    [$config, $module, $stack] = craft_plan_input($thing);

    craft_generator($stack)->execute($this->root, $stack, craft_generator($stack)->plan($config, ['Thing' => $module], null, $manifest), $manifest);

    expect(array_keys($manifest->read()['files']))->toBe([
        'app/Models/Other.php',
        'app/Models/Thing.php',
    ]);
});

it('reuses previous migration timestamps so regeneration stays idempotent across days', function () {
    $manifest = new ManifestStore($this->root.'/.craft/manifest.json');

    // Pretend a migration was written on an older day.
    $manifest->write('fake', 'testing', [
        'database/migrations/2020_01_01_000001_create_things_table.php' => [
            'class' => FileOperation::GENERATED,
            'hash' => ManifestStore::hashContent('old'),
            'module' => 'thing',
        ],
    ]);

    @mkdir($this->root.'/database/migrations', 0777, true);

    file_put_contents($this->root.'/database/migrations/2020_01_01_000001_create_things_table.php', 'old');

    $operations = [
        new FileOperation(
            'database/migrations/0000_00_00_000000_create_things_table.php',
            'plain.stub',
            ['value' => 'fresh'],
            FileOperation::GENERATED,
            'thing',
        ),
    ];

    [$config, $module, $stack] = craft_plan_input($operations);

    $generator = craft_generator($stack);

    $plan = $generator->plan($config, ['Thing' => $module], null, $manifest);

    expect($plan)->toHaveCount(1)
        ->and($plan[0]->path)->toBe('database/migrations/2020_01_01_000001_create_things_table.php');

    $result = $generator->execute($this->root, $stack, $plan, $manifest);

    expect($result->conflicts)->toBe([])
        ->and(file_get_contents($this->root.'/database/migrations/2020_01_01_000001_create_things_table.php'))->toContain('generated for fresh');
});
