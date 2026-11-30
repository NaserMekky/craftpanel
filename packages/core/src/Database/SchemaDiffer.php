<?php

namespace CraftPanel\Database;

use CraftPanel\Plan\FileOperation;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use Throwable;

/**
 * Compares the live database with the create migrations described by the
 * blueprints. Only additive changes are produced by default; drops require an
 * explicit opt-in and are always marked as destructive in the report.
 *
 * Column definitions are derived from the generated migration source (the
 * `columns` / `lines` operation data), so no extra Composer dependency such as
 * doctrine/dbal is needed. Types are never rewritten: a type drift is left to
 * `craft:schema`, which rebuilds the table while preserving common rows.
 */
final class SchemaDiffer
{
    /**
     * Blueprint methods that already produce an unsigned column.
     *
     * @var list<string>
     */
    private const UNSIGNED_METHODS = [
        'id', 'bigIncrements', 'increments', 'foreignId',
        'unsignedBigInteger', 'unsignedInteger', 'unsignedMediumInteger',
        'unsignedSmallInteger', 'unsignedTinyInteger',
    ];

    /**
     * Columns that are never proposed for removal, even with the opt-in flag.
     *
     * @var list<string>
     */
    private const PROTECTED_COLUMNS = ['id', 'created_at', 'updated_at', 'deleted_at'];

    /** @var list<string> */
    private array $notes = [];

    /**
     * @param  list<FileOperation>  $operations
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $desired
     * @param  array{allowDestructive?: bool, managedTables?: list<string>}  $options
     * @return array{tables: list<array<string, mixed>>, changes: list<array<string, mixed>>, safe_count: int, destructive_count: int, allow_destructive: bool, in_sync: bool, notes: list<string>}
     */
    public function diff(array $operations, array $desired, array $options = []): array
    {
        $this->notes = [];

        $allowDestructive = (bool) ($options['allowDestructive'] ?? false);
        $connection = Schema::getConnection();
        $definitions = $this->definitions($operations);
        $changes = [];
        $tables = [];

        // Parents first: a create-table change may carry a foreign key to a
        // table that is also missing from the database.
        foreach ($this->creationOrder($desired) as $name => $tableDefinition) {
            $definition = $definitions[$name] ?? null;

            if ($definition === null || $definition['columns'] === []) {
                $this->notes[] = "No readable column definition for [{$name}]; skipped its comparison.";

                continue;
            }

            $offset = count($changes);

            if (! Schema::hasTable($name)) {
                if ($definition['complete']) {
                    $changes[] = $this->createTableChange($connection, $name, $definition);
                } else {
                    $this->notes[] = "Table [{$name}] is missing but its migration has unsupported statements; create it with craft:schema instead.";
                }
            } else {
                foreach ($this->compareColumns($connection, $name, $definition) as $change) {
                    $changes[] = $change;
                }

                foreach ($this->compareIndexes($connection, $name, $definition) as $change) {
                    $changes[] = $change;
                }

                if ($allowDestructive && $definition['complete']) {
                    foreach ($this->extraColumns($name, $definition) as $change) {
                        $changes[] = $change;
                    }

                    foreach ($this->extraIndexes($name, $definition) as $change) {
                        $changes[] = $change;
                    }
                }
            }

            $tableChanges = array_slice($changes, $offset);
            $tables[$name] = [
                'table' => $name,
                'status' => $this->statusOf($tableChanges),
                'module' => $tableDefinition['module'] ?? null,
                'changes' => array_map(
                    static fn (array $change): array => [
                        'type' => $change['type'],
                        'target' => $change['target'],
                        'destructive' => $change['destructive'],
                    ],
                    $tableChanges,
                ),
            ];
        }

        if ($allowDestructive) {
            /** @var list<mixed> $managedInput */
            $managedInput = $options['managedTables'] ?? [];
            $managed = array_values(array_unique(array_map('strval', $managedInput)));

            foreach ($managed as $name) {
                if ($name === '' || isset($desired[$name]) || isset($tables[$name]) || ! Schema::hasTable($name)) {
                    continue;
                }

                $change = $this->dropTableChange($connection, $name);
                $changes[] = $change;
                $tables[$name] = [
                    'table' => $name,
                    'status' => 'table-to-drop',
                    'module' => null,
                    'changes' => [[
                        'type' => $change['type'],
                        'target' => $change['target'],
                        'destructive' => true,
                    ]],
                ];
            }
        }

        $destructive = array_values(array_filter(
            $changes,
            static fn (array $change): bool => $change['destructive'] === true,
        ));

        return [
            'tables' => array_values($tables),
            'changes' => $changes,
            'safe_count' => count($changes) - count($destructive),
            'destructive_count' => count($destructive),
            'allow_destructive' => $allowDestructive,
            'in_sync' => $changes === [],
            'notes' => array_values(array_unique($this->notes)),
        ];
    }

