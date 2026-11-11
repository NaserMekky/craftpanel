<?php

namespace CraftPanel\Builder\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

final class CraftUiCommand extends Command
{
    protected $signature = 'craft:ui
        {--serve : Start the Laravel development server in the foreground}
        {--host=127.0.0.1 : Host used with --serve}
        {--port=8000 : Port used with --serve}';

    protected $description = 'Open the local CraftPanel UI Builder (blueprint editor)';

    public function handle(): int
    {
        $enabled = config('craft.builder.enabled');

        if ($enabled === null) {
            $enabled = app()->environment('local');
        }

        $path = trim(strval(config('craft.builder.path', 'craft-builder')), '/');
        $host = strval($this->option('host'));
        $port = strval($this->option('port'));
        $url = "http://{$host}:{$port}/{$path}";

        if (! $enabled) {
            $this->components->warn('The CraftPanel Builder is disabled in this environment.');
            $this->line('Set <fg=cyan>CRAFT_BUILDER_ENABLED=true</> (or config <fg=cyan>craft.builder.enabled</>) to enable it.');
            $this->line('Then open: '.$url);

            return self::SUCCESS;
        }

        $this->components->info('CraftPanel Builder: '.$url);

        if (! $this->option('serve')) {
            $this->line('Start your app as usual, or re-run with <fg=cyan>--serve</> to launch `php artisan serve`.');
            $this->line('The builder is local-only by default; add auth middleware in <fg=cyan>config/craft-builder.php</> before exposing it.');

            return self::SUCCESS;
        }

        $process = new Process(
            [PHP_BINARY, 'artisan', 'serve', '--host='.$host, '--port='.$port],
            base_path(),
        );

        $process->setTimeout(null);

        if (Process::isTtySupported()) {
            $process->setTty(true);
        }

        $process->run(function (string $type, string $buffer): void {
            $this->output->write($buffer);
        });

        return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
    }
}
