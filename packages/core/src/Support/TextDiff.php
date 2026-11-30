<?php

namespace CraftPanel\Support;

/**
 * Tiny, dependency-free unified diff generator for local backup previews.
 *
 * Line endings and trailing newlines are normalised so a CRLF file and its
 * LF copy compare equal. Inputs and output are capped: a backup preview is a
 * convenience, not a full-blown patch tool.
 */
final class TextDiff
{
    /** Lines of context on each side of a change. */
    public const CONTEXT = 3;

    /** Maximum lines compared per side (keeps the LCS matrix bounded). */
    public const MAX_INPUT_LINES = 600;

    /** Maximum lines returned, including headers and truncation notes. */
    public const MAX_OUTPUT_LINES = 300;

    /** Long lines are clipped in the preview. */
    public const MAX_LINE_LENGTH = 4000;

    public static function unified(
        string $old,
        string $new,
        string $oldLabel = 'before',
        string $newLabel = 'after',
    ): string {
        $oldLines = self::lines($old);
        $newLines = self::lines($new);

        $inputTruncated = count($oldLines) > self::MAX_INPUT_LINES
            || count($newLines) > self::MAX_INPUT_LINES;

        $oldLines = array_slice($oldLines, 0, self::MAX_INPUT_LINES);
        $newLines = array_slice($newLines, 0, self::MAX_INPUT_LINES);

        $operations = self::operations($oldLines, $newLines);
        $hunks = self::hunks($operations);

        $output = [
            '--- '.self::label($oldLabel),
            '+++ '.self::label($newLabel),
        ];

        $omitted = 0;

        foreach ($hunks as $index => $hunk) {
            $rendered = self::renderHunk($operations, $hunk[0], $hunk[1]);

            // Leave room for a truncation note when the diff is enormous.
            if (count($output) + count($rendered) > self::MAX_OUTPUT_LINES - 2) {
                $omitted = count($hunks) - $index;

                break;
            }

            foreach ($rendered as $line) {
                $output[] = $line;
            }
        }

        if ($inputTruncated) {
            $output[] = '… input truncated to the first '.self::MAX_INPUT_LINES.' line(s) per side';
        }

        if ($omitted > 0) {
            $output[] = '… diff truncated, '.$omitted.' hunk(s) omitted';
        }

        if (count($output) > self::MAX_OUTPUT_LINES) {
            $output = array_slice($output, 0, self::MAX_OUTPUT_LINES);
            $output[count($output) - 1] = '… diff truncated';
        }

        return implode("\n", $output)."\n";
    }

    /**
     * @return list<string>
     */
    private static function lines(string $text): array
    {
        $normalised = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = explode("\n", $normalised);

        // A single trailing newline terminates the last line; it is not an
        // extra empty line. This keeps "a\n" and "a" equivalent. explode()
        // with a non-empty delimiter always returns at least one line.
        if (end($lines) === '') {
            array_pop($lines);
        }

        return array_map(static fn (string $line): string => self::clip($line), $lines);
    }

    /**
     * @param  list<string>  $old
     * @param  list<string>  $new
     * @return list<array{0: string, 1: string}> sign + line, in file order
     */
    private static function operations(array $old, array $new): array
    {
        $n = count($old);
        $m = count($new);

        $lcs = [];

        for ($i = 0; $i <= $n; $i++) {
            $lcs[$i] = array_fill(0, $m + 1, 0);
        }

        for ($i = 1; $i <= $n; $i++) {
            $row = $lcs[$i];
            $previous = $lcs[$i - 1];

            for ($j = 1; $j <= $m; $j++) {
                $row[$j] = $old[$i - 1] === $new[$j - 1]
                    ? $previous[$j - 1] + 1
                    : max($previous[$j], $row[$j - 1]);
            }

            $lcs[$i] = $row;
        }

        $operations = [];
        $i = $n;
        $j = $m;

        while ($i > 0 || $j > 0) {
            if ($i > 0 && $j > 0 && $old[$i - 1] === $new[$j - 1]) {
                $operations[] = [' ', $old[$i - 1]];
                $i--;
                $j--;

                continue;
            }

            if ($j > 0 && ($i === 0 || $lcs[$i][$j - 1] >= $lcs[$i - 1][$j])) {
                $operations[] = ['+', $new[$j - 1]];
                $j--;

                continue;
            }

            $operations[] = ['-', $old[$i - 1]];
            $i--;
        }

        return array_reverse($operations);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $operations
     * @return list<array{0: int, 1: int}> inclusive operation ranges
     */
    private static function hunks(array $operations): array
    {
        $changed = [];

        foreach ($operations as $index => $operation) {
            if ($operation[0] !== ' ') {
                $changed[] = $index;
            }
        }

        if ($changed === []) {
            return [];
        }

        $hunks = [];

        foreach ($changed as $index) {
            $start = max(0, $index - self::CONTEXT);
            $end = min(count($operations) - 1, $index + self::CONTEXT);
            $last = count($hunks) - 1;

            if ($last >= 0 && $start <= $hunks[$last][1] + 1) {
                $hunks[$last][1] = max($hunks[$last][1], $end);

                continue;
            }

            $hunks[] = [$start, $end];
        }

        return $hunks;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $operations
     * @return list<string>
     */
    private static function renderHunk(array $operations, int $start, int $end): array
    {
        $oldBefore = 0;
        $newBefore = 0;

        for ($i = 0; $i < $start; $i++) {
            if ($operations[$i][0] !== '+') {
                $oldBefore++;
            }

            if ($operations[$i][0] !== '-') {
                $newBefore++;
            }
        }

        $oldCount = 0;
        $newCount = 0;
        $lines = [];

        for ($i = $start; $i <= $end; $i++) {
            [$sign, $text] = $operations[$i];

            if ($sign !== '+') {
                $oldCount++;
            }

            if ($sign !== '-') {
                $newCount++;
            }

            $lines[] = $sign.$text;
        }

        $oldStart = $oldCount > 0 ? $oldBefore + 1 : $oldBefore;
        $newStart = $newCount > 0 ? $newBefore + 1 : $newBefore;

        return array_merge([
            sprintf('@@ -%d,%d +%d,%d @@', $oldStart, $oldCount, $newStart, $newCount),
        ], $lines);
    }

    private static function clip(string $line): string
    {
        return strlen($line) > self::MAX_LINE_LENGTH
            ? substr($line, 0, self::MAX_LINE_LENGTH).' …'
            : $line;
    }

    private static function label(string $label): string
    {
        $label = trim(str_replace(["\r", "\n", "\t"], ' ', $label));

        return $label === '' ? 'untitled' : $label;
    }
}
