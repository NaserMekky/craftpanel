<?php

namespace CraftPanel\Commands;

use Illuminate\Support\Str;

final class CraftRollbackCommand extends CraftCommand
{
    protected $signature = 'craft:rollback {module : Module to roll back}';

    protected $description = 'Delete generated files for a module (keeps a .bak of each)';

    public function handle(): int
    {
        // Manifest tags are `strtolower(StudlyName)`, not snake_case, so
        // multi-word modules such as BlogPost must match "blogpost".
        $module = Str::lower(Str::studly(strval($this->argument('module'))));

        $manifest = $this->manifestStore()->read();

        $removed = 0;

        foreach ($manifest['files'] as $path => $entry) {
            if (($entry['module'] ?? null) !== $module) {
                continue;
            }

            $target = base_path($path);

            if (is_file($target)) {
                copy($target, $target.'.bak');
                unlink($target);
                $removed++;
                $this->line("✂ removed {$path} (backup: {$path}.bak)");
            }

            unset($manifest['files'][$path]);
        }

        if ($removed === 0) {
            $this->warn("No generated files found for module [{$module}] in the manifest.");

            return self::SUCCESS;
        }

        $this->manifestStore()->write(
            $manifest['stack'],
            $manifest['theme'],
            $manifest['files'],
        );

        $this->info("✔ Rolled back {$removed} files. Use craft:schema --drop-only to drop its tables, or craft:delete-module for a full cleanup.");

        return self::SUCCESS;
    }
}
