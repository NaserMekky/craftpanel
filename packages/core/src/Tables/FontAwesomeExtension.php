<?php

namespace CraftPanel\Tables;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Pipeline\Extension;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;

/**
 * Copies local Font Awesome assets into generated visual apps so icons render
 * offline without CDN.
 */
final class FontAwesomeExtension implements Extension
{
    protected string $assetPath;

    public function __construct(?string $root = null)
    {
        $root ??= dirname(__DIR__, 2);
        $this->assetPath = $root.'/resources/fontawesome';
    }

    /**
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<string>
     */
    public function validate(ProjectConfig $config, array $modules): array
    {
        return [];
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function files(array $modules, ProjectConfig $config): array
    {
        if ($config->stack === 'api') {
            return [];
        }

        $operations = [];

        foreach ($this->assetFiles($this->assetPath) as $file) {
            $relative = ltrim(substr($file, strlen($this->assetPath)), DIRECTORY_SEPARATOR);
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);

            $operations[] = new FileOperation(
                path: 'public/vendor/craft/fontawesome/'.$relative,
                stub: $file,
                data: [],
            );
        }

        return $operations;
    }

    /**
     * @return list<string>
     */
    protected function assetFiles(string $directory): array
    {
        if (! is_dir($directory)) {
            return [];
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        $files = [];

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
