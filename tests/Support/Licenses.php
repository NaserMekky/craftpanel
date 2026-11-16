<?php

namespace CraftPanel\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Mint throwaway Ed25519 licenses for tests.
 *
 * Production keys are issued by packages/pro/tools/issue-license.php with the
 * private signing key; tests generate their own keypair and inject the public
 * key through `craft.pro.license.public_key`.
 */
final class Licenses
{
    /**
     * @return array{public: string, secret: string} base64-encoded keys
     */
    public static function keypair(): array
    {
        $keypair = sodium_crypto_sign_keypair();

        return [
            'public' => base64_encode(sodium_crypto_sign_publickey($keypair)),
            'secret' => base64_encode(sodium_crypto_sign_secretkey($keypair)),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function payload(array $overrides = []): array
    {
        return $overrides + [
            'v' => 1,
            'id' => 'LIC-TEST-'.bin2hex(random_bytes(4)),
            'licensee' => 'Test Licensee',
            'plan' => 'individual',
            'seats' => 1,
            'features' => ['*'],
            'issued_at' => '2026-01-01',
            'expires_at' => '2027-01-01',
        ];
    }

    /**
     * @param  array<string, mixed>|string  $payload  An array is JSON-encoded; a string is signed as-is.
     */
    public static function mint(array|string $payload, string $secretKey, string $prefix = 'CPRO1'): string
    {
        $json = is_string($payload)
            ? $payload
            : (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $payloadPart = self::base64Url($json);
        $signature = sodium_crypto_sign_detached($prefix.'.'.$payloadPart, base64_decode($secretKey, true));

        return $prefix.'.'.$payloadPart.'.'.self::base64Url($signature);
    }

    public static function at(string $date, string $time = '12:00:00'): DateTimeImmutable
    {
        return new DateTimeImmutable($date.' '.$time, new DateTimeZone('UTC'));
    }

    public static function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
