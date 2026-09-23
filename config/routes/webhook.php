<?php

declare(strict_types=1);

use App\Http\Controller\YouTubeWebhookController;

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
];