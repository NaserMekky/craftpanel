<?php

use CraftPanel\Builder\Http\Middleware\EnsureBuilderIsEnabled;
use CraftPanel\Builder\Livewire\Backups;
use CraftPanel\Builder\Livewire\ModuleEditor;
use CraftPanel\Builder\Livewire\Modules;
use CraftPanel\Builder\Livewire\ProjectSettings;
use CraftPanel\Builder\Livewire\Status;
use CraftPanel\Builder\Livewire\Templates;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureBuilderIsEnabled::class)->group(function (): void {
    // Font Awesome Free is bundled with the builder only — no CDN, no install
    // step, and no effect on the generated (dependency-free) panel.
    Route::get('/assets/{file}', static function (string $file) {
        $assets = [
            'css/all.min.css' => 'text/css',
            'css/fontawesome.min.css' => 'text/css',
            'webfonts/fa-brands-400.woff2' => 'font/woff2',
            'webfonts/fa-regular-400.woff2' => 'font/woff2',
            'webfonts/fa-solid-900.woff2' => 'font/woff2',
            'webfonts/fa-v4compatibility.woff2' => 'font/woff2',
            'js/builder-editor.js' => 'text/javascript',
        ];

        abort_unless(isset($assets[$file]), 404);

        $root = str_starts_with($file, 'js/')
            ? __DIR__.'/../resources'
            : __DIR__.'/../resources/fontawesome';

        return response()->file($root.DIRECTORY_SEPARATOR.$file, [
            'Content-Type' => $assets[$file],
            'Cache-Control' => 'public, max-age=86400',
        ]);
    })->where('file', '.*')->name('assets');

    Route::get('/', Modules::class)->name('modules');
    Route::get('/settings', ProjectSettings::class)->name('settings');
    Route::get('/status', Status::class)->name('status');
    Route::get('/backups', Backups::class)->name('backups');
    Route::get('/templates', Templates::class)->name('templates');
    Route::get('/modules/{name}', ModuleEditor::class)->name('modules.edit');
});
