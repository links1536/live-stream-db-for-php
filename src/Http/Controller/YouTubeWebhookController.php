<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription;
use App\Application\PlatformWebhookSubscription\ReceiveYouTubeWebhook;
use App\Http\Response;

final class YouTubeWebhookController
{
    public function __construct(
        private VerifyYouTubeWebhookSubscription $verifyWebhookSubscription,
        private ReceiveYouTubeWebhook $receiveYouTubeWebhook,
    ) {
    }

    public function verify(): Response
    {
        return $this->verifyWebhookSubscription->execute();
    }

    public function receive(): Response
    {
        return $this->receiveYouTubeWebhook->execute();
    }
}
