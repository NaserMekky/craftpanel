<?php

namespace CraftPanel\Render;

/**
 * Protected regions make regeneration safe.
 *
 * Markers look like:
 *
 *     // @craft:custom start
 *     ... anything the developer wrote here survives every regeneration ...
 *     // @craft:custom end
 *
 * Only regions named `custom` are preserved. Other named regions (such as
 * `relations`) are regenerated but kept clearly delimited in the file.
 */
final class ProtectedRegions
{
    public const PATTERN = '/@craft:([a-z]+) start(.*?)@craft:\1 end/s';

    /** @var string[] */
    public const PRESERVED = ['custom'];

    /**
     * @return array<string, list<string>>
     */
    public static function extract(string $content): array
    {
        preg_match_all(self::PATTERN, $content, $matches, PREG_SET_ORDER);

        $regions = [];

        foreach ($matches as $match) {
            $regions[$match[1]][] = $match[2];
        }

        return $regions;
    }

    /**
     * Blank out the contents of every preserved region while keeping the
     * markers. Two files that differ only inside preserved regions normalise
     * to the same string, which is what lets regeneration tell a legitimate
     * custom edit apart from a hand edit to generated code.
     */
    public static function normalize(string $content): string
    {
        foreach (self::PRESERVED as $name) {
            $content = preg_replace(
                '/(@craft:'.$name.' start)(.*?)(@craft:'.$name.' end)/s',
                '$1$3',
                $content,
            ) ?? $content;
        }

        return $content;
    }

    /**
     * Merge the freshly-rendered content with protected regions found in the
     * existing file. Preserved regions are spliced back into the rendered
     * output in order; leftover preserved blocks are appended at the end so
     * user code is never silently dropped.
     */
    public static function merge(string $rendered, string $existing): string
    {
        $existingRegions = self::extract($existing);

        foreach (self::PRESERVED as $name) {
            $blocks = $existingRegions[$name] ?? [];

            if ($blocks === []) {
                continue;
            }

            $spliced = 0;

            $rendered = preg_replace_callback(
                '/(@craft:'.$name.' start)(.*?)(@craft:'.$name.' end)/s',
                static function (array $match) use (&$spliced, &$blocks): string {
                    if ($spliced < count($blocks)) {
                        $block = $blocks[$spliced++];
                    } else {
                        $block = $match[2];
                    }

                    return $match[1].$block.$match[3];
                },
                $rendered,
            ) ?? $rendered;

            // Any preserved blocks without a home are appended at the very
            // end of the file so nothing is ever lost.
            for (; $spliced < count($blocks); $spliced++) {
                $rendered .= "\n// @craft:{$name} start".$blocks[$spliced]."// @craft:{$name} end\n";
            }
        }

        return $rendered;
    }
}
