<?php

use CraftPanel\Tests\Support\Licenses;
use Illuminate\Support\Facades\Artisan;

function license_command_env(string $path, string $publicKey, array $overrides = []): void
{
    config()->set('craft.pro.license', array_merge([
        'key' => null,
        'path' => $path,
        'public_key' => $publicKey,
        'grace_days' => 14,
        'enforce' => false,
    ], $overrides));
}

it('prints a missing license as JSON and succeeds in soft mode', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    license_command_env($path, $keys['public']);

    $this->artisan('craft:license', ['--json' => true])
        ->expectsOutputToContain('"state": "missing"')
        ->assertExitCode(0);
});

it('fails a missing license in strict mode', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    license_command_env($path, $keys['public'], ['enforce' => true]);

    $this->artisan('craft:license', ['--json' => true])
        ->expectsOutputToContain('"state": "missing"')
        ->assertExitCode(1);
});

it('activates a key from the command line and stores it with 0600', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    license_command_env($path, $keys['public']);

    $key = Licenses::mint(Licenses::payload(['licensee' => 'CLI Licensee']), $keys['secret']);

    $exit = Artisan::call('craft:license', ['--key' => $key, '--json' => true]);
    $json = json_decode(trim(Artisan::output()), true);

    expect($exit)->toBe(0)
        ->and($json['state'])->toBe('valid')
        ->and($json['licensee'])->toBe('CLI Licensee');

    expect(is_file($path))->toBeTrue()
        ->and(fileperms($path) & 0777)->toBe(0600)
        ->and(trim((string) file_get_contents($path)))->toBe($key);
});

it('activates a key read from a file', function () {
    $keys = Licenses::keypair();
    $dir = $this->tempDir();
    $path = $dir.'/license.key';
    $incoming = $dir.'/incoming.key';

    license_command_env($path, $keys['public']);

    file_put_contents($incoming, Licenses::mint(Licenses::payload(), $keys['secret'])."\n");

    $this->artisan('craft:license', ['--key-file' => $incoming, '--json' => true])
        ->expectsOutputToContain('"state": "valid"')
        ->assertExitCode(0);

    expect(is_file($path))->toBeTrue();
});

it('rejects a tampered key without writing it', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    license_command_env($path, $keys['public']);

    $this->artisan('craft:license', ['--key' => 'CPRO1.bm9wZQ.c2ln', '--json' => true])
        ->expectsOutputToContain('"state": "invalid"')
        ->assertExitCode(1);

    expect(is_file($path))->toBeFalse();
});

it('reports an expired key as a failure even in soft mode', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    $expired = Licenses::mint(Licenses::payload(['expires_at' => '2020-01-01']), $keys['secret']);

    license_command_env($path, $keys['public'], ['key' => $expired]);

    $this->artisan('craft:license', ['--json' => true])
        ->expectsOutputToContain('"state": "expired"')
        ->assertExitCode(1);
});

it('removes the stored license file', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    license_command_env($path, $keys['public']);

    $key = Licenses::mint(Licenses::payload(), $keys['secret']);

    $this->artisan('craft:license', ['--key' => $key])->assertExitCode(0);

    expect(is_file($path))->toBeTrue();

    $this->artisan('craft:license', ['--remove' => true, '--json' => true])
        ->expectsOutputToContain('"state": "missing"')
        ->assertExitCode(0);

    expect(is_file($path))->toBeFalse();
});
