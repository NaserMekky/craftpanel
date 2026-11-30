<?php

namespace CraftPanel\Builder\Support;

use CraftPanel\Support\Icons;

/**
 * Maps the dependency-free blueprint icon names to Font Awesome Free classes.
 *
 * Used only by the local UI Builder chrome. Generated panels keep rendering
 * the inline SVG registry so they still work with no icon package installed.
 */
final class BuilderIcons
{
    /** @var array<string, string> */
    private const MAP = [
        'home' => 'fa-solid fa-house',
        'folder' => 'fa-solid fa-folder',
        'users' => 'fa-solid fa-users',
        'cog' => 'fa-solid fa-gear',
        'chart' => 'fa-solid fa-chart-simple',
        'calendar' => 'fa-solid fa-calendar-days',
        'shield' => 'fa-solid fa-shield-halved',
        'tag' => 'fa-solid fa-tag',
        'briefcase' => 'fa-solid fa-briefcase',
        'book' => 'fa-solid fa-book',
        'trash' => 'fa-solid fa-trash',
        'plus' => 'fa-solid fa-plus',
        'edit' => 'fa-solid fa-pen',
        'eye' => 'fa-solid fa-eye',
        'download' => 'fa-solid fa-download',
        'print' => 'fa-solid fa-print',
        'copy' => 'fa-solid fa-copy',
        'columns' => 'fa-solid fa-table-columns',
        'chevron' => 'fa-solid fa-chevron-down',
        'check' => 'fa-solid fa-check',
        'x' => 'fa-solid fa-xmark',
    ];

    /**
     * Builder-only Font Awesome classes that also have an inline SVG twin in
     * the generated panel. Keeps the picker useful beyond the original 21
     * blueprint names.
     *
     * @var array<string, string>
     */
    private const EXTRA_CORE = [
        'fa-solid fa-file' => 'folder',
        'fa-solid fa-folder-open' => 'folder',
        'fa-solid fa-user' => 'users',
        'fa-solid fa-user-group' => 'users',
        'fa-solid fa-gears' => 'cog',
        'fa-solid fa-sliders' => 'cog',
        'fa-solid fa-chart-bar' => 'chart',
        'fa-solid fa-chart-line' => 'chart',
        'fa-solid fa-chart-pie' => 'chart',
        'fa-solid fa-calendar' => 'calendar',
        'fa-solid fa-calendar-check' => 'calendar',
        'fa-solid fa-shield' => 'shield',
        'fa-solid fa-lock' => 'shield',
        'fa-solid fa-tags' => 'tag',
        'fa-solid fa-box' => 'briefcase',
        'fa-solid fa-boxes-stacked' => 'briefcase',
        'fa-solid fa-book-open' => 'book',
        'fa-solid fa-trash-can' => 'trash',
        'fa-solid fa-circle-plus' => 'plus',
        'fa-solid fa-pencil' => 'edit',
        'fa-solid fa-magnifying-glass' => 'eye',
        'fa-solid fa-cloud-arrow-down' => 'download',
        'fa-solid fa-file-arrow-down' => 'download',
        'fa-solid fa-print' => 'print',
        'fa-solid fa-clone' => 'copy',
        'fa-solid fa-table' => 'columns',
        'fa-solid fa-list' => 'columns',
        'fa-solid fa-angle-down' => 'chevron',
        'fa-solid fa-circle-check' => 'check',
        'fa-solid fa-xmark' => 'x',
        'fa-solid fa-house-user' => 'home',
        'fa-solid fa-house-chimney' => 'home',
    ];

    /**
     * Accept either a blueprint icon name or a local Font Awesome class.
     */
    public static function classes(string $name, ?string $faClass = null): string
    {
        if ($faClass !== null && self::isClass($faClass)) {
            return $faClass;
        }

        if (! Icons::has($name)) {
            $name = 'folder';
        }

        return self::MAP[$name] ?? 'fa-solid fa-folder';
    }

    public static function isClass(string $value): bool
    {
        return preg_match('/^fa-(?:solid|regular|brands)\s+fa-[a-z][a-z0-9-]*$/', trim($value)) === 1;
    }

    public static function normalize(?string $value): string
    {
        $value = trim(strval($value));

        return self::isClass($value) ? preg_replace('/\s+/', ' ', $value) : '';
    }

    /**
     * The inline SVG name used by generated panels for a Font Awesome class,
     * or null when the glyph is available in the builder only.
     */
    public static function coreFor(string $faClass): ?string
    {
        $class = self::normalize($faClass);

        if ($class === '') {
            return null;
        }

        $reverse = array_flip(self::MAP);

        return $reverse[$class] ?? self::EXTRA_CORE[$class] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function mappedClasses(): array
    {
        return array_values(array_unique([...array_values(self::MAP), ...array_keys(self::EXTRA_CORE)]));
    }
}
