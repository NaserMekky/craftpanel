<?php

namespace CraftPanel;

use CraftPanel\Commands\CraftDiffCommand;
use CraftPanel\Commands\CraftGenerateCommand;
use CraftPanel\Commands\CraftInstallCommand;
use CraftPanel\Commands\CraftMakeCommand;
use CraftPanel\Commands\CraftRollbackCommand;
use CraftPanel\Commands\CraftStatusCommand;
use CraftPanel\Commands\CraftValidateCommand;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Support\StackRegistry;
use Illuminate\Support\ServiceProvider;

class CraftServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/craft.php', 'craft');

        $this->app->singleton(FieldRegistry::class);
        $this->app->singleton(StackRegistry::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                CraftInstallCommand::class,
                CraftValidateCommand::class,
                CraftMakeCommand::class,
                CraftGenerateCommand::class,
                CraftDiffCommand::class,
                CraftRollbackCommand::class,
                CraftStatusCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/craft.php' => $this->app->configPath('craft.php'),
            ], 'craft-config');
        }
    }
}
