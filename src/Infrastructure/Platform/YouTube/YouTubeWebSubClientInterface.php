<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

interface YouTubeWebSubClientInterface
{
    public function subscribe(string $channelId): void;
}
