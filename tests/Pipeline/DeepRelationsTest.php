<?php

use CraftPanel\Blueprint\BlueprintLoader;
use CraftPanel\Blueprint\Validator;
use CraftPanel\Definitions\ModuleDefinition;
use CraftPanel\Definitions\ProjectConfig;
use CraftPanel\Fields\FieldRegistry;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Pipeline\Generator;
use CraftPanel\Render\StubRenderer;
use CraftPanel\Resolve\Resolver;
use CraftPanel\Support\StackRegistry;

/**
 * Fine-grained relation keys (columns, pivot tables, morph types) and nested
 * eager-load paths, generated across the API, Blade and Livewire stacks.
 */
beforeEach(function () {
    $this->base = $this->tempDir('/deep-relations-blueprints');

    @mkdir($this->base.'/craft/modules', 0777, true);

    file_put_contents($this->base.'/craft.yaml', <<<'YAML'
name: Deep Relations
stack: livewire
theme: asil
locales: [en]
default_locale: en
YAML);

    $modules = [
        'Country' => <<<'YAML'
module: Country
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: hasMany, related: Client, foreign_key: country_uuid, local_key: uuid}
YAML,
        'Client' => <<<'YAML'
module: Client
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: belongsTo, related: Country, foreign_key: country_uuid, owner_key: uuid, with: [country.clients]}
  - {type: hasMany, related: Project, foreign_key: client_uuid, local_key: code}
  - {type: hasOne, related: Profile, foreign_key: client_uuid, local_key: code}
  - {type: hasManyThrough, related: Task, through: Project, first_key: client_uuid, second_key: project_uuid}
  - {type: hasOneThrough, related: Task, through: Project, first_key: client_uuid, second_key: project_uuid}
YAML,
        'Profile' => <<<'YAML'
module: Profile
fields:
  - {name: bio, type: text}
YAML,
        'Project' => <<<'YAML'
module: Project
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: belongsTo, related: Client, foreign_key: client_uuid, owner_key: code}
  - {type: hasMany, related: Task, foreign_key: project_uuid, local_key: code}
  - {type: belongsToMany, related: Tag, pivot_table: project_tags_v2, with: tags.media}
YAML,
        'Task' => <<<'YAML'
module: Task
fields:
  - {name: title, type: string, rules: [required]}
relations:
  - {type: belongsTo, related: Project, foreign_key: project_uuid, owner_key: code}
YAML,
        'Tag' => <<<'YAML'
module: Tag
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: morphedByMany, related: Post, name: taggable, pivot_table: taggables_v2}
YAML,
        'Post' => <<<'YAML'
module: Post
fields:
  - {name: title, type: string, rules: [required]}
relations:
  - {type: morphMany, related: Comment, name: commentable, morph_type: owner_type}
  - {type: morphOne, related: Image, name: imageable, morph_type: imageable_type}
  - {type: morphToMany, related: Tag, name: taggable, pivot_table: taggables_v2}
YAML,
        'Comment' => <<<'YAML'
module: Comment
fields:
  - {name: body, type: text}
relations:
  - {type: morphTo, name: commentable, morph_type: owner_type, with: [commentable.client]}
YAML,
        'Image' => <<<'YAML'
module: Image
fields:
  - {name: path, type: string}
relations:
  - {type: morphTo, name: imageable, morph_type: imageable_type}
YAML,
    ];

    foreach ($modules as $name => $yaml) {
        file_put_contents($this->base.'/craft/modules/'.strtolower($name).'.yaml', $yaml."\n");
    }

    $this->stacks = $this->app->make(StackRegistry::class);

    $this->generator = new Generator(
        new BlueprintLoader($this->base),
        new FieldRegistry,
        new Resolver(new FieldRegistry),
        $this->stacks,
        new StubRenderer,
    );

    [$this->config, $this->modules] = $this->generator->load();

    $this->outputDir = $this->tempDir('/deep-relations-app');
    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    deep_generate();
});

/**
 * Generate the panel with the given stack.
 */
function deep_generate(string $stack = 'livewire'): void
{
    $test = test();

    $plan = $test->generator->plan($test->config, $test->modules, null, $test->manifest);

    $test->generator->execute($test->outputDir, $test->stacks->get($stack), $plan, $test->manifest);
}

/**
 * Contents of a generated file.
 */
