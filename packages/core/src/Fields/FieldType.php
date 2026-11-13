<?php

namespace CraftPanel\Fields;

final class FieldType
{
    /**
     * @param  array<string>  $supportedFlags  optional blueprint keys this type accepts.
     */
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
