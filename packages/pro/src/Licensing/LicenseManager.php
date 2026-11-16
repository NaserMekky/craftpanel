<?php

namespace CraftPanel\Pro\Licensing;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;

/**
 * Offline PRO license verification.
 *
 * A key looks like `CPRO1.<payload>.<signature>`, where both parts are
 * base64url. The payload is a small JSON document signed with Ed25519 by the
 * CraftPanel signing key; this package ships only the public key. Nothing is
 * sent over the network, so activation works on an air-gapped machine.
 *
 * Expiry is soft by design: an expired license keeps working for a configurable
 * grace window (14 days by default) so a renewal never interrupts a sprint.
 */
final class LicenseManager
{
    public const PREFIX = 'CPRO1';

    /** @var list<string> */
    public const PLANS = ['individual', 'agency', 'enterprise', 'trial', 'development'];

    /**
     * @param  array<string, mixed>|null  $config  Null reads `craft.pro.license`.
     */
    public function __construct(protected ?array $config = null) {}

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $config = function_exists('config') ? config('craft.pro.license', []) : [];

        return is_array($config) ? $config : [];
    }

    public function path(): string
    {
        $configured = $this->config()['path'] ?? null;

        if (is_string($configured) && trim($configured) !== '') {
            return $configured;
        }

        return function_exists('storage_path')
            ? storage_path('craftpanel/license.key')
            : getcwd().'/storage/craftpanel/license.key';
    }

    public function graceDays(): int
    {
        return max(0, (int) ($this->config()['grace_days'] ?? 14));
    }

    public function enforce(): bool
    {
        $value = $this->config()['enforce'] ?? false;

        return is_string($value)
            ? filter_var($value, FILTER_VALIDATE_BOOL)
            : (bool) $value;
    }

    /**
     * The configured key, preferring `craft.pro.license.key` over the file.
     */
    public function key(): ?string
    {
        $key = $this->config()['key'] ?? null;

        if (is_string($key) && trim($key) !== '') {
            return trim($key);
        }

        $path = $this->path();

        if (! is_file($path)) {
            return null;
        }

        $contents = trim((string) file_get_contents($path));

        return $contents === '' ? null : $contents;
    }

    /**
     * Where the active key came from: "config", "file" or null.
     */
    public function source(): ?string
    {
        $key = $this->config()['key'] ?? null;

        if (is_string($key) && trim($key) !== '') {
            return 'config';
        }

        return $this->key() !== null ? 'file' : null;
    }

    public function status(?DateTimeImmutable $now = null): LicenseStatus
    {
        $key = $this->key();

        if ($key === null) {
            return LicenseStatus::missing();
        }

        return $this->verify($key, $now);
    }

    /**
     * Verify a key without touching disk.
     */
    public function verify(string $key, ?DateTimeImmutable $now = null): LicenseStatus
    {
        $key = preg_replace('/\s+/', '', $key) ?? '';

        $parts = explode('.', $key);

        if (count($parts) !== 3 || $parts[0] !== self::PREFIX) {
            return LicenseStatus::invalid('the key is not a CraftPanel PRO license key');
        }

        [, $payloadPart, $signaturePart] = $parts;

        $payloadJson = $this->base64UrlDecode($payloadPart);
        $signature = $this->base64UrlDecode($signaturePart);

        if ($payloadJson === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return LicenseStatus::invalid('the key is not valid base64url');
        }

        $publicKey = $this->publicKey();

        if ($publicKey === null) {
            return LicenseStatus::invalid('no signing public key is configured (set craft.pro.license.public_key)');
        }

        $message = self::PREFIX.'.'.$payloadPart;

        if (! sodium_crypto_sign_verify_detached($signature, $message, $publicKey)) {
            return LicenseStatus::invalid('the signature does not match the payload');
        }

        try {
            $data = json_decode($payloadJson, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return LicenseStatus::invalid('the payload is not valid JSON');
        }

        if (! is_array($data)) {
            return LicenseStatus::invalid('the payload is not a JSON object');
        }

        return $this->statusFromPayload($data, $now);
    }

    /**
     * Write a verified, usable key to the license file (0600).
     */
    public function activate(string $key): LicenseStatus
    {
        $status = $this->verify($key);

        if (! $status->isUsable()) {
            return $status;
        }

        $path = $this->path();
        $directory = dirname($path);

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            return LicenseStatus::invalid("could not create the license directory [{$directory}]");
        }

        $key = preg_replace('/\s+/', '', $key) ?? $key;

        if (file_put_contents($path, $key."\n", LOCK_EX) === false) {
            return LicenseStatus::invalid("could not write the license file [{$path}]");
        }

        @chmod($path, 0600);

        return $status;
    }

    public function deactivate(): bool
    {
        $path = $this->path();

        if (! is_file($path)) {
            return false;
        }

        return @unlink($path);
    }

    /**
     * The message that blocks PRO generation when enforcement is on.
     */
    public function blockingMessage(?LicenseStatus $status = null): ?string
    {
        if (! $this->enforce()) {
            return null;
        }

        $status ??= $this->status();

        if ($status->isUsable()) {
            return null;
        }

        return $status->summary()
            .' PRO features are blocked because craft.pro.license.enforce is enabled.';
    }

    /**
     * The message shown by craft commands before they run.
     */
    public function warningMessage(?LicenseStatus $status = null): ?string
    {
        $status ??= $this->status();

        if ($status->isWarning()) {
            return $status->summary();
        }

        if ($status->state === LicenseStatus::MISSING && $this->enforce()) {
            return $status->summary();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function statusFromPayload(array $data, ?DateTimeImmutable $now = null): LicenseStatus
    {
        $version = $data['v'] ?? null;

        if ((int) $version !== 1) {
            return LicenseStatus::invalid('unsupported license version');
        }

        $licensee = $data['licensee'] ?? null;
        $plan = $data['plan'] ?? null;

        if (! is_string($licensee) || trim($licensee) === '') {
            return LicenseStatus::invalid("the payload has no 'licensee'");
        }

        if (! is_string($plan) || ! in_array($plan, self::PLANS, true)) {
            return LicenseStatus::invalid("the payload has an unknown 'plan'");
        }

        $seats = $data['seats'] ?? 1;

        if (! is_int($seats) || $seats < 1) {
            return LicenseStatus::invalid("the payload has an invalid 'seats' value");
        }

        $features = $data['features'] ?? ['*'];

        if (! is_array($features) || array_filter($features, static fn ($feature): bool => ! is_string($feature)) !== []) {
            return LicenseStatus::invalid("the payload has an invalid 'features' list");
        }

        $issuedAt = null;

        if (isset($data['issued_at'])) {
            $issuedAt = $this->parseDate($data['issued_at'], false);

            if ($issuedAt === null) {
                return LicenseStatus::invalid("the payload has an invalid 'issued_at' date");
            }
        }

        $expiresAt = null;

        if (isset($data['expires_at']) && $data['expires_at'] !== null) {
            $expiresAt = $this->parseDate($data['expires_at'], true);

            if ($expiresAt === null) {
                return LicenseStatus::invalid("the payload has an invalid 'expires_at' date");
            }
        }

        $features = array_values($features);
        $now = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if ($expiresAt === null) {
            return LicenseStatus::valid($licensee, $plan, $seats, $issuedAt, null, null, $features);
        }

        if ($now <= $expiresAt) {
            return LicenseStatus::valid(
                $licensee,
                $plan,
                $seats,
                $issuedAt,
                $expiresAt,
                $this->daysBetween($now, $expiresAt),
                $features,
            );
        }

        $graceDays = $this->graceDays();
        $graceEnd = $expiresAt->modify("+{$graceDays} days");

        if ($graceDays > 0 && $now <= $graceEnd) {
            return LicenseStatus::grace(
                $licensee,
                $plan,
                $seats,
                $issuedAt,
                $expiresAt,
                $this->daysBetween($now, $graceEnd),
                $features,
            );
        }

        return LicenseStatus::expired($licensee, $plan, $seats, $issuedAt, $expiresAt, $features);
    }

    /**
     * An empty date means "does not expire"; date-only values run through the
     * end of that day in UTC so a license dated 2027-01-01 works all day.
     */
    protected function parseDate(mixed $value, bool $endOfDay): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $utc = new DateTimeZone('UTC');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value), $utc);

        if ($date !== false) {
            return $endOfDay ? $date->setTime(23, 59, 59) : $date->setTime(0, 0, 0);
        }

        try {
            return (new DateTimeImmutable($value))->setTimezone($utc);
        } catch (\Exception) {
            return null;
        }
    }

    protected function daysBetween(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $seconds = $to->getTimestamp() - $from->getTimestamp();

        return $seconds <= 0 ? 0 : (int) ceil($seconds / 86400);
    }

    /**
     * @return non-empty-string|null
     */
    protected function publicKey(): ?string
    {
        $encoded = $this->config()['public_key'] ?? null;

        if (! is_string($encoded) || trim($encoded) === '') {
            return null;
        }

        $decoded = base64_decode(trim($encoded), true);

        if ($decoded === false || strlen($decoded) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }

        return $decoded;
    }

    protected function base64UrlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
