<?php

declare(strict_types=1);

namespace Tests\Unit\Infrastructure\Platform\Twitch;

use App\Infrastructure\Platform\Twitch\TwitchApiResponseMapper;
use App\Infrastructure\Platform\Twitch\TwitchVideoType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TwitchApiResponseMapperTest extends TestCase
{
    #[DataProvider('videos')]
    public function testMapsVideoWithOrWithoutStreamId(string $type, ?string $streamId): void
    {
        $video = TwitchApiResponseMapper::mapToVideo(self::item(['type' => $type, 'stream_id' => $streamId]));

        self::assertSame('video-1', $video->getId());
        self::assertSame($streamId, $video->getStreamId());
        self::assertSame(TwitchVideoType::from($type), $video->getType());
        self::assertSame(3723, $video->getDuration());
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function videos(): iterable
    {
        yield 'アーカイブ' => ['archive', 'stream-1'];
        yield 'ハイライト' => ['highlight', null];
        yield 'アップロード動画' => ['upload', null];
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('invalidItems')]
    public function testRejectsInvalidVideo(array $override): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Twitch動画情報が不正です');

        TwitchApiResponseMapper::mapToVideo(self::item($override));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidItems(): iterable
    {
        yield '配信IDが文字列でもnullでもない' => [['stream_id' => 123]];
        yield '動画IDがnull' => [['id' => null]];
        yield 'タイトルがnull' => [['title' => null]];
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function item(array $override): array
    {
        return $override + [
            'id' => 'video-1',
            'stream_id' => 'stream-1',
            'user_id' => 'user-1',
            'title' => '動画',
            'thumbnail_url' => 'https://example.com/%{width}x%{height}.jpg',
            'type' => 'archive',
            'duration' => '1h2m3s',
            'created_at' => '2026-01-02T15:00:00Z',
            'published_at' => '2026-01-02T15:00:00Z',
        ];
    }
}
