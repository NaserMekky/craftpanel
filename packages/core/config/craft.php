<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CraftPanel paths (relative to the application base path)
    |--------------------------------------------------------------------------
    | Blueprints are plain YAML files stored in git — they are the single
    | source of truth for everything CraftPanel generates.
    */

    'paths' => [
        'blueprint' => 'craft.yaml',
        'modules' => 'craft/modules',
        'manifest' => '.craft/manifest.json',
    ],

    'default_stack' => 'livewire',
    'default_theme' => 'asil',
];
