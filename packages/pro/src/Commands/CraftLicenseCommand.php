<?php

namespace CraftPanel\Pro\Commands;

use CraftPanel\Pro\Licensing\LicenseManager;
use CraftPanel\Pro\Licensing\LicenseStatus;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;

final class CraftLicenseCommand extends Command
{
    protected $signature = 'craft:license
        {--key= : Activate this license key}
        {--key-file= : Read the license key from a file}
        {--remove : Remove the stored license key}
        {--status : Show the current license status (default)}
        {--json : Print machine-readable JSON}';

    protected $description = 'Show, activate or remove the CraftPanel PRO license key';

    public function handle(LicenseManager $licenses): int
    {
        $json = (bool) $this->option('json');

        if ($this->option('remove')) {
            return $this->remove($licenses, $json);
        }

        if ($this->option('key') !== null) {
            return $this->activate($licenses, (string) $this->option('key'), $json);
        }

        if ($this->option('key-file') !== null) {
            $key = $this->readKeyFile((string) $this->option('key-file'));

            if ($key === null) {
                return self::FAILURE;
            }

            return $this->activate($licenses, $key, $json);
        }

        return $this->show($licenses, $json);
    }

    protected function show(LicenseManager $licenses, bool $json): int
    {
        $status = $licenses->status();

        if ($json) {
            $this->line($this->toJson($licenses, $status));

            return $this->exitCode($licenses, $status);
        }

        $this->components->info('CraftPanel PRO license');

        $this->table(
            ['Field', 'Value'],
            [
                ['State', $status->label()],
                ['Licensee', $status->licensee ?? '—'],
                ['Plan', $status->plan ?? '—'],
                ['Seats', $status->seats !== null ? (string) $status->seats : '—'],
                ['Expires', $status->expiresAt?->format('Y-m-d') ?? ($status->isUsable() ? 'never (lifetime)' : '—')],
                ['Days left', $status->daysLeft !== null ? (string) $status->daysLeft : '—'],
                ['Grace left', $status->graceDaysLeft !== null ? $status->graceDaysLeft.' day(s)' : '—'],
                ['Source', $licenses->source() ?? '—'],
                ['File', $licenses->path()],
                ['Enforced', $licenses->enforce() ? 'yes' : 'no (warnings only)'],
                ['Grace window', $licenses->graceDays().' day(s)'],
            ],
        );

        $this->newLine();
        $this->line($this->coloredSummary($status));

        if ($status->state === LicenseStatus::MISSING) {
            $this->newLine();
            $this->line('Activate a key with: <fg=cyan>php artisan craft:license --key="CPRO1...."</>');
            $this->line('Or set <fg=cyan>CRAFTPANEL_PRO_LICENSE_KEY</> in .env for CI and servers.');
        }

        return $this->exitCode($licenses, $status);
    }

    protected function activate(LicenseManager $licenses, string $key, bool $json): int
    {
        $status = $licenses->activate($key);

        if ($json) {
            $this->line($this->toJson($licenses, $status));

            return $status->isUsable() ? self::SUCCESS : self::FAILURE;
        }

        if (! $status->isUsable()) {
            $this->components->error('The license key was rejected; nothing was written.');
            $this->line($this->coloredSummary($status));

            return self::FAILURE;
        }

        $this->components->info('License key activated.');
        $this->line($this->coloredSummary($status));
        $this->line('Stored in <fg=cyan>'.$licenses->path().'</> (permissions 0600).');

        if ($licenses->source() === 'config') {
            $this->newLine();
            $this->components->warn(
                'CRAFTPANEL_PRO_LICENSE_KEY is set and takes precedence over the stored file. '
                .'Update the environment variable to use the new key everywhere.',
            );
        }

        return self::SUCCESS;
    }

    protected function remove(LicenseManager $licenses, bool $json): int
    {
        $removed = $licenses->deactivate();
        $status = $licenses->status();

        if ($json) {
            $this->line($this->toJson($licenses, $status));

            return self::SUCCESS;
        }

        if ($removed) {
            $this->components->info('Removed the stored license file: '.$licenses->path());
        } else {
            $this->components->warn('No license file to remove: '.$licenses->path());
        }

        if ($licenses->source() === 'config') {
            $this->components->warn(
                'CRAFTPANEL_PRO_LICENSE_KEY is still set in the environment and remains active.',
            );
        }

        return self::SUCCESS;
    }

    protected function readKeyFile(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->components->error("Cannot read the license key file: {$path}");

            return null;
        }

        return trim((string) file_get_contents($path));
    }

    protected function exitCode(LicenseManager $licenses, LicenseStatus $status): int
    {
        if ($status->isUsable()) {
            return self::SUCCESS;
        }

        if ($status->state === LicenseStatus::MISSING) {
            return $licenses->enforce() ? self::FAILURE : self::SUCCESS;
        }

        return self::FAILURE;
    }

    protected function coloredSummary(LicenseStatus $status): string
    {
        $summary = OutputFormatter::escape($status->summary());

        return match ($status->state) {
            LicenseStatus::VALID => "<fg=green>✔ {$summary}</>",
            LicenseStatus::GRACE => "<fg=yellow>⚠ {$summary}</>",
            LicenseStatus::EXPIRED, LicenseStatus::INVALID => "<fg=red>✖ {$summary}</>",
            default => "<fg=gray>• {$summary}</>",
        };
    }

    protected function toJson(LicenseManager $licenses, LicenseStatus $status): string
    {
        return (string) json_encode(
            $status->toArray() + [
                'source' => $licenses->source(),
                'file' => $licenses->path(),
                'enforced' => $licenses->enforce(),
                'grace_days' => $licenses->graceDays(),
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }
}
