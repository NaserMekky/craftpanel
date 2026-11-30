<?php

namespace CraftPanel\Builder\Livewire;

use CraftPanel\Audit\AuditLog;
use CraftPanel\Manifest\ManifestStore;
use CraftPanel\Support\TextDiff;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

/**
 * Local .bak inspector and restore screen for generated files.
 *
 * Only files still tracked in the manifest are considered, and every path is
 * canonicalised and checked against the project base before it is read or
 * written. This is a convenience wrapper around the same terminal-level
 * operation: restore replaces the current file and deletes the backup.
 */
#[Layout('craft-builder::layout')]
final class Backups extends Component
{
    /** @var list<array{path: string, size: int, modified: int, missing: bool}> */
    public array $backups = [];

    /** @var array{path: string, old: string, new: string, diff: string}|null */
    public ?array $preview = null;

    public string $flash = '';

    public string $error = '';

    public function mount(ManifestStore $manifest): void
    {
        $this->load($manifest);
    }

    public function refresh(ManifestStore $manifest): void
    {
        $this->load($manifest);
    }

    public function preview(string $path, ManifestStore $manifest): void
    {
        $this->flash = '';
        $this->error = '';

        $resolved = $this->resolveBackup($manifest, $path);

        if ($resolved === null) {
            $this->preview = null;
            $this->error = 'That backup was not found in the manifest or is outside the project.';

            return;
        }

        [$relative, $backup, $target] = $resolved;

        $old = @file_get_contents($backup);
        $new = '';

        if ($target !== null && is_file($target)) {
            $current = @file_get_contents($target);

            if ($current !== false) {
                $new = $current;
            }
        }

        if ($old === false) {
            $this->preview = null;
            $this->error = "Could not read {$relative}.bak.";

            return;
        }

        $this->preview = [
            'path' => $relative,
            'old' => $old,
            'new' => $new,
            'diff' => TextDiff::unified(
                $old,
                $new,
                $relative.'.bak (backup)',
                $relative.($target === null ? ' (missing)' : ' (current)'),
            ),
        ];
    }

    public function restore(string $path, ManifestStore $manifest): void
    {
        $this->flash = '';
        $this->error = '';

        $resolved = $this->resolveBackup($manifest, $path);
        $path = str_replace('\\', '/', trim($path));

        if ($resolved === null) {
            $this->error = 'That backup was not found in the manifest or is outside the project.';

            return;
        }

        [$relative, $backup] = $resolved;
        $target = base_path($relative);

        if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true)) {
            $this->error = "Could not create the directory for {$relative}.";

            return;
        }

        if (! @copy($backup, $target)) {
            $this->error = "Could not restore {$relative} from its backup.";

            return;
        }

        @unlink($backup);

        $message = "Restored {$relative} from its .bak backup. The backup was removed.";

        $this->flash = $message;
        session()->flash('craft-builder.flash', $message);

        // The audit package is optional: this screen works on a core-only
        // install as well as a full CraftPanel setup. Calling the recorder on
        // an instance works for an instance method and for a static method.
        if (class_exists(AuditLog::class)) {
            try {
                (new AuditLog)->record('backup.restore', $path);
            } catch (Throwable) {
                // A failed audit write must not undo a completed restore.
            }
        }

        $this->preview = null;
        $this->load($manifest);
    }

    public function render(): View
    {
        return view('craft-builder::backups', [
            'backups' => $this->backups,
            'preview' => $this->preview,
        ]);
    }

    private function load(ManifestStore $manifest): void
    {
        $this->backups = [];
        $this->preview = null;
        $this->error = '';

        try {
            $files = $manifest->read()['files'];
        } catch (Throwable $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        foreach (array_keys($files) as $path) {
            $resolved = $this->resolveBackup($manifest, strval($path));

            if ($resolved === null) {
                continue;
            }

            [$relative, $backup, $target] = $resolved;

            $this->backups[] = [
                'path' => $relative,
                'size' => (int) (filesize($backup) ?: 0),
                'modified' => (int) (filemtime($backup) ?: 0),
                'missing' => $target === null,
            ];
        }

        usort($this->backups, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
    }

    /**
     * Resolve a manifest path to an in-project .bak file.
     *
     * @return array{0: string, 1: string, 2: string|null}|null path, backup, current file
     */
    private function resolveBackup(ManifestStore $manifest, string $path): ?array
    {
        $path = str_replace('\\', '/', trim($path));

        if ($path === ''
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z]:/', $path) === 1
            || str_contains($path, "\0")
            || preg_match('/(^|\/)\.{1,2}(\/|$)/', $path) === 1
            || preg_match('/^[A-Za-z0-9_.\-\/]+$/', $path) !== 1) {
            return null;
        }

        $files = $manifest->read()['files'];

        if (! array_key_exists($path, $files)) {
            return null;
        }

        $root = realpath(base_path());

        if ($root === false) {
            return null;
        }

        $backupLink = base_path($path.'.bak');
        $backup = realpath($backupLink);

        if ($backup === false || is_link($backupLink) || ! is_file($backup) || ! self::inside($root, $backup)) {
            return null;
        }

        $targetLink = base_path($path);
        $target = realpath($targetLink);

        if ($target !== false && (! is_file($target) || ! self::inside($root, $target))) {
            return null;
        }

        if ($target === false) {
            if (is_link($targetLink)) {
                return null;
            }

            $parent = realpath(dirname($targetLink));

            // Rollback leaves the current file absent but keeps the .bak.
            if ($parent === false || ! self::inside($root, $parent)) {
                return null;
            }
        }

        return [$path, $backup, $target === false ? null : $target];
    }

    private static function inside(string $root, string $candidate): bool
    {
        $root = rtrim(str_replace('\\', '/', $root), '/');
        $candidate = str_replace('\\', '/', $candidate);

        return $candidate === $root || str_starts_with($candidate, $root.'/');
    }
}
