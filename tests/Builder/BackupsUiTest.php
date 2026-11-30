<?php

use CraftPanel\Builder\Livewire\Backups;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Support\TextDiff;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    config(['craft.builder.enabled' => true]);
});

function install_craft_backup_fixture(string $relative = 'app/Models/Project.php'): array
{
    config(['craft.paths.manifest' => '.craft/backups-ui/manifest.json']);
    app()->forgetInstance(ManifestStore::class);

    /** @var ManifestStore $manifest */
    $manifest = app(ManifestStore::class);

    $target = base_path($relative);
    $backup = $target.'.bak';

    @mkdir(dirname($target), 0777, true);
    file_put_contents($target, "<?php\n\n// current version\n");
    file_put_contents($backup, "<?php\n\n// before version\n");

    $manifest->write('livewire', 'asil', [
        $relative => [
            'class' => 'generated',
            'hash' => ManifestStore::hashContent((string) file_get_contents($target)),
            'module' => 'project',
        ],
    ]);

    return [$relative, $target, $backup, $manifest];
}

afterEach(function () {
    foreach ([
        'app/Models/Project.php',
        'app/Models/Project.php.bak',
        'app/Models/Untracked.php.bak',
        'app/Linked.php',
        'app/Linked.php.bak',
    ] as $relative) {
        @unlink(base_path($relative));
    }

    @unlink(base_path('../craftpanel-traversal.php.bak'));
    @unlink(base_path('../craftpanel-traversal.php'));

    File::deleteDirectory(base_path('.craft/backups-ui'));
    @unlink(base_path('.craft/audit.log'));

    @rmdir(base_path('app/Models'));
    @rmdir(base_path('app'));

    app()->forgetInstance(ManifestStore::class);
});

it('normalises CRLF and trailing newlines before comparing files', function () {
    expect(TextDiff::unified("alpha\r\nbeta\r\n", "alpha\nbeta\n"))
        ->toBe("--- before\n+++ after\n");
});

it('renders the local backups screen from the builder route', function () {
    install_craft_backup_fixture();

    $this->get(route('craft-builder.backups'))
        ->assertOk()
        ->assertSee('Local backups')
        ->assertSee('app/Models/Project.php', false)
        ->assertSee('Preview')
        ->assertSee('Restore')
        ->assertSee('Terminal-equivalent');
});

it('lists only tracked generated files that have a .bak', function () {
    [$relative] = install_craft_backup_fixture();

    file_put_contents(base_path('app/Models/Untracked.php.bak'), '<?php // untracked');

    Livewire::test(Backups::class)
        ->assertSet('backups', fn (array $backups): bool => count($backups) === 1
            && $backups[0]['path'] === $relative
            && $backups[0]['size'] > 0
            && $backups[0]['missing'] === false)
        ->assertSee('app/Models/Project.php', false)
        ->assertDontSee('Untracked.php.bak');
});

it('previews a unified diff between the backup and the current file', function () {
    [$relative] = install_craft_backup_fixture();

    Livewire::test(Backups::class)
        ->call('preview', $relative)
        ->assertSet('preview.path', $relative)
        ->assertSet('preview.old', fn (string $old): bool => str_contains($old, '// before version'))
        ->assertSet('preview.new', fn (string $new): bool => str_contains($new, '// current version'))
        ->assertSet('preview.diff', fn (string $diff): bool => str_contains($diff, '--- '.$relative.'.bak (backup)')
            && str_contains($diff, '+++ '.$relative.' (current)')
            && str_contains($diff, '-// before version')
            && str_contains($diff, '+// current version'))
        ->assertSee('cb-line del', false)
        ->assertSee('cb-line add', false)
        ->assertHasNoErrors();
});

it('restores the backup, removes the .bak and refreshes the list', function () {
    [$relative, $target, $backup] = install_craft_backup_fixture();

    Livewire::test(Backups::class)
        ->call('preview', $relative)
        ->call('restore', $relative)
        ->assertSet('backups', [])
        ->assertSet('preview', null)
        ->assertSet('flash', fn (string $flash): bool => str_contains($flash, 'Restored '.$relative))
        ->assertSee('The backup was removed.');

    expect(file_get_contents($target))
        ->toContain('// before version')
        ->not->toContain('// current version')
        ->and(is_file($backup))->toBeFalse();
});

it('refuses backups outside the project base path', function () {
    [$relative] = install_craft_backup_fixture();

    $outside = base_path('../craftpanel-traversal.php');
    file_put_contents($outside.'.bak', '<?php // outside the project');

    $manifest = app(ManifestStore::class);
    $manifestData = $manifest->read();
    $manifestData['files']['../craftpanel-traversal.php'] = [
        'class' => 'generated',
        'hash' => 'outside',
        'module' => null,
    ];
    $manifest->write($manifestData['stack'], $manifestData['theme'], $manifestData['files']);

    Livewire::test(Backups::class)
        ->assertSet('backups', fn (array $backups): bool => count($backups) === 1
            && $backups[0]['path'] === $relative)
        ->call('preview', '../craftpanel-traversal.php')
        ->assertSet('preview', fn ($preview): bool => $preview === null)
        ->assertSet('error', fn (string $error): bool => $error !== '')
        ->call('restore', '../craftpanel-traversal.php')
        ->assertSet('backups', fn (array $backups): bool => count($backups) === 1);

    expect(is_file($outside.'.bak'))->toBeTrue()
        ->and(is_file($outside))->toBeFalse();
});

it('refuses a backup symlink that resolves outside the project', function () {
    install_craft_backup_fixture();

    $outside = base_path('../craftpanel-traversal.php.bak');
    file_put_contents($outside, '<?php // outside the project');

    @symlink($outside, base_path('app/Linked.php.bak'));

    $manifest = app(ManifestStore::class);
    $manifestData = $manifest->read();
    $manifestData['files']['app/Linked.php'] = [
        'class' => 'generated',
        'hash' => 'linked',
        'module' => null,
    ];
    $manifest->write($manifestData['stack'], $manifestData['theme'], $manifestData['files']);

    Livewire::test(Backups::class)
        ->assertSet('backups', fn (array $backups): bool => count($backups) === 1)
        ->call('restore', 'app/Linked.php')
        ->assertSet('error', fn (string $error): bool => str_contains($error, 'outside the project'));

    expect(is_file($outside))->toBeTrue()
        ->and(is_file(base_path('app/Linked.php')))->toBeFalse();
});
