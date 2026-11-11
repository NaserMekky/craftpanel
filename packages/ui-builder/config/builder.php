<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enable the builder
    |--------------------------------------------------------------------------
    | The builder writes blueprint files on disk, so it is a development tool.
    | `null` means "enabled in the local environment only". Set the env var to
    | true/false to override that.
    */

    'enabled' => env('CRAFT_BUILDER_ENABLED'),

    /*
    |--------------------------------------------------------------------------
    | URL prefix
    |--------------------------------------------------------------------------
    */

    'path' => env('CRAFT_BUILDER_PATH', 'craft-builder'),

    /*
    |--------------------------------------------------------------------------
    | Middleware
    |--------------------------------------------------------------------------
    | The builder uses the `web` middleware group for sessions + CSRF. Add your
    | own auth middleware here when the app is reachable from a network.
    */

    'middleware' => ['web'],

];
