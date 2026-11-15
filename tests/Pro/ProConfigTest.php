<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Pro\ProConfig;

function pro_config(array $project): ProConfig
{
    return ProConfig::fromProject(ProjectConfig::fromArray(['project' => $project]));
}

function pro_modules(): array
{
    $loader = new BlueprintLoader(dirname(__DIR__, 2).'/demo-app-pro');

    [, $modules] = $loader->load();

    return $modules;
}

it('is disabled when the project has no pro block', function () {
    $pro = pro_config(['name' => 'Free']);

    expect($pro->enabled)->toBeFalse()
        ->and($pro->hasAnything())->toBeFalse();
});

it('normalises every pro feature from craft.yaml', function () {
    $pro = pro_config([
        'activity_log' => true,
        'pro' => [
            'notifications' => true,
            'audit_ui' => true,
            'import_export' => ['client', 'Project'],
            'approvals' => 'Project',
            'tree' => ['Category'],
            'tenancy' => ['model' => 'workspace', 'foreign_key' => 'WorkspaceId'],
            'advanced_reports' => [
                'name' => 'by_status',
                'module' => 'project',
                'group_by' => 'status',
                'aggregate' => 'count',
            ],
        ],
    ]);

    expect($pro->enabled)->toBeTrue()
        ->and($pro->notifications)->toBeTrue()
        ->and($pro->auditUi)->toBeTrue()
        ->and($pro->activityLog)->toBeTrue()
        ->and($pro->importExportModules)->toBe(['Client', 'Project'])
        ->and($pro->approvalModules)->toBe(['Project'])
        ->and($pro->treeModules)->toBe(['Category'])
        ->and($pro->tenancy)->toBe([
            'model' => 'Workspace',
            'foreign_key' => 'workspace_id',
            'slug_column' => 'slug',
            'name_column' => 'name',
        ])
        ->and($pro->advancedReports)->toHaveCount(1)
        ->and($pro->advancedReports[0]['name'])->toBe('by_status')
        ->and($pro->advancedReports[0]['module'])->toBe('Project')
        ->and($pro->advancedReports[0]['group_by'])->toBe('status');
});

it('can switch individual features off', function () {
    $pro = pro_config([
        'pro' => [
            'notifications' => false,
            'audit_ui' => ['enabled' => false],
            'tenancy' => ['enabled' => false, 'model' => 'Tenant'],
        ],
    ]);

    expect($pro->enabled)->toBeTrue()
        ->and($pro->notifications)->toBeFalse()
        ->and($pro->auditUi)->toBeFalse()
        ->and($pro->hasTenancy())->toBeFalse()
        ->and($pro->hasAnything())->toBeFalse();
});

it('reports unknown modules and incomplete reports', function () {
    $pro = pro_config([
        'pro' => [
            'import_export' => ['Missing'],
            'approvals' => ['Gone'],
            'tree' => ['Nope'],
            'advanced_reports' => [
                ['name' => 'broken', 'module' => 'Absent', 'type' => 'pie'],
                ['name' => 'sums', 'module' => 'Task', 'aggregate' => 'sum'],
            ],
        ],
    ]);

    $errors = $pro->validate(pro_modules());

    expect($errors)->toContain('project.pro.import_export references unknown module [Missing].')
        ->and($errors)->toContain('project.pro.approvals references unknown module [Gone].')
        ->and($errors)->toContain('project.pro.tree references unknown module [Nope].')
        ->and($errors)->toContain('project.pro.advanced_reports.0 references unknown module [Absent].')
        ->and($errors)->toContain('project.pro.advanced_reports.0.type must be bar, line, donut or table.')
        ->and($errors)->toContain('project.pro.advanced_reports.1.column is required for sum/avg aggregates.');
});

it('requires the activity log before enabling the audit ui', function () {
    $pro = pro_config(['pro' => ['audit_ui' => true]]);

    expect($pro->validate(pro_modules()))
        ->toContain('project.pro.audit_ui requires project.activity_log: true.');
});

it('accepts the kitchen-sink pro blueprint', function () {
    $loader = new BlueprintLoader(dirname(__DIR__, 2).'/demo-app-pro');

    [$config, $modules] = $loader->load();

    $pro = ProConfig::fromProject($config);

    expect($pro->validate($modules))->toBe([]);
});