    /**
     * Execute the reported statements. Destructive statements are ignored
     * unless the caller explicitly opted in.
     *
     * @param  list<array<string, mixed>>  $changes
     * @return array{applied: list<array<string, mixed>>, errors: list<array<string, string>>}
     */
    public function apply(array $changes, bool $allowDestructive = false): array
    {
        $applied = [];
        $errors = [];
        $connection = Schema::getConnection();
        $db = DB::connection($connection->getName());

        $hasDrops = false;

        foreach ($changes as $change) {
            if (($change['destructive'] ?? false) === true && $allowDestructive) {
                $hasDrops = true;
            }
        }

        if ($hasDrops) {
            Schema::disableForeignKeyConstraints();
        }

        // Indexes on a column must be removed before the column itself; a
        // table drop must come last. Safe statements keep their report order.
        $rank = ['drop-index' => 1, 'drop-column' => 2, 'drop-table' => 3];
        $ordered = $changes;
        usort($ordered, static function (array $left, array $right) use ($rank): int {
            $leftRank = $rank[strval($left['type'] ?? '')] ?? 0;
            $rightRank = $rank[strval($right['type'] ?? '')] ?? 0;

            return $leftRank <=> $rightRank;
        });

        try {
            foreach ($ordered as $change) {
                if (($change['destructive'] ?? false) === true && ! $allowDestructive) {
                    continue;
                }

                $target = strval($change['target'] ?? '');
                $failed = false;

                /** @var list<string> $statements */
                $statements = $change['statements'] ?? [];

                foreach ($statements as $sql) {
                    if (trim($sql) === '') {
                        continue;
                    }

                    try {
                        $db->statement($sql);
                    } catch (Throwable $exception) {
                        $errors[] = [
                            'table' => strval($change['table'] ?? ''),
                            'target' => $target,
                            'error' => $exception->getMessage(),
                        ];
                        $failed = true;

                        break;
                    }
                }

                if ($failed) {
                    continue;
                }

                $applied[] = [
                    'table' => strval($change['table'] ?? ''),
                    'type' => strval($change['type'] ?? ''),
                    'target' => $target,
                    'destructive' => ($change['destructive'] ?? false) === true,
                ];
            }
        } finally {
            if ($hasDrops) {
                Schema::enableForeignKeyConstraints();
            }
        }

        return ['applied' => $applied, 'errors' => $errors];
    }

    /**
     * @param  list<FileOperation>  $operations
     * @return array<string, array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}>
     */
    protected function definitions(array $operations): array
    {
        $schema = new CraftSchema;
        $definitions = [];

        foreach ($operations as $operation) {
            $table = $schema->tableFromPath(strval($operation->path));

            if ($table === null || isset($definitions[$table])) {
                continue;
            }

            $source = strval($operation->data['columns'] ?? '')."\n".strval($operation->data['lines'] ?? '');

            if (trim($source) === '') {
                $path = base_path(strval($operation->path));

                if (is_file($path)) {
                    $source = (string) file_get_contents($path);
                }
            }

            if (trim($source) === '') {
                continue;
            }

            $definitions[$table] = $this->parse($table, $source);
        }

        return $definitions;
    }

