<?php

namespace CraftPanel\Definitions;

/**
 * One event source for the project-level calendar declared under
 * `project.calendar.sources` in craft.yaml.
 *
 * A source points at a date (or datetime) field on a generated module. The
 * Blade and Livewire stacks render every source in one month grid; the API
 * stack currently ignores the calendar.
 */
final class CalendarDefinition
{
    /**
     * @param  array<string, string>  $label
     */
    public function __construct(
        public readonly string $module,
        public readonly string $dateField,
        public readonly ?string $endField = null,
        public readonly ?string $titleField = null,
        public readonly ?string $color = null,
        public readonly array $label = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $label = $raw['label'] ?? [];

        if (is_string($label)) {
            $label = ['en' => $label];
        }

        return new self(
            module: strval($raw['module'] ?? ''),
            dateField: strval($raw['date_field'] ?? ''),
            endField: isset($raw['end_field']) ? strval($raw['end_field']) : null,
            titleField: isset($raw['title_field']) ? strval($raw['title_field']) : null,
            color: isset($raw['color']) ? strval($raw['color']) : null,
            label: array_map('strval', (array) $label),
        );
    }

    /**
     * The display label for a locale, falling back to English and then to a
     * humanised module name.
     */
    public function labelFor(string $locale): string
    {
        return $this->label[$locale]
            ?? $this->label['en']
            ?? ucfirst(str_replace('_', ' ', $this->module));
    }
}
