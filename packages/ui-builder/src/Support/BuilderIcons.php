<?php

namespace CraftPanel\Builder\Support;

use CraftPanel\Support\Icons;

/**
 * Maps icon names / Font Awesome classes for the local UI Builder chrome.
 *
 * Generated panels also use local Font Awesome assets (no CDN).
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
        'file' => 'fa-solid fa-file',
        'user' => 'fa-solid fa-user',
        'bell' => 'fa-solid fa-bell',
        'star' => 'fa-solid fa-star',
        'mail' => 'fa-solid fa-envelope',
        'phone' => 'fa-solid fa-phone',
        'map' => 'fa-solid fa-location-dot',
        'building' => 'fa-solid fa-building',
        'image' => 'fa-solid fa-image',
        'link' => 'fa-solid fa-link',
        'list' => 'fa-solid fa-list',
        'database' => 'fa-solid fa-database',
        'shopping-cart' => 'fa-solid fa-cart-shopping',
        'credit-card' => 'fa-solid fa-credit-card',
        'truck' => 'fa-solid fa-truck',
        'wrench' => 'fa-solid fa-wrench',
        'globe' => 'fa-solid fa-globe',
        'lock' => 'fa-solid fa-lock',
        'heart' => 'fa-solid fa-heart',
    ];

    /**
     * Builder-only Font Awesome classes that also have an inline SVG twin in
     * the generated panel. Keeps the picker useful beyond the original 21
     * blueprint names.
     *
     * @var array<string, string>
     */
    private const EXTRA_CORE = [
        'fa-solid fa-file-lines' => 'file',
        'fa-solid fa-file-invoice' => 'file',
        'fa-solid fa-folder-open' => 'folder',
        'fa-solid fa-user-group' => 'users',
        'fa-solid fa-user-tie' => 'user',
        'fa-solid fa-gears' => 'cog',
        'fa-solid fa-sliders' => 'cog',
        'fa-solid fa-chart-bar' => 'chart',
        'fa-solid fa-chart-line' => 'chart',
        'fa-solid fa-chart-pie' => 'chart',
        'fa-solid fa-calendar' => 'calendar',
        'fa-solid fa-calendar-check' => 'calendar',
        'fa-solid fa-shield' => 'shield',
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
        'fa-solid fa-table-list' => 'list',
        'fa-solid fa-angle-down' => 'chevron',
        'fa-solid fa-circle-check' => 'check',
        'fa-solid fa-house-user' => 'home',
        'fa-solid fa-house-chimney' => 'home',
        'fa-solid fa-envelope' => 'mail',
        'fa-solid fa-envelope-open' => 'mail',
        'fa-solid fa-location-dot' => 'map',
        'fa-solid fa-map-location-dot' => 'map',
        'fa-solid fa-building-columns' => 'building',
        'fa-solid fa-city' => 'building',
        'fa-solid fa-image' => 'image',
        'fa-solid fa-images' => 'image',
        'fa-solid fa-photo-film' => 'image',
        'fa-solid fa-link' => 'link',
        'fa-solid fa-list-ul' => 'list',
        'fa-solid fa-list-check' => 'list',
        'fa-solid fa-database' => 'database',
        'fa-solid fa-cart-shopping' => 'shopping-cart',
        'fa-solid fa-bag-shopping' => 'shopping-cart',
        'fa-solid fa-credit-card' => 'credit-card',
        'fa-solid fa-money-bill' => 'credit-card',
        'fa-solid fa-truck-fast' => 'truck',
        'fa-solid fa-screwdriver-wrench' => 'wrench',
        'fa-solid fa-earth-americas' => 'globe',
        'fa-solid fa-earth-europe' => 'globe',
        'fa-solid fa-lock' => 'lock',
        'fa-solid fa-key' => 'lock',
        'fa-solid fa-heart' => 'heart',
        'fa-solid fa-bell' => 'bell',
        'fa-solid fa-star' => 'star',
        'fa-solid fa-phone' => 'phone',
        'fa-solid fa-user' => 'user',
    ];

    /**
     * Accept either a blueprint icon name or a local Font Awesome class.
     */
    public static function classes(string $name, ?string $faClass = null): string
    {
        $name = trim($name);

        if (self::isClass($name)) {
            return $name;
        }

        if ($faClass !== null && self::isClass($faClass)) {
            return $faClass;
        }

        if (! Icons::has($name)) {
            $name = 'folder';
        }

        return self::MAP[$name] ?? Icons::normalize($name);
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
