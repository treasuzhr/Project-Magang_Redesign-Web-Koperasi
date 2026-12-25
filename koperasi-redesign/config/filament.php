<?php

$key = env('VITE_REVERB_APP_KEY');
$port = (int) env('VITE_REVERB_PORT', 8080);

return [
    // TODO: Confirm BJB requirements and approved wording before enabling.
    'loan_bjb_requirements' => false,

    'admin_timezone' => 'Asia/Jakarta',

    'broadcasting' => [
        'echo' => env('BROADCAST_CONNECTION') === 'reverb' && filled($key) ? [
            'broadcaster' => 'reverb',
            'key' => $key,
            'wsHost' => env('VITE_REVERB_HOST', '127.0.0.1'),
            'wsPort' => $port,
            'wssPort' => $port,
            'forceTLS' => env('VITE_REVERB_SCHEME', 'http') === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => '/broadcasting/auth',
            'disableStats' => true,
        ] : null,
    ],
];
