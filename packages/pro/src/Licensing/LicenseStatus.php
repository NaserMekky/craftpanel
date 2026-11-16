<?php

namespace CraftPanel\Pro\Licensing;

use DateTimeImmutable;

/**
 * The outcome of checking a PRO license key.
 *
 * Licenses are self-contained and verified offline: the key carries a signed
 * JSON payload and the package ships the matching public key. There is no
 * phone-home and no per-request activation.
 */
final class LicenseStatus
{
    public const VALID = 'valid';

    /** Expired, but still inside the offline grace window. */
    public const GRACE = 'grace';

    /** Expired beyond the grace window. */
    public const EXPIRED = 'expired';

    /** Present but malformed, tampered with, or signed by another key. */
    public const INVALID = 'invalid';

    /** No key was configured. */
    public const MISSING = 'missing';

    /**
     * @param  list<string>  $features
     */
    public function __construct(
        public readonly string $state,
        public readonly ?string $licensee = null,
        public readonly ?string $plan = null,
        public readonly ?int $seats = null,
        public readonly ?DateTimeImmutable $issuedAt = null,
        public readonly ?DateTimeImmutable $expiresAt = null,
        public readonly ?int $daysLeft = null,
        public readonly ?int $graceDaysLeft = null,
        public readonly ?string $reason = null,
        public readonly array $features = [],
    ) {}

    /**
     * @param  list<string>  $features
     */
    public static function valid(
        ?string $licensee = null,
        ?string $plan = null,
        ?int $seats = null,
        ?DateTimeImmutable $issuedAt = null,
        ?DateTimeImmutable $expiresAt = null,
        ?int $daysLeft = null,
        array $features = [],
    ): self {
        return new self(
            state: self::VALID,
            licensee: $licensee,
            plan: $plan,
            seats: $seats,
            issuedAt: $issuedAt,
            expiresAt: $expiresAt,
            daysLeft: $daysLeft,
            features: $features,
        );
    }

    /**
     * @param  list<string>  $features
     */
    public static function grace(
        ?string $licensee = null,
        ?string $plan = null,
        ?int $seats = null,
        ?DateTimeImmutable $issuedAt = null,
        ?DateTimeImmutable $expiresAt = null,
        ?int $graceDaysLeft = null,
        array $features = [],
    ): self {
        return new self(
            state: self::GRACE,
            licensee: $licensee,
            plan: $plan,
            seats: $seats,
            issuedAt: $issuedAt,
            expiresAt: $expiresAt,
            daysLeft: 0,
            graceDaysLeft: $graceDaysLeft,
            features: $features,
        );
    }

    /**
     * @param  list<string>  $features
     */
    public static function expired(
        ?string $licensee = null,
        ?string $plan = null,
        ?int $seats = null,
        ?DateTimeImmutable $issuedAt = null,
        ?DateTimeImmutable $expiresAt = null,
        array $features = [],
    ): self {
        return new self(
            state: self::EXPIRED,
            licensee: $licensee,
            plan: $plan,
            seats: $seats,
            issuedAt: $issuedAt,
            expiresAt: $expiresAt,
            daysLeft: 0,
            graceDaysLeft: 0,
            features: $features,
        );
    }

    public static function invalid(string $reason): self
    {
        return new self(state: self::INVALID, reason: $reason);
    }

    public static function missing(): self
    {
        return new self(state: self::MISSING);
    }

    public function isUsable(): bool
    {
        return $this->state === self::VALID || $this->state === self::GRACE;
    }

    /**
     * States that deserve a warning even when enforcement is off.
     */
    public function isWarning(): bool
    {
        return $this->state === self::GRACE
            || $this->state === self::EXPIRED
            || $this->state === self::INVALID;
    }

    public function hasFeature(string $feature): bool
    {
        return $this->features === []
            || in_array('*', $this->features, true)
            || in_array($feature, $this->features, true);
    }

    public function label(): string
    {
        return match ($this->state) {
            self::VALID => 'active',
            self::GRACE => 'grace period',
            self::EXPIRED => 'expired',
            self::INVALID => 'invalid',
            default => 'missing',
        };
    }

    /**
     * One-line, human-readable summary used by the CLI and the generator.
     */
    public function summary(): string
    {
        $who = $this->licensee !== null && $this->licensee !== ''
            ? "{$this->licensee} ({$this->plan})"
            : ($this->plan !== null ? "({$this->plan})" : '');

        return match ($this->state) {
            self::VALID => $this->expiresAt === null
                ? trim("PRO license active — {$who}. No expiry (lifetime).")
                : trim("PRO license active — {$who}. {$this->daysLeft} day(s) left (expires {$this->date($this->expiresAt)})."),
            self::GRACE => trim(
                "PRO license expired on {$this->date($this->expiresAt)} — offline grace period, "
                ."{$this->graceDaysLeft} day(s) left. Renew to keep updates."
            ),
            self::EXPIRED => trim(
                "PRO license expired on {$this->date($this->expiresAt)} and the offline grace period has ended. "
                .'Renew and run `php artisan craft:license --key=...`.'
            ),
            self::INVALID => 'PRO license key is invalid: '.($this->reason ?? 'unknown reason').'.',
            default => 'No PRO license key configured. Set CRAFTPANEL_PRO_LICENSE_KEY, '
                .'or run `php artisan craft:license --key=...`.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'usable' => $this->isUsable(),
            'licensee' => $this->licensee,
            'plan' => $this->plan,
            'seats' => $this->seats,
            'features' => $this->features,
            'issued_at' => $this->issuedAt?->format(DATE_ATOM),
            'expires_at' => $this->expiresAt?->format(DATE_ATOM),
            'days_left' => $this->daysLeft,
            'grace_days_left' => $this->graceDaysLeft,
            'reason' => $this->reason,
            'summary' => $this->summary(),
        ];
    }

    private function date(?DateTimeImmutable $date): string
    {
        return $date?->format('Y-m-d') ?? 'unknown';
    }
}
