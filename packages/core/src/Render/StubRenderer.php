<?php

namespace CraftPanel\Render;

final class StubRenderer
{
    /**
     * Render a stub by replacing `{{ key }}` placeholders with the given data.
     *
     * @param  array<string, string|null>  $data
     */
    public function render(string $stubPath, array $data): string
    {
        if (! is_file($stubPath)) {
            // Defensive fallback: some callers may prepend a stack stub
            // directory to an already-absolute stub path.
            $resolved = null;

            if (preg_match('#(//.+)$#', $stubPath, $matches) === 1) {
                $candidate = substr($matches[1], 1); // drop one slash -> absolute path

                if (is_file($candidate)) {
                    $resolved = $candidate;
                }
            }

            if ($resolved !== null) {
                $stubPath = $resolved;
            } else {
                throw new \RuntimeException("Stub [{$stubPath}] does not exist.");
            }
        }

        $content = (string) file_get_contents($stubPath);

        $replacements = [];

        foreach ($data as $key => $value) {
            $replacements['{{ '.$key.' }}'] = strval($value);
        }

        $rendered = strtr($content, $replacements);

        // Normalise trailing whitespace produced by empty placeholders.
        $rendered = preg_replace("/[ \t]+\n/", "\n", $rendered) ?? $rendered;
        $rendered = preg_replace("/\n{3,}/", "\n\n", $rendered) ?? $rendered;

        return trim($rendered)."\n";
    }

    /**
     * Render a sub-stub (e.g. a single form field) and return it for
     * concatenation into a parent placeholder.
     *
     * @param  array<string, string|null>  $data
     */
    public function renderSub(string $stubPath, array $data): string
    {
        return trim($this->render($stubPath, $data));
    }
}
