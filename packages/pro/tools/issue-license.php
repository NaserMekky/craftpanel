#!/usr/bin/env php
<?php

/**
 * Issue a signed CraftPanel PRO license key.
 *
 * Maintainer tool: run it on a trusted machine with the signing private key
 * available through CRAFTPANEL_PRO_SIGNING_KEY (base64 Ed25519 secret key) or
 * --key=/secure/path/pro-signing.key.
 *
 *   php packages/pro/tools/issue-license.php \
 *       --licensee="Acme Ltd" --plan=agency --seats=5 --expires=2027-11-16
 *
 * Use --expires=lifetime for a perpetual license, and --out=license.key to
 * write the key to a file (mode 0600) instead of only printing it.
 */

declare(strict_types=1);

$options = getopt('', [
    'licensee:',
    'plan::',
    'expires::',
    'seats::',
    'features::',
    'id::',
    'key::',
    'out::',
    'issued::',
]);

$licensee = trim((string) ($options['licensee'] ?? ''));

if ($licensee === '') {
    fwrite(STDERR, "Usage: php tools/issue-license.php --licensee=\"Acme Ltd\" [--plan=individual] [--expires=2027-11-16|lifetime] [--seats=1] [--features=*] [--id=LIC-...] [--key=/path/to/pro-signing.key] [--out=license.key]\n");
    exit(1);
}

$plan = (string) ($options['plan'] ?? 'individual');
$plans = ['individual', 'agency', 'enterprise', 'trial', 'development'];

if (! in_array($plan, $plans, true)) {
    fwrite(STDERR, "Unknown plan [{$plan}]; use one of: ".implode(', ', $plans)."\n");
    exit(1);
}

$seats = (int) ($options['seats'] ?? 1);

if ($seats < 1) {
    fwrite(STDERR, '--seats must be at least 1'.PHP_EOL);
    exit(1);
}

$expires = (string) ($options['expires'] ?? '');

if ($expires === '') {
    fwrite(STDERR, "Pass --expires=YYYY-MM-DD or --expires=lifetime.\n");
    exit(1);
}

if ($expires !== 'lifetime') {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expires, new DateTimeZone('UTC'));

    if ($date === false || $date->format('Y-m-d') !== $expires) {
        fwrite(STDERR, "Invalid --expires date [{$expires}]; expected YYYY-MM-DD or lifetime.\n");
        exit(1);
    }
}

$issued = (string) ($options['issued'] ?? gmdate('Y-m-d'));
$issuedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $issued, new DateTimeZone('UTC'));

if ($issuedDate === false || $issuedDate->format('Y-m-d') !== $issued) {
    fwrite(STDERR, "Invalid --issued date [{$issued}]; expected YYYY-MM-DD.\n");
    exit(1);
}

$features = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) ($options['features'] ?? '*')),
), static fn (string $feature): bool => $feature !== ''));

if ($features === []) {
    $features = ['*'];
}

$id = trim((string) ($options['id'] ?? ''));

if ($id === '') {
    $id = 'LIC-'.strtoupper(bin2hex(random_bytes(5)));
}

$keyPath = $options['key'] ?? null;
$secret = getenv('CRAFTPANEL_PRO_SIGNING_KEY') ?: null;

if (is_string($keyPath) && trim($keyPath) !== '') {
    if (! is_file($keyPath) || ! is_readable($keyPath)) {
        fwrite(STDERR, "Cannot read the signing key: {$keyPath}\n");
        exit(1);
    }

    $secret = trim((string) file_get_contents($keyPath));
}

$secretKey = is_string($secret) ? base64_decode(trim($secret), true) : false;

if ($secretKey === false || strlen($secretKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "Missing or invalid signing key (set CRAFTPANEL_PRO_SIGNING_KEY or pass --key=/path).\n");
    exit(1);
}

$payload = [
    'v' => 1,
    'id' => $id,
    'licensee' => $licensee,
    'plan' => $plan,
    'seats' => $seats,
    'features' => $features,
    'issued_at' => $issued,
    'expires_at' => $expires === 'lifetime' ? null : $expires,
];

$json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

if ($json === false) {
    fwrite(STDERR, "Could not encode the payload.\n");
    exit(1);
}

$encoded = rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
$signature = sodium_crypto_sign_detached('CPRO1.'.$encoded, $secretKey);
$licenseKey = 'CPRO1.'.$encoded.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

$out = $options['out'] ?? null;

if (is_string($out) && trim($out) !== '') {
    if (file_put_contents($out, $licenseKey."\n") === false) {
        fwrite(STDERR, "Could not write {$out}\n");
        exit(1);
    }

    @chmod($out, 0600);
    echo "Wrote {$out} (0600)\n";
}

echo $licenseKey."\n";
