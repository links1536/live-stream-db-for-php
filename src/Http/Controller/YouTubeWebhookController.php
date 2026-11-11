<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription;
use App\Application\PlatformWebhookSubscription\ReceiveYouTubeWebhook;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class YouTubeWebhookController
{
    public function __construct(
        private VerifyYouTubeWebhookSubscription $verifyWebhookSubscription,
        private ReceiveYouTubeWebhook $receiveYouTubeWebhook,
    ) {
    }

    public function verify(ServerRequestInterface $request): ResponseInterface
    {
        return $this->verifyWebhookSubscription->execute(
            $request->getQueryParams(),
        );
    }

    public function receive(ServerRequestInterface $request): ResponseInterface
    {
        $signatureHeader = $request->getHeaderLine('X-Hub-Signature');

        return $this->receiveYouTubeWebhook->execute(
            $request->getBody()->getContents(),
            $signatureHeader === '' ? null : $signatureHeader,
        );
    }
}
