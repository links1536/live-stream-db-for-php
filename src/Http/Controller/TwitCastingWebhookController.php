<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\PlatformWebhookSubscription\ReceiveTwitCastingWebhook;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class TwitCastingWebhookController
{
    public function __construct(
        private ReceiveTwitCastingWebhook $receiveTwitCastingWebhook,
    ) {
    }

    public function receive(ServerRequestInterface $request): ResponseInterface
    {
        return $this->receiveTwitCastingWebhook->execute(
            $request->getBody()->getContents(),
        );
    }
}
