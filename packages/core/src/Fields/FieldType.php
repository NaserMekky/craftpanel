<?php

namespace CraftPanel\Fields;

final class FieldType
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $dbType,
        public readonly ?string $cast,
        public readonly string $baseRule,
        public readonly string $formComponent,
        public readonly bool $supportsOptions = false,
        public readonly bool $isRelation = false,
    ) {}

    public function isMedia(): bool
    {
        return in_array($this->name, ['image', 'file'], true);
    }
}
