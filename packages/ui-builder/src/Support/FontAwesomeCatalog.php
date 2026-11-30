<?php

namespace CraftPanel\Builder\Support;

/**
 * Reads the Font Awesome Free stylesheet bundled with the builder and turns it
 * into a local icon catalogue for the picker. No CDN, no npm, no network call:
 * the CSS and its webfonts are shipped inside this package and served by the
 * builder's own assets route.
 */
final class FontAwesomeCatalog
{
    /** Icons whose glyph only exists in the brands font. */
    private const BRANDS = [
        'android', 'angular', 'apple', 'aws', 'behance', 'bitcoin', 'bootstrap',
        'btc', 'cc-paypal', 'chrome', 'codepen', 'coffee', 'css3-alt', 'discord',
        'dribbble', 'drupal', 'ebay', 'facebook', 'figma', 'firefox', 'flickr',
        'fort-awesome', 'git', 'github', 'gitlab', 'google', 'google-play',
        'grunt', 'gulp', 'html5', 'instagram', 'java', 'js', 'joomla', 'jupyter',
        'laravel', 'linkedin', 'linux', 'mastodon', 'node-js', 'npm', 'odnoklassniki',
        'opencart', 'openid', 'paypal', 'php', 'pinterest', 'python', 'react',
        'reddit', 'safari', 'shopify', 'sketch', 'slack', 'snapchat', 'soundcloud',
        'spotify', 'stack-overflow', 'steam', 'stripe', 'symfony', 'telegram',
        'tiktok', 'trello', 'tumblr', 'twitch', 'twitter', 'ubuntu', 'unity',
        'upwork', 'vimeo', 'vk', 'vuejs', 'weibo', 'whatsapp', 'windows',
        'wordpress', 'x-twitter', 'xing', 'yahoo', 'yandex', 'youtube',
    ];

    /** Common glyphs that have a lighter regular variant in Font Awesome Free. */
    private const REGULAR = [
        'bell', 'bookmark', 'building', 'calendar', 'check-circle', 'circle',
        'clipboard', 'clock', 'comment', 'credit-card', 'envelope', 'eye',
        'face-smile', 'file', 'flag', 'folder', 'heart', 'image', 'lightbulb',
        'map', 'moon', 'newspaper', 'paper-plane', 'play-circle', 'question-circle',
        'save', 'shopping-cart', 'smile', 'square', 'star', 'sun', 'times-circle',
        'trash-can', 'user', 'users',
    ];

    /** @var array<string, list<array{name: string, class: string, style: string, code: string}>> */
    private static array $cache = [];

    public function __construct(private readonly ?string $cssPath = null) {}

    /**
     * @return list<array{name: string, class: string, style: string, code: string}>
     */
    public function all(): array
    {
        $path = $this->cssPath ?? dirname(__DIR__, 2).'/resources/fontawesome/css/all.min.css';
        $key = $path.'|'.(is_file($path) ? filemtime($path) : 0);

        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        if (! is_file($path)) {
            return self::$cache[$key] = [];
        }

        $css = (string) file_get_contents($path);

        // Font Awesome 7 writes `.fa-house,.fa-home{--fa:"\f015"}`. Capture
        // every alias so the search box knows all the familiar names.
        preg_match_all(
            '/\.([a-z][a-z0-9-]*(?:,\.[a-z][a-z0-9-]*)*)\{--fa:"\\\\([0-9a-f]+)"/',
            $css,
            $matches,
        );

        $seen = [];
        $icons = [];

        foreach ($matches[1] as $index => $selector) {
            foreach (explode(',', $selector) as $name) {
                $name = ltrim(trim($name), '.');

                if (! str_starts_with($name, 'fa-') || isset($seen[$name])) {
                    continue;
                }

                $seen[$name] = true;
                $slug = substr($name, 3);
                $style = in_array($slug, self::BRANDS, true)
                    ? 'brands'
                    : (in_array($slug, self::REGULAR, true) ? 'regular' : 'solid');

                $icons[] = [
                    'name' => $slug,
                    'class' => 'fa-'.$style.' '.$name,
                    'style' => $style,
                    'code' => strval($matches[2][$index] ?? ''),
                ];
            }
        }

        usort($icons, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return self::$cache[$key] = $icons;
    }

    /**
     * Icons grouped for the picker's style tabs.
     *
     * @return array{solid: list<array{name: string, class: string, style: string, code: string}>, regular: list<array{name: string, class: string, style: string, code: string}>, brands: list<array{name: string, class: string, style: string, code: string}>}
     */
    public function grouped(): array
    {
        $groups = ['solid' => [], 'regular' => [], 'brands' => []];

        foreach ($this->all() as $icon) {
            $groups[$icon['style']][] = $icon;
        }

        return $groups;
    }

    public function has(string $class): bool
    {
        foreach ($this->all() as $icon) {
            if ($icon['class'] === $class) {
                return true;
            }
        }

        return false;
    }
}
