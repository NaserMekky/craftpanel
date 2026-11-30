<?php

namespace CraftPanel\Builder\Blueprint;

use CraftPanel\Fields\FieldRegistry;
use Illuminate\Support\Str;

/**
 * Converts between the blueprint array shape (what lives on disk) and the
 * flat state the Livewire editor binds to.
 */
final class ModuleDraft
{
    /** @var list<string> */
    public const PERMISSIONS = ['view', 'create', 'update', 'delete', 'restore', 'forceDelete'];

    /**
     * The smallest useful module, used by "New module".
     *
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    public static function starter(string $name, array $locales = ['en']): array
    {
        return [
            'schema' => 1,
            'module' => $name,
            'softDeletes' => false,
            'permissions' => ['view', 'create', 'update', 'delete'],
            'fields' => [[
                'name' => 'name',
                'type' => 'string',
                'rules' => ['required', 'max:255'],
                'list' => ['show' => true, 'searchable' => true, 'sortable' => true],
                'form' => ['colSpan' => 6],
                'label' => array_fill_keys($locales, 'Name'),
            ]],
        ];
    }

    /**
     * Blueprint array → editor state.
     *
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    public static function toEditorState(array $raw, array $locales = ['en']): array
    {
        return [
            'module' => strval($raw['module'] ?? ''),
            'table' => strval($raw['table'] ?? ''),
            'softDeletes' => (bool) ($raw['softDeletes'] ?? false),
            'timestamps' => (bool) ($raw['timestamps'] ?? true),
            'permissions' => array_values(array_map('strval', (array) ($raw['permissions'] ?? ['view', 'create', 'update', 'delete']))),
            'label' => array_reduce($locales, static function (array $carry, string $locale) use ($raw): array {
                $labels = (array) ($raw['label'] ?? []);
                $carry[$locale] = strval($labels[$locale] ?? '');

                return $carry;
            }, []),
            'fields' => array_map(
                fn (array $field): array => self::fieldToState($field, $locales),
                array_values(array_filter((array) ($raw['fields'] ?? []), 'is_array')),
            ),
            'relations' => array_map(
                fn (array $relation): array => self::relationToState($relation),
                array_values(array_filter((array) ($raw['relations'] ?? []), 'is_array')),
            ),
            'navigation' => self::navigationToState($raw['navigation'] ?? []),
        ];
    }

    /**
     * Editor state → blueprint array (canonical key order).
     *
     * @param  array<string, mixed>  $state
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    public static function fromEditorState(array $state, array $locales = ['en'], ?FieldRegistry $registry = null): array
    {
        $module = trim(strval($state['module'] ?? ''));

        $raw = [
            'schema' => 1,
            'module' => $module,
            'softDeletes' => (bool) ($state['softDeletes'] ?? false),
            'timestamps' => (bool) ($state['timestamps'] ?? true),
            'permissions' => array_values(array_filter(array_map(
                static fn (mixed $permission): string => strval($permission),
                (array) ($state['permissions'] ?? []),
            ), static fn (string $permission): bool => in_array($permission, self::PERMISSIONS, true))),
            'label' => array_filter(
                array_map('strval', (array) ($state['label'] ?? [])),
                static fn (string $value): bool => trim($value) !== '',
            ),
            'fields' => array_map(
                fn (array $field): array => self::fieldFromState($field, $locales, $registry),
                array_values(array_filter((array) ($state['fields'] ?? []), 'is_array')),
            ),
            'relations' => array_map(
                fn (array $relation): array => self::relationFromState($relation),
                array_values(array_filter((array) ($state['relations'] ?? []), 'is_array')),
            ),
            'navigation' => (array) ($state['navigation'] ?? []),
        ];

        if (trim(strval($state['table'] ?? '')) !== '') {
            $raw['table'] = trim(strval($state['table']));
        }

        return self::normalize($raw, $locales);
    }

    /**
     * Canonicalise a blueprint array: stable key order, no empty optional keys.
     *
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    public static function normalize(array $raw, array $locales = ['en']): array
    {
        $softDeletes = (bool) ($raw['softDeletes'] ?? false);

        $permissions = [];

        foreach ((array) ($raw['permissions'] ?? []) as $permission) {
            $permission = strval($permission);

            if (in_array($permission, self::PERMISSIONS, true) && ! in_array($permission, $permissions, true)) {
                $permissions[] = $permission;
            }
        }

        if ($permissions === []) {
            $permissions = ['view', 'create', 'update', 'delete'];
        }

        if ($softDeletes && ! in_array('restore', $permissions, true)) {
            $permissions[] = 'restore';
        }

        $normalized = [
            'schema' => intval($raw['schema'] ?? 1),
            'module' => strval($raw['module'] ?? ''),
        ];

        foreach (['table', 'model'] as $key) {
            if (isset($raw[$key]) && trim(strval($raw[$key])) !== '') {
                $normalized[$key] = trim(strval($raw[$key]));
            }
        }

        $normalized['softDeletes'] = $softDeletes;

        if (array_key_exists('timestamps', $raw) && ! $raw['timestamps']) {
            $normalized['timestamps'] = false;
        }

        $normalized['permissions'] = $permissions;

        $labels = [];

        foreach ((array) ($raw['label'] ?? []) as $locale => $value) {
            if (trim(strval($value)) !== '') {
                $labels[strval($locale)] = trim(strval($value));
            }
        }

        if ($labels !== []) {
            $normalized['label'] = $labels;
        }

        $navigation = self::normalizeNavigation($raw['navigation'] ?? []);

        if ($navigation !== []) {
            $normalized['navigation'] = $navigation;
        }

        $normalized['fields'] = array_map(
            static fn (array $field): array => self::normalizeField($field, $locales),
            array_values(array_filter((array) ($raw['fields'] ?? []), 'is_array')),
        );

        $relations = [];

        foreach ((array) ($raw['relations'] ?? []) as $relation) {
            if (! is_array($relation)) {
                continue;
            }

            $normalizedRelation = self::normalizeRelation($relation);

            if ($normalizedRelation !== []) {
                $relations[] = $normalizedRelation;
            }
        }

        if ($relations !== []) {
            $normalized['relations'] = $relations;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    private static function fieldToState(array $field, array $locales): array
    {
        $list = (array) ($field['list'] ?? []);
        $form = (array) ($field['form'] ?? []);
        $labels = (array) ($field['label'] ?? []);

        return [
            'name' => strval($field['name'] ?? ''),
            'type' => strval($field['type'] ?? 'string'),
            'rules' => implode(', ', array_map('strval', (array) ($field['rules'] ?? []))),
            'nullable' => (bool) ($field['nullable'] ?? false),
            'unique' => (bool) ($field['unique'] ?? false),
            'translatable' => (bool) ($field['translatable'] ?? false),
            'multiple' => (bool) ($field['multiple'] ?? false),
            'conversions' => self::normalizeConversions($field['conversions'] ?? []),
            'default' => self::defaultToState($field['default'] ?? null),
            'options' => implode(', ', array_map('strval', (array) ($field['options'] ?? []))),
            'length' => isset($field['length']) ? strval($field['length']) : '',
            'precision' => isset($field['precision']) ? strval($field['precision']) : '',
            'scale' => isset($field['scale']) ? strval($field['scale']) : '',
            'show' => (bool) ($list['show'] ?? true),
            'searchable' => (bool) ($list['searchable'] ?? false),
            'sortable' => (bool) ($list['sortable'] ?? false),
            'badge' => (bool) ($list['badge'] ?? false),
            'filter' => (bool) ($list['filter'] ?? false),
            'colSpan' => strval($form['colSpan'] ?? 6),
            'help' => strval($form['help'] ?? ''),
            'placeholder' => strval($form['placeholder'] ?? ''),
            'rows' => isset($form['rows']) ? strval($form['rows']) : '',
            'labels' => array_reduce($locales, static function (array $carry, string $locale) use ($labels): array {
                $carry[$locale] = strval($labels[$locale] ?? '');

                return $carry;
            }, []),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    private static function fieldFromState(array $state, array $locales, ?FieldRegistry $registry): array
    {
        $field = [
            'name' => Str::snake(trim(strval($state['name'] ?? ''))),
            'type' => trim(strval($state['type'] ?? 'string')),
        ];

        foreach (['length', 'precision', 'scale'] as $key) {
            $value = trim(strval($state[$key] ?? ''));

            if ($value !== '' && ctype_digit($value)) {
                $field[$key] = intval($value);
            }
        }

        if ((bool) ($state['nullable'] ?? false)) {
            $field['nullable'] = true;
        }

        if ((bool) ($state['unique'] ?? false)) {
            $field['unique'] = true;
        }

        if ((bool) ($state['translatable'] ?? false)) {
            $field['translatable'] = true;
        }

        if ((bool) ($state['multiple'] ?? false)) {
            $field['multiple'] = true;
        }

        $conversions = self::normalizeConversions($state['conversions'] ?? []);

        if ($field['type'] === 'image' && $conversions !== []) {
            $field['conversions'] = $conversions;
        }

        $default = self::defaultFromState($state['default'] ?? '', $field['type']);

        if ($default !== null) {
            $field['default'] = $default;
        }

        $options = self::splitList($state['options'] ?? '');

        if ($options !== []) {
            $field['options'] = $options;
        }

        $rules = self::splitList($state['rules'] ?? '');

        if ($rules !== []) {
            $field['rules'] = $rules;
        }

        $list = [];

        // `show` defaults to true, so only an explicit opt-out is meaningful.
        if (! (bool) ($state['show'] ?? true)) {
            $list['show'] = false;
        }

        foreach (['searchable', 'sortable', 'badge', 'filter'] as $flag) {
            if ((bool) ($state[$flag] ?? false)) {
                $list[$flag] = true;
            }
        }

        if ($list !== []) {
            $field['list'] = $list;
        }

        $form = [];

        $colSpan = trim(strval($state['colSpan'] ?? ''));

        if ($colSpan !== '' && ctype_digit($colSpan) && intval($colSpan) !== 6) {
            $form['colSpan'] = intval($colSpan);
        }

        foreach (['help', 'placeholder'] as $key) {
            $value = trim(strval($state[$key] ?? ''));

            if ($value !== '') {
                $form[$key] = $value;
            }
        }

        $rows = trim(strval($state['rows'] ?? ''));

        if ($rows !== '' && ctype_digit($rows) && intval($rows) > 0) {
            $form['rows'] = intval($rows);
        }

        if ($form !== []) {
            $field['form'] = $form;
        }

        $labels = [];

        foreach ($locales as $locale) {
            $label = trim(strval($state['labels'][$locale] ?? ''));

            if ($label !== '') {
                $labels[$locale] = $label;
            }
        }

        if ($labels !== []) {
            $field['label'] = $labels;
        }

        // A field type that does not take options must not carry them.
        if ($registry !== null) {
            $type = $registry->get($field['type']);

            if ($type !== null && ! $type->supportsOptions) {
                unset($field['options']);
            }
        }

        return $field;
    }

    /**
     * @return array<string, array<string, int>>
     */
    private static function normalizeConversions(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $conversions = [];

        foreach ($raw as $name => $options) {
            if (! is_string($name) || ! is_array($options)) {
                continue;
            }

            $normalized = [];

            foreach (['width', 'height', 'quality'] as $key) {
                if (isset($options[$key]) && is_numeric($options[$key])) {
                    $normalized[$key] = intval($options[$key]);
                }
            }

            if ($normalized !== []) {
                $conversions[$name] = $normalized;
            }
        }

        return $conversions;
    }

