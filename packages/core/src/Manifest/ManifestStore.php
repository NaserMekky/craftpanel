<?php

namespace CraftPanel\Manifest;

use Illuminate\Support\Carbon;

final class ManifestStore
{
    public const SCHEMA = 1;

    public function __construct(protected readonly string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array{schema: int, stack: string, theme: string, generated_at: string, files: array<string, array{class: string, hash: string, module: string|null}>}
     */
    public function read(): array
    {
        if (! is_file($this->path)) {
            return [
                'schema' => self::SCHEMA,
                'stack' => '',
                'theme' => '',
                'generated_at' => '',
                'files' => [],
            ];
        }

        $decoded = json_decode((string) file_get_contents($this->path), true);

        if (! is_array($decoded)) {
            return [
                'schema' => self::SCHEMA,
                'stack' => '',
                'theme' => '',
                'generated_at' => '',
                'files' => [],
            ];
        }

        $files = $decoded['files'] ?? [];

        return array_merge([
            'schema' => self::SCHEMA,
            'stack' => '',
            'theme' => '',
            'generated_at' => '',
            'files' => [],
        ], $decoded, [
            // A corrupt manifest may contain `files: "oops"`. Normalising it
            // here keeps the documented shape true for every consumer.
            'files' => is_array($files) ? $files : [],
        ]);
    }

    /**
     * @param  array<string, array{class: string, hash: string, module: string|null}>  $files
     */
    public function write(string $stack, string $theme, array $files): void
    {
        @mkdir(dirname($this->path), 0755, true);

        file_put_contents($this->path, json_encode(
            [
                'schema' => self::SCHEMA,
                'stack' => $stack,
                'theme' => $theme,
                'generated_at' => Carbon::now()->toIso8601String(),
                'files' => $files,
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        )."\n");
    }

    public static function hashContent(string $content): string
    {
        return hash('sha256', $content);
    }
}
