<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

interface YouTubeDataApiClientInterface
{
    public function findChannelByHandle(string $handle): ?YouTubeChannel;

    /**
     * @param string[] $channelIds
     * @return array<string, YouTubeChannel>
     */
    public function findChannelsByIds(array $channelIds): array;

    /**
     * @param string[] $videoIds
     * @return array<string, YouTubeVideo>
     */
    public function findVideosByIds(array $videoIds): array;
}
