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
            throw new \RuntimeException("Stub [{$stubPath}] does not exist.");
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