    /**
     * @return array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}
     */
    protected function parse(string $table, string $source): array
    {
        $columns = [];
        $indexes = [];
        $foreignKeys = [];
        $complete = true;

        foreach (preg_split('/\r?\n/', $source) ?: [] as $line) {
            $line = preg_replace('/\/\/.*$/', '', $line) ?? $line;

            if (! str_contains($line, '$table->')) {
                continue;
            }

            $calls = $this->callChain($line);

            if ($calls === null) {
                $complete = false;

                continue;
            }

            $method = strval($calls[0]['name']);
            $arguments = $this->splitArgs(strval($calls[0]['args']));
            $modifiers = array_slice($calls, 1);

            if (in_array($method, ['index', 'unique', 'fulltext', 'spatialIndex'], true)) {
                $indexColumns = $this->stringList($arguments[0] ?? '');

                if ($indexColumns === []) {
                    $complete = false;

                    continue;
                }

                $name = isset($arguments[1]) ? $this->literal($arguments[1]) : null;
                $unique = $method === 'unique';

                $indexes[] = [
                    'name' => is_string($name) && $name !== ''
                        ? $name
                        : $this->indexName($table, $indexColumns, $unique),
                    'columns' => $indexColumns,
                    'unique' => $unique,
                    'implicit' => false,
                ];

                continue;
            }

            if (in_array($method, ['drop', 'dropIfExists', 'dropColumn', 'dropIndex', 'dropUnique', 'renameColumn'], true)) {
                $complete = false;

                continue;
            }

            $parsed = $this->columnDefinitions($table, $method, $arguments, $modifiers);

            if ($parsed === []) {
                $complete = false;
            }

            foreach ($parsed as $column) {
                $columns[$column['name']] = $column;

                if (($column['defaultUnsupported'] ?? false) === true) {
                    $complete = false;
                }

                if (($column['unique'] ?? false) === true || ($column['index'] ?? false) === true) {
                    $indexes[] = [
                        'name' => $this->indexName($table, [$column['name']], (bool) $column['unique']),
                        'columns' => [$column['name']],
                        'unique' => (bool) $column['unique'],
                        'implicit' => true,
                    ];
                }

                if (is_array($column['foreignKey'] ?? null)) {
                    $foreignKeys[] = $column['foreignKey'];
                }
            }
        }

        return [
            'columns' => $columns,
            'indexes' => $indexes,
            'foreignKeys' => $foreignKeys,
            'complete' => $complete,
        ];
    }

    /**
     * @param  list<string>  $arguments
     * @param  list<array{name: string, args: string}>  $modifiers
     * @return list<array<string, mixed>>
     */
    protected function columnDefinitions(string $table, string $method, array $arguments, array $modifiers): array
    {
        $name = isset($arguments[0]) ? $this->literal($arguments[0]) : null;

        if (! is_string($name) || $name === '') {
            if ($method === 'timestamps' || $method === 'timestampsTz') {
                return [
                    $this->column($table, 'created_at', 'timestamp', ['timestamp'], nullable: true),
                    $this->column($table, 'updated_at', 'timestamp', ['timestamp'], nullable: true),
                ];
            }

            if ($method === 'softDeletes' || $method === 'softDeletesTz') {
                return [$this->column($table, 'deleted_at', 'timestamp', ['timestamp'], nullable: true)];
            }

            if (in_array($method, ['id', 'increments', 'bigIncrements'], true)) {
                $type = $method === 'increments' ? 'integer' : 'bigint';

                return [$this->column(
                    $table,
                    'id',
                    $type,
                    [$method],
                    unsigned: true,
                    autoIncrement: true,
                    primary: true,
                )];
            }

            return [];
        }

        $typeMap = [
            'bigInteger' => 'bigint',
            'bigIncrements' => 'bigint',
            'binary' => 'blob',
            'boolean' => 'boolean',
            'char' => 'char',
            'date' => 'date',
            'dateTime' => 'datetime',
            'dateTimeTz' => 'datetime',
            'decimal' => 'decimal',
            'double' => 'float',
            'enum' => 'string',
            'float' => 'float',
            'foreignId' => 'bigint',
            'id' => 'bigint',
            'integer' => 'integer',
            'increments' => 'integer',
            'json' => 'json',
            'jsonb' => 'json',
            'longText' => 'text',
            'mediumInteger' => 'integer',
            'mediumText' => 'text',
            'smallInteger' => 'integer',
            'string' => 'varchar',
            'text' => 'text',
            'time' => 'time',
            'timestamp' => 'timestamp',
            'timestampTz' => 'timestamp',
            'tinyInteger' => 'integer',
            'tinyText' => 'text',
            'uuid' => 'uuid',
            'year' => 'integer',
        ];

        if (! isset($typeMap[$method])) {
            if (in_array($method, ['morphs', 'nullableMorphs', 'numericMorphs', 'nullableNumericMorphs'], true)) {
                $nullable = str_starts_with($method, 'nullable');
                $numeric = stripos($method, 'numeric') !== false;

                return [
                    $this->column($table, $name.'_type', 'string', ['string'], nullable: $nullable, index: true),
                    $this->column(
                        $table,
                        $name.'_id',
                        'bigint',
                        [$numeric ? 'unsignedBigInteger' : 'unsignedBigInteger'],
                        nullable: $nullable,
                        index: true,
                    ),
                ];
            }

            if ($method === 'rememberToken') {
                return [$this->column($table, 'remember_token', 'varchar', ['string'], nullable: true)];
            }

            return [];
        }

        $column = $this->column(
            $table,
            $name,
            strval($typeMap[$method]),
            array_merge([$method], array_slice($arguments, 1)),
            unsigned: in_array($method, self::UNSIGNED_METHODS, true),
            index: $method === 'foreignId',
            autoIncrement: in_array($method, ['id', 'increments', 'bigIncrements'], true),
            primary: in_array($method, ['id', 'increments', 'bigIncrements'], true),
        );

        $foreignTable = null;
        $onDelete = null;

        foreach ($modifiers as $modifier) {
            $modifierName = strval($modifier['name']);
            $modifierArgs = $this->splitArgs(strval($modifier['args']));

            switch ($modifierName) {
                case 'nullable':
                    $column['nullable'] = true;
                    break;
                case 'unsigned':
                    $column['unsigned'] = true;
                    break;
                case 'default':
                    $rawDefault = isset($modifierArgs[0]) ? $modifierArgs[0] : null;
                    $value = $rawDefault !== null ? $this->literal($rawDefault) : null;

                    if ($rawDefault !== null && $value === null && strtolower($rawDefault) !== 'null') {
                        // Expressions such as now() cannot be replayed safely
                        // from source text.
                        $column['defaultUnsupported'] = true;
                    } else {
                        $column['hasDefault'] = true;
                        $column['default'] = $value;
                    }
                    break;
                case 'unique':
                    $column['unique'] = true;
                    break;
                case 'index':
                    $column['index'] = true;
                    break;
                case 'primary':
                    $column['primary'] = true;
                    break;
                case 'autoIncrement':
                    $column['autoIncrement'] = true;
                    break;
                case 'constrained':
                    $candidate = isset($modifierArgs[0]) ? $this->literal($modifierArgs[0]) : null;
                    $foreignTable = is_string($candidate) && $candidate !== ''
                        ? $candidate
                        : $this->guessForeignTable($name);
                    break;
                case 'cascadeOnDelete':
                    $onDelete = 'cascade';
                    break;
                case 'nullOnDelete':
                    $onDelete = 'set null';
                    break;
            }
        }

        if ($foreignTable !== null) {
            $column['foreignKey'] = [
                'column' => $name,
                'table' => $foreignTable,
                'onDelete' => $onDelete,
            ];
        }

        return [$column];
    }

