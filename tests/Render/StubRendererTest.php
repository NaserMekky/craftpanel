<?php

use CraftPanel\Render\StubRenderer;

it('replaces placeholders with single-space separators', function () {
    $stub = $this->tempDir().'/stub.txt';

    file_put_contents($stub, 'Hello {{ name }}, you are {{ age }}.');

    expect((new StubRenderer)->render($stub, ['name' => 'Sara', 'age' => '30']))
        ->toBe("Hello Sara, you are 30.\n");
});

it('leaves unknown placeholders untouched', function () {
    $stub = $this->tempDir().'/stub.txt';

    file_put_contents($stub, '{{ known }} then {{ unknown }}');

    expect((new StubRenderer)->render($stub, ['known' => 'x']))
        ->toBe("x then {{ unknown }}\n");
});

it('passes blade echo braces through when the value embeds them', function () {
    $stub = $this->tempDir().'/stub.txt';

    file_put_contents($stub, '<span>{{ label }}</span>');

    expect((new StubRenderer)->render($stub, ['label' => "{{ __('craft/projects.title') }}"]))
        ->toBe("<span>{{ __('craft/projects.title') }}</span>\n");
});

it('replaces nested placeholder patterns used by relation sub-stubs', function () {
    $stub = $this->tempDir().'/stub.txt';

    file_put_contents($stub, '{{ optionVariable }} => {{ {{ optionVariable }}->id }}');

    expect((new StubRenderer)->render($stub, ['optionVariable' => '$client']))
        ->toBe('$client => {{ $client->id }}'."\n");
});

it('normalises leftover whitespace from empty placeholders', function () {
    $stub = $this->tempDir().'/stub.txt';

    file_put_contents($stub, "line one\n{{ optional }}\n\n\n\nline two   \n\tindented\n");

    $rendered = (new StubRenderer)->render($stub, ['optional' => '']);

    expect($rendered)->toBe("line one\n\nline two\n\tindented\n");
});

it('throws when the stub file does not exist', function () {
    (new StubRenderer)->render($this->tempDir().'/missing.stub', []);
})->throws(RuntimeException::class, 'does not exist');

it('trims renderSub output for concatenation', function () {
    $stub = $this->tempDir().'/stub.txt';

    file_put_contents($stub, "    <div>{{ value }}</div>\n");

    expect((new StubRenderer)->renderSub($stub, ['value' => 'x']))
        ->toBe('<div>x</div>');
});
