<?php

declare(strict_types=1);

use App\Http\Controller\YouTubeWebhookController;
use App\Http\Controller\TwitCastingWebhookController;

return [
    [
        'method' => 'GET',
        'path' => '/webhooks/youtube',
        'handler' => [
            YouTubeWebhookController::class,
            'verify',
        ],
    ],
    [
        'method' => 'POST',
        'path' => '/webhooks/youtube',
        'handler' => [
            YouTubeWebhookController::class,
            'receive',
        ],
    ],
    [
        'method' => 'POST',
        'path' => '/webhooks/twitcasting',
        'handler' => [
            TwitCastingWebhookController::class,
            'receive',
        ],
    ],
];
