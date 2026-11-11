<?php

namespace CraftPanel\Commands;

use Illuminate\Support\Str;

final class CraftMakeCommand extends CraftCommand
{
    protected $signature = 'craft:make
        {module : StudlyCase singular module name, e.g. Project}
        {--fields= : Comma-separated quick fields, e.g. "name:string, price:currency"}';

    protected $description = 'Create a blueprint for a new module, then generate it';

    public function handle(): int
    {
        $module = Str::studly($this->argument('module'));

        if (! preg_match('/^[A-Z][A-Za-z0-9]*$/', $module)) {
            $this->components->error("[{$module}] is not a valid StudlyCase module name.");

            return self::FAILURE;
        }

        $paths = $this->craftPaths();

        $modulesDir = base_path($paths['modules']);
        $file = $modulesDir.DIRECTORY_SEPARATOR.Str::snake($module).'.yaml';

        if (is_file($file)) {
            $this->components->error("Blueprint for [{$module}] already exists: {$file}");

            return self::FAILURE;
        }

        if (! is_dir($modulesDir)) {
            mkdir($modulesDir, 0755, true);
        }

        $lines = [
            'schema: 1',
            'module: '.$module,
            'softDeletes: false',
            'permissions: [view, create, update, delete]',
            'fields:',
        ];

        $quick = $this->option('fields');

        if ($quick !== null) {
            foreach (array_filter(array_map('trim', explode(',', $quick))) as $definition) {
                [$name, $type] = array_pad(explode(':', $definition), 2, 'string');

                // `enum?options=draft|done` — options use `|` so they survive
                // the comma-separated quick-field syntax.
                $options = null;

                if (str_contains($type, '?options=')) {
                    [$type, $rawOptions] = explode('?options=', $type, 2);
                    $options = implode(', ', array_map('trim', explode('|', $rawOptions)));
                }

                $entry = '  - {name: '.Str::snake(trim($name)).', type: '.trim($type).', rules: [required]';

                if ($options !== null) {
                    $entry .= ', options: ['.$options.']';
                }

                $lines[] = $entry.', list: {searchable: true, sortable: true}}';
            }
        } else {
            $lines[] = '  - {name: name, type: string, rules: [required, max:255], list: {searchable: true, sortable: true}}';
        }

        file_put_contents($file, implode("\n", $lines)."\n");

        $this->info("✔ Blueprint created: {$file}");

        $status = $this->call('craft:generate', ['module' => $module]);

        return $status === self::SUCCESS ? self::SUCCESS : self::FAILURE;
    }
}
