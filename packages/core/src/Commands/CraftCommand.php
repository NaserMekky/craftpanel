<?php

namespace CraftPanel\Commands;

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;
use Illuminate\Console\Command;

abstract class CraftCommand extends Command
{
    protected function makeGenerator(string $baseDir, ?string $blueprintFile = null, ?string $modulesDir = null): Generator
    {
        $fields = $this->laravel->make(FieldRegistry::class);
        $resolver = new Resolver($fields);
        $stacks = $this->laravel->make(StackRegistry::class);

        $extensions = [];

        foreach ($this->laravel->tagged('craftpanel.extensions') as $extension) {
            $extensions[] = $extension;
        }

        return new Generator(
            new BlueprintLoader($baseDir, $blueprintFile, $modulesDir),
            $fields,
            $resolver,
            $stacks,
            new StubRenderer,
            $extensions,
        );
    }

    /**
     * @return array{blueprint: string, modules: string, manifest: string}
     */
    protected function craftPaths(): array
    {
        $paths = config('craft.paths', []);

        return [
            'blueprint' => $paths['blueprint'] ?? 'craft.yaml',
            'modules' => $paths['modules'] ?? 'craft/modules',
            'manifest' => $paths['manifest'] ?? '.craft/manifest.json',
        ];
    }

    protected function manifestStore(): ManifestStore
    {
        $paths = $this->craftPaths();

        return new ManifestStore(base_path($paths['manifest']));
    }
}
