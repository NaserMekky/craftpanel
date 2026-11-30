<?php

namespace CraftPanel\Builder;

use CraftPanel\Builder\Blueprint\BlueprintRepository;
use CraftPanel\Builder\Commands\CraftUiCommand;
use CraftPanel\Builder\Livewire\Backups;
use CraftPanel\Builder\Livewire\ModuleEditor;
use CraftPanel\Builder\Livewire\Modules;
use CraftPanel\Builder\Livewire\ProjectSettings;
use CraftPanel\Builder\Livewire\Status;
use CraftPanel\Builder\Livewire\Templates;
use CraftPanel\Fields\FieldRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class BuilderServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/builder.php', 'craft.builder');

        $this->app->singleton(BlueprintRepository::class, function ($app): BlueprintRepository {
            $paths = $app['config']->get('craft.paths', []);

            return new BlueprintRepository(
                $app->basePath(),
                $paths['blueprint'] ?? 'craft.yaml',
                $paths['modules'] ?? 'craft/modules',
                $app->make(FieldRegistry::class),
            );
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'craft-builder');

        Livewire::component('craft-builder.modules', Modules::class);
        Livewire::component('craft-builder.module-editor', ModuleEditor::class);
        Livewire::component('craft-builder.settings', ProjectSettings::class);
        Livewire::component('craft-builder.status', Status::class);
        Livewire::component('craft-builder.backups', Backups::class);
        Livewire::component('craft-builder.templates', Templates::class);

        $this->registerRoutes();

        if ($this->app->runningInConsole()) {
            $this->commands([CraftUiCommand::class]);

            $this->publishes([
                __DIR__.'/../config/builder.php' => $this->app->configPath('craft-builder.php'),
            ], 'craft-builder-config');
        }
    }

    protected function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $middleware = array_values(array_unique(array_merge(
            (array) $this->app['config']->get('craft.builder.middleware', ['web']),
        )));

        Route::middleware($middleware)
            ->prefix(trim(strval($this->app['config']->get('craft.builder.path', 'craft-builder')), '/'))
            ->name('craft-builder.')
            ->group(__DIR__.'/../routes/web.php');
    }
}
