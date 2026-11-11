<?php

namespace CraftPanel\Stacks\Api;

use CraftPanel\Support\StackRegistry;
use Illuminate\Support\ServiceProvider;

class ApiStackServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->app->make(StackRegistry::class)->register(new ApiStack(
            __DIR__.'/../stubs',
            $this->app->config->get('craft.default_theme', 'asil'),
        ));
    }
}