function deep_file(string $path, ?string $dir = null): string
{
    $full = ($dir ?? test()->outputDir).'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

/**
 * Contents of the generated migration whose name contains $needle.
 */
function deep_migration(string $needle, ?string $dir = null): string
{
    $matches = glob(($dir ?? test()->outputDir).'/database/migrations/*'.$needle.'*.php') ?: [];

    expect($matches)->toHaveCount(1);

    return (string) file_get_contents($matches[0]);
}

/**
 * @return array<string, string> relative path => hash
 */
function deep_snapshot(): array
{
    $files = [];
    $dir = test()->outputDir;

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $relative = str_replace($dir.'/', '', $file->getPathname());

        if (str_starts_with($relative, '.craft/')) {
            continue;
        }

        $files[$relative] = sha1_file($file->getPathname());
    }

    ksort($files);

    return $files;
}

it('accepts every new relation key in the validator', function () {
    $errors = (new Validator(new FieldRegistry))->validate($this->modules);

    expect(array_map('strval', $errors))->toBe([]);
});

it('rejects unknown and misplaced relation keys', function () {
    $validator = new Validator(new FieldRegistry);

    $unknown = ModuleDefinition::fromArray([
        'module' => 'Client',
        'fields' => [['name' => 'name', 'type' => 'string']],
        'relations' => [['type' => 'belongsTo', 'related' => 'Country', 'bogus_key' => true]],
    ], 'craft/modules/client.yaml');

    $errors = implode("\n", array_map('strval', $validator->validate(['Client' => $unknown] + $this->modules)));

    expect($errors)->toContain('unknown key [bogus_key]');

    $misplaced = ModuleDefinition::fromArray([
        'module' => 'Client',
        'fields' => [['name' => 'name', 'type' => 'string']],
        'relations' => [[
            'type' => 'hasMany',
            'related' => 'Project',
            'pivot_table' => 'nope',
            'morph_type' => 'nope',
            'first_key' => 'nope',
        ]],
    ], 'craft/modules/client.yaml');

    $errors = implode("\n", array_map('strval', $validator->validate(['Client' => $misplaced] + $this->modules)));

    expect($errors)
        ->toContain('key [pivot_table] is not supported on a hasMany relation')
        ->toContain('key [morph_type] is not supported on a hasMany relation')
        ->toContain('key [first_key] is not supported on a hasMany relation');
});

it('validates key values and dot-notation eager-load paths', function () {
    $validator = new Validator(new FieldRegistry);

    $module = ModuleDefinition::fromArray([
        'module' => 'Client',
        'fields' => [['name' => 'name', 'type' => 'string']],
        'relations' => [[
            'type' => 'belongsTo',
            'related' => 'Country',
            'foreign_key' => 'bad-key',
            'owner_key' => ['uuid'],
            'with' => ['country..clients'],
        ]],
    ], 'craft/modules/client.yaml');

    $errors = implode("\n", array_map('strval', $validator->validate(['Client' => $module] + $this->modules)));

    expect($errors)
        ->toContain('must be a valid column name')
        ->toContain('key [owner_key]')
        ->toContain('must be a non-empty string')
        ->toContain('must use dot notation');

    $nullable = ModuleDefinition::fromArray([
        'module' => 'Comment',
        'fields' => [['name' => 'body', 'type' => 'text']],
        'relations' => [['type' => 'morphTo', 'name' => 'commentable', 'morph_type' => null, 'with' => []]],
    ], 'craft/modules/comment.yaml');

    expect(array_map('strval', $validator->validate(['Comment' => $nullable] + $this->modules)))->toBe([]);
});

it('writes custom relation keys into the generated models', function () {
    expect(deep_file('app/Models/Client.php'))
        ->toContain("return \$this->belongsTo(Country::class, 'country_uuid', 'uuid');")
        ->toContain("return \$this->hasMany(Project::class, 'client_uuid', 'code');")
        ->toContain("return \$this->hasOne(Profile::class, 'client_uuid', 'code');")
        ->toContain("return \$this->hasManyThrough(Task::class, Project::class, 'client_uuid', 'project_uuid');")
        ->toContain("return \$this->hasOneThrough(Task::class, Project::class, 'client_uuid', 'project_uuid');");

    expect(deep_file('app/Models/Task.php'))
        ->toContain("return \$this->belongsTo(Project::class, 'project_uuid', 'code');");

    expect(deep_file('app/Models/Project.php'))
        ->toContain("return \$this->belongsToMany(Tag::class, 'project_tags_v2')");

    expect(deep_file('app/Models/Comment.php'))
        ->toContain("return \$this->morphTo('commentable', 'owner_type');");

    expect(deep_file('app/Models/Post.php'))
        ->toContain("return \$this->morphMany(Comment::class, 'commentable', 'owner_type');")
        ->toContain("return \$this->morphOne(Image::class, 'imageable', 'imageable_type');")
        ->toContain("return \$this->morphToMany(Tag::class, 'taggable', 'taggables_v2')");

    expect(deep_file('app/Models/Tag.php'))
        ->toContain("return \$this->morphedByMany(Post::class, 'taggable', 'taggables_v2');");
});

