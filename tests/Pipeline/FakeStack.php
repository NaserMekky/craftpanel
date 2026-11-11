<?php

namespace CraftPanel\Tests\Pipeline;

use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Plan\FileOperation;
use CraftPanel\Resolve\ResolvedModule;
use CraftPanel\Support\Stack;

/**
 * A stack with canned operations — lets the pipeline be tested without
 * depending on any concrete stack implementation.
 */
final class FakeStack implements Stack
{
    /**
     * @param  list<FileOperation>  $moduleOperations
     * @param  list<FileOperation>  $projectOperations
     */
    public function __construct(
        private readonly string $stubs,
        private readonly array $moduleOperations = [],
        private readonly array $projectOperations = [],
    ) {}

    public function name(): string
    {
        return 'fake';
    }

    public function stubPath(): string
    {
        return $this->stubs;
    }

    public function theme(): string
    {
        return 'testing';
    }

    public function moduleFiles(ResolvedModule $module, ProjectConfig $config): array
    {
        return $this->moduleOperations;
    }

    /**
     * @param  array<string, ResolvedModule>  $modules
     * @return list<FileOperation>
     */
    public function projectFiles(array $modules, ProjectConfig $config): array
    {
        return $this->projectOperations;
    }

    public function installNotes(): array
    {
        return [];
    }
}
