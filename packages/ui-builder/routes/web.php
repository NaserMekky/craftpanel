<?php

use CraftPanel\Builder\Http\Middleware\EnsureBuilderIsEnabled;
use CraftPanel\Builder\Livewire\ModuleEditor;
use CraftPanel\Builder\Livewire\Modules;
use CraftPanel\Builder\Livewire\ProjectSettings;
use Illuminate\Support\Facades\Route;

Route::middleware(EnsureBuilderIsEnabled::class)->group(function (): void {
    Route::get('/', Modules::class)->name('modules');
    Route::get('/settings', ProjectSettings::class)->name('settings');
    Route::get('/modules/{name}', ModuleEditor::class)->name('modules.edit');
});
