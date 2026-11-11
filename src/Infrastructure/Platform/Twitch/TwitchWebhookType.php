<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\Twitch;

enum TwitchWebhookType: string
{
    case LiveStart  = 'stream.online';
    case LiveEnd    = 'stream.offline';
}
