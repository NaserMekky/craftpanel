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
 * The full relation matrix: every relation type the blueprint spec supports,
 * including through and polymorphic many-to-many relations.
 */
beforeEach(function () {
    $this->base = $this->tempDir('/relations-blueprints');

    @mkdir($this->base.'/craft/modules', 0777, true);

    file_put_contents($this->base.'/craft.yaml', <<<'YAML'
name: Relations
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
YAML,
        'Client' => <<<'YAML'
module: Client
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: hasMany, related: Project}
  - {type: hasManyThrough, related: Task, through: Project}
  - {type: hasOneThrough, related: Task, through: Project}
YAML,
        'Project' => <<<'YAML'
module: Project
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: belongsTo, related: Client, display: name}
  - {type: morphMany, related: Comment, name: commentable}
  - {type: morphOne, related: Image, name: imageable}
  - {type: morphToMany, related: Tag, name: taggable, display: name, pivot: {fields: [{name: note, type: string, default: ''}]}}
YAML,
        'Task' => <<<'YAML'
module: Task
fields:
  - {name: title, type: string, rules: [required]}
relations:
  - {type: belongsTo, related: Project, nullable: true}
YAML,
        'Tag' => <<<'YAML'
module: Tag
fields:
  - {name: name, type: string, rules: [required]}
relations:
  - {type: morphedByMany, related: Project, name: taggable, display: name}
YAML,
        'Comment' => <<<'YAML'
module: Comment
fields:
  - {name: body, type: text}
relations:
  - {type: morphTo, name: commentable}
YAML,
        'Image' => <<<'YAML'
module: Image
fields:
  - {name: path, type: string}
relations:
  - {type: morphTo, name: imageable}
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

    $this->outputDir = $this->tempDir('/relations-app');

    $this->manifest = new ManifestStore($this->outputDir.'/.craft/manifest.json');

    $plan = $this->generator->plan($this->config, $this->modules, null, $this->manifest);

    $this->result = $this->generator->execute(
        $this->outputDir,
        $this->stacks->get('livewire'),
        $plan,
        $this->manifest,
    );
});

function relations_file(string $path): string
{
    $full = test()->outputDir.'/'.$path;

    expect(is_file($full))->toBeTrue("missing [{$path}]");

    return (string) file_get_contents($full);
}

it('accepts every relation type in the blueprint validator', function () {
    $errors = (new Validator(new FieldRegistry))->validate($this->modules);

    expect(array_map('strval', $errors))->toBe([]);
});

it('generates through relations on the model', function () {
    $model = relations_file('app/Models/Client.php');

    expect($model)
        ->toContain('use Illuminate\Database\Eloquent\Relations\HasMany;')
        ->toContain('use Illuminate\Database\Eloquent\Relations\HasManyThrough;')
        ->toContain('use Illuminate\Database\Eloquent\Relations\HasOneThrough;')
        ->toContain('public function projects(): HasMany')
        ->toContain('public function tasks(): HasManyThrough')
        ->toContain('return $this->hasManyThrough(Task::class, Project::class);')
        ->toContain('public function task(): HasOneThrough')
        ->toContain('return $this->hasOneThrough(Task::class, Project::class);');
});

it('generates morph one, morph many, morph to and morph to many', function () {
    $project = relations_file('app/Models/Project.php');

    expect($project)
        ->toContain('public function comments(): MorphMany')
        ->toContain("return \$this->morphMany(Comment::class, 'commentable');")
        ->toContain('public function image(): MorphOne')
        ->toContain("return \$this->morphOne(Image::class, 'imageable');")
        ->toContain('public function tags(): MorphToMany')
        ->toContain("return \$this->morphToMany(Tag::class, 'taggable')->withPivot(['note'])->withTimestamps();");

    $tag = relations_file('app/Models/Tag.php');

    expect($tag)
        ->toContain('public function projects(): MorphToMany')
        ->toContain("return \$this->morphedByMany(Project::class, 'taggable');");
});

it('renders reverse relation panels for through and polymorphic relations', function () {
    $client = relations_file('app/Livewire/Clients/Form.php');
    $clientView = relations_file('resources/views/livewire/clients/form.blade.php');
    $tagView = relations_file('resources/views/livewire/tags/form.blade.php');

    expect($client)
        ->toContain('$this->client->load([\'projects\', \'tasks\', \'task\']);');

    expect($clientView)
        ->toContain("route('craft.projects.index', \$item)")
        ->toContain("route('craft.tasks.index', \$item)");

    expect($tagView)
        ->toContain("route('craft.projects.index', \$item)");
});

it('writes the polymorphic pivot migration once', function () {
    $migrations = glob($this->outputDir.'/database/migrations/*_create_taggables_table.php') ?: [];

    expect($migrations)->toHaveCount(1);

    $migration = (string) file_get_contents($migrations[0]);

    expect($migration)
        ->toContain("\$table->morphs('taggable');")
        ->toContain("\$table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();")
        ->toContain("\$table->string('note')->default('');")
        ->toContain('$table->timestamps();');
});

it('generates nullable belongsTo columns and rules', function () {
    $migrations = glob($this->outputDir.'/database/migrations/*_create_tasks_table.php') ?: [];

    expect($migrations)->toHaveCount(1);

    $migration = (string) file_get_contents($migrations[0]);
    $form = relations_file('app/Livewire/Tasks/Form.php');

    expect($migration)
        ->toContain("\$table->foreignId('project_id')->nullable()->constrained('projects');")
        ->and($form)
        ->toContain("'project_id' => ['nullable', 'integer', 'exists:projects,id'],");
});

it('exposes the new relations in the API resource', function () {
    $config = new ProjectConfig(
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

    $dir = $this->tempDir('/relations-api');
    $manifest = new ManifestStore($dir.'/.craft/manifest.json');

    $plan = $this->generator->plan($config, $this->modules, null, $manifest);

    $this->generator->execute($dir, $this->stacks->get('api'), $plan, $manifest);

    $resource = (string) file_get_contents($dir.'/app/Http/Resources/ClientResource.php');

    expect($resource)
        ->toContain("'task' => TaskResource::make(\$this->whenLoaded('task')),")
        ->toContain("'tasks' => TaskResource::collection(\$this->whenLoaded('tasks')),");

    $project = (string) file_get_contents($dir.'/app/Http/Resources/ProjectResource.php');

    expect($project)
        ->toContain("'image' => ImageResource::make(\$this->whenLoaded('image')),")
        ->toContain("'comments' => CommentResource::collection(\$this->whenLoaded('comments')),")
        ->toContain("'tags' => TagResource::collection(\$this->whenLoaded('tags')),");
});

it('rejects a through relation that names an unknown module', function () {
    $modules = $this->modules;
    $client = $modules['Client'];

    $broken = ModuleDefinition::fromArray([
        'module' => 'Client',
        'fields' => [['name' => 'name', 'type' => 'string']],
        'relations' => [['type' => 'hasManyThrough', 'related' => 'Task', 'through' => 'Missing']],
    ], 'craft/modules/client.yaml');

    $errors = array_map(
        'strval',
        (new Validator(new FieldRegistry))->validate(['Client' => $broken] + $modules),
    );

    expect(implode("\n", $errors))->toContain('passes through [Missing]');
});
