<?php

namespace CraftPanel\Definitions;

final class ProjectConfig
{
    /**
     * @param  list<string>  $locales
     * @param  list<ReportDefinition>  $reports
     * @param  list<SettingDefinition>  $settings
     * @param  list<CalendarDefinition>  $calendar
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $name = 'Craft App',
        public readonly string $stack = 'livewire',
        public readonly string $theme = 'asil',
        public readonly array $locales = ['en'],
        public readonly string $defaultLocale = 'en',
        public readonly int $schema = 1,
        public readonly array $reports = [],
        public readonly array $settings = [],
        public readonly bool $activityLog = false,
        public readonly array $calendar = [],
        public readonly bool $impersonation = false,
        /** The raw `project` mapping, available to optional extensions. */
        public readonly array $raw = [],
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $project = $raw['project'] ?? [];

        $locales = array_values(array_filter(
            array_map('strval', (array) ($project['locales'] ?? ['en'])),
        ));

        return new self(
            name: strval($project['name'] ?? 'Craft App'),
            stack: strval($project['stack'] ?? 'livewire'),
            theme: strval($project['theme'] ?? 'asil'),
            locales: $locales === [] ? ['en'] : $locales,
            defaultLocale: strval($project['default_locale'] ?? $locales[0] ?? 'en'),
            schema: intval($raw['schema'] ?? 1),
            reports: array_map(
                static fn (array $report): ReportDefinition => ReportDefinition::fromArray($report),
                array_values(array_filter((array) ($project['reports'] ?? []), 'is_array')),
            ),
            settings: array_map(
                static fn (array $setting): SettingDefinition => SettingDefinition::fromArray($setting),
                array_values(array_filter((array) ($project['settings'] ?? []), 'is_array')),
            ),
            activityLog: filter_var(
                $project['activity_log'] ?? false,
                FILTER_VALIDATE_BOOL,
                FILTER_NULL_ON_FAILURE,
            ) ?? false,
            calendar: array_map(
                static fn (array $source): CalendarDefinition => CalendarDefinition::fromArray($source),
                self::calendarSources($project['calendar'] ?? []),
            ),
            impersonation: filter_var(
                $project['impersonation'] ?? false,
                FILTER_VALIDATE_BOOL,
                FILTER_NULL_ON_FAILURE,
            ) ?? false,
            raw: $project,
        );
    }

    /**
     * Normalise both supported calendar shapes: a bare list of sources, or a
     * map with a `sources` key.
     *
     * @return list<array<string, mixed>>
     */
    protected static function calendarSources(mixed $calendar): array
    {
        if (! is_array($calendar)) {
            return [];
        }

        if (array_key_exists('sources', $calendar)) {
            $calendar = $calendar['sources'];
        }

        return array_values(array_filter((array) $calendar, 'is_array'));
    }
}
