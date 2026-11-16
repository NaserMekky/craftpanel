<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Pro\Licensing\LicenseManager;
use CraftPanel\Pro\ProExtension;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;
use CraftPanel\Tests\Support\Licenses;

function pro_generator(): Generator
{
    return new Generator(
        new BlueprintLoader(dirname(__DIR__, 2).'/demo-app-pro'),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        app(StackRegistry::class),
        new StubRenderer,
        [new ProExtension],
    );
}

function pro_plan_paths(string $stack = 'livewire'): array
{
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $config = new ProjectConfig(
        name: $config->name,
        stack: $stack,
        theme: $config->theme,
        locales: $config->locales,
        defaultLocale: $config->defaultLocale,
        schema: $config->schema,
        reports: $config->reports,
        settings: $config->settings,
        activityLog: $config->activityLog,
        calendar: $config->calendar,
        impersonation: $config->impersonation,
        raw: $config->raw,
    );

    return array_map(
        static fn ($operation): string => $operation->path,
        $generator->plan($config, $modules),
    );
}

it('plans every enabled pro feature', function () {
    $paths = pro_plan_paths();

    foreach ([
        'resources/views/craft/pro-navigation.blade.php',
        'lang/en/craft/pro.php',
        'lang/ar/craft/pro.php',
        'app/Models/CraftNotification.php',
        'app/Http/Controllers/CraftNotificationController.php',
        'app/Http/Controllers/CraftAuditController.php',
        'app/Http/Controllers/CraftImportExportController.php',
        'app/Http/Controllers/CraftApprovalController.php',
        'app/Models/CraftApproval.php',
        'app/Http/Controllers/CraftTreeController.php',
        'app/Http/Controllers/CraftAdvancedReportController.php',
        'app/Http/Controllers/CraftTenantController.php',
        'app/Models/Tenant.php',
        'app/Support/TenantContext.php',
        'app/Http/Middleware/ResolveTenant.php',
        'routes/craft/pro-notifications.php',
        'routes/craft/pro-audit.php',
        'routes/craft/pro-import-export.php',
        'routes/craft/pro-approvals.php',
        'routes/craft/pro-tree.php',
        'routes/craft/pro-reports.php',
        'routes/craft/pro-tenancy.php',
        'tests/Feature/Craft/NotificationCenterTest.php',
        'tests/Feature/Craft/AuditUiTest.php',
        'tests/Feature/Craft/ImportExportTest.php',
        'tests/Feature/Craft/ApprovalWorkflowTest.php',
        'tests/Feature/Craft/TreeManagerTest.php',
        'tests/Feature/Craft/AdvancedReportTest.php',
        'tests/Feature/Craft/TenancyTest.php',
    ] as $expected) {
        expect($paths)->toContain($expected);
    }

    $migrations = array_map(
        static fn (string $path): string => preg_replace(
            '/^database\/migrations\/\d{4}_\d{2}_\d{2}_\d{6}_/',
            '',
            $path,
        ) ?? $path,
        $paths,
    );

    expect($migrations)->toContain('create_craft_notifications_table.php')
        ->and($migrations)->toContain('create_craft_approvals_table.php')
        ->and($migrations)->toContain('create_tenants_table.php')
        ->and($migrations)->toContain('add_tenancy_columns.php')
        ->and($migrations)->toContain('add_tree_columns_to_categories_table.php');
});

it('gives every generated migration a unique timestamp', function () {
    $migrations = array_values(array_filter(
        pro_plan_paths(),
        static fn (string $path): bool => str_starts_with($path, 'database/migrations/'),
    ));

    expect($migrations)->not->toBeEmpty()
        ->and(array_unique($migrations))->toHaveCount(count($migrations));
});

it('ignores pro features on the headless api stack', function () {
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $resolved = $generator->resolve($modules);

    $api = new ProjectConfig(name: 'API', stack: 'api', raw: $config->raw);

    expect((new ProExtension)->files($resolved, $api))->toBe([]);
});

it('ignores pro features on the api stack during validation too', function () {
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $api = new ProjectConfig(name: 'API', stack: 'api', raw: $config->raw);

    expect((new ProExtension)->validate($api, $modules))->toBe([]);
});

it('blocks pro validation when enforcement is on and the license is unusable', function () {
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $keys = Licenses::keypair();
    $expired = Licenses::mint(
        Licenses::payload(['expires_at' => '2020-01-01']),
        $keys['secret'],
    );

    $licenses = new LicenseManager([
        'key' => $expired,
        'path' => '/tmp/opencode/does-not-exist/license.key',
        'public_key' => $keys['public'],
        'grace_days' => 14,
        'enforce' => true,
    ]);

    $errors = (new ProExtension(licenses: $licenses))->validate($config, $modules);

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain('PRO license')
        ->and($errors[0])->toContain('blocked');
});

it('still ignores pro licensing on the api stack in strict mode', function () {
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $api = new ProjectConfig(name: 'API', stack: 'api', raw: $config->raw);

    $licenses = new LicenseManager([
        'path' => '/tmp/opencode/does-not-exist/license.key',
        'public_key' => '',
        'grace_days' => 14,
        'enforce' => true,
    ]);

    expect((new ProExtension(licenses: $licenses))->validate($api, $modules))->toBe([]);
});

it('keeps generating in soft mode without a license', function () {
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $licenses = new LicenseManager([
        'path' => '/tmp/opencode/does-not-exist/license.key',
        'public_key' => '',
        'grace_days' => 14,
        'enforce' => false,
    ]);

    expect((new ProExtension(licenses: $licenses))->validate($config, $modules))->toBe([]);
});

it('only adds the tree columns a module does not define', function () {
    $dir = $this->blueprintRoot(
        ['pro' => ['tree' => ['Category']]],
        [
            'category.yaml' => $this->baseModule('Category', [
                'fields' => [
                    ['name' => 'name', 'type' => 'string', 'rules' => ['required']],
                    ['name' => 'parent_id', 'type' => 'integer', 'nullable' => true],
                ],
            ]),
        ],
    );

    $generator = new Generator(
        new BlueprintLoader($dir),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        app(StackRegistry::class),
        new StubRenderer,
        [new ProExtension],
    );

    [$config, $modules] = $generator->load();

    $operation = null;

    foreach ($generator->plan($config, $modules) as $candidate) {
        if (str_contains($candidate->path, 'add_tree_columns_to_categories_table')) {
            $operation = $candidate;
        }
    }

    expect($operation)->not->toBeNull()
        ->and($operation->data['columns'])->toContain("'sort_order'")
        ->and($operation->data['columns'])->not->toContain("'parent_id'")
        ->and($operation->data['dropColumns'])->toBe("'sort_order'");
});

it('stays silent when the project never opts into pro', function () {
    $loader = new BlueprintLoader(dirname(__DIR__, 2).'/demo-app');

    [$config, $modules] = $loader->load();

    $generator = new Generator(
        $loader,
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $this->app->make(StackRegistry::class),
        new StubRenderer,
        [new ProExtension],
    );

    expect((new ProExtension)->validate($config, $modules))->toBe([])
        ->and((new ProExtension)->files($generator->resolve($modules), $config))->toBe([]);
});

it('fails generation when pro references a missing module', function () {
    $generator = pro_generator();

    [$config, $modules] = $generator->load();

    $broken = new ProjectConfig(
        name: $config->name,
        stack: $config->stack,
        raw: ['pro' => ['import_export' => ['Missing']]],
    );

    expect((new ProExtension)->validate($broken, $modules))
        ->toContain('project.pro.import_export references unknown module [Missing].');
});
