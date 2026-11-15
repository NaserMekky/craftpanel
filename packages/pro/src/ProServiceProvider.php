<?php

namespace CraftPanel\Pro;

use Illuminate\Support\ServiceProvider;

/**
 * Registers the PRO generator extension.
 *
 * This provider runs at generation time only. The files PRO emits are plain
 * application code, so a generated app never needs this package installed.
 */
class ProServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProExtension::class);
        $this->app->tag([ProExtension::class], 'craftpanel.extensions');
    }
}
