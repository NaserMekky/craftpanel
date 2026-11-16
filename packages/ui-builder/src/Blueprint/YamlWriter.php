<?php

namespace CraftPanel\Builder\Blueprint;

use Symfony\Component\Yaml\Yaml;

/**
 * Dumps blueprint arrays in the compact, hand-written style used across the
 * docs and the demo app:
 *
 *     fields:
 *       - name: name
 *         type: string
 *         rules: [required, 'max:120']
 *
 * Symfony's dumper puts sequence markers on their own line; this writer keeps
 * the `- key: value` form so the files the builder saves look exactly like the
 * ones a developer would write by hand.
 */
final class YamlWriter
{
    /**
     * @param  array<string|int, mixed>  $data
     */
    public function dump(array $data): string
    {
        return $this->mapLines($data, 0)."\n";
    }

    /**
     * @param  array<string|int, mixed>  $map
     */
    private function mapLines(array $map, int $indent): string
    {
        $lines = [];

        foreach ($map as $key => $value) {
            array_push($lines, ...$this->entryLines((string) $key, $value, $indent));
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<string>
     */
    private function entryLines(string $key, mixed $value, int $indent): array
    {
        $pad = str_repeat(' ', $indent);
        $key = $this->dumpKey($key);

        if (is_string($value) && str_contains($value, "\n")) {
            return $this->blockScalar($pad.$key.':', $value, $indent + 2);
        }

        $inline = $this->inline($value);

        if ($inline !== null) {
            return [$pad.$key.': '.$inline];
        }

        if (is_array($value) && array_is_list($value)) {
            return array_merge([$pad.$key.':'], $this->sequenceLines($value, $indent + 2));
        }

        return array_merge([$pad.$key.':'], explode("\n", $this->mapLines($value, $indent + 2)));
    }

    /**
     * @param  list<mixed>  $list
     * @return list<string>
     */
    private function sequenceLines(array $list, int $indent): array
    {
        $lines = [];
        $pad = str_repeat(' ', $indent);

        foreach ($list as $item) {
            if (is_string($item) && str_contains($item, "\n")) {
                array_push($lines, ...$this->blockScalar($pad.'-', $item, $indent + 2));

                continue;
            }

            if (is_array($item) && ! array_is_list($item)) {
                $first = true;

                foreach ($item as $key => $value) {
                    $entry = $this->entryLines((string) $key, $value, $indent + 2);

                    if ($first) {
                        $entry[0] = $pad.'- '.ltrim($entry[0]);
                        $first = false;
                    }

                    array_push($lines, ...$entry);
                }

                continue;
            }

            if (is_array($item) && array_is_list($item) && $item !== []) {
                $lines[] = $pad.'-';
                array_push($lines, ...$this->sequenceLines($item, $indent + 2));

                continue;
            }

            $inline = $this->inline($item);

            $lines[] = $pad.'- '.($inline ?? '[]');
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function blockScalar(string $prefix, string $value, int $indent): array
    {
        $pad = str_repeat(' ', $indent);
        $indicator = str_ends_with($value, "\n") ? '|' : '|-';
        $lines = [$prefix.' '.$indicator];

        foreach (explode("\n", rtrim($value, "\n")) as $line) {
            $lines[] = $pad.$line;
        }

        return $lines;
    }

    /**
     * Return the inline YAML form for a value, or null when it must be a block.
     */
    private function inline(mixed $value): ?string
    {
        if ($value === null || is_scalar($value)) {
            return $this->dumpScalar($value);
        }

        if (is_array($value) && $value === []) {
            return '[]';
        }

        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        foreach ($value as $item) {
            if (! is_scalar($item) || (is_string($item) && str_contains($item, "\n"))) {
                return null;
            }
        }

        $inline = '['.implode(', ', array_map(fn (mixed $item): string => $this->dumpScalar($item), $value)).']';

        // Long option lists read better as a block sequence.
        return strlen($inline) <= 80 ? $inline : null;
    }

    private function dumpScalar(mixed $value): string
    {
        return trim(Yaml::dump($value, 0));
    }

    private function dumpKey(string $key): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', $key) === 1
            ? $key
            : $this->dumpScalar($key);
    }
}
