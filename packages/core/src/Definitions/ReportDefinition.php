<?php

namespace CraftPanel\Definitions;

/**
 * A project-level report declared under `project.reports` in craft.yaml.
 *
 * Reports are stack-agnostic definitions: the Blade and Livewire stacks
 * render them as a dashboard, the API stack currently ignores them.
 */
final class ReportDefinition
{
    /** @var list<string> */
    public const TYPES = ['bar', 'line', 'donut', 'table'];

    /** @var list<string> */
    public const AGGREGATES = ['count', 'sum', 'avg', 'min', 'max'];

    /** @var list<string> */
    public const GRANULARITIES = ['day', 'week', 'month', 'year'];

    /** @var list<string> */
    public const TIMESTAMP_COLUMNS = ['created_at', 'updated_at', 'deleted_at'];

    /**
     * @param  array<string, string>  $label
     */
    public function __construct(
        public readonly string $name,
        public readonly string $module,
        public readonly string $type = 'bar',
        public readonly ?string $groupBy = null,
        public readonly string $aggregate = 'count',
        public readonly ?string $field = null,
        public readonly ?string $dateGranularity = null,
        public readonly array $label = [],
        public readonly int $limit = 12,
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
            name: strval($raw['name'] ?? ''),
            module: strval($raw['module'] ?? ''),
            type: strval($raw['type'] ?? 'bar'),
            groupBy: isset($raw['group_by']) ? strval($raw['group_by']) : null,
            aggregate: strval($raw['aggregate'] ?? 'count'),
            field: isset($raw['field']) ? strval($raw['field']) : null,
            dateGranularity: isset($raw['date_granularity']) ? strval($raw['date_granularity']) : null,
            label: array_map('strval', (array) $label),
            limit: intval($raw['limit'] ?? 12),
        );
    }

    /**
     * The display label for a locale, falling back to English and then to a
     * humanised report name.
     */
    public function labelFor(string $locale): string
    {
        return $this->label[$locale]
            ?? $this->label['en']
            ?? ucfirst(str_replace('_', ' ', $this->name));
    }
}
