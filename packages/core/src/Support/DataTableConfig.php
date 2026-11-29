<?php

namespace CraftPanel\Support;

use CraftPanel\Definitions\ProjectConfig;

/**
 * Reads the opt-in `project.tables` block.
 *
 * The default stays dependency-free; `engine: datatables` asks the generator
 * to copy a local DataTables bundle into the app and add its assets to the
 * generated table views. The headless API stack ignores the block entirely.
 */
final class DataTableConfig
{
    public const ENGINE_BUILTIN = 'builtin';

    public const ENGINE_DATATABLES = 'datatables';

    /** @var list<string> */
    public const KEYS = ['engine', 'page_length', 'searching', 'ordering', 'info'];

    /**
     * @return array<string, mixed>
     */
    public static function raw(ProjectConfig $config): array
    {
        $tables = $config->raw['tables'] ?? [];

        return is_array($tables) ? $tables : [];
    }

    public static function engine(ProjectConfig $config): string
    {
        return strtolower(strval(self::raw($config)['engine'] ?? self::ENGINE_BUILTIN));
    }

    public static function enabled(ProjectConfig $config): bool
    {
        return self::engine($config) === self::ENGINE_DATATABLES
            && in_array($config->stack, ['livewire', 'blade'], true);
    }

    public static function pageLength(ProjectConfig $config): int
    {
        $length = intval(self::raw($config)['page_length'] ?? 25);

        return $length > 0 ? $length : 25;
    }

    public static function searching(ProjectConfig $config): bool
    {
        return self::flag($config, 'searching', true);
    }

    public static function ordering(ProjectConfig $config): bool
    {
        return self::flag($config, 'ordering', true);
    }

    public static function info(ProjectConfig $config): bool
    {
        return self::flag($config, 'info', false);
    }

    protected static function flag(ProjectConfig $config, string $key, bool $default): bool
    {
        $raw = self::raw($config);

        if (! array_key_exists($key, $raw)) {
            return $default;
        }

        return filter_var($raw[$key], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}
