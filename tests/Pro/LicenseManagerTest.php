<?php

use CraftPanel\Pro\Licensing\LicenseManager;
use CraftPanel\Pro\Licensing\LicenseStatus;
use CraftPanel\Tests\Support\Licenses;

function license_config(array $overrides = []): array
{
    return array_merge([
        'key' => null,
        'path' => '/tmp/opencode/does-not-exist/license.key',
        'public_key' => '',
        'grace_days' => 14,
        'enforce' => false,
    ], $overrides);
}

it('reports a missing license when nothing is configured', function () {
    $status = (new LicenseManager(license_config()))->status();

    expect($status->state)->toBe(LicenseStatus::MISSING)
        ->and($status->isUsable())->toBeFalse()
        ->and($status->isWarning())->toBeFalse()
        ->and($status->summary())->toContain('No PRO license key configured');
});

it('accepts a correctly signed lifetime license', function () {
    $keys = Licenses::keypair();

    $key = Licenses::mint(Licenses::payload(['expires_at' => null]), $keys['secret']);

    $status = (new LicenseManager(license_config([
        'key' => $key,
        'public_key' => $keys['public'],
    ])))->status();

    expect($status->state)->toBe(LicenseStatus::VALID)
        ->and($status->isUsable())->toBeTrue()
        ->and($status->licensee)->toBe('Test Licensee')
        ->and($status->plan)->toBe('individual')
        ->and($status->seats)->toBe(1)
        ->and($status->expiresAt)->toBeNull()
        ->and($status->summary())->toContain('lifetime');
});

it('counts the days left before expiry', function () {
    $keys = Licenses::keypair();

    $key = Licenses::mint(Licenses::payload(['expires_at' => '2026-06-20']), $keys['secret']);

    $status = (new LicenseManager(license_config([
        'key' => $key,
        'public_key' => $keys['public'],
    ])))->status(Licenses::at('2026-06-15'));

    expect($status->state)->toBe(LicenseStatus::VALID)
        ->and($status->daysLeft)->toBe(6)
        ->and($status->graceDaysLeft)->toBeNull();
});

it('keeps working during the 14-day offline grace window', function () {
    $keys = Licenses::keypair();

    $key = Licenses::mint(Licenses::payload(['expires_at' => '2026-06-10']), $keys['secret']);

    $status = (new LicenseManager(license_config([
        'key' => $key,
        'public_key' => $keys['public'],
    ])))->status(Licenses::at('2026-06-15'));

    expect($status->state)->toBe(LicenseStatus::GRACE)
        ->and($status->isUsable())->toBeTrue()
        ->and($status->isWarning())->toBeTrue()
        ->and($status->graceDaysLeft)->toBe(10)
        ->and($status->summary())->toContain('offline grace period');
});

it('expires once the grace window has passed', function () {
    $keys = Licenses::keypair();

    $key = Licenses::mint(Licenses::payload(['expires_at' => '2026-05-01']), $keys['secret']);

    $status = (new LicenseManager(license_config([
        'key' => $key,
        'public_key' => $keys['public'],
    ])))->status(Licenses::at('2026-06-15'));

    expect($status->state)->toBe(LicenseStatus::EXPIRED)
        ->and($status->isUsable())->toBeFalse()
        ->and($status->summary())->toContain('grace period has ended');
});

it('rejects a payload that was swapped after signing', function () {
    $keys = Licenses::keypair();

    $key = Licenses::mint(Licenses::payload(), $keys['secret']);
    [$prefix, , $signature] = explode('.', $key);

    $tampered = Licenses::base64Url((string) json_encode(
        Licenses::payload(['plan' => 'enterprise', 'seats' => 500]),
    ));

    $status = (new LicenseManager(license_config([
        'key' => $prefix.'.'.$tampered.'.'.$signature,
        'public_key' => $keys['public'],
    ])))->status();

    expect($status->state)->toBe(LicenseStatus::INVALID)
        ->and($status->reason)->toContain('signature');
});

it('rejects a key signed by a different issuer', function () {
    $issuer = Licenses::keypair();
    $attacker = Licenses::keypair();

    $key = Licenses::mint(Licenses::payload(), $attacker['secret']);

    $status = (new LicenseManager(license_config([
        'key' => $key,
        'public_key' => $issuer['public'],
    ])))->status();

    expect($status->state)->toBe(LicenseStatus::INVALID);
});

it('rejects malformed keys and unsupported payloads', function () {
    $keys = Licenses::keypair();
    $config = license_config(['public_key' => $keys['public']]);

    $malformed = (new LicenseManager($config))->verify('not-a-key');
    $wrongVersion = (new LicenseManager($config))->verify(
        Licenses::mint(Licenses::payload(['v' => 2]), $keys['secret']),
    );
    $unknownPlan = (new LicenseManager($config))->verify(
        Licenses::mint(Licenses::payload(['plan' => 'gold']), $keys['secret']),
    );
    $badDate = (new LicenseManager($config))->verify(
        Licenses::mint(Licenses::payload(['expires_at' => 'not-a-date']), $keys['secret']),
    );

    expect($malformed->state)->toBe(LicenseStatus::INVALID)
        ->and($wrongVersion->reason)->toContain('version')
        ->and($unknownPlan->reason)->toContain('plan')
        ->and($badDate->reason)->toContain('expires_at');
});

