<?php

return [
    'batch' => 6,
    'security' => [
        'login_per_identity_per_minute' => (int) env('LOGIN_PER_IDENTITY_PER_MINUTE', 5),
        'login_per_ip_per_minute' => (int) env('LOGIN_PER_IP_PER_MINUTE', 300),
    ],
    'api' => [
        'default_per_page' => 20,
        'max_per_page' => 100,
        'rate_per_minute' => (int) env('API_RATE_PER_MINUTE', 60),
    ],
    'display_timezone' => env('EXAM_DISPLAY_TIMEZONE', 'Africa/Addis_Ababa'),
    // Academic timing and grade thresholds are configured by authorized university staff.
];
