<?php

use CraftPanel\Audit\AuditLog;
use CraftPanel\Builder\Livewire\Modules;
use CraftPanel\Builder\Livewire\Status;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/**
 * Fake the Artisan facade so fix buttons never touch the testbench app's real
 * files. The status command still returns JSON, letting each fix re-load a
 * genuine inspector report.
 *
 * @return object{calls: list<array{command: string, parameters: array<string, mixed>}>}
 */
function status_actions_fake_artisan(): object
{
    $fake = new stdClass;
    $fake->calls = [];

    // Testbench binds a final console kernel, which the facade cannot mock
    // directly. Swap in an interface mock first so shouldReceive() reuses it.
    Artisan::swap(Mockery::mock(Kernel::class));

    Artisan::shouldReceive('call')->andReturnUsing(
        function (string $command, array $parameters = []) use ($fake): int {
            $fake->calls[] = ['command' => $command, 'parameters' => $parameters];

            return 0;
        }
    );

    Artisan::shouldReceive('output')->andReturnUsing(
        function () use ($fake): string {
            $last = end($fake->calls);
            $command = is_array($last) ? strval($last['command']) : '';

            return $command === 'craft:status'
                ? '{"checks":[]}'
                : 'fake output from '.$command;
        }
    );

    return $fake;
}

function status_actions_write_blueprint(): void
{
    @mkdir(base_path('craft'), 0777, true);

    file_put_contents(base_path('craft.yaml'), <<<'YAML'
    schema: 1
    project:
      name: Status App
      stack: livewire
      theme: asil
      locales: [en]
      default_locale: en
    YAML."\n");
}

beforeEach(function () {
    config(['craft.builder.enabled' => true]);

    status_actions_write_blueprint();

    if (class_exists(AuditLog::class)) {
        @unlink((new AuditLog)->path());
    }
});

afterEach(function () {
    @unlink(base_path('craft.yaml'));
    File::deleteDirectory(base_path('craft'));

    if (class_exists(AuditLog::class)) {
        @unlink((new AuditLog)->path());
    }
});

it('runs a fix command and refreshes the diagnostics report', function () {
    $artisan = status_actions_fake_artisan();

    $test = Livewire::test(Status::class)
        ->set('report', ['sentinel' => true])
        ->call('fixTheme')
        ->assertSet('report.settings.stack', 'livewire')
        ->assertSet('report.settings.theme', 'asil')
        ->assertSet('output', 'fake output from craft:install')
        ->assertSee('Theme [asil] republished for stack [livewire].');

    expect($test->instance()->report)->not->toHaveKey('sentinel')
        ->and($artisan->calls)->toContain([
            'command' => 'craft:install',
            'parameters' => ['--stack' => 'livewire', '--theme' => 'asil', '--force' => true],
        ]);
});

it('generates non-destructively by default and honours force', function () {
    $artisan = status_actions_fake_artisan();

    Livewire::test(Status::class)
        ->call('fixGenerate')
        ->assertSet('output', 'fake output from craft:generate')
        ->assertSee('Panel generated from the current blueprints.')
        ->call('fixGenerate', true)
        ->assertSee('Panel regenerated with backups — see the output below.');

    $commands = array_values(array_filter(
        $artisan->calls,
        static fn (array $call): bool => $call['command'] === 'craft:generate',
    ));

    expect($commands)->toHaveCount(2)
        ->and($commands[0]['parameters'])->toBe([])
        ->and($commands[1]['parameters'])->toBe(['--force' => true]);
});

it('links storage and reminds about the Vite rebuild', function () {
    $artisan = status_actions_fake_artisan();

    Livewire::test(Status::class)
        ->call('fixStorage')
        ->assertSee('Public storage link created.')
        ->call('fixVite')
        ->assertSee('Run `npm install && npm run build` in the terminal to rebuild assets.');

    expect($artisan->calls)->toContain([
        'command' => 'storage:link',
        'parameters' => [],
    ])->and($artisan->calls)->toContain([
        'command' => 'craft:install',
        'parameters' => ['--stack' => 'livewire', '--force' => true],
    ]);
});

it('writes audit entries for fix and builder actions when the log is available', function () {
    if (! class_exists(AuditLog::class)) {
        $this->markTestSkipped('CraftPanel\\Audit\\AuditLog is not installed.');
    }

    status_actions_fake_artisan();

    Livewire::test(Status::class)
        ->call('fixTheme')
        ->call('fixGenerate')
        ->call('fixStorage')
        ->call('fixVite');

    Livewire::test(Modules::class)->call('generate');

    $entries = (new AuditLog)->recent(50);
    $actions = array_column($entries, 'action');

    expect($actions)->toContain('status.fix.theme')
        ->and($actions)->toContain('status.fix.generate')
        ->and($actions)->toContain('status.fix.storage')
        ->and($actions)->toContain('status.fix.vite')
        ->and($actions)->toContain('panel.generate');

    $theme = collect($entries)->firstWhere('action', 'status.fix.theme');

    expect($theme['target'])->toBe('asil')
        ->and($theme['details']['stack'])->toBe('livewire')
        ->and($theme['details']['force'])->toBeTrue();
});

it('keeps the existing builder flash messages after adding audits', function () {
    $artisan = status_actions_fake_artisan();

    Livewire::test(Modules::class)
        ->call('generate')
        ->assertSet('generated', true)
        ->assertSet('blueprintErrors', [])
        ->assertSee('Panel generated. Sync the database to apply schema changes.')
        ->call('syncDatabase')
        ->assertSee('Database schema synced with the blueprints.');

    $commands = array_column($artisan->calls, 'command');

    expect($commands)->toContain('craft:generate')->and($commands)->toContain('craft:schema');
});
