<?php

use Carbon\Carbon;
use CraftPanel\Audit\AuditLog;
use Illuminate\Support\Facades\Artisan;

it('writes valid JSONL records and redacts secrets', function () {
    $path = $this->tempDir().'/audit.log';
    $log = new AuditLog($path);

    $log->record('generated', 'Project', [
        'api_token' => 'do-not-store-me',
        'license_key' => 'LIC-123',
        'nested' => ['password' => 'hunter2', 'title' => 'Project'],
    ]);

    expect($log->path())->toBe($path)
        ->and(fileperms($path) & 0777)->toBe(0600);

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    expect($lines)->toHaveCount(1);

    $entry = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);

    expect($entry['action'])->toBe('generated')
        ->and($entry['target'])->toBe('Project')
        ->and(Carbon::parse($entry['timestamp']))->toBeInstanceOf(Carbon::class)
        ->and($entry['details'])->toBe([
            'api_token' => '[redacted]',
            'license_key' => '[redacted]',
            'nested' => ['password' => '[redacted]', 'title' => 'Project'],
        ]);

    file_put_contents($path, "this line is corrupt\n", FILE_APPEND);
    $log->record('validated', 'craft.yaml');

    expect($log->recent())->toHaveCount(2)
        ->and($log->recent(1))->toHaveCount(1)
        ->and($log->recent(1)[0]['action'])->toBe('validated');
});

it('generates a parsable draft 2020-12 schema for both blueprint kinds', function () {
    $path = $this->tempDir().'/craft.schema.json';

    $this->artisan('craft:schema-json', ['--output' => $path])->assertExitCode(0);

    $schema = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

    expect($schema['$schema'])->toBe('https://json-schema.org/draft/2020-12/schema')
        ->and($schema['properties'])->toHaveKey('schema')
        ->and($schema['properties'])->toHaveKey('project')
        ->and($schema['additionalProperties'])->toBeFalse();

    foreach (['name', 'stack', 'theme', 'locales', 'default_locale', 'tables', 'pro',
        'activity_log', 'calendar', 'impersonation', 'reports', 'settings'] as $key) {
        expect($schema['$defs']['project']['properties'])->toHaveKey($key);
    }

    foreach (['schema', 'module', 'table', 'fields', 'relations', 'permissions', 'navigation'] as $key) {
        expect($schema['$defs']['module']['properties'])->toHaveKey($key);
    }

    expect($schema['$defs']['module']['additionalProperties'])->toBeFalse()
        ->and($schema['$defs']['field']['properties']['type']['enum'])->toContain('string', 'enum', 'image')
        ->and($schema['$defs']['module']['properties']['fields']['items']['$ref'])->toBe('#/$defs/field');

    Artisan::call('craft:schema-json');

    $stdout = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);

    expect($stdout['$schema'])->toBe($schema['$schema']);
});

it('reports missing local quality tools as skipped without failing', function () {
    $dir = $this->tempDir();
    $originalBase = base_path();

    app()->setBasePath($dir);

    try {
        $exit = Artisan::call('craft:quality', ['--json' => true]);
        $output = Artisan::output();
    } finally {
        app()->setBasePath($originalBase);
    }

    expect($exit)->toBe(0);

    $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

    expect($report['ok'])->toBeTrue()
        ->and($report['tools'])->toHaveKeys(['pint', 'phpstan', 'tests']);

    foreach ($report['tools'] as $result) {
        expect($result['status'])->toBe('skipped');
    }
});
