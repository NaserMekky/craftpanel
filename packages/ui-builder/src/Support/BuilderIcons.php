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

    public static function classes(string $name): string
    {
        if (! Icons::has($name)) {
            $name = 'folder';
        }

        return self::MAP[$name] ?? 'fa-solid fa-folder';
    }
}