    /**
     * @param  list<mixed>  $blueprintArguments
     * @return array<string, mixed>
     */
    protected function column(
        string $table,
        string $name,
        string $type,
        array $blueprintArguments,
        bool $nullable = false,
        bool $index = false,
        bool $unsigned = false,
        bool $autoIncrement = false,
        bool $primary = false,
    ): array {
        return [
            'name' => $name,
            'type' => $type,
            'method' => strval($blueprintArguments[0]),
            'args' => array_slice($blueprintArguments, 1),
            'nullable' => $nullable,
            'index' => $index,
            'unsigned' => $unsigned,
            'autoIncrement' => $autoIncrement,
            'primary' => $primary,
            'unique' => false,
            'hasDefault' => false,
            'default' => null,
            'defaultUnsupported' => false,
            'foreignKey' => null,
            'laravel' => $this->laravelLine($name, $blueprintArguments, $nullable),
        ];
    }

    /**
     * @param  array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}  $definition
     * @return list<array<string, mixed>>
     */
    protected function compareColumns(Connection $connection, string $table, array $definition): array
    {
        $changes = [];
        $actual = $this->columns($table);

        foreach ($definition['columns'] as $name => $column) {
            if (($column['defaultUnsupported'] ?? false) === true) {
                $this->notes[] = "Column [{$table}.{$name}] uses a default expression that cannot be replayed safely; skipped.";

                continue;
            }

            if (! isset($actual[strtolower($name)])) {
                // Adding an auto-increment primary key to a populated table is
                // not a safe change; leave it to a blueprint rebuild.
                if (($column['autoIncrement'] ?? false) === true) {
                    $this->notes[] = "Auto-increment column [{$table}.{$name}] is missing; use craft:schema to recreate the table.";

                    continue;
                }

                $statements = $this->columnStatements($connection, $table, $column, false);

                if ($statements === []) {
                    continue;
                }

                $changes[] = $this->change(
                    $table,
                    'add-column',
                    'columns-to-add',
                    $name,
                    $statements,
                    $this->laravelFor($column),
                    'Column is declared in the blueprint but missing in the database.',
                );

                continue;
            }

            $current = $actual[strtolower($name)];

            if (($column['nullable'] ?? false) === true && $current['nullable'] !== true) {
                $statements = $this->columnStatements($connection, $table, $column, true);

                if ($statements === []) {
                    $this->notes[] = "Could not generate a nullable change for [{$table}.{$name}].";

                    continue;
                }

                $changes[] = $this->change(
                    $table,
                    'relax-nullable',
                    'nullable-relax',
                    $name,
                    $statements,
                    $this->laravelFor($column).'->change();',
                    'The blueprint allows NULL but the database column is NOT NULL.',
                );
            }
        }

        return $changes;
    }

