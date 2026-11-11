<?php

namespace CraftPanel\Plan;

final class FileOperation
{
    public const GENERATED = 'generated';

    public const HYBRID = 'hybrid';

    public const USER_OWNED = 'user-owned';

    /**
     * @param  array<string, string|null>  $data
     */
    public function __construct(
        public readonly string $path,
        public readonly string $stub,
        public readonly array $data,
        public readonly string $classification = self::GENERATED,
        public readonly ?string $module = null,
    ) {}
}
