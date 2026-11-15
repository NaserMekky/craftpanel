<?php

namespace CraftPanel\Tests;

use CraftPanel\Builder\BuilderServiceProvider;
use CraftPanel\CraftServiceProvider;
use CraftPanel\Pro\ProServiceProvider;
use CraftPanel\Stacks\Api\ApiStackServiceProvider;
use CraftPanel\Stacks\Blade\BladeStackServiceProvider;
use CraftPanel\Stacks\Livewire\LivewireStackServiceProvider;
use CraftPanel\Themes\ThemesServiceProvider;
use Livewire\LivewireServiceProvider;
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
            ProServiceProvider::class,
            LivewireStackServiceProvider::class,
            BladeStackServiceProvider::class,
            ApiStackServiceProvider::class,
            ThemesServiceProvider::class,
            BuilderServiceProvider::class,
            LivewireServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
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
