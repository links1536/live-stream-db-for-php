<?php

declare(strict_types=1);

use App\Http\Controller\YouTubeWebhookController;
use App\Http\Controller\TwitCastingWebhookController;
use App\Http\Controller\TwitchWebhookController;

return [
    [
        'method' => 'GET',
        'path' => '/api/webhooks/youtube',
        'handler' => [
            YouTubeWebhookController::class,
            'verify',
        ],
    ],
    [
        'method' => 'POST',
        'path' => '/api/webhooks/youtube',
        'handler' => [
            YouTubeWebhookController::class,
            'receive',
        ],
    ],
    [
        'method' => 'POST',
        'path' => '/api/webhooks/twitcasting',
        'handler' => [
            TwitCastingWebhookController::class,
            'receive',
        ],
    ],
    [
        'method' => 'POST',
        'path' => '/api/webhooks/twitch',
        'handler' => [
            TwitchWebhookController::class,
            'receive',
        ],
    ],
];
