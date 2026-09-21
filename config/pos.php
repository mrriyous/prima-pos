<?php

return [
    'installer' => [
        'admin_name' => env('POS_ADMIN_NAME', 'Administrator'),
        'admin_username' => env('POS_ADMIN_USERNAME', 'admin'),
        'admin_email' => env('POS_ADMIN_EMAIL'),
        'admin_password' => env('POS_ADMIN_PASSWORD'),
    ],
    'display_timezone_offset' => (int) env('POS_DISPLAY_TIMEZONE_OFFSET', 420),
];
