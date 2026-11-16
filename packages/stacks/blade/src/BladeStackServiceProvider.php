<?php

namespace CraftPanel\Stacks\Blade;

use CraftPanel\Support\StackRegistry;
use Illuminate\Config\Repository;
use Illuminate\Support\ServiceProvider;

class BladeStackServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->app->make(StackRegistry::class)->register(new BladeStack(
            __DIR__.'/../stubs',
            $this->app->make(Repository::class)->string('craft.default_theme', 'asil'),
        ));
    }
}