it('uses custom foreign and owner keys in migrations and pivot tables', function () {
    expect(deep_migration('create_clients_table'))
        ->toContain("\$table->foreignId('country_uuid')->constrained('countries', 'uuid');");

    expect(deep_migration('create_projects_table'))
        ->toContain("\$table->foreignId('client_uuid')->constrained('clients', 'code');");

    expect(deep_migration('create_comments_table'))
        ->toContain("\$table->string('owner_type')->nullable();")
        ->toContain("\$table->index(['owner_type', 'commentable_id']);");

    expect(deep_migration('create_project_tags_v2_table'))
        ->toContain("Schema::create('project_tags_v2'");

    expect(deep_migration('create_taggables_v2_table'))
        ->toContain("Schema::create('taggables_v2'");
});

it('eager-loads nested paths in API, Blade and Livewire queries', function () {
    $api = new ProjectConfig(
        name: $this->config->name,
        stack: 'api',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        reports: $this->config->reports,
        settings: $this->config->settings,
        activityLog: $this->config->activityLog,
        calendar: $this->config->calendar,
        impersonation: $this->config->impersonation,
    );

    $apiDir = $this->tempDir('/deep-relations-api');
    $apiManifest = new ManifestStore($apiDir.'/.craft/manifest.json');

    $plan = $this->generator->plan($api, $this->modules, null, $apiManifest);
    $this->generator->execute($apiDir, $this->stacks->get('api'), $plan, $apiManifest);

    expect(deep_file('app/Http/Controllers/Api/ClientController.php', $apiDir))
        ->toContain("'country.clients'")
        ->toContain("->with(['country', 'country.clients'])");

    expect(deep_file('app/Http/Controllers/Api/ProjectController.php', $apiDir))
        ->toContain("'tags.media'");

    expect(deep_file('app/Http/Controllers/Api/CommentController.php', $apiDir))
        ->toContain("'commentable.client'");

    expect(deep_file('app/Http/Resources/ClientResource.php', $apiDir))
        ->toContain("'country' => CountryResource::make(\$this->whenLoaded('country')),");

    $blade = new ProjectConfig(
        name: $this->config->name,
        stack: 'blade',
        theme: $this->config->theme,
        locales: $this->config->locales,
        defaultLocale: $this->config->defaultLocale,
        schema: $this->config->schema,
        reports: $this->config->reports,
        settings: $this->config->settings,
        activityLog: $this->config->activityLog,
        calendar: $this->config->calendar,
        impersonation: $this->config->impersonation,
    );

    $bladeDir = $this->tempDir('/deep-relations-blade');
    $bladeManifest = new ManifestStore($bladeDir.'/.craft/manifest.json');

    $bladePlan = $this->generator->plan($blade, $this->modules, null, $bladeManifest);
    $this->generator->execute($bladeDir, $this->stacks->get('blade'), $bladePlan, $bladeManifest);

    expect(deep_file('app/Http/Controllers/ProjectController.php', $bladeDir))
        ->toContain("'tags.media'")
        ->toContain("'client', 'tags', 'tags.media'");

    expect(deep_file('app/Livewire/Projects/Table.php'))
        ->toContain("'tags.media'");
});

it('regenerates identically', function () {
    $before = deep_snapshot();

    deep_generate();

    expect(deep_snapshot())->toBe($before)
        ->and($this->generator->execute(
            $this->outputDir,
            $this->stacks->get('livewire'),
            $this->generator->plan($this->config, $this->modules, null, $this->manifest),
            $this->manifest,
        )->conflicts)->toBe([]);
});

it('still validates the existing kitchen-sink blueprints', function () {
    [$config, $modules] = (new BlueprintLoader(dirname(__DIR__, 2).'/demo-app'))->load();

    expect((new Validator(new FieldRegistry))->validate($modules))->toBe([]);
});
