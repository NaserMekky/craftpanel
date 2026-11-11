<?php

namespace CraftPanel\Resolve;

use CraftPanel\Definitions\ModuleDefinition;
use Illuminate\Support\Str;

/**
 * Builds a dependency graph between modules (based on foreign keys and pivot
 * tables) and orders migrations/generation topologically.
 */
final class RelationGraph
{
    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<string> module keys in safe creation order
     */
    public static function order(array $modules): array
    {
        /** @var array<string, list<string>> $edges module => dependencies */
        $edges = [];

        foreach ($modules as $key => $module) {
            $edges[$key] = $edges[$key] ?? [];

            foreach ($module->relations as $relation) {
                if ($relation->related === null) {
                    continue;
                }

                $relatedKey = Str::studly($relation->related);

                if ($relatedKey === $key || ! isset($modules[$relatedKey])) {
                    continue;
                }

                if (in_array($relation->type, ['belongsTo', 'belongsToMany'], true)) {
                    $edges[$key][] = $relatedKey;
                    $edges[$relatedKey] = $edges[$relatedKey] ?? [];
                }

                if ($relation->type === 'hasMany' || $relation->type === 'hasOne') {
                    // The FK lives on the related side; the related table depends on us.
                    $edges[$relatedKey][] = $key;
                }
            }
        }

        $ordered = [];
        $visited = [];
        $visiting = [];

        $visit = function (string $node) use (&$visit, &$ordered, &$visited, &$visiting, $edges): void {
            if (isset($visited[$node])) {
                return;
            }

            if (isset($visiting[$node])) {
                throw RelationGraphCycle::forNode($node);
            }

            $visiting[$node] = true;

            foreach ($edges[$node] ?? [] as $dependency) {
                $visit($dependency);
            }

            unset($visiting[$node]);
            $visited[$node] = true;
            $ordered[] = $node;
        };

        foreach (array_keys($modules) as $key) {
            $visit($key);
        }

        return $ordered;
    }
}
