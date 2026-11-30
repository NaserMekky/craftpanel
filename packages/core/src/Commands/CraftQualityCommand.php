<?php

namespace CraftPanel\Commands;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs the project's own local quality tools; never downloads or installs.
 */
final class CraftQualityCommand extends CraftCommand
{
    protected $signature = 'craft:quality
        {--pint : Run vendor/bin/pint --test}
        {--analyse : Run vendor/bin/phpstan analyse --no-progress}
        {--tests : Run vendor/bin/pest, falling back to vendor/bin/phpunit}
        {--timeout=120 : Timeout in seconds for each tool}
        {--json : Output machine-readable JSON}';

    protected $description = 'Run the local Pint, PHPStan and test suites and report a compact summary';

    public function handle(): int
    {
        $requested = [
            'pint' => (bool) $this->option('pint'),
            'phpstan' => (bool) $this->option('analyse'),
            'tests' => (bool) $this->option('tests'),
        ];

        $tools = array_keys(array_filter($requested));

        if ($tools === []) {
            $tools = ['pint', 'phpstan', 'tests'];
        }

        $timeout = max(1, intval($this->option('timeout')) ?: 120);

        $results = [];

        foreach ($tools as $tool) {
            $results[strval($tool)] = $this->runTool(strval($tool), $timeout);
        }

        $failed = [];

        foreach ($results as $tool => $result) {
            if ($result['status'] === 'failed') {
                $failed[] = $tool;
            }
        }

        if ((bool) $this->option('json')) {
            $this->line(json_encode([
                'ok' => $failed === [],
                'status' => $failed === [] ? 'ok' : 'failed',
                'summary' => [
                    'ok' => count(array_filter($results, static fn (array $r): bool => $r['status'] === 'ok')),
                    'failed' => count($failed),
                    'skipped' => count(array_filter($results, static fn (array $r): bool => $r['status'] === 'skipped')),
                ],
                'tools' => $results,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            return $failed === [] ? self::SUCCESS : self::FAILURE;
        }

        $this->components->info('CraftPanel quality checks (local binaries only)');

        $rows = [];

        foreach ($results as $tool => $result) {
            $detail = strval($result['reason'] ?? '');

            if ($detail === '') {
                $detail = strval($result['output']);
            }

            $rows[] = [$tool, $result['status'], $detail !== '' ? $detail : '—'];
        }

        $this->table(['Tool', 'Status', 'Output (tail)'], $rows);

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{status: string, command: string, output: string, exit_code: int|null, reason: string|null}
     */
    private function runTool(string $tool, int $timeout): array
    {
        $base = base_path();

        if ($tool === 'pint') {
            $relative = 'vendor/bin/pint';
            $arguments = ['--test'];
        } elseif ($tool === 'phpstan') {
            $relative = 'vendor/bin/phpstan';
            $arguments = ['analyse', '--no-progress'];
        } else {
            $pest = $base.DIRECTORY_SEPARATOR.'vendor/bin/pest';
            $phpunit = $base.DIRECTORY_SEPARATOR.'vendor/bin/phpunit';
            $relative = is_file($pest) ? 'vendor/bin/pest' : 'vendor/bin/phpunit';
            $arguments = [];
        }

        $command = implode(' ', array_merge([$relative], $arguments));

        if ($tool === 'phpstan'
            && ! is_file($base.DIRECTORY_SEPARATOR.'phpstan.neon')
            && ! is_file($base.DIRECTORY_SEPARATOR.'phpstan.neon.dist')) {
            return $this->skipped($command, 'phpstan.neon / phpstan.neon.dist not found');
        }

        $binary = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);

        if (! is_file($binary)) {
            return $this->skipped($command, "{$relative} not found");
        }

        $process = new Process(
            is_executable($binary)
                ? array_merge([$binary], $arguments)
                : array_merge([PHP_BINARY, $binary], $arguments),
            $base,
        );

        $process->setTimeout((float) $timeout);

        try {
            $process->run();
        } catch (Throwable $exception) {
            return [
                'status' => 'failed',
                'command' => $command,
                'output' => $this->tail($process->getOutput()."\n".$process->getErrorOutput()."\n".$exception->getMessage()),
                'exit_code' => $process->getExitCode(),
                'reason' => $exception->getMessage(),
            ];
        }

        return [
            'status' => $process->isSuccessful() ? 'ok' : 'failed',
            'command' => $command,
            'output' => $this->tail($process->getOutput()."\n".$process->getErrorOutput()),
            'exit_code' => $process->getExitCode(),
            'reason' => null,
        ];
    }

    /**
     * @return array{status: string, command: string, output: string, exit_code: int|null, reason: string|null}
     */
    private function skipped(string $command, string $reason): array
    {
        return [
            'status' => 'skipped',
            'command' => $command,
            'output' => '',
            'exit_code' => null,
            'reason' => $reason,
        ];
    }

    private function tail(string $output): string
    {
        $output = trim($output);

        if ($output === '') {
            return '';
        }

        $lines = preg_split('/\R/', $output) ?: [];
        $tail = implode(PHP_EOL, array_slice($lines, -8));

        return strlen($tail) > 1200 ? substr($tail, -1200) : $tail;
    }
}
