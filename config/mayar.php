<?php

return [
    'api_key' => env('MAYAR_API_KEY'),
    'base_url' => rtrim((string) env('MAYAR_BASE_URL', 'https://api.mayar.id/hl/v2'), '/'),
    'webhook_token' => env('MAYAR_WEBHOOK_TOKEN'),
    'link_ttl_hours' => (int) env('MAYAR_LINK_TTL_HOURS', 24),
];