    /**
     * @param  array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}  $definition
     * @return list<array<string, mixed>>
     */
    protected function compareIndexes(Connection $connection, string $table, array $definition): array
    {
        $changes = [];
        $actual = $this->indexes($table);

        foreach ($definition['indexes'] as $index) {
            if ($this->hasIndex($actual, $index)) {
                continue;
            }

            /** @var list<string> $columns */
            $columns = array_values($index['columns'] ?? []);
            $name = strval($index['name']);
            $unique = (bool) $index['unique'];
            $method = $unique ? 'unique' : 'index';

            $blueprint = new Blueprint($connection, $table);
            $this->invoke($blueprint, $method, [$columns, $name]);
            $statements = $blueprint->toSql();

            if ($statements === []) {
                continue;
            }

            $changes[] = $this->change(
                $table,
                'add-index',
                'index-to-add',
                implode(', ', $columns),
                $statements,
                '$table->'.$method.'('.var_export($columns, true).", '{$name}');",
                'Index required by the blueprint is missing in the database.',
                index: ['name' => $name, 'columns' => $columns, 'unique' => $unique],
            );
        }

        return $changes;
    }

    /**
     * @param  array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}  $definition
     * @return list<array<string, mixed>>
     */
    protected function extraColumns(string $table, array $definition): array
    {
        $changes = [];
        $wanted = [];

        foreach (array_keys($definition['columns']) as $name) {
            $wanted[strtolower(strval($name))] = true;
        }

        foreach ($this->columns($table) as $name => $column) {
            if (isset($wanted[$name])
                || in_array($name, self::PROTECTED_COLUMNS, true)
                || $column['auto_increment'] === true) {
                continue;
            }

            $blueprint = new Blueprint(Schema::getConnection(), $table);
            $this->invoke($blueprint, 'dropColumn', [$name]);
            $statements = $blueprint->toSql();

            if ($statements === []) {
                continue;
            }

            $changes[] = $this->change(
                $table,
                'drop-column',
                'columns-to-drop',
                $name,
                $statements,
                "\$table->dropColumn('{$name}');",
                'Column exists in the database but not in the blueprint (destructive).',
                destructive: true,
            );
        }

        return $changes;
    }

    /**
     * @param  array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}  $definition
     * @return list<array<string, mixed>>
     */
    protected function extraIndexes(string $table, array $definition): array
    {
        $changes = [];

        foreach ($this->indexes($table) as $index) {
            $name = strval($index['name']);
            $columns = $index['columns'];

            if ($index['primary'] === true
                || str_contains(strtolower($name), 'autoindex')
                || str_contains(strtolower($name), 'sqlite_autoindex')
                || $columns === []) {
                continue;
            }

            if ($this->hasIndex($definition['indexes'], $index)) {
                continue;
            }

            $method = $index['unique'] === true ? 'dropUnique' : 'dropIndex';
            $blueprint = new Blueprint(Schema::getConnection(), $table);
            $this->invoke($blueprint, $method, [$name]);
            $statements = $blueprint->toSql();

            if ($statements === []) {
                continue;
            }

            $changes[] = $this->change(
                $table,
                'drop-index',
                'index-to-drop',
                $name,
                $statements,
                "\$table->{$method}('{$name}');",
                'Index exists in the database but not in the blueprint (destructive).',
                destructive: true,
            );
        }

        return $changes;
    }

