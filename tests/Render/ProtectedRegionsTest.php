<?php

use CraftPanel\Render\ProtectedRegions;

it('extracts named regions', function () {
    $regions = ProtectedRegions::extract(<<<'PHP'
    before
    // @craft:custom start
    first secret
    // @craft:custom end
    middle
    // @craft:relations start
    generated relation
    // @craft:relations end
    PHP);

    expect($regions)->toHaveKeys(['custom', 'relations'])
        ->and($regions['custom'])->toBe(["\nfirst secret\n// "])
        ->and($regions['relations'])->toBe(["\ngenerated relation\n// "]);
});

it('extracts multiple blocks of the same region', function () {
    $regions = ProtectedRegions::extract(<<<'PHP'
    // @craft:custom start
    one
    // @craft:custom end
    // @craft:custom start
    two
    // @craft:custom end
    PHP);

    expect($regions['custom'])->toHaveCount(2);
});

it('splices preserved custom blocks back into regenerated output', function () {
    $existing = <<<'PHP'
    class Foo
    {
        // @craft:custom start
        public function treasure(): string
        {
            return 'keep me';
        }
        // @craft:custom end
    }
    PHP;

    $rendered = <<<'PHP'
    class Foo
    {
        // @craft:custom start
        // Anything you write between these markers survives.
        // @craft:custom end
    }
    PHP;

    $merged = ProtectedRegions::merge($rendered, $existing);

    expect($merged)->toContain('public function treasure(): string')
        ->and($merged)->toContain("return 'keep me';")
        ->and($merged)->not->toContain('Anything you write between these markers survives');
});

it('appends homeless preserved blocks instead of dropping them', function () {
    $existing = <<<'PHP'
    // @craft:custom start
    first
    // @craft:custom end
    // @craft:custom start
    second
    // @craft:custom end
    PHP;

    $rendered = <<<'PHP'
    // @craft:custom start
    (empty)
    // @craft:custom end
    PHP;

    $merged = ProtectedRegions::merge($rendered, $existing);

    expect($merged)->toContain('first')
        ->and($merged)->toContain('second')
        ->and(substr_count($merged, '@craft:custom start'))->toBe(2);
});

it('does not preserve non-custom regions such as relations', function () {
    $existing = <<<'PHP'
    // @craft:relations start
    hand-written relation
    // @craft:relations end
    PHP;

    $rendered = <<<'PHP'
    // @craft:relations start
    freshly generated
    // @craft:relations end
    PHP;

    $merged = ProtectedRegions::merge($rendered, $existing);

    expect($merged)->toContain('freshly generated')
        ->and($merged)->not->toContain('hand-written relation');
});
