<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

interface YouTubeRssClientInterface
{
    /**
     * @return list<string>
     */
    public function findVideoIdsByChannelId(string $channelId): array;
}
