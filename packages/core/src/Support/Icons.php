<?php

namespace CraftPanel\Support;

/**
 * Font Awesome icon renderer for generated navigation and actions.
 *
 * Generated panels use local Font Awesome assets (no CDN). Legacy SVG icon
 * keys are still accepted and mapped to Font Awesome classes.
 */
final class Icons
{
    /** @var array<string, string> */
    public const MAP = [
        'home' => 'fa-solid fa-house',
        'folder' => 'fa-solid fa-folder',
        'users' => 'fa-solid fa-users',
        'user' => 'fa-solid fa-user',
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
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::MAP);
    }

    public static function has(string $name): bool
    {
        return array_key_exists($name, self::MAP);
    }

    public static function isFaClass(string $value): bool
    {
        return preg_match('/^fa-(?:solid|regular|brands)\s+fa-[a-z][a-z0-9-]*$/', trim($value)) === 1;
    }

    public static function normalize(string $name): string
    {
        $name = trim($name);

        if (self::isFaClass($name)) {
            return preg_replace('/\s+/', ' ', $name) ?? $name;
        }

        return self::MAP[$name] ?? self::MAP['folder'];
    }

    /**
     * Render an icon as a local Font Awesome <i> element.
     * Accepts a legacy key (home/users/...) or a FA class (fa-solid fa-house).
     */
    public static function render(string $name, string $class = 'craft-icon h-5 w-5 shrink-0'): string
    {
        $fa = self::normalize($name);

        return '<i class="'.htmlspecialchars($fa.' '.$class, ENT_QUOTES, 'UTF-8').'" aria-hidden="true"></i>';
    }

    /**
     * Backward-compatible alias. Historically returned inline SVG; now returns
     * Font Awesome markup.
     */
    public static function svg(string $name, string $class = 'craft-icon h-5 w-5 shrink-0'): string
    {
        return self::render($name, $class);
    }
}
