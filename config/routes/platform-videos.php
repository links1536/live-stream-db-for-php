<?php

declare(strict_types=1);

use App\Http\Controller\PlatformVideoController;

return [
    [
        'method' => 'GET',
        'path' => '/api/platform-videos',
        'handler' => [
            PlatformVideoController::class,
            'index',
        ],
    ],
    /*
    [
        'method' => 'GET',
        'path' => '/api/platform-videos/{id}',
        'handler' => [
            PlatformVideoController::class,
            'show',
        ],
    ],
    */
];
