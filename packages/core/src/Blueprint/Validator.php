<?php

namespace CraftPanel\Blueprint;

use CraftPanel\Definitions\FieldDefinition;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Definitions\ReportDefinition;
use CraftPanel\Definitions\SettingDefinition;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Support\DataTableConfig;
use CraftPanel\Support\Icons;
use Illuminate\Support\Str;

final class Validator
{
    /** @var list<string> */
    protected const MODULE_KEYS = [
        'schema', 'module', 'table', 'model', 'softDeletes', 'timestamps',
        'permissions', 'navigation', 'label', 'fields', 'relations',
    ];

    /** @var list<string> */
    protected const FIELD_KEYS = [
        'name', 'type', 'length', 'precision', 'scale', 'nullable', 'unique',
        'default', 'options', 'rules', 'list', 'form', 'label', 'translatable',
        'multiple', 'conversions',
    ];

    /** @var list<string> */
    protected const TRANSLATABLE_TYPES = ['string', 'text', 'rich-editor', 'markdown'];

    /** @var list<string> */
    protected const MEDIA_TYPES = ['image', 'file'];

    /** @var list<string> */
    protected const RELATION_KEYS = [
        'type', 'related', 'field', 'foreignKey', 'display', 'name', 'pivot', 'onDelete', 'nullable',
        'quickCreate', 'through',
        'foreign_key', 'local_key', 'owner_key', 'first_key', 'second_key',
        'pivot_table', 'morph_type', 'with',
    ];

    /** @var array<string, list<string>> */
    protected const RELATION_TYPE_KEYS = [
        'foreign_key' => ['belongsTo', 'hasOne', 'hasMany'],
        'local_key' => ['belongsTo', 'hasOne', 'hasMany'],
        'owner_key' => ['belongsTo', 'hasOne', 'hasMany'],
        'first_key' => ['hasOneThrough', 'hasManyThrough'],
        'second_key' => ['hasOneThrough', 'hasManyThrough'],
        'pivot_table' => ['belongsToMany', 'morphToMany', 'morphedByMany'],
        'morph_type' => ['morphTo', 'morphOne', 'morphMany'],
    ];

    /** @var list<string> */
    protected const NAVIGATION_KEYS = ['parent', 'group', 'icon', 'parent_icon', 'fa_icon', 'parent_fa_icon', 'order'];

    protected const PERMISSIONS = ['view', 'create', 'update', 'delete', 'restore', 'forceDelete'];

    public function __construct(protected readonly FieldRegistry $registry) {}

