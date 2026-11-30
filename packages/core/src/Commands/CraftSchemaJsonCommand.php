<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\RelationDefinition;
use CraftPanel\Definitions\ReportDefinition;
use CraftPanel\Definitions\SettingDefinition;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Support\DataTableConfig;
use CraftPanel\Support\StackRegistry;
use ReflectionClass;
use ReflectionException;

/**
 * Emits one self-contained JSON Schema document covering both blueprint file
 * kinds. Editors can use `#/$defs/module` for craft/modules/*.yaml.
 */
final class CraftSchemaJsonCommand extends CraftCommand
{
    private const DRAFT = 'https://json-schema.org/draft/2020-12/schema';

    protected $signature = 'craft:schema-json
        {--output= : Write the schema to this file instead of stdout (relative to base_path)}';

    protected $description = 'Generate a JSON Schema (draft 2020-12) for craft.yaml and module blueprints';

    public function handle(): int
    {
        $fields = $this->laravel->make(FieldRegistry::class);
        $stacks = $this->laravel->make(StackRegistry::class);

        $json = json_encode(
            $this->buildSchema($fields, $stacks),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        $output = $this->option('output');

        if (is_string($output)) {
            // `--output=` (explicitly empty) uses the conventional local path.
            $path = $this->absolutePath($output !== '' ? $output : '.craft/craft.schema.json');
            $directory = dirname($path);

            if (! is_dir($directory)) {
                @mkdir($directory, 0777, true);
            }

            if (@file_put_contents($path, $json.PHP_EOL) === false) {
                $this->components->error("Cannot write schema to [{$path}].");

                return self::FAILURE;
            }

            $this->components->info("Schema written to {$path}");

            return self::SUCCESS;
        }

        $this->line($json);

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSchema(FieldRegistry $fields, StackRegistry $stacks): array
    {
        $fieldKeys = $this->validatorKeys('FIELD_KEYS');
        $moduleKeys = $this->validatorKeys('MODULE_KEYS');
        $relationKeys = $this->validatorKeys('RELATION_KEYS');
        $navigationKeys = $this->validatorKeys('NAVIGATION_KEYS');
        $permissions = $this->validatorKeys('PERMISSIONS');

        $fieldNames = array_map('strval', $fields->names());
        $optionTypes = [];

        foreach ($fields->all() as $name => $type) {
            if ($type->supportsOptions) {
                $optionTypes[] = $name;
            }
        }

        $field = [
            'type' => 'object',
            'properties' => $this->fieldProperties($fieldNames, $fieldKeys),
            'required' => ['name', 'type'],
            'additionalProperties' => false,
            'allOf' => [
                [
                    'if' => ['properties' => ['type' => ['enum' => $optionTypes]], 'required' => ['type']],
                    'then' => [
                        'required' => ['options'],
                        'properties' => ['options' => ['minItems' => 1]],
                    ],
                ],
                [
                    'if' => ['properties' => ['type' => ['enum' => array_values(array_diff($fieldNames, $optionTypes))]], 'required' => ['type']],
                    'then' => ['not' => ['required' => ['options']]],
                ],
            ],
        ];

        $relation = [
            'type' => 'object',
            'properties' => $this->relationProperties($relationKeys),
            'required' => ['type'],
            'additionalProperties' => false,
        ];

        $module = [
            'type' => 'object',
            'properties' => $this->moduleProperties($moduleKeys, $navigationKeys, $permissions),
            'required' => ['module', 'fields'],
            'additionalProperties' => false,
        ];

        $stackNames = $stacks->names() !== [] ? $stacks->names() : ['api', 'blade', 'livewire'];
        sort($stackNames);

        return [
            '$schema' => self::DRAFT,
            '$id' => 'urn:craftpanel:craft-v1.schema.json',
            'title' => 'CraftPanel blueprints v1',
            'description' => 'Schema for craft.yaml. Module blueprints use the #/$defs/module definition in the same document.',
            'type' => 'object',
            'properties' => [
                'schema' => ['const' => 1],
                'project' => ['$ref' => '#/$defs/project'],
            ],
            'required' => ['schema', 'project'],
            'additionalProperties' => false,
            '$defs' => [
                'project' => [
                    'type' => 'object',
                    'properties' => $this->projectProperties($stackNames),
                    'additionalProperties' => false,
                ],
                'projectConfig' => ['$ref' => '#/$defs/project'],
                'module' => $module,
                'moduleBlueprint' => ['$ref' => '#/$defs/module'],
                'field' => $field,
                'relation' => $relation,
                'localizedLabel' => [
                    'oneOf' => [
                        ['type' => 'string'],
                        [
                            'type' => 'object',
                            'additionalProperties' => ['type' => 'string'],
                        ],
                    ],
                ],
                'report' => $this->reportDefinition(),
                'setting' => $this->settingDefinition(),
                'calendarSource' => $this->calendarSourceDefinition(),
                'tables' => $this->tablesDefinition(),
            ],
        ];
    }

    /**
     * @param  list<string>  $fieldNames
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function fieldProperties(array $fieldNames, array $keys): array
    {
        $properties = [];

        foreach ($keys as $key) {
            $properties[$key] = match ($key) {
                'name' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                'type' => ['type' => 'string', 'enum' => $fieldNames],
                'length', 'precision', 'scale' => ['type' => 'integer', 'minimum' => 1],
                'nullable', 'unique', 'translatable', 'multiple' => ['type' => 'boolean'],
                'options', 'rules' => ['type' => 'array', 'items' => ['type' => 'string']],
                'list' => [
                    'type' => 'object',
                    'properties' => array_fill_keys(
                        ['show', 'searchable', 'sortable', 'badge', 'filter'],
                        ['type' => 'boolean'],
                    ),
                    'additionalProperties' => false,
                ],
                'form' => [
                    'type' => 'object',
                    'properties' => [
                        'colSpan' => ['type' => 'integer', 'minimum' => 1],
                        'help' => ['type' => 'string'],
                        'placeholder' => ['type' => 'string'],
                        'rows' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'additionalProperties' => false,
                ],
                'label' => ['$ref' => '#/$defs/localizedLabel'],
                'conversions' => [
                    'type' => 'object',
                    'propertyNames' => ['pattern' => '^[a-z][a-z0-9_]*$'],
                    'additionalProperties' => [
                        'type' => 'object',
                        'properties' => [
                            'width' => ['type' => 'integer', 'minimum' => 1],
                            'height' => ['type' => 'integer', 'minimum' => 1],
                            'quality' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
                default => true,
            };
        }

        return $properties;
    }

    /**
     * @param  list<string>  $moduleKeys
     * @param  list<string>  $navigationKeys
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    private function moduleProperties(array $moduleKeys, array $navigationKeys, array $permissions): array
    {
        $navigation = [];

        foreach ($navigationKeys as $key) {
            $navigation[$key] = in_array($key, ['order'], true)
                ? ['type' => ['number', 'string']]
                : ['type' => 'string'];
        }

        $properties = [];

        foreach ($moduleKeys as $key) {
            $properties[$key] = match ($key) {
                'schema' => ['const' => 1],
                'module' => ['type' => 'string', 'pattern' => '^[A-Z][A-Za-z0-9]*$'],
                'table', 'model' => ['type' => 'string'],
                'softDeletes', 'timestamps' => ['type' => 'boolean'],
                'permissions' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'enum' => $permissions],
                    'uniqueItems' => true,
                ],
                'navigation' => [
                    'type' => 'object',
                    'properties' => $navigation,
                    'additionalProperties' => false,
                ],
                'label' => ['$ref' => '#/$defs/localizedLabel'],
                'fields' => [
                    'type' => 'array',
                    'items' => ['$ref' => '#/$defs/field'],
                    'minItems' => 1,
                ],
                'relations' => [
                    'type' => 'array',
                    'items' => ['$ref' => '#/$defs/relation'],
                ],
                default => true,
            };
        }

        return $properties;
    }

    /**
     * RelationDefinition accepts `through`; Validator's RELATION_KEYS omits it.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function relationProperties(array $keys): array
    {
        $properties = [];

        foreach (array_values(array_unique([...$keys, 'through'])) as $key) {
            $properties[$key] = match ($key) {
                'type' => ['type' => 'string', 'enum' => RelationDefinition::TYPES],
                'related', 'field', 'foreignKey', 'display', 'name', 'onDelete', 'through' => ['type' => 'string'],
                'nullable', 'quickCreate' => ['type' => 'boolean'],
                'pivot' => [
                    'type' => 'object',
                    'properties' => [
                        'fields' => [
                            'type' => 'array',
                            'items' => ['$ref' => '#/$defs/field'],
                        ],
                    ],
                    'required' => ['fields'],
                    'additionalProperties' => false,
                ],
                default => true,
            };
        }

        return $properties;
    }

    /**
     * @param  list<string>  $stackNames
     * @return array<string, mixed>
     */
    private function projectProperties(array $stackNames): array
    {
        return [
            // The canonical `schema` key lives at the craft.yaml root; it is
            // also listed here so tooling can enumerate project keys in one place.
            'schema' => ['const' => 1],
            'name' => ['type' => 'string'],
            'stack' => ['type' => 'string', 'enum' => $stackNames],
            'theme' => ['type' => 'string'],
            'locales' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'minItems' => 1,
                'uniqueItems' => true,
            ],
            'default_locale' => ['type' => 'string'],
            'tables' => ['$ref' => '#/$defs/tables'],
            'pro' => [
                'type' => 'object',
                'description' => 'PRO/extension block; unknown keys are intentionally left open.',
            ],
            'activity_log' => ['type' => 'boolean'],
            'calendar' => [
                'oneOf' => [
                    ['type' => 'array', 'items' => ['$ref' => '#/$defs/calendarSource']],
                    [
                        'type' => 'object',
                        'properties' => [
                            'sources' => [
                                'type' => 'array',
                                'items' => ['$ref' => '#/$defs/calendarSource'],
                            ],
                        ],
                        'required' => ['sources'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'impersonation' => ['type' => 'boolean'],
            'reports' => [
                'type' => 'array',
                'items' => ['$ref' => '#/$defs/report'],
            ],
            'settings' => [
                'type' => 'array',
                'items' => ['$ref' => '#/$defs/setting'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reportDefinition(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                'module' => ['type' => 'string'],
                'type' => ['type' => 'string', 'enum' => ReportDefinition::TYPES],
                'group_by' => ['type' => 'string'],
                'aggregate' => ['type' => 'string', 'enum' => ReportDefinition::AGGREGATES],
                'field' => ['type' => 'string'],
                'date_granularity' => ['type' => 'string', 'enum' => ReportDefinition::GRANULARITIES],
                'label' => ['$ref' => '#/$defs/localizedLabel'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            'required' => ['name', 'module'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function settingDefinition(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'key' => ['type' => 'string', 'pattern' => '^[a-z][a-z0-9_]*$'],
                'type' => ['type' => 'string', 'enum' => SettingDefinition::TYPES],
                'default' => true,
                'label' => ['$ref' => '#/$defs/localizedLabel'],
                'options' => ['type' => 'array', 'items' => ['type' => 'string']],
                'required' => ['type' => 'boolean'],
            ],
            'required' => ['key'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calendarSourceDefinition(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'module' => ['type' => 'string'],
                'date_field' => ['type' => 'string'],
                'end_field' => ['type' => 'string'],
                'title_field' => ['type' => 'string'],
                'color' => ['type' => 'string', 'pattern' => '^#[0-9a-fA-F]{6}$'],
                'label' => ['$ref' => '#/$defs/localizedLabel'],
            ],
            'required' => ['module', 'date_field'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tablesDefinition(): array
    {
        $properties = [];

        foreach (DataTableConfig::KEYS as $key) {
            $properties[$key] = match ($key) {
                'engine' => [
                    'type' => 'string',
                    'enum' => [DataTableConfig::ENGINE_BUILTIN, DataTableConfig::ENGINE_DATATABLES],
                ],
                'page_length' => ['type' => 'integer', 'minimum' => 1],
                default => ['type' => 'boolean'],
            };
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'additionalProperties' => false,
        ];
    }

    /**
     * Read Validator's protected key allow-lists so the schema cannot drift.
     *
     * @return list<string>
     */
    private function validatorKeys(string $name): array
    {
        try {
            $constant = (new ReflectionClass(Validator::class))->getReflectionConstant($name);
        } catch (ReflectionException) {
            return [];
        }

        if ($constant === false) {
            return [];
        }

        return array_values(array_map('strval', (array) $constant->getValue()));
    }

    private function absolutePath(string $path): string
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR) || preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }
}
