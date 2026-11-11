<?php

namespace CraftPanel\Blueprint;

/**
 * Best-effort line finder: locates the line number of a key inside the raw
 * YAML source so validation errors can point at the offending line.
 */
final class LineFinder
{
    public static function find(?string $file, string $needle): ?int
    {
        if ($file === null || ! is_file($file)) {
            return null;
        }

        $content = @file_get_contents($file);

        if ($content === false) {
            return null;
        }

        $position = strpos($content, $needle);

        if ($position === false) {
            return null;
        }

        return substr_count(substr($content, 0, $position), "\n") + 1;
    }
}
