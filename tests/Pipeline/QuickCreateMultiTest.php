<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;

/**
 * Generate a module with two quick-create relations through a real stack.
 */
function quick_multi_generate(string $stack): string
{
    $test = test();

    $root = $test->blueprintRoot(['stack' => $stack, 'locales' => ['en']], [
        'project.yaml' => $test->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client', 'display' => 'name', 'quickCreate' => true],
            ['type' => 'belongsTo', 'related' => 'Tag', 'display' => 'name', 'quickCreate' => true],
        ]]),
        'client.yaml' => $test->baseModule('Client', ['fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'email', 'type' => 'email', 'rules' => ['required']],
        ]]),
        'tag.yaml' => $test->baseModule('Tag', ['fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'color', 'type' => 'string'],
        ]]),
    ]);

    $stacks = app(StackRegistry::class);
    $generator = new Generator(
        new BlueprintLoader($root),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $stacks,
        new StubRenderer,
    );

    [$config, $modules] = $generator->load();

    $output = $test->tempDir('/quick-multi-'.$stack);
    $manifest = new ManifestStore($output.'/.craft/manifest.json');
    $plan = $generator->plan($config, $modules, null, $manifest);
    $generator->execute($output, $stacks->get($stack), $plan, $manifest);

    return $output;
}

it('keeps multiple livewire quick-create relations independent', function () {
    $output = quick_multi_generate('livewire');

    $component = (string) file_get_contents($output.'/app/Livewire/Projects/Form.php');
    $view = (string) file_get_contents($output.'/resources/views/livewire/projects/form.blade.php');
    $test = (string) file_get_contents($output.'/tests/Feature/Craft/ProjectTest.php');

    expect($component)
        ->toContain("'client_id' => [")
        ->toContain("'tag_id' => [")
        ->toContain('public function createQuickClientId(): void')
        ->toContain('public function createQuickTagId(): void')
        ->toContain("'quick.client_id.email' => ['required', 'email', 'string', 'max:255']")
        ->toContain("'quick.tag_id.color' => ['nullable', 'string', 'max:255']")
        ->and($view)
        ->toContain("openQuickCreate('client_id')")
        ->toContain("openQuickCreate('tag_id')")
        ->and($test)
        ->toContain("it('quick-creates a client from the project form'")
        ->toContain("it('quick-creates a tag from the project form'");
});

it('keeps multiple blade quick-create relations independent', function () {
    $output = quick_multi_generate('blade');

    $controller = (string) file_get_contents($output.'/app/Http/Controllers/ProjectController.php');
    $form = (string) file_get_contents($output.'/resources/views/craft/projects/form.blade.php');
    $modal = (string) file_get_contents($output.'/resources/views/craft/projects/quick-create.blade.php');
    $test = (string) file_get_contents($output.'/tests/Feature/Craft/ProjectTest.php');

    expect($controller)
        ->toContain("'client_id' => [")
        ->toContain("'tag_id' => [")
        ->toContain('$rules = match ($column) {')
        ->toContain("'quick.client_id.email' => ['required', 'email', 'string', 'max:255']")
        ->toContain("'quick.tag_id.color' => ['nullable', 'string', 'max:255']")
        ->toContain("\$definition['model']::create(\$validated['quick'][\$column])")
        ->and($form)
        ->toContain('data-craft-quick-open="client_id"')
        ->toContain('data-craft-quick-open="tag_id"')
        ->and($modal)
        ->toContain('id="craft-quick-{{ $column }}"')
        ->toContain('route(\'craft.projects.quick.store\', $column)')
        ->and($test)
        ->toContain("it('quick-creates a client from the project form'")
        ->toContain("it('quick-creates a tag from the project form'");
});
