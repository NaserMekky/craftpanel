<?php

namespace CraftPanel\Pipeline;

use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;

/**
 * An optional generator extension (for example the commercial PRO package).
 *
 * Core never depends on a concrete extension: it only asks for additional
 * file operations after the stack has planned its own files, and for extra
 * blueprint validation errors.
 */
interface Extension
{
    /**
     * Validation errors for the extension's own configuration.
     *
     * @param  array<string, ModuleDefinition>  $modules
     * @return list<string>
     */
    public function validate(ProjectConfig $config, array $modules): array;

    /**
     * Extra project-level file operations.
     *
     * A stub path starting with `/` (or a Windows drive letter) is treated as
     * an absolute path; everything else is resolved inside the stack's stub
     * directory. This lets extensions ship their own stubs.
     *
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function files(array $modules, ProjectConfig $config): array;
}
