<?php

namespace CraftPanel\Pro;

use CraftPanel\Pro\Commands\CraftLicenseCommand;
use CraftPanel\Pro\Licensing\LicenseManager;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Registers the PRO generator extension and the offline license command.
 *
 * This provider runs at generation time only. The files PRO emits are plain
 * application code, so a generated app never needs this package installed.
 */
class ProServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/pro.php', 'craft.pro');

        $this->app->singleton(LicenseManager::class);
        $this->app->singleton(ProExtension::class);
        $this->app->tag([ProExtension::class], 'craftpanel.extensions');
    }

    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([CraftLicenseCommand::class]);

        // Surface a grace/expired/invalid license before a craft command runs.
        // A missing key stays silent unless enforcement is on, so the free
        // workflow is never nagged.
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            $command = $event->command ?? '';

            if (! str_starts_with($command, 'craft:') || $command === 'craft:license') {
                return;
            }

            $message = $this->app->make(LicenseManager::class)->warningMessage();

            if ($message === null) {
                return;
            }

            $event->output->writeln('<comment>⚠ '.OutputFormatter::escape($message).'</comment>');
        });
    }
}
