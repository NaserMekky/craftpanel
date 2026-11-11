<?php

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Resolve\RelationGraph;
use CraftPanel\Resolve\RelationGraphCycle;

/**
 * @param  array<string, array<string, mixed>>  $blueprints
 * @return array<string, ModuleDefinition>
 */
function craft_modules(array $blueprints): array
{
    $modules = [];

    foreach ($blueprints as $key => $blueprint) {
        $modules[$key] = ModuleDefinition::fromArray($blueprint, 'craft/modules/'.strtolower($key).'.yaml');
    }

    return $modules;
}

it('places foreign-key targets before their dependents', function () {
    $modules = craft_modules([
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client'],
        ]]),
        'Client' => $this->baseModule('Client'),
    ]);

    $order = RelationGraph::order($modules);

    expect($order)->toBe(['Client', 'Project']);
});

it('treats hasMany as a dependency of the owning module', function () {
    $modules = craft_modules([
        'Client' => $this->baseModule('Client', ['relations' => [
            ['type' => 'hasMany', 'related' => 'Project'],
        ]]),
        'Project' => $this->baseModule('Project'),
    ]);

    $order = RelationGraph::order($modules);

    expect($order)->toBe(['Client', 'Project']);
});

it('orders multi-level chains correctly', function () {
    $modules = craft_modules([
        'Comment' => $this->baseModule('Comment', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Task'],
        ]]),
        'Task' => $this->baseModule('Task', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Project'],
        ]]),
        'Project' => $this->baseModule('Project', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Client'],
        ]]),
        'Client' => $this->baseModule('Client'),
        'Tag' => $this->baseModule('Tag'),
    ]);

    $order = RelationGraph::order($modules);

    $client = array_search('Client', $order, true);
    $project = array_search('Project', $order, true);
    $task = array_search('Task', $order, true);
    $comment = array_search('Comment', $order, true);

    expect($client)->toBeLessThan($project)
        ->and($project)->toBeLessThan($task)
        ->and($task)->toBeLessThan($comment)
        ->and($order)->toContain('Tag');
});

it('ignores self references and unknown modules', function () {
    $modules = craft_modules([
        'Category' => $this->baseModule('Category', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Category'],
            ['type' => 'hasMany', 'related' => 'Ghost'],
        ]]),
    ]);

    expect(RelationGraph::order($modules))->toBe(['Category']);
});

it('detects circular foreign keys', function () {
    $modules = craft_modules([
        'Invoice' => $this->baseModule('Invoice', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Payment'],
        ]]),
        'Payment' => $this->baseModule('Payment', ['relations' => [
            ['type' => 'belongsTo', 'related' => 'Invoice'],
        ]]),
    ]);

    RelationGraph::order($modules);
})->throws(RelationGraphCycle::class, 'Circular relation detected');
