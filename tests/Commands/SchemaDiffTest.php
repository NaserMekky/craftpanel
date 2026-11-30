<?php

use CraftPanel\Commands\CraftSchemaDiffCommand;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * These tests run the real command against the Testbench skeleton. Generated
 * files are removed again so the skeleton is left exactly as it was found.
 */
beforeEach(function () {
    $this->writeProjectConfig(base_path(), ['name' => 'Schema Diff App']);

    $this->writeModule(base_path(), 'project.yaml', $this->baseModule('Project', [
        'fields' => [
            ['name' => 'name', 'type' => 'string', 'rules' => ['required']],
            ['name' => 'code', 'type' => 'string', 'nullable' => true],
            ['name' => 'status', 'type' => 'enum', 'options' => ['draft', 'done'], 'rules' => ['required']],
        ],
    ]));

    $this->writeModule(base_path(), 'tag.yaml', $this->baseModule('Tag'));

    // The service provider normally registers the command; keep the test
    // self-contained if it has not been wired up yet.
    if (! array_key_exists('craft:schema-diff', Artisan::all())) {
        Artisan::resolve(CraftSchemaDiffCommand::class);
    }
});

afterEach(function () {
    $manifestPath = base_path('.craft/manifest.json');

    if (is_file($manifestPath)) {
        $manifest = json_decode((string) file_get_contents($manifestPath), true) ?: [];

        foreach (array_keys($manifest['files'] ?? []) as $path) {
            foreach ([base_path($path), base_path($path.'.bak')] as $target) {
                if (is_file($target)) {
                    @unlink($target);
                }
            }
        }
    }

    foreach ([
        'craft.yaml',
        'craft',
        '.craft',
        'app/Enums',
        'app/Livewire',
        'app/Policies',
        'app/Http/Requests',
        'database/factories',
        'database/seeders',
        'resources/views/craft',
        'resources/views/livewire',
        'routes/craft',
        'tests/Craft',
        'tests/Feature/Craft',
        'lang/en/craft',
        'lang/ar',
    ] as $relative) {
        craft_schema_diff_remove_path(base_path($relative));
    }

    foreach (['lang/en', 'lang', 'database/migrations', 'database/seeders', 'tests/Feature', 'app/Http/Requests', 'app/Models'] as $maybeEmpty) {
        @rmdir(base_path($maybeEmpty));
    }
});

it('reports a missing column as a safe additive change in json', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    DB::table('projects')->insertGetId([
        'name' => 'Existing project',
        'code' => 'old',
        'status' => 'draft',
    ]);

    Schema::table('projects', function (Blueprint $table): void {
        $table->dropColumn('code');
    });

    $report = schema_diff_json(['--json' => true]);

    expect($report)->toHaveKey('changes')
        ->and($report['in_sync'])->toBeFalse()
        ->and(array_column($report['tables'], 'status'))->toContain('columns-to-add');

    $change = collect($report['changes'])->firstWhere('column', 'code');

    expect($change)->not->toBeNull()
        ->and($change['type'])->toBe('add-column')
        ->and($change['table'])->toBe('projects')
        ->and($change['destructive'])->toBeFalse()
        ->and($change['laravel'])->toContain("string('code')")
        ->and($change['sql'])->toContain('add column')
        ->and(collect($report['changes'])->where('destructive', true)->all())->toBe([]);
});

it('applies additive changes without losing existing rows', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    $id = DB::table('projects')->insertGetId([
        'name' => 'Keep me',
        'code' => 'old',
        'status' => 'draft',
    ]);

    Schema::table('projects', function (Blueprint $table): void {
        $table->dropColumn('code');
    });

    $exit = Artisan::call('craft:schema-diff', ['--json' => true, '--apply' => true]);
    $report = json_decode(Artisan::output(), true);

    expect($exit)->toBe(0)
        ->and($report['errors'])->toBe([])
        ->and($report['applied'])->not->toBeEmpty()
        ->and(Schema::hasColumn('projects', 'code'))->toBeTrue()
        ->and(DB::table('projects')->where('id', $id)->value('name'))->toBe('Keep me')
        ->and(DB::table('projects')->where('id', $id)->value('status'))->toBe('draft');

    expect(schema_diff_json(['--json' => true])['in_sync'])->toBeTrue();
});

it('keeps destructive drops out of the report unless explicitly allowed', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    $id = DB::table('projects')->insertGetId([
        'name' => 'Keep me',
        'code' => 'keep',
        'status' => 'draft',
    ]);

    Schema::table('projects', function (Blueprint $table): void {
        $table->string('legacy')->nullable();
    });

    $withoutFlag = schema_diff_json(['--json' => true]);

    expect(collect($withoutFlag['changes'])->where('destructive', true)->all())->toBe([])
        ->and(collect($withoutFlag['changes'])->where('type', 'drop-column')->all())->toBe([]);

    $withFlag = schema_diff_json(['--json' => true, '--allow-destructive' => true]);
    $drop = collect($withFlag['changes'])->firstWhere('type', 'drop-column');

    expect($drop)->not->toBeNull()
        ->and($drop['target'])->toBe('legacy')
        ->and($drop['destructive'])->toBeTrue()
        ->and($drop['reason'])->toContain('destructive')
        ->and(array_column($withFlag['tables'], 'status'))->toContain('columns-to-drop');

    $exit = Artisan::call('craft:schema-diff', [
        '--json' => true,
        '--apply' => true,
        '--allow-destructive' => true,
    ]);
    $applied = json_decode(Artisan::output(), true);

    expect($exit)->toBe(0)
        ->and($applied['errors'])->toBe([])
        ->and(Schema::hasColumn('projects', 'legacy'))->toBeFalse()
        ->and(DB::table('projects')->where('id', $id)->value('name'))->toBe('Keep me')
        ->and(collect($applied['applied'])->where('destructive', true)->pluck('target')->all())->toContain('legacy');
});

it('reports missing craft tables as safe create-table changes', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    Schema::drop('tags');

    $report = schema_diff_json(['--json' => true, 'module' => 'tag']);
    $change = collect($report['changes'])->firstWhere('type', 'create-table');

    expect($change)->not->toBeNull()
        ->and($change['table'])->toBe('tags')
        ->and($change['destructive'])->toBeFalse()
        ->and(array_column($report['tables'], 'status'))->toContain('missing-table');

    $exit = Artisan::call('craft:schema-diff', ['module' => 'tag', '--apply' => true]);

    expect($exit)->toBe(0)
        ->and(Schema::hasTable('tags'))->toBeTrue();
});

it('prints a human-readable table of pending changes', function () {
    $this->artisan('craft:generate')->assertExitCode(0);
    Artisan::call('migrate', ['--force' => true]);

    Schema::table('projects', function (Blueprint $table): void {
        $table->dropColumn('code');
    });

    $this->artisan('craft:schema-diff')
        ->expectsOutputToContain('CraftPanel schema diff')
        ->expectsOutputToContain('add-column')
        ->expectsOutputToContain('Preview only')
        ->assertExitCode(0);
});

// ── helpers ─────────────────────────────────────────────────────────────────

/**
 * @param  array<string, mixed>  $parameters
 * @return array<string, mixed>
 */
function schema_diff_json(array $parameters = []): array
{
    Artisan::call('craft:schema-diff', $parameters);
    $decoded = json_decode(Artisan::output(), true);

    return is_array($decoded) ? $decoded : [];
}

function craft_schema_diff_remove_path(string $path): void
{
    if (is_dir($path)) {
        File::deleteDirectory($path);

        return;
    }

    if (is_file($path)) {
        @unlink($path);
    }
}