    /**
     * @return array{parent: string, icon: string, parent_icon: string, fa_icon: string, parent_fa_icon: string, order: string}
     */
    private static function navigationToState(mixed $raw): array
    {
        $navigation = is_array($raw) ? $raw : [];

        return [
            'parent' => strval($navigation['parent'] ?? $navigation['group'] ?? ''),
            'icon' => strval($navigation['icon'] ?? ''),
            'parent_icon' => strval($navigation['parent_icon'] ?? ''),
            'fa_icon' => strval($navigation['fa_icon'] ?? ''),
            'parent_fa_icon' => strval($navigation['parent_fa_icon'] ?? ''),
            'order' => isset($navigation['order']) ? strval($navigation['order']) : '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function normalizeNavigation(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $state = self::navigationToState($raw);
        $normalized = [];

        foreach (['parent', 'icon', 'parent_icon', 'fa_icon', 'parent_fa_icon'] as $key) {
            $value = trim($state[$key]);

            if ($value !== '') {
                $normalized[$key] = $value;
            }
        }

        $order = trim($state['order']);

        if ($order !== '' && is_numeric($order)) {
            $normalized['order'] = str_contains($order, '.') ? (float) $order : intval($order);
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $relation
     * @return array<string, mixed>
     */
    private static function relationToState(array $relation): array
    {
        $pivot = (array) ($relation['pivot'] ?? []);

        return [
            'type' => strval($relation['type'] ?? 'belongsTo'),
            'related' => strval($relation['related'] ?? ''),
            'display' => strval($relation['display'] ?? ''),
            'name' => strval($relation['name'] ?? ''),
            'foreignKey' => strval($relation['foreignKey'] ?? ''),
            'quickCreate' => (bool) ($relation['quickCreate'] ?? false),
            'through' => strval($relation['through'] ?? ''),
            'onDelete' => strval($relation['onDelete'] ?? ''),
            'pivot' => array_map(
                static fn (array $field): array => [
                    'name' => strval($field['name'] ?? ''),
                    'type' => strval($field['type'] ?? 'string'),
                ],
                array_values(array_filter((array) ($pivot['fields'] ?? []), 'is_array')),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private static function relationFromState(array $state): array
    {
        return self::normalizeRelation([
            'type' => strval($state['type'] ?? ''),
            'related' => strval($state['related'] ?? ''),
            'display' => strval($state['display'] ?? ''),
            'quickCreate' => (bool) ($state['quickCreate'] ?? false),
            'name' => strval($state['name'] ?? ''),
            'foreignKey' => strval($state['foreignKey'] ?? ''),
            'through' => strval($state['through'] ?? ''),
            'onDelete' => strval($state['onDelete'] ?? ''),
            'pivot' => ['fields' => array_map(
                static fn (array $field): array => [
                    'name' => Str::snake(trim(strval($field['name'] ?? ''))),
                    'type' => trim(strval($field['type'] ?? 'string')),
                ],
                array_values(array_filter((array) ($state['pivot'] ?? []), 'is_array')),
            )],
        ]);
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<string>  $locales
     * @return array<string, mixed>
     */
    private static function normalizeField(array $field, array $locales): array
    {
        $normalized = [
            'name' => strval($field['name'] ?? ''),
            'type' => strval($field['type'] ?? 'string'),
        ];

        foreach (['length', 'precision', 'scale'] as $key) {
            if (isset($field[$key]) && intval($field[$key]) > 0) {
                $normalized[$key] = intval($field[$key]);
            }
        }

        if (boolval($field['nullable'] ?? false)) {
            $normalized['nullable'] = true;
        }

        if (boolval($field['unique'] ?? false)) {
            $normalized['unique'] = true;
        }

        if (boolval($field['translatable'] ?? false)) {
            $normalized['translatable'] = true;
        }

        if (boolval($field['multiple'] ?? false)) {
            $normalized['multiple'] = true;
        }

        if (strval($field['type'] ?? '') === 'image') {
            $conversions = self::normalizeConversions($field['conversions'] ?? []);

            if ($conversions !== []) {
                $normalized['conversions'] = $conversions;
            }
        }

        if (array_key_exists('default', $field) && $field['default'] !== null && $field['default'] !== '') {
            $normalized['default'] = $field['default'];
        }

        $options = array_values(array_filter(array_map('strval', (array) ($field['options'] ?? []))));

        if ($options !== []) {
            $normalized['options'] = $options;
        }

        $rules = array_values(array_filter(array_map('strval', (array) ($field['rules'] ?? []))));

        if ($rules !== []) {
            $normalized['rules'] = $rules;
        }

        $rawList = (array) ($field['list'] ?? []);

        $list = [];

        if (array_key_exists('show', $rawList) && ! boolval($rawList['show'])) {
            $list['show'] = false;
        }

        foreach (['searchable', 'sortable', 'badge', 'filter'] as $flag) {
            if (boolval($rawList[$flag] ?? false)) {
                $list[$flag] = true;
            }
        }

        if ($list !== []) {
            $normalized['list'] = $list;
        }

        $form = [];

        if (isset($field['form']['colSpan']) && intval($field['form']['colSpan']) > 0 && intval($field['form']['colSpan']) !== 6) {
            $form['colSpan'] = intval($field['form']['colSpan']);
        }

        // Preserve editor keys the UI does not expose yet (help, placeholder…).
        foreach (['help', 'placeholder', 'rows'] as $key) {
            if (isset($field['form'][$key]) && $field['form'][$key] !== '') {
                $form[$key] = $field['form'][$key];
            }
        }

        if ($form !== []) {
            $normalized['form'] = $form;
        }

        $labels = [];

        foreach ((array) ($field['label'] ?? []) as $locale => $label) {
            if (trim(strval($label)) !== '') {
                $labels[strval($locale)] = strval($label);
            }
        }

        if ($labels !== []) {
            $normalized['label'] = $labels;
        }

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $relation
     * @return array<string, mixed>
     */
    private static function normalizeRelation(array $relation): array
    {
        $type = strval($relation['type'] ?? '');
        $related = trim(strval($relation['related'] ?? ''));

        if ($type === '' || ($related === '' && $type !== 'morphTo')) {
            return [];
        }

        $normalized = ['type' => $type];

        if ($related !== '') {
            $normalized['related'] = $related;
        }

        foreach (['field', 'foreignKey', 'display', 'name', 'through', 'onDelete'] as $key) {
            $value = trim(strval($relation[$key] ?? ''));

            if ($value !== '') {
                $normalized[$key] = $value;
            }
        }

        if ($type === 'belongsTo' && boolval($relation['quickCreate'] ?? false)) {
            $normalized['quickCreate'] = true;
        }

        $pivotFields = array_values(array_filter(
            array_map(static function (array $field): array {
                return [
                    'name' => Str::snake(trim(strval($field['name'] ?? ''))),
                    'type' => trim(strval($field['type'] ?? 'string')) ?: 'string',
                ];
            }, array_values(array_filter((array) ($relation['pivot']['fields'] ?? []), 'is_array'))),
            static fn (array $field): bool => $field['name'] !== '',
        ));

        if ($pivotFields !== []) {
            $normalized['pivot'] = ['fields' => $pivotFields];
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private static function splitList(mixed $value): array
    {
        if (is_array($value)) {
            $parts = $value;
        } else {
            $parts = preg_split('/[,\n]/', strval($value)) ?: [];
        }

        $parts = array_map(static fn (mixed $part): string => trim(strval($part)), $parts);

        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    private static function defaultToState(mixed $default): string
    {
        if ($default === null) {
            return '';
        }

        if (is_bool($default)) {
            return $default ? 'true' : 'false';
        }

        return strval($default);
    }

    private static function defaultFromState(mixed $value, string $type): mixed
    {
        $value = trim(strval($value));

        if ($value === '') {
            return null;
        }

        return match ($type) {
            'boolean' => in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true),
            'integer' => ctype_digit($value) ? intval($value) : $value,
            'decimal', 'currency' => is_numeric($value) ? floatval($value) : $value,
            default => $value,
        };
    }
}
