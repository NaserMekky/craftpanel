<?php

namespace CraftPanel\Builder\Livewire;

use CraftPanel\Builder\Blueprint\BlueprintRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\Yaml\Yaml;

/**
 * Local, file-backed template gallery. The templates are plain module
 * blueprints shipped with the builder — there are no remote fetches.
 */
#[Layout('craft-builder::layout')]
class Templates extends Component
{
    public string $flash = '';

    /**
     * Human-readable labels for the bundled blueprints. The YAML files stay
     * valid module blueprints, so gallery metadata lives here instead of in
     * an unknown top-level key that the Validator would reject.
     *
     * @var array<string, array{title: string, description: string}>
     */
    private const CATALOG = [
        'crud' => [
            'title' => 'General CRUD',
            'description' => 'A starter record with name, enum status, quantity and notes fields.',
        ],
        'blog' => [
            'title' => 'Blog post',
            'description' => 'Title, slug, excerpt, rich body, publish status and publish date.',
        ],
        'inventory' => [
            'title' => 'Inventory item',
            'description' => 'SKU, category, stock, unit cost and archived flag with soft deletes.',
        ],
    ];

    /**
     * Import a bundled blueprint into craft/modules/{name}.yaml.
     */
    public function use(string $slug, BlueprintRepository $repository): void
    {
        $this->flash = '';

        $slug = strtolower(trim($slug));

        if (! isset(self::CATALOG[$slug])) {
            $this->flash = "Unknown template [{$slug}].";

            return;
        }

        $path = $this->templatePath($slug);

        if (! is_file($path)) {
            $this->flash = "The template file for [{$slug}] is missing.";

            return;
        }

        try {
            $raw = Yaml::parseFile($path);
        } catch (\Throwable $exception) {
            $this->flash = "The template [{$slug}] could not be parsed: ".$exception->getMessage();

            return;
        }

        if (! is_array($raw) || ! is_string($raw['module'] ?? null)) {
            $this->flash = "The template [{$slug}] is not a module blueprint.";

            return;
        }

        $name = Str::studly($raw['module']);

        if (preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            $this->flash = "The template [{$slug}] has an invalid module name.";

            return;
        }

        $target = $repository->modulesPath().DIRECTORY_SEPARATOR.Str::snake($name).'.yaml';

        // Refuse to overwrite an existing blueprint, whether it lives at the
        // expected path or under a different file name.
        if ($repository->module($name) !== null || is_file($target)) {
            $this->flash = "A blueprint for [{$name}] already exists — choose another template or rename the module first.";

            return;
        }

        try {
            $file = $repository->saveModule($raw);
        } catch (\Throwable $exception) {
            $this->flash = "The template [{$slug}] could not be imported: ".$exception->getMessage();

            return;
        }

        $message = "Used the {$name} template — wrote {$this->relative($file)}.";

        $this->flash = $message;
        session()->flash('craft-builder.flash', $message);
    }

    public function render(): View
    {
        return view('craft-builder::templates', [
            'templates' => $this->templates(),
        ]);
    }

    /**
     * @return list<array{slug: string, title: string, description: string, module: string, writes: string, fields: list<array{name: string, type: string}>, preview: string}>
     */
    protected function templates(): array
    {
        $templates = [];

        foreach (self::CATALOG as $slug => $metadata) {
            $path = $this->templatePath($slug);

            if (! is_file($path)) {
                continue;
            }

            try {
                $raw = Yaml::parseFile($path);
            } catch (\Throwable) {
                continue;
            }

            if (! is_array($raw) || ! is_string($raw['module'] ?? null)) {
                continue;
            }

            $module = Str::studly($raw['module']);
            $fields = [];

            foreach ((array) ($raw['fields'] ?? []) as $field) {
                if (! is_array($field) || trim(strval($field['name'] ?? '')) === '') {
                    continue;
                }

                $fields[] = [
                    'name' => strval($field['name']),
                    'type' => strval($field['type'] ?? 'string'),
                ];
            }

            $preview = (string) file_get_contents($path);

            $templates[] = [
                'slug' => $slug,
                'title' => $metadata['title'],
                'description' => $metadata['description'],
                'module' => $module,
                'writes' => 'craft/modules/'.Str::snake($module).'.yaml',
                'fields' => $fields,
                'preview' => mb_strlen($preview) > 700 ? mb_substr($preview, 0, 700)."\n# …" : $preview,
            ];
        }

        return $templates;
    }

    protected function templatePath(string $slug): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'resources'
            .DIRECTORY_SEPARATOR.'templates'.DIRECTORY_SEPARATOR.$slug.'.yaml';
    }

    protected function relative(string $path): string
    {
        return str_replace(base_path().DIRECTORY_SEPARATOR, '', $path);
    }
}
