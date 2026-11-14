<?php

namespace CraftPanel\Resolve;

use CraftPanel\Definitions\FieldDefinition;
use CraftPanel\Fields\FieldType;

final class ResolvedField
{
    /**
     * @param  array<string, mixed>  $list  [show, searchable, sortable, badge, filter]
     * @param  array<string, mixed>  $form  [colSpan, help, placeholder, rows]
     * @param  array<string, string>  $label  locale => label
     * @param  array<string>  $rules
     * @param  list<array{name: string, type: string, default: string|null}>  $enumCases
     */
    public function __construct(
        public readonly FieldDefinition $definition,
        public readonly FieldType $type,
        public readonly bool $nullable,
        public readonly bool $translatable,
        public readonly ?string $cast,
        public readonly array $list,
        public readonly array $form,
        public readonly array $label,
        public readonly array $rules,
        public readonly ?string $enumClass,
        public readonly array $enumCases,
        public readonly ?string $migrationLine,
    ) {}

    public function isEnum(): bool
    {
        return $this->enumClass !== null;
    }
}