    /**
     * Validate every module definition.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validate(array $modules): array
    {
        $errors = [];

        foreach ($modules as $module) {
            $this->validateModule($module, $modules, $errors);
        }

        return $errors;
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @param  list<ValidationError>  $errors
     */
    protected function validateModule(ModuleDefinition $module, array $modules, array &$errors): void
    {
        $file = $module->file;

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $module->module)) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'module:'),
                "module name [{$module->module}] must be a valid singular StudlyCase name, e.g. Project.",
            );
        }

        foreach ($module->keys as $key) {
            if (! in_array($key, self::MODULE_KEYS, true)) {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, "{$key}:"),
                    "unknown key [{$key}] in module [{$module->module}].",
                );
            }
        }

        foreach ($module->permissions as $permission) {
            if (! in_array($permission, self::PERMISSIONS, true)) {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, 'permissions:'),
                    "permission [{$permission}] is not supported; use: ".implode(', ', self::PERMISSIONS).'.',
                );
            }
        }

        if ($module->softDeletes && ! in_array('restore', $module->permissions, true)) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'softDeletes:'),
                "module [{$module->module}] uses softDeletes — add 'restore' to its permissions.",
            );
        }

        $seenFields = [];

        foreach ($module->fields as $field) {
            $this->validateField($field, $module, $file, $seenFields, $errors);
        }

        if ($module->fields === []) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'module:'),
                "module [{$module->module}] must define at least one field.",
            );
        }

        $seenRelations = [];

        foreach ($module->relations as $relation) {
            $this->validateRelation($relation, $module, $modules, $file, $seenRelations, $errors);
        }

        $this->validateNavigation($module, $file, $errors);
    }

    /**
     * Module-level labels must only declare locales enabled for the project.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateModuleLabels(ProjectConfig $config, array $modules): array
    {
        $errors = [];

        foreach ($modules as $module) {
            foreach (array_keys($module->label ?? []) as $locale) {
                if (! in_array($locale, $config->locales, true)) {
                    $errors[] = new ValidationError(
                        $module->file,
                        LineFinder::find($module->file, 'label:'),
                        "module [{$module->module}] declares a label for locale [{$locale}] but that locale is not listed under project.locales.",
                    );
                }
            }
        }

        return $errors;
    }

    /**
     * @param  list<ValidationError>  $errors
     */
    protected function validateNavigation(ModuleDefinition $module, string $file, array &$errors): void
    {
        $navigation = $module->navigation ?? [];

        if ($navigation === []) {
            return;
        }

        foreach (array_keys($navigation) as $key) {
            if (! in_array($key, self::NAVIGATION_KEYS, true)) {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, "{$key}:"),
                    "navigation key [{$key}] in module [{$module->module}] is not supported.",
                );
            }
        }

        foreach (['icon', 'parent_icon'] as $key) {
            $icon = strval($navigation[$key] ?? '');

            if ($icon !== '' && ! Icons::has($icon)) {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, "{$key}:"),
                    "navigation {$key} [{$icon}] in module [{$module->module}] is unknown; use: ".implode(', ', Icons::names()).'.',
                );
            }
        }

        // The builder's local Font Awesome picker stores a class here for its
        // own chrome only. Generated panels still use the SVG icon registry.
        foreach (['fa_icon', 'parent_fa_icon'] as $key) {
            $class = trim(strval($navigation[$key] ?? ''));

            if ($class !== '' && preg_match('/^fa-(?:solid|regular|brands)\s+fa-[a-z][a-z0-9-]*$/', $class) !== 1) {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, "{$key}:"),
                    "navigation {$key} [{$class}] in module [{$module->module}] must look like [fa-solid fa-house].",
                );
            }
        }

        if (isset($navigation['order']) && ! is_numeric($navigation['order'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'order:'),
                "navigation order in module [{$module->module}] must be a number.",
            );
        }
    }

    /**
     * @param  list<string>  $seenFields
     * @param  list<ValidationError>  $errors
     */
    protected function validateField(
        FieldDefinition $field,
        ModuleDefinition $module,
        string $file,
        array &$seenFields,
        array &$errors,
    ): void {
        $location = static fn (string $needle): ?int => LineFinder::find($file, $needle);

        if ($field->name === '') {
            $errors[] = new ValidationError($file, null, "a field in [{$module->module}] is missing its 'name'.");

            return;
        }

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $field->name)) {
            $errors[] = new ValidationError(
                $file,
                $location("name: {$field->name}"),
                "field name [{$field->name}] must be snake_case.",
            );
        }

        if (in_array($field->name, $seenFields, true)) {
            $errors[] = new ValidationError(
                $file,
                $location("name: {$field->name}"),
                "duplicate field name [{$field->name}] in module [{$module->module}].",
            );
        }

        $seenFields[] = $field->name;

        if (! $this->registry->has($field->type)) {
            $errors[] = new ValidationError(
                $file,
                $location("type: {$field->type}"),
                "field [{$field->name}] uses unknown type [{$field->type}]; supported: ".implode(', ', $this->registry->names()).'.',
            );

            return;
        }

        $type = $this->registry->get($field->type);

        if ($type->supportsOptions && $field->options === []) {
            $errors[] = new ValidationError(
                $file,
                $location("name: {$field->name}"),
                "field [{$field->name}] of type [{$field->type}] requires an 'options' list.",
            );
        }

        if (! $type->supportsOptions && $field->options !== []) {
            $errors[] = new ValidationError(
                $file,
                $location("name: {$field->name}"),
                "field [{$field->name}] of type [{$field->type}] does not accept 'options'.",
            );
        }

        $knownListKeys = ['show', 'searchable', 'sortable', 'badge', 'filter'];
        $knownFormKeys = ['colSpan', 'help', 'placeholder', 'rows'];

        foreach (array_keys($field->list) as $key) {
            if (! in_array($key, $knownListKeys, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$field->name}"),
                    "field [{$field->name}] uses unknown sub-key [{$key}] under 'list'.",
                );
            }
        }

        foreach (array_keys($field->form) as $key) {
            if (! in_array($key, $knownFormKeys, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$field->name}"),
                    "field [{$field->name}] uses unknown sub-key [{$key}] under 'form'.",
                );
            }
        }

        if ($field->type === 'relation') {
            $errors[] = new ValidationError(
                $file,
                $location('type: relation'),
                "field [{$field->name}] uses the generic 'relation' type — declare relations under the 'relations' key instead.",
            );
        }

        if ($field->translatable) {
            if (! in_array($field->type, self::TRANSLATABLE_TYPES, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$field->name}"),
                    "field [{$field->name}] cannot be translatable; use one of: ".implode(', ', self::TRANSLATABLE_TYPES).'.',
                );
            }

            if ($field->unique) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$field->name}"),
                    "field [{$field->name}] cannot be both translatable and unique.",
                );
            }
        }

        if ($field->multiple && ! in_array($field->type, self::MEDIA_TYPES, true)) {
            $errors[] = new ValidationError(
                $file,
                $location("name: {$field->name}"),
                "field [{$field->name}] only supports multiple on image and file fields.",
            );
        }

        $this->validateConversions($field, $file, $location, $errors);
    }

    /**
     * @param  callable(string): ?int  $location
     * @param  list<ValidationError>  $errors
     */
    protected function validateConversions(
        FieldDefinition $field,
        string $file,
        callable $location,
        array &$errors,
    ): void {
        if ($field->conversions === []) {
            return;
        }

        if ($field->type !== 'image') {
            $errors[] = new ValidationError(
                $file,
                $location('conversions:'),
                "field [{$field->name}] declares conversions but only image fields support them.",
            );

            return;
        }

        foreach ($field->conversions as $name => $options) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                $errors[] = new ValidationError(
                    $file,
                    $location($name.':'),
                    "conversion name [{$name}] in field [{$field->name}] must be snake_case.",
                );
            }

            $unknown = array_diff(array_keys($options), ['width', 'height', 'quality']);

            if ($unknown !== []) {
                $errors[] = new ValidationError(
                    $file,
                    $location($name.':'),
                    "conversion [{$name}] in field [{$field->name}] uses unknown keys: ".implode(', ', $unknown).'.',
                );
            }

            $width = $options['width'] ?? 0;
            $height = $options['height'] ?? 0;

            if ($width <= 0 && $height <= 0) {
                $errors[] = new ValidationError(
                    $file,
                    $location($name.':'),
                    "conversion [{$name}] in field [{$field->name}] requires a positive width or height.",
                );
            }

            foreach (['width', 'height'] as $dimension) {
                if (isset($options[$dimension]) && $options[$dimension] <= 0) {
                    $errors[] = new ValidationError(
                        $file,
                        $location($name.':'),
                        "conversion [{$name}] in field [{$field->name}] has a non-positive {$dimension}.",
                    );
                }
            }

            if (isset($options['quality']) && ($options['quality'] < 1 || $options['quality'] > 100)) {
                $errors[] = new ValidationError(
                    $file,
                    $location($name.':'),
                    "conversion [{$name}] in field [{$field->name}] must use a quality between 1 and 100.",
                );
            }
        }
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @param  list<string>  $seenRelations
     * @param  list<ValidationError>  $errors
     */
    protected function validateRelation(
        RelationDefinition $relation,
        ModuleDefinition $module,
        array $modules,
        string $file,
        array &$seenRelations,
        array &$errors,
    ): void {
        $location = static fn (string $needle): ?int => LineFinder::find($file, $needle);

        if (! in_array($relation->type, RelationDefinition::TYPES, true)) {
            $errors[] = new ValidationError(
                $file,
                $location("type: {$relation->type}"),
                "relation type [{$relation->type}] is not supported; use: ".implode(', ', RelationDefinition::TYPES).'.',
            );

            return;
        }

        $key = $relation->name ?? $relation->field ?? ($relation->type.' '.strval($relation->related));

        $this->validateRelationKeys($relation, $module->module, $file, $key, $errors);

        if (in_array($key, $seenRelations, true)) {
            $errors[] = new ValidationError(
                $file,
                null,
                "duplicate relation [{$key}] in module [{$module->module}].",
            );
        }

        $seenRelations[] = $key;

        if ($relation->type === 'morphTo') {
            if ($relation->name === null) {
                $errors[] = new ValidationError(
                    $file,
                    $location('type: morphTo'),
                    "a morphTo relation in [{$module->module}] requires a 'name' (e.g. name: commentable).",
                );

                return;
            }

            foreach ($modules as $other) {
                foreach ($other->relations as $candidate) {
                    if ($candidate->type === 'morphMany' && Str::studly($candidate->related ?? '') === $module->module
                        && $candidate->name !== $relation->name) {
                        $errors[] = new ValidationError(
                            $file,
                            $location('type: morphTo'),
                            "morphTo name [{$relation->name}] does not match the morphMany name [{$candidate->name}] declared on [{$other->module}].",
                        );
                    }
                }
            }

            return;
        }

        if (in_array($relation->type, ['morphOne', 'morphMany', 'morphToMany', 'morphedByMany'], true)
            && $relation->name === null) {
            $errors[] = new ValidationError(
                $file,
                $location("type: {$relation->type}"),
                "a {$relation->type} relation in [{$module->module}] requires a 'name' (e.g. name: commentable).",
            );

            return;
        }

        if (in_array($relation->type, ['hasOneThrough', 'hasManyThrough'], true)) {
            if ($relation->through === null) {
                $errors[] = new ValidationError(
                    $file,
                    $location("type: {$relation->type}"),
                    "a {$relation->type} relation in [{$module->module}] requires a 'through' module.",
                );

                return;
            }

            if (! isset($modules[Str::studly($relation->through)])) {
                $errors[] = new ValidationError(
                    $file,
                    $location('through: '.$relation->through),
                    "module [{$module->module}] passes through [{$relation->through}] but no blueprint defines that module.",
                );
            }
        }

        if ($relation->related === null) {
            $errors[] = new ValidationError(
                $file,
                $location("type: {$relation->type}"),
                "relation [{$relation->type}] in [{$module->module}] requires a 'related' module.",
            );

            return;
        }

        $relatedKey = Str::studly($relation->related);

        if (! isset($modules[$relatedKey])) {
            $errors[] = new ValidationError(
                $file,
                $location("related: {$relation->related}"),
                "module [{$module->module}] relates to [{$relation->related}] but no blueprint defines that module.",
            );

            return;
        }

        $related = $modules[$relatedKey];

        if ($relation->quickCreate && $relation->type !== 'belongsTo') {
            $errors[] = new ValidationError(
                $file,
                $location('quickCreate:'),
                "quickCreate is only supported on belongsTo relations (relation [{$key}] in [{$module->module}]).",
            );
        }

        if ($relation->quickCreate && ! in_array('create', $related->permissions, true)) {
            $errors[] = new ValidationError(
                $file,
                $location('quickCreate:'),
                "quickCreate on [{$key}] needs the 'create' permission on module [{$related->module}].",
            );
        }

        if (in_array($relation->type, ['belongsTo', 'belongsToMany', 'morphToMany', 'morphedByMany'], true) && $relation->display !== null) {
            $displayFields = array_map(
                static fn (FieldDefinition $f): string => $f->name,
                $related->fields,
            );

            if (! in_array($relation->display, $displayFields, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("display: {$relation->display}"),
                    "display field [{$relation->display}] does not exist on module [{$related->module}].",
                );
            }
        }

        if (in_array($relation->type, ['belongsToMany', 'morphToMany', 'morphedByMany'], true) && ! empty($relation->pivot) && ! isset($relation->pivot['fields'])) {
            $errors[] = new ValidationError(
                $file,
                $location('pivot:'),
                "pivot relation [{$key}] defines 'pivot' without a 'fields' list.",
            );
        }

        if (! in_array($relation->type, ['belongsToMany', 'morphToMany', 'morphedByMany'], true) && $relation->pivot !== []) {
            $errors[] = new ValidationError(
                $file,
                $location('pivot:'),
                "pivot is only allowed on belongsToMany, morphToMany and morphedByMany relations (relation [{$key}]).",
            );
        }
    }

    /**
     * Validate keys that control generated relation columns, pivot tables and
     * nested eager loading.
     *
     * @param  list<ValidationError>  $errors
     */
    protected function validateRelationKeys(
        RelationDefinition $relation,
        string $moduleName,
        string $file,
        string $relationKey,
        array &$errors,
    ): void {
        $fail = static function (string $needle, string $message) use ($file, &$errors): void {
            $errors[] = new ValidationError($file, LineFinder::find($file, $needle), $message);
        };

        foreach ($relation->keys as $key) {
            if (! in_array($key, self::RELATION_KEYS, true)) {
                $fail(
                    "{$key}:",
                    "unknown key [{$key}] in relation [{$relationKey}] in module [{$moduleName}].",
                );
            }
        }

        foreach (self::RELATION_TYPE_KEYS as $key => $types) {
            if (! array_key_exists($key, $relation->raw) || in_array($relation->type, $types, true)) {
                continue;
            }

            $fail(
                "{$key}:",
                "key [{$key}] is not supported on a {$relation->type} relation (relation [{$relationKey}] in module [{$moduleName}]).",
            );
        }

        foreach (['foreignKey', 'foreign_key', 'local_key', 'owner_key', 'first_key', 'second_key', 'pivot_table', 'morph_type'] as $key) {
            if (! array_key_exists($key, $relation->raw)) {
                continue;
            }

            $value = $relation->raw[$key];

            if ($value === null && $key === 'morph_type') {
                continue;
            }

            // Empty legacy FK values are treated as "not declared".
            if ($value === '' && $key === 'foreignKey') {
                continue;
            }

            if (! is_string($value) || $value === '') {
                $fail(
                    "{$key}:",
                    "key [{$key}] on relation [{$relationKey}] in module [{$moduleName}] must be a non-empty string.",
                );

                continue;
            }

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value) !== 1) {
                $fail(
                    "{$key}:",
                    "key [{$key}] on relation [{$relationKey}] in module [{$moduleName}] must be a valid column name, got [{$value}].",
                );
            }
        }

        if (! array_key_exists('with', $relation->raw)) {
            return;
        }

        $with = $relation->raw['with'];
        $paths = is_string($with) ? [$with] : (is_array($with) ? $with : []);

        if (! is_string($with) && ! (is_array($with) && array_is_list($with))) {
            $fail(
                'with:',
                "key [with] on relation [{$relationKey}] in module [{$moduleName}] must be a string or a list of dot-notation paths.",
            );

            return;
        }

        foreach ($paths as $path) {
            if (! is_string($path) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*$/', $path) !== 1) {
                $fail(
                    'with:',
                    'eager-load path ['.(is_scalar($path) ? strval($path) : gettype($path))."] on relation [{$relationKey}] in module [{$moduleName}] must use dot notation, e.g. 'project.owner'.",
                );
            }
        }
    }

    /**
     * Validate every project-level report definition.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateReports(ProjectConfig $config, array $modules, string $file): array
    {
        $errors = [];

        if ($config->reports === []) {
            return $errors;
        }

        if (isset($modules['Report'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'reports:'),
                'a project with reports cannot also define a module named [Report] — its routes would collide with the reports dashboard.',
            );
        }

        $seen = [];

        foreach ($config->reports as $report) {
            $location = static fn (string $needle): ?int => LineFinder::find($file, $needle);

            if ($report->name === '') {
                $errors[] = new ValidationError($file, null, "a report under 'project.reports' is missing its 'name'.");

                continue;
            }

            if (! preg_match('/^[a-z][a-z0-9_]*$/', $report->name)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report name [{$report->name}] must be snake_case.",
                );
            }

            if (in_array($report->name, $seen, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "duplicate report name [{$report->name}].",
                );
            }

            $seen[] = $report->name;

            if (! in_array($report->type, ReportDefinition::TYPES, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] uses unknown type [{$report->type}]; supported: ".implode(', ', ReportDefinition::TYPES).'.',
                );
            }

            if (! in_array($report->aggregate, ReportDefinition::AGGREGATES, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] uses unknown aggregate [{$report->aggregate}]; supported: ".implode(', ', ReportDefinition::AGGREGATES).'.',
                );
            }

            if ($report->limit < 1 || $report->limit > 100) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] limit must be between 1 and 100.",
                );
            }

            foreach (array_keys($report->label) as $locale) {
                if (! in_array($locale, $config->locales, true)) {
                    $errors[] = new ValidationError(
                        $file,
                        $location("name: {$report->name}"),
                        "report [{$report->name}] declares a label for locale [{$locale}] but that locale is not listed under project.locales.",
                    );
                }
            }

            $module = null;

            if ($report->module === '') {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] is missing its 'module'.",
                );
            } else {
                $module = $modules[Str::studly($report->module)] ?? null;

                if ($module === null) {
                    $errors[] = new ValidationError(
                        $file,
                        $location("module: {$report->module}"),
                        "report [{$report->name}] refers to module [{$report->module}] but no blueprint defines it.",
                    );
                }
            }

            if ($report->groupBy === null || $report->groupBy === '') {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] requires a 'group_by' field.",
                );

                continue;
            }

            $field = null;
            $isTimestamp = in_array($report->groupBy, ReportDefinition::TIMESTAMP_COLUMNS, true);

            if ($module !== null) {
                foreach ($module->fields as $candidate) {
                    if ($candidate->name === $report->groupBy) {
                        $field = $candidate;

                        break;
                    }
                }
            }

            if (! $isTimestamp && $module !== null && $field === null) {
                $errors[] = new ValidationError(
                    $file,
                    $location("group_by: {$report->groupBy}"),
                    "report [{$report->name}] groups by [{$report->groupBy}] but module [{$module->module}] has no such field.",
                );
            }

            if ($report->groupBy === 'deleted_at' && $module !== null && ! $module->softDeletes) {
                $errors[] = new ValidationError(
                    $file,
                    $location('group_by: deleted_at'),
                    "report [{$report->name}] groups by deleted_at but module [{$module->module}] does not use softDeletes.",
                );
            }

            $isDate = $isTimestamp || ($field !== null && in_array($field->type, ['date', 'datetime'], true));

            if ($report->dateGranularity !== null && ! $isDate) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] sets date_granularity but group_by [{$report->groupBy}] is not a date field.",
                );
            }

            if ($report->dateGranularity !== null && ! in_array($report->dateGranularity, ReportDefinition::GRANULARITIES, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] uses unknown date_granularity [{$report->dateGranularity}]; supported: ".implode(', ', ReportDefinition::GRANULARITIES).'.',
                );
            }

            if ($report->aggregate === 'count') {
                continue;
            }

            if ($report->field === null || $report->field === '') {
                $errors[] = new ValidationError(
                    $file,
                    $location("name: {$report->name}"),
                    "report [{$report->name}] uses aggregate [{$report->aggregate}] and requires a numeric 'field'.",
                );

                continue;
            }

            $aggregateField = null;

            if ($module !== null) {
                foreach ($module->fields as $candidate) {
                    if ($candidate->name === $report->field) {
                        $aggregateField = $candidate;

                        break;
                    }
                }
            }

            if ($module !== null && $aggregateField === null) {
                $errors[] = new ValidationError(
                    $file,
                    $location("field: {$report->field}"),
                    "report [{$report->name}] aggregates [{$report->field}] but module [{$module->module}] has no such field.",
                );

                continue;
            }

            if ($aggregateField !== null && ! in_array($aggregateField->type, ['integer', 'decimal', 'currency'], true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("field: {$report->field}"),
                    "report [{$report->name}] aggregates [{$report->field}] of type [{$aggregateField->type}] — use an integer, decimal or currency field.",
                );
            }
        }

        return $errors;
    }

    /**
     * Validate every project-level setting definition.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateSettings(ProjectConfig $config, array $modules, string $file): array
    {
        $errors = [];

        if ($config->settings === []) {
            return $errors;
        }

        if (isset($modules['Setting'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'settings:'),
                'a project with settings cannot also define a module named [Setting] — its routes would collide with the settings page.',
            );
        }

        foreach ($modules as $module) {
            if ($module->table === 'craft_settings') {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, 'settings:'),
                    "module [{$module->module}] already uses the table [craft_settings], which is reserved for project settings.",
                );
            }
        }

        if (count($config->settings) > 100) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'settings:'),
                'a project may declare at most 100 settings.',
            );
        }

        $seen = [];

        foreach ($config->settings as $setting) {
            $location = static fn (string $needle): ?int => LineFinder::find($file, $needle);

            if ($setting->key === '') {
                $errors[] = new ValidationError($file, null, "a setting under 'project.settings' is missing its 'key'.");

                continue;
            }

            if (! preg_match('/^[a-z][a-z0-9_]*$/', $setting->key)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting key [{$setting->key}] must be snake_case.",
                );
            }

            if (in_array($setting->key, $seen, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "duplicate setting key [{$setting->key}].",
                );
            }

            $seen[] = $setting->key;

            if (! in_array($setting->type, SettingDefinition::TYPES, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting [{$setting->key}] uses unknown type [{$setting->type}]; supported: ".implode(', ', SettingDefinition::TYPES).'.',
                );

                continue;
            }

            if ($setting->type === 'select' && $setting->options === []) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting [{$setting->key}] is a select and requires a non-empty 'options' list.",
                );
            }

            if ($setting->type !== 'select' && $setting->options !== []) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting [{$setting->key}] declares 'options' but its type is [{$setting->type}]; options are only valid for select.",
                );
            }

            foreach (array_keys($setting->label) as $locale) {
                if (! in_array($locale, $config->locales, true)) {
                    $errors[] = new ValidationError(
                        $file,
                        $location("key: {$setting->key}"),
                        "setting [{$setting->key}] declares a label for locale [{$locale}] but that locale is not listed under project.locales.",
                    );
                }
            }

            $default = $setting->default;

            if ($default === null) {
                continue;
            }

            if (in_array($setting->type, ['integer', 'decimal'], true) && ! is_numeric($default)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting [{$setting->key}] has a non-numeric default for type [{$setting->type}].",
                );
            }

            if ($setting->type === 'boolean' && ! is_bool($default) && ! in_array(strtolower(strval($default)), ['0', '1', 'true', 'false', 'yes', 'no', 'on', 'off'], true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting [{$setting->key}] has a default that is not boolean.",
                );
            }

            if ($setting->type === 'select' && ! in_array(strval($default), $setting->options, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location("key: {$setting->key}"),
                    "setting [{$setting->key}] has a default [{$default}] that is not one of its options.",
                );
            }
        }

        return $errors;
    }

    /**
     * Validate the project-level calendar configuration.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateCalendar(ProjectConfig $config, array $modules, string $file): array
    {
        $errors = [];

        if ($config->calendar === []) {
            return $errors;
        }

        if (isset($modules['Calendar'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'calendar:'),
                'a project with a calendar cannot also define a module named [Calendar] — its routes would collide with the calendar page.',
            );
        }

        if (count($config->calendar) > 20) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'calendar:'),
                'a project may declare at most 20 calendar sources.',
            );
        }

        $seen = [];

        foreach ($config->calendar as $source) {
            $location = static fn (string $needle): ?int => LineFinder::find($file, $needle);

            if ($source->module === '') {
                $errors[] = new ValidationError($file, null, "a calendar source under 'project.calendar' is missing its 'module'.");

                continue;
            }

            $module = $modules[$source->module] ?? null;

            if ($module === null) {
                $errors[] = new ValidationError(
                    $file,
                    $location('module: '.$source->module),
                    "calendar source [{$source->module}] references an unknown module.",
                );

                continue;
            }

            if ($source->dateField === '') {
                $errors[] = new ValidationError(
                    $file,
                    $location('module: '.$source->module),
                    "calendar source [{$source->module}] is missing its 'date_field'.",
                );

                continue;
            }

            $key = $source->module.'|'.$source->dateField;

            if (in_array($key, $seen, true)) {
                $errors[] = new ValidationError(
                    $file,
                    $location('date_field: '.$source->dateField),
                    "duplicate calendar source for module [{$source->module}] and field [{$source->dateField}].",
                );
            }

            $seen[] = $key;

            $dateFields = ['date', 'datetime', 'created_at', 'updated_at', 'deleted_at'];

            if (! $this->moduleHasDateField($module, $source->dateField)) {
                $errors[] = new ValidationError(
                    $file,
                    $location('date_field: '.$source->dateField),
                    "calendar source [{$source->module}] uses unknown date field [{$source->dateField}]; supported: ".implode(', ', $dateFields).'.',
                );
            }

            if ($source->endField !== null && $source->endField !== '') {
                if (! $this->moduleHasDateField($module, $source->endField)) {
                    $errors[] = new ValidationError(
                        $file,
                        $location('end_field: '.$source->endField),
                        "calendar source [{$source->module}] uses unknown end field [{$source->endField}].",
                    );
                }

                if ($source->endField === $source->dateField) {
                    $errors[] = new ValidationError(
                        $file,
                        $location('end_field: '.$source->endField),
                        "calendar source [{$source->module}] cannot use the same field for 'date_field' and 'end_field'.",
                    );
                }
            }

            if ($source->titleField !== null && $source->titleField !== '') {
                if ($this->moduleField($module, $source->titleField) === null) {
                    $errors[] = new ValidationError(
                        $file,
                        $location('title_field: '.$source->titleField),
                        "calendar source [{$source->module}] uses unknown title field [{$source->titleField}].",
                    );
                }
            }

            if ($source->color !== null && ! preg_match('/^#[0-9a-fA-F]{6}$/', $source->color)) {
                $errors[] = new ValidationError(
                    $file,
                    $location('color: '.$source->color),
                    "calendar source [{$source->module}] color [{$source->color}] must be a six-digit hex colour such as #4f46e5.",
                );
            }

            foreach (array_keys($source->label) as $locale) {
                if (! in_array($locale, $config->locales, true)) {
                    $errors[] = new ValidationError(
                        $file,
                        $location('module: '.$source->module),
                        "calendar source [{$source->module}] declares a label for locale [{$locale}] but that locale is not listed under project.locales.",
                    );
                }
            }
        }

        return $errors;
    }

    /**
     * Whether a module declares a calendar-compatible date field.
     */
    protected function moduleHasDateField(ModuleDefinition $module, string $name): bool
    {
        if (in_array($name, ['created_at', 'updated_at', 'deleted_at'], true)) {
            return $module->timestamps || $name === 'deleted_at';
        }

        $field = $this->moduleField($module, $name);

        return $field !== null && in_array($field->type, ['date', 'datetime'], true);
    }

    protected function moduleField(ModuleDefinition $module, string $name): ?FieldDefinition
    {
        foreach ($module->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Validate the project-level activity log configuration.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateActivityLog(ProjectConfig $config, array $modules, string $file): array
    {
        $errors = [];

        if (! $config->activityLog) {
            return $errors;
        }

        if (isset($modules['Activity'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'activity_log:'),
                'a project with activity logging cannot also define a module named [Activity] — its routes would collide with the activity log.',
            );
        }

        foreach ($modules as $module) {
            if ($module->table === 'craft_activity_log') {
                $errors[] = new ValidationError(
                    $file,
                    LineFinder::find($file, 'activity_log:'),
                    "module [{$module->module}] already uses the table [craft_activity_log], which is reserved for the activity log.",
                );
            }
        }

        return $errors;
    }

    /**
     * Validate the project-level impersonation configuration.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateImpersonation(ProjectConfig $config, array $modules, string $file): array
    {
        $errors = [];

        if (! $config->impersonation) {
            return $errors;
        }

        if (isset($modules['Impersonation'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'impersonation:'),
                'a project with impersonation cannot also define a module named [Impersonation] — its routes would collide with the impersonation page.',
            );
        }

        return $errors;
    }

    /**
     * Validate the opt-in `project.tables` block.
     *
     * The API stack is headless, so an enabled block is valid but ignored
     * there — one blueprint can still be generated for every stack.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<ValidationError>
     */
    public function validateTables(ProjectConfig $config, array $modules, string $file): array
    {
        $errors = [];

        if (! array_key_exists('tables', $config->raw)) {
            return $errors;
        }

        $raw = DataTableConfig::raw($config);

        if (! is_array($config->raw['tables'])) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'tables:'),
                "'project.tables' must be a mapping with an 'engine' key.",
            );

            return $errors;
        }

        $unknown = array_diff(array_keys($raw), DataTableConfig::KEYS);

        if ($unknown !== []) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'tables:'),
                "'project.tables' uses unknown keys: ".implode(', ', $unknown).'. Supported: '.implode(', ', DataTableConfig::KEYS).'.',
            );
        }

        $engine = DataTableConfig::engine($config);

        if (! in_array($engine, [DataTableConfig::ENGINE_BUILTIN, DataTableConfig::ENGINE_DATATABLES], true)) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'engine:'),
                "table engine [{$engine}] is not supported; expected 'builtin' or 'datatables'.",
            );
        }

        if (array_key_exists('page_length', $raw) && intval($raw['page_length']) < 1) {
            $errors[] = new ValidationError(
                $file,
                LineFinder::find($file, 'page_length:'),
                "'project.tables.page_length' must be a positive number.",
            );
        }

        return $errors;
    }
}
