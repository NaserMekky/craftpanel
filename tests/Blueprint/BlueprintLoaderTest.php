<?php

use CraftPanel\Blueprint\BlueprintException;
use CraftPanel\Blueprint\BlueprintLoader;
use Symfony\Component\Yaml\Yaml;

it('loads the project config and every module blueprint', function () {
    $dir = $this->blueprintRoot(
        ['locales' => ['en', 'ar'], 'default_locale' => 'en'],
        [
            'client.yaml' => $this->baseModule('Client'),
            'project.yaml' => $this->baseModule('Project'),
        ],
    );

    [$config, $modules] = (new BlueprintLoader($dir))->load();

    expect($config->name)->toBe('Test App')
        ->and($config->stack)->toBe('livewire')
        ->and($config->theme)->toBe('asil')
        ->and($config->locales)->toBe(['en', 'ar'])
        ->and($config->defaultLocale)->toBe('en')
        ->and($config->schema)->toBe(1)
        ->and(array_keys($modules))->toBe(['Client', 'Project'])
        ->and($modules['Client']->module)->toBe('Client')
        ->and($modules['Project']->fields[0]->name)->toBe('title');
});

it('throws a friendly error when craft.yaml is missing', function () {
    $dir = $this->tempDir();

    (new BlueprintLoader($dir))->load();
})->throws(BlueprintException::class, 'does not exist');

it('throws when the modules directory is missing', function () {
    $dir = $this->tempDir();

    $this->writeProjectConfig($dir);

    (new BlueprintLoader($dir))->load();
})->throws(BlueprintException::class, 'does not exist');

it('rejects duplicate module names across files', function () {
    $dir = $this->blueprintRoot([], [
        'a-client.yaml' => $this->baseModule('Client'),
        'b-client.yaml' => $this->baseModule('Client'),
    ]);

    (new BlueprintLoader($dir))->load();
})->throws(BlueprintException::class, 'duplicate module [Client]');

it('rejects YAML that is not a mapping', function () {
    $dir = $this->tempDir();

    $this->writeProjectConfig($dir);

    @mkdir($dir.'/craft/modules', 0777, true);

    file_put_contents($dir.'/craft/modules/broken.yaml', "- just\n- a\n- list\n");

    (new BlueprintLoader($dir))->load();
})->throws(BlueprintException::class, 'must contain a YAML mapping');

it('rejects a module blueprint without a module key', function () {
    $dir = $this->tempDir();

    $this->writeProjectConfig($dir);

    @mkdir($dir.'/craft/modules', 0777, true);

    file_put_contents($dir.'/craft/modules/broken.yaml', "schema: 1\nfields: []\n");

    (new BlueprintLoader($dir))->load();
})->throws(BlueprintException::class, "missing required key 'module'");

it('picks up .yml files when no .yaml files exist', function () {
    $dir = $this->tempDir();

    $this->writeProjectConfig($dir);

    $this->writeModule($dir, 'invoice.yml', $this->baseModule('Invoice'));

    [, $modules] = (new BlueprintLoader($dir))->load();

    expect(array_keys($modules))->toBe(['Invoice']);
});

it('allows a custom blueprint filename and modules directory', function () {
    $dir = $this->tempDir();

    mkdir($dir.'/definitions', 0777, true);
    file_put_contents($dir.'/definitions/invoice.yaml', Yaml::dump($this->baseModule('Invoice')));
    file_put_contents($dir.'/panel.yaml', Yaml::dump([
        'schema' => 1,
        'project' => ['name' => 'Custom', 'stack' => 'livewire'],
    ]));

    [$config, $modules] = (new BlueprintLoader($dir, 'panel.yaml', 'definitions'))->load();

    expect($config->name)->toBe('Custom')
        ->and(array_keys($modules))->toBe(['Invoice']);
});
