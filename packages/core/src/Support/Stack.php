<?php

namespace CraftPanel\Support;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;

interface Stack
{
    /** Unique stack identifier, e.g. `livewire`. */
    public function name(): string;

    /** Absolute base path of the stack's stub directory. */
    public function stubPath(): string;

    /** The theme id this stack renders with (informational). */
    public function theme(): string;

    /**
     * Build every file operation for one module.
     *
     * @return list<FileOperation>
     */
    public function moduleFiles(ResolvedModule $module, ProjectConfig $config): array;

    /**
     * Build project-level file operations (navigation, seeders, providers…).
     *
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function projectFiles(array $modules, ProjectConfig $config): array;

    /**
     * Human-readable post-install instructions for this stack.
     *
     * @return list<string>
     */
    public function installNotes(): array;
}
