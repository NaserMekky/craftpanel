<?php

namespace CraftPanel\Tests;

use CraftPanel\CraftServiceProvider;
use CraftPanel\Stacks\Livewire\LivewireStackServiceProvider;
use CraftPanel\Themes\ThemesServiceProvider;
use Orchestra\Testbench\TestCase as Testbench;

abstract class TestCase extends Testbench
{
    /** @var list<string> */
    private array $tempDirs = [];

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            CraftServiceProvider::class,
            LivewireStackServiceProvider::class,
            ThemesServiceProvider::class,
        ];
    }

    /**
     * A unique scratch directory, removed automatically on tearDown.
     */
    protected function tempDir(string $suffix = ''): string
    {
        $base = is_dir('/tmp/opencode') && is_writable('/tmp/opencode')
            ? '/tmp/opencode'
            : sys_get_temp_dir();

        $dir = $base.'/craftpanel-tests/'.uniqid('t', true).$suffix;

        @mkdir($dir, 0777, true);

        $this->tempDirs[] = $dir;

        return $dir;
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            self::removeDirectory($dir);
        }

        parent::tearDown();
    }

    protected static function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.'/'.$item;

            if (is_dir($path)) {
                self::removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
