<?php

namespace CraftPanel\Resolve;

final class RelationGraphCycle extends \RuntimeException
{
    public static function forNode(string $node): self
    {
        return new self(
            "Circular relation detected involving module [{$node}]. ".
            'Foreign-key cycles cannot be migrated — break the cycle by removing one belongsTo.',
        );
    }
}
