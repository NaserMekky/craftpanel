<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PRO license
    |--------------------------------------------------------------------------
    |
    | Keys are verified offline with the bundled Ed25519 public key: nothing is
    | sent over the network. Set the key through the environment, or activate it
    | once with `php artisan craft:license --key=...` (stored in the file below).
    |
    | `enforce` is false during the alpha: expired or missing keys warn instead
    | of blocking generation. Set CRAFTPANEL_PRO_LICENSE_ENFORCE=true for strict
    | behaviour. A license that expired less than `grace_days` ago keeps working
    | in both modes.
    |
    */

    'license' => [
        'key' => env('CRAFTPANEL_PRO_LICENSE_KEY'),

        'path' => env('CRAFTPANEL_PRO_LICENSE_FILE', storage_path('craftpanel/license.key')),

        'public_key' => env(
            'CRAFTPANEL_PRO_LICENSE_PUBLIC_KEY',
            '8cWs7pLgtN+pfNTPa9gGE6xxsnOdA38CRDCPwxhgHoc=',
        ),

        'grace_days' => (int) env('CRAFTPANEL_PRO_LICENSE_GRACE_DAYS', 14),

        'enforce' => env('CRAFTPANEL_PRO_LICENSE_ENFORCE', false),
    ],

];
