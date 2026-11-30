<?php

namespace CraftPanel\Audit;

use Carbon\Carbon;

/**
 * Append-only, local-only JSONL audit trail.
 *
 * Each record is one JSON object per line under `.craft/audit.log`. The file
 * is never rewritten, so it is safe to tail while CraftPanel is generating.
 */
final class AuditLog
{
    /** Keys that must never reach disk, at any nesting level. */
    private const REDACT_PATTERN = '/token|license|password|secret|key/i';

    private readonly string $path;

    public function __construct(?string $path = null)
    {
        $path ??= base_path('.craft/audit.log');

        // Accept a directory too: callers often think in terms of `.craft/`.
        if (is_dir($path)) {
            $path = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'audit.log';
        }

        $this->path = $path;
    }

    /**
     * Append one audit record, redacting anything that looks like a credential.
     *
     * @param  array<string, mixed>  $details
     */
    public function record(string $action, string $target, array $details = []): void
    {
        $path = $this->path;
        $directory = dirname($path);

        if (! is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }

        $entry = [
            'timestamp' => Carbon::now()->toIso8601String(),
            'action' => $action,
            'target' => $target,
            'details' => $this->redact($details),
        ];

        $line = json_encode(
            $entry,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );

        if (@file_put_contents($path, $line.PHP_EOL, FILE_APPEND | LOCK_EX) !== false) {
            @chmod($path, 0600);
        }
    }

    /**
     * The most recent valid records, oldest first.
     *
     * Unreadable files, blank lines and corrupt JSON are ignored: an audit
     * trail should never break the command that is trying to write to it.
     *
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 20): array
    {
        if ($limit <= 0 || ! is_readable($this->path)) {
            return [];
        }

        $lines = @file($this->path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return [];
        }

        $entries = [];

        foreach ($lines as $line) {
            $decoded = json_decode(trim($line), true);

            if (! is_array($decoded) || ! isset($decoded['action'], $decoded['target'])) {
                continue;
            }

            /** @var array<string, mixed> $decoded */
            $entries[] = $decoded;
        }

        return array_slice($entries, -$limit);
    }

    /**
     * Absolute path of the JSONL file.
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * @param  array<mixed, mixed>  $values
     * @return array<mixed, mixed>
     */
    private function redact(array $values): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::REDACT_PATTERN, $key) === 1) {
                $clean[$key] = '[redacted]';

                continue;
            }

            $clean[$key] = is_array($value) ? $this->redact($value) : $value;
        }

        return $clean;
    }
}