    /**
     * @param  array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}  $definition
     * @return array<string, mixed>
     */
    protected function createTableChange(Connection $connection, string $table, array $definition): array
    {
        $blueprint = new Blueprint($connection, $table);
        $blueprint->create();

        foreach ($definition['columns'] as $column) {
            $this->addColumn($blueprint, $column, false);
        }

        foreach ($definition['indexes'] as $index) {
            if (($index['implicit'] ?? false) === true) {
                continue;
            }

            /** @var list<string> $indexColumns */
            $indexColumns = array_values($index['columns'] ?? []);

            $this->invoke(
                $blueprint,
                ($index['unique'] ?? false) === true ? 'unique' : 'index',
                [$indexColumns, strval($index['name'])],
            );
        }

        foreach ($this->foreignKeys($definition) as $foreignKey) {
            $command = $this->invoke($blueprint, 'foreign', [strval($foreignKey['column'])]);

            if ($command instanceof Fluent) {
                $this->invoke($command, 'references', ['id']);
                $this->invoke($command, 'on', [strval($foreignKey['table'])]);

                if (($foreignKey['onDelete'] ?? null) === 'cascade') {
                    $this->invoke($command, 'cascadeOnDelete');
                } elseif (($foreignKey['onDelete'] ?? null) === 'set null') {
                    $this->invoke($command, 'nullOnDelete');
                }
            }
        }

        $columns = array_keys($definition['columns']);

        return $this->change(
            $table,
            'create-table',
            'missing-table',
            $table,
            $blueprint->toSql(),
            '$table->create('.implode(', ', array_map(static fn (string $name): string => "'{$name}'", $columns)).');',
            'Craft-owned table is declared in the blueprint but missing in the database.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function dropTableChange(Connection $connection, string $table): array
    {
        $blueprint = new Blueprint($connection, $table);
        $this->invoke($blueprint, 'dropIfExists');

        return $this->change(
            $table,
            'drop-table',
            'table-to-drop',
            $table,
            $blueprint->toSql(),
            "Schema::dropIfExists('{$table}');",
            'Craft-owned table is tracked in the manifest but absent from the blueprints (destructive).',
            destructive: true,
        );
    }

    /**
     * @param  array{columns: array<string, array<string, mixed>>, indexes: list<array<string, mixed>>, foreignKeys: list<array<string, mixed>>, complete: bool}  $definition
     * @return list<array<string, mixed>>
     */
    protected function foreignKeys(array $definition): array
    {
        $keys = $definition['foreignKeys'];

        foreach ($definition['columns'] as $column) {
            if (! isset($column['foreignKey']) || ! is_array($column['foreignKey'])) {
                continue;
            }

            $keys[] = $column['foreignKey'];
        }

        $unique = [];

        foreach ($keys as $key) {
            $identity = strval($key['column']).':'.strval($key['table']);
            $unique[$identity] = $key;
        }

        return array_values($unique);
    }

    /**
     * @param  array<string, mixed>  $column
     * @return list<string>
     */
    protected function columnStatements(Connection $connection, string $table, array $column, bool $change): array
    {
        $blueprint = new Blueprint($connection, $table);

        // Indexes are emitted as separate add-index changes so a column add
        // and its index are never created twice.
        $this->addColumn($blueprint, $column, $change, false);

        return array_values(array_filter(
            $blueprint->toSql(),
            static fn ($sql): bool => is_string($sql) && trim($sql) !== '',
        ));
    }

    /**
     * @param  array<string, mixed>  $column
     */
    protected function addColumn(Blueprint $blueprint, array $column, bool $change, bool $withIndexes = true): void
    {
        /** @var list<mixed> $columnArguments */
        $columnArguments = $column['args'] ?? [];
        $arguments = array_merge([strval($column['name'])], $columnArguments);
        $fluent = $this->invoke($blueprint, strval($column['method']), $arguments);

        if (! $fluent instanceof Fluent) {
            return;
        }

        if ($change) {
            // A change statement must restate the type and default but must
            // not re-create the column's indexes.
            if (($column['nullable'] ?? false) === true) {
                $this->invoke($fluent, 'nullable');
            }

            if (($column['hasDefault'] ?? false) === true) {
                $this->invoke($fluent, 'default', [$column['default']]);
            }

            $this->invoke($fluent, 'change');

            return;
        }

        if (($column['unsigned'] ?? false) === true
            && ! in_array(strval($column['method']), self::UNSIGNED_METHODS, true)) {
            $this->invoke($fluent, 'unsigned');
        }

        if (($column['nullable'] ?? false) === true) {
            $this->invoke($fluent, 'nullable');
        }

        if (($column['hasDefault'] ?? false) === true) {
            $this->invoke($fluent, 'default', [$column['default']]);
        }

        if ($withIndexes && ($column['unique'] ?? false) === true) {
            $this->invoke($fluent, 'unique');
        }

        if ($withIndexes && ($column['index'] ?? false) === true) {
            $this->invoke($fluent, 'index');
        }
    }

    /**
     * @param  array<string, mixed>  $column
     */
    protected function laravelFor(array $column): string
    {
        return strval($column['laravel'] ?? '');
    }

    /**
     * @param  list<mixed>  $arguments
     */
    protected function laravelLine(string $name, array $arguments, bool $nullable): string
    {
        $method = strval($arguments[0] ?? 'string');
        $values = array_slice($arguments, 1);
        $rendered = array_map(static fn ($value): string => var_export($value, true), $values);

        return '$table->'.$method.'('.implode(', ', array_merge([var_export($name, true)], $rendered)).')'
            .($nullable ? '->nullable()' : '').';';
    }

    /**
     * @param  list<string>  $statements
     * @param  array<string, mixed>|null  $index
     * @return array<string, mixed>
     */
    protected function change(
        string $table,
        string $type,
        string $status,
        string $target,
        array $statements,
        string $laravel,
        string $reason,
        bool $destructive = false,
        ?array $index = null,
    ): array {
        return [
            'table' => $table,
            'type' => $type,
            'status' => $status,
            'target' => $target,
            'column' => in_array($type, ['add-column', 'relax-nullable', 'drop-column'], true) ? $target : null,
            'index' => $index,
            'destructive' => $destructive,
            'sql' => implode(";\n", $statements),
            'statements' => $statements,
            'laravel' => $laravel,
            'reason' => $reason,
            'applied' => false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     */
    protected function statusOf(array $changes): string
    {
        $priority = [
            'table-to-drop' => 1,
            'columns-to-drop' => 2,
            'index-to-drop' => 3,
            'missing-table' => 4,
            'columns-to-add' => 5,
            'nullable-relax' => 6,
            'index-to-add' => 7,
            'in-sync' => 99,
        ];

        $status = 'in-sync';
        $rank = 99;

        foreach ($changes as $change) {
            $candidate = strval($change['status'] ?? 'in-sync');
            $candidateRank = $priority[$candidate] ?? 99;

            if ($candidateRank < $rank) {
                $status = $candidate;
                $rank = $candidateRank;
            }
        }

        return $status;
    }

    /**
     * @param  array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>  $desired
     * @return array<string, array{table: string, path: string, module: string|null, dependsOn: list<string>}>
     */
    protected function creationOrder(array $desired): array
    {
        $ordered = [];
        $visiting = [];

        $visit = function (string $name) use (&$visit, &$ordered, &$visiting, $desired): void {
            if (isset($ordered[$name]) || isset($visiting[$name]) || ! isset($desired[$name])) {
                return;
            }

            $visiting[$name] = true;

            foreach ($desired[$name]['dependsOn'] as $dependency) {
                $visit(strval($dependency));
            }

            unset($visiting[$name]);
            $ordered[$name] = $desired[$name];
        };

        foreach (array_keys($desired) as $name) {
            $visit(strval($name));
        }

        return $ordered;
    }

    /**
     * @return array<string, array{name: string, type: string, nullable: bool, auto_increment: bool}>
     */
    protected function columns(string $table): array
    {
        $columns = [];

        try {
            $rows = Schema::getColumns($table);
        } catch (Throwable) {
            $rows = [];
        }

        foreach ($rows as $column) {
            $name = strtolower(strval($column['name']));
            $columns[$name] = [
                'name' => strval($column['name']),
                'type' => strval($column['type']),
                'nullable' => (bool) $column['nullable'],
                'auto_increment' => (bool) $column['auto_increment'],
            ];
        }

        if ($columns === []) {
            try {
                foreach (Schema::getColumnListing($table) as $name) {
                    $columns[strtolower($name)] = [
                        'name' => strval($name),
                        'type' => '',
                        'nullable' => false,
                        'auto_increment' => false,
                    ];
                }
            } catch (Throwable) {
                // The table disappeared between the hasTable check and here.
            }
        }

        return $columns;
    }

    /**
     * @return list<array{name: string, columns: list<string>, type: string, unique: bool, primary: bool}>
     */
    protected function indexes(string $table): array
    {
        try {
            $rows = Schema::getIndexes($table);
        } catch (Throwable) {
            return [];
        }

        $indexes = [];

        foreach ($rows as $index) {
            $indexes[] = [
                'name' => strval($index['name']),
                'columns' => array_map('strval', $index['columns']),
                'type' => strval($index['type']),
                'unique' => (bool) $index['unique'],
                'primary' => (bool) $index['primary'],
            ];
        }

        return $indexes;
    }

    /**
     * @param  list<array<string, mixed>>  $indexes
     * @param  array<string, mixed>  $wanted
     */
    protected function hasIndex(array $indexes, array $wanted): bool
    {
        /** @var list<mixed> $wantedColumns */
        $wantedColumns = $wanted['columns'] ?? [];

        $expected = array_map(
            static fn ($column): string => strtolower(strval($column)),
            $wantedColumns,
        );

        foreach ($indexes as $index) {
            /** @var list<mixed> $actualColumns */
            $actualColumns = $index['columns'] ?? [];

            $actual = array_map(
                static fn ($column): string => strtolower(strval($column)),
                $actualColumns,
            );

            if ($actual !== $expected) {
                continue;
            }

            if (($wanted['unique'] ?? false) === true && ($index['unique'] ?? false) !== true) {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     */
    protected function indexName(string $table, array $columns, bool $unique): string
    {
        return $table.'_'.implode('_', $columns).($unique ? '_unique' : '_index');
    }

    protected function guessForeignTable(string $column): string
    {
        $base = Str::singular(str_replace('_id', '', $column));

        return Str::plural($base);
    }

    /**
     * @return list<array{name: string, args: string}>|null
     */
    protected function callChain(string $line): ?array
    {
        $position = strpos($line, '$table->');

        if ($position === false) {
            return null;
        }

        $expression = trim(substr($line, $position + 8));
        $expression = rtrim($expression, "; \t\r\n");
        $calls = [];

        while ($expression !== '') {
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $expression, $match) !== 1) {
                return null;
            }

            $open = strpos($expression, '(');

            if ($open === false) {
                return null;
            }

            $depth = 0;
            $quote = null;
            $escaped = false;
            $close = null;

            for ($index = $open, $length = strlen($expression); $index < $length; $index++) {
                $character = $expression[$index];

                if ($quote !== null) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($character === '\\') {
                        $escaped = true;
                    } elseif ($character === $quote) {
                        $quote = null;
                    }

                    continue;
                }

                if ($character === "'" || $character === '"') {
                    $quote = $character;
                } elseif ($character === '(') {
                    $depth++;
                } elseif ($character === ')') {
                    $depth--;

                    if ($depth === 0) {
                        $close = $index;

                        break;
                    }
                }
            }

            if ($close === null) {
                return null;
            }

            $calls[] = [
                'name' => strval($match[1]),
                'args' => substr($expression, $open + 1, $close - $open - 1),
            ];

            $rest = trim(substr($expression, $close + 1));

            if ($rest === '') {
                break;
            }

            if (! str_starts_with($rest, '->')) {
                return null;
            }

            $expression = trim(substr($rest, 2));
        }

        return $calls;
    }

    /**
     * @return list<string>
     */
    protected function splitArgs(string $arguments): array
    {
        $arguments = trim($arguments);

        if ($arguments === '') {
            return [];
        }

        $parts = [];
        $buffer = '';
        $depth = 0;
        $quote = null;
        $escaped = false;

        foreach (str_split($arguments) as $character) {
            if ($quote !== null) {
                $buffer .= $character;

                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === $quote) {
                    $quote = null;
                }

                continue;
            }

            if ($character === "'" || $character === '"') {
                $quote = $character;
                $buffer .= $character;

                continue;
            }

            if (in_array($character, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($character, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($character === ',' && $depth === 0) {
                $parts[] = trim($buffer);
                $buffer = '';

                continue;
            }

            $buffer .= $character;
        }

        $parts[] = trim($buffer);

        return $parts;
    }

    protected function literal(string $raw): mixed
    {
        $raw = trim($raw);

        if (preg_match("/^'(?:\\\\.|[^'\\\\])*'$/s", $raw) === 1
            || preg_match('/^"(?:\\\\.|[^"\\\\])*"$/s', $raw) === 1) {
            $value = substr($raw, 1, -1);

            return preg_replace_callback('/\\\\(.)/s', static fn (array $match): string => strval($match[1]), $value) ?? $value;
        }

        if ($raw === 'true') {
            return true;
        }

        if ($raw === 'false') {
            return false;
        }

        if ($raw === 'null') {
            return null;
        }

        if (is_numeric($raw)) {
            return str_contains($raw, '.') ? (float) $raw : (int) $raw;
        }

        if (str_starts_with($raw, '[') && str_ends_with($raw, ']')) {
            return $this->stringList($raw);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function stringList(string $raw): array
    {
        preg_match_all("/'(?:\\\\.|[^'\\\\])*'|\"(?:\\\\.|[^\"\\\\])*\"/s", $raw, $matches);

        return array_map(
            fn ($value): string => strval($this->literal(strval($value)) ?? ''),
            $matches[0],
        );
    }

    /**
     * Invoke a Blueprint/Fluent method without hard-coding every column type.
     *
     * @param  list<mixed>  $arguments
     */
    protected function invoke(object $target, string $method, array $arguments = []): mixed
    {
        /** @var callable $callback */
        $callback = [$target, $method];

        return call_user_func_array($callback, $arguments);
    }
}
