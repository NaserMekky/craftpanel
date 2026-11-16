<?php

namespace CraftPanel\Stacks\Livewire;

use CraftPanel\Support\StackRegistry;
use Illuminate\Config\Repository;
use Illuminate\Support\ServiceProvider;

class LivewireStackServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->app->make(StackRegistry::class)->register(new LivewireStack(
            __DIR__.'/../stubs',
            $this->app->make(Repository::class)->string('craft.default_theme', 'asil'),
        ));
    }
}
