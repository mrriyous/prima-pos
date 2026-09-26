<?php

return [

    'installer' => [
        'admin_name' => env('POS_ADMIN_NAME', 'Administrator'),
        'admin_username' => env('POS_ADMIN_USERNAME', 'admin'),
        'admin_email' => env('POS_ADMIN_EMAIL'),
        'admin_password' => env('POS_ADMIN_PASSWORD'),
    ],

    'display_timezone_offset' => (int) env('POS_DISPLAY_TIMEZONE_OFFSET', 420),

    /*
    |--------------------------------------------------------------------------
    | Active PosMachine seat ceiling
    |--------------------------------------------------------------------------
    |
    | Soft product limit for self-host packages. Raise after the client pays
    | for additional machines. Not a cryptographic license.
    |
    */
    'max_active_pos_machines' => max(1, (int) env('POS_MAX_ACTIVE_MACHINES', 2)),

    'device_token_lifetime_days' => max(1, (int) env('POS_DEVICE_TOKEN_LIFETIME_DAYS', 90)),

];
