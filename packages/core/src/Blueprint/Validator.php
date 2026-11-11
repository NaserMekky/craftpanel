<?php

namespace CraftPanel\Blueprint;

use CraftPanel\Definitions\FieldDefinition;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Fields\FieldRegistry;
use Illuminate\Support\Str;

final class Validator
{
    /** @var list<string> */
    protected const MODULE_KEYS = [
        'schema', 'module', 'table', 'model', 'softDeletes', 'timestamps',
        'permissions', 'navigation', 'fields', 'relations',
    ];

    /** @var list<string> */
    protected const FIELD_KEYS = [
        'name', 'type', 'length', 'precision', 'scale', 'nullable', 'unique',
        'default', 'options', 'rules', 'list', 'form', 'label',
    ];

    /** @var list<string> */
    protected const RELATION_KEYS = [
        'type', 'related', 'field', 'foreignKey', 'display', 'name', 'pivot', 'onDelete',
    ];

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

        $key = $relation->name ?? $relation->field ?? $relation->related ?? $relation->type;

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

        if (in_array($relation->type, ['belongsTo', 'belongsToMany'], true) && $relation->display !== null) {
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

        if ($relation->type === 'belongsToMany' && ! empty($relation->pivot) && ! isset($relation->pivot['fields'])) {
            $errors[] = new ValidationError(
                $file,
                $location('pivot:'),
                "pivot relation [{$key}] defines 'pivot' without a 'fields' list.",
            );
        }

        if ($relation->type !== 'belongsToMany' && $relation->pivot !== []) {
            $errors[] = new ValidationError(
                $file,
                $location('pivot:'),
                "pivot is only allowed on belongsToMany relations (relation [{$key}]).",
            );
        }
    }
}
