<?php

namespace CraftPanel\Stacks\Livewire;

use CraftPanel\Support\StackRegistry;
use Illuminate\Support\ServiceProvider;

class LivewireStackServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->app->make(StackRegistry::class)->register(new LivewireStack(
            __DIR__.'/../stubs',
            $this->app->config->get('craft.default_theme', 'asil'),
        ));
    }
}
