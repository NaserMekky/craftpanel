<?php

namespace CraftPanel\Tests\Support;

use Symfony\Component\Yaml\Yaml;

trait WritesBlueprints
{
    /**
     * Write craft.yaml + craft/modules/*.yaml into a fresh directory.
     *
     * @param  array<string, array<string, mixed>>  $modules  filename => module yaml
     */
    protected function blueprintRoot(array $project = [], array $modules = []): string
    {
        $dir = $this->tempDir();

        $this->writeProjectConfig($dir, $project);

        foreach ($modules as $file => $module) {
            $this->writeModule($dir, $file, $module);
        }

        return $dir;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function writeProjectConfig(string $dir, array $overrides = []): void
    {
        @mkdir($dir, 0777, true);

        file_put_contents($dir.'/craft.yaml', Yaml::dump([
            'schema' => 1,
            'project' => $overrides + [
                'name' => 'Test App',
                'stack' => 'livewire',
                'theme' => 'asil',
                'locales' => ['en'],
                'default_locale' => 'en',
            ],
        ]));
    }

    /**
     * @param  array<string, mixed>  $module
     */
    protected function writeModule(string $dir, string $file, array $module): void
    {
        @mkdir($dir.'/craft/modules', 0777, true);

        file_put_contents(
            $dir.'/craft/modules/'.$file,
            Yaml::dump($module + ['schema' => 1]),
        );
    }

    /**
     * The smallest valid module blueprint.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function baseModule(string $name = 'Project', array $overrides = []): array
    {
        return array_merge([
            'module' => $name,
            'fields' => [
                ['name' => 'title', 'type' => 'string', 'rules' => ['required']],
            ],
        ], $overrides);
    }
}
