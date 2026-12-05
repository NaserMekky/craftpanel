<?php

namespace CraftPanel;

use CraftPanel\Audit\AuditLog;
use CraftPanel\Commands\CraftDeleteModuleCommand;
use CraftPanel\Commands\CraftDiffCommand;
use CraftPanel\Commands\CraftGenerateCommand;
use CraftPanel\Commands\CraftInstallCommand;
use CraftPanel\Commands\CraftMakeCommand;
use CraftPanel\Commands\CraftQualityCommand;
use CraftPanel\Commands\CraftRollbackCommand;
use CraftPanel\Commands\CraftSchemaCommand;
use CraftPanel\Commands\CraftSchemaDiffCommand;
use CraftPanel\Commands\CraftSchemaJsonCommand;
use CraftPanel\Commands\CraftStatusCommand;
use CraftPanel\Commands\CraftValidateCommand;
use CraftPanel\Diagnostics\ProjectInspector;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Support\StackRegistry;
use CraftPanel\Tables\DataTableExtension;
use CraftPanel\Tables\FontAwesomeExtension;
use Illuminate\Support\ServiceProvider;

class CraftServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/craft.php', 'craft');

        $this->app->singleton(FieldRegistry::class);
        $this->app->singleton(StackRegistry::class);
        $this->app->singleton(DataTableExtension::class);
        $this->app->singleton(FontAwesomeExtension::class);
        $this->app->singleton(ProjectInspector::class);
        $this->app->singleton(AuditLog::class);
        $this->app->singleton(ManifestStore::class, static fn ($app): ManifestStore => new ManifestStore(
            base_path(strval($app['config']->get('craft.paths.manifest', '.craft/manifest.json'))),
        ));
        $this->app->tag([DataTableExtension::class, FontAwesomeExtension::class], 'craftpanel.extensions');
    }

    public function boot(): void
    {
        // Register commands unconditionally: Livewire's "Save & Generate"
        // calls Artisan::call() during an HTTP request, where runningInConsole()
        // is false. commands() is safe to register outside the CLI.
        $this->commands([
            CraftInstallCommand::class,
            CraftValidateCommand::class,
            CraftMakeCommand::class,
            CraftGenerateCommand::class,
            CraftDiffCommand::class,
            CraftDeleteModuleCommand::class,
            CraftRollbackCommand::class,
            CraftSchemaCommand::class,
            CraftSchemaDiffCommand::class,
            CraftSchemaJsonCommand::class,
            CraftQualityCommand::class,
            CraftStatusCommand::class,
        ]);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/craft.php' => $this->app->configPath('craft.php'),
            ], 'craft-config');

            $this->publishes([
                __DIR__.'/../resources/fontawesome' => public_path('vendor/craft/fontawesome'),
            ], 'craft-fontawesome');
        }
    }
}