it('reports a missing public key instead of accepting the key', function () {
    $keys = Licenses::keypair();

    $status = (new LicenseManager(license_config([
        'key' => Licenses::mint(Licenses::payload(), $keys['secret']),
        'public_key' => 'not-base64',
    ])))->status();

    expect($status->state)->toBe(LicenseStatus::INVALID)
        ->and($status->reason)->toContain('public key');
});

it('activates a key into a 0600 file and can remove it again', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    $manager = new LicenseManager(license_config([
        'path' => $path,
        'public_key' => $keys['public'],
    ]));

    $status = $manager->activate(Licenses::mint(Licenses::payload(), $keys['secret']));

    expect($status->state)->toBe(LicenseStatus::VALID)
        ->and(is_file($path))->toBeTrue()
        ->and(fileperms($path) & 0777)->toBe(0600)
        ->and($manager->source())->toBe('file')
        ->and($manager->status()->licensee)->toBe('Test Licensee');

    expect($manager->deactivate())->toBeTrue()
        ->and(is_file($path))->toBeFalse()
        ->and($manager->status()->state)->toBe(LicenseStatus::MISSING);
});

it('never writes an invalid key to disk', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    $manager = new LicenseManager(license_config([
        'path' => $path,
        'public_key' => $keys['public'],
    ]));

    $status = $manager->activate('CPRO1.nope.nope');

    expect($status->state)->toBe(LicenseStatus::INVALID)
        ->and(is_file($path))->toBeFalse();
});

it('refuses to store an expired key outside the grace window', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    $manager = new LicenseManager(license_config([
        'path' => $path,
        'public_key' => $keys['public'],
    ]));

    $key = Licenses::mint(Licenses::payload(['expires_at' => '2020-01-01']), $keys['secret']);

    $status = $manager->activate($key);

    expect($status->state)->toBe(LicenseStatus::EXPIRED)
        ->and(is_file($path))->toBeFalse();
});

it('prefers the environment key over the stored file', function () {
    $keys = Licenses::keypair();
    $path = $this->tempDir().'/license.key';

    $stored = Licenses::mint(Licenses::payload(['licensee' => 'Stored']), $keys['secret']);
    $managed = Licenses::mint(Licenses::payload(['licensee' => 'Managed']), $keys['secret']);

    file_put_contents($path, $stored);

    $manager = new LicenseManager(license_config([
        'key' => $managed,
        'path' => $path,
        'public_key' => $keys['public'],
    ]));

    expect($manager->status()->licensee)->toBe('Managed')
        ->and($manager->source())->toBe('config');
});

it('ignores whitespace in pasted keys', function () {
    $keys = Licenses::keypair();
    $key = Licenses::mint(Licenses::payload(), $keys['secret']);

    $status = (new LicenseManager(license_config([
        'key' => "  \n{$key}\n  ",
        'public_key' => $keys['public'],
    ])))->status();

    expect($status->state)->toBe(LicenseStatus::VALID);
});

it('blocks only when enforcement is on and the license is unusable', function () {
    $keys = Licenses::keypair();
    $base = ['public_key' => $keys['public']];

    $expired = Licenses::mint(Licenses::payload(['expires_at' => '2020-01-01']), $keys['secret']);
    $grace = Licenses::mint(Licenses::payload(['expires_at' => gmdate('Y-m-d', time() - 86400)]), $keys['secret']);

    $soft = new LicenseManager(license_config($base + ['key' => $expired, 'enforce' => false]));
    $strict = new LicenseManager(license_config($base + ['key' => $expired, 'enforce' => true]));
    $strictGrace = new LicenseManager(license_config($base + ['key' => $grace, 'enforce' => true]));
    $strictMissing = new LicenseManager(license_config($base + ['enforce' => true]));

    expect($soft->blockingMessage())->toBeNull()
        ->and($strict->blockingMessage())->toContain('blocked')
        ->and($strictGrace->blockingMessage())->toBeNull()
        ->and($strictMissing->blockingMessage())->toContain('No PRO license key configured');
});

it('warns about grace, expired and invalid keys but stays quiet about a missing one', function () {
    $keys = Licenses::keypair();
    $base = ['public_key' => $keys['public']];

    $grace = Licenses::mint(Licenses::payload(['expires_at' => gmdate('Y-m-d', time() - 86400)]), $keys['secret']);

    $softMissing = new LicenseManager(license_config($base));
    $strictMissing = new LicenseManager(license_config($base + ['enforce' => true]));
    $graceManager = new LicenseManager(license_config($base + ['key' => $grace]));

    expect($softMissing->warningMessage())->toBeNull()
        ->and($strictMissing->warningMessage())->toContain('No PRO license key configured')
        ->and($graceManager->warningMessage())->toContain('offline grace period');
});

it('checks features against the signed payload', function () {
    $keys = Licenses::keypair();

    $all = (new LicenseManager(license_config([
        'key' => Licenses::mint(Licenses::payload(), $keys['secret']),
        'public_key' => $keys['public'],
    ])))->status();

    $limited = (new LicenseManager(license_config([
        'key' => Licenses::mint(Licenses::payload(['features' => ['tenancy']]), $keys['secret']),
        'public_key' => $keys['public'],
    ])))->status();

    expect($all->hasFeature('tree'))->toBeTrue()
        ->and($limited->hasFeature('tenancy'))->toBeTrue()
        ->and($limited->hasFeature('tree'))->toBeFalse();
});
