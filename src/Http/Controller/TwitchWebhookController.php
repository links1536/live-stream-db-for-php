<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\PlatformWebhookSubscription\ReceiveTwitchEventSubWebhook;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class TwitchWebhookController
{
    public function __construct(
        private ReceiveTwitchEventSubWebhook $receiveTwitchEventSubWebhook,
    ) {
    }

    public function receive(ServerRequestInterface $request): ResponseInterface
    {
        return $this->receiveTwitchEventSubWebhook->execute(
            $request->getBody()->getContents(),
            $this->getHeader($request, 'Twitch-Eventsub-Message-Id'),
            $this->getHeader($request, 'Twitch-Eventsub-Message-Timestamp'),
            $this->getHeader($request, 'Twitch-Eventsub-Message-Type'),
            $this->getHeader($request, 'Twitch-Eventsub-Message-Signature'),
        );
    }

    private function getHeader(ServerRequestInterface $request, string $name): ?string
    {
        $value = $request->getHeaderLine($name);

        return $value === '' ? null : $value;
    }
}
