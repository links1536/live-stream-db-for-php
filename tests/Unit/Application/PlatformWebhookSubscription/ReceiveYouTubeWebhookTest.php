<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformWebhookSubscription;

use App\Application\PlatformWebhookSubscription\ReceiveYouTubeWebhook;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ReceiveYouTubeWebhookTest extends TestCase
{
    public function testReturnsBadRequestForEmptyBody(): void
    {
        $repository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute('', null);

        self::assertSame(400, $response->getStatusCode());
    }

    public function testReturnsOkWhenFeedHasNoEntry(): void
    {
        $repository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $repository->expects(self::never())->method('save');
        $repository->expects(self::never())->method('saveAll');

        $response = $this->createUseCase($repository)->execute(
            '<feed xmlns="http://www.w3.org/2005/Atom"/>',
            null,
        );

        self::assertSame(200, $response->getStatusCode());
    }

    public function testReturnsForbiddenForInvalidSignature(): void
    {
        $body = $this->feed('video-1');
        $repository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository, 'secret')->execute($body, 'sha1=invalid');

        self::assertSame(403, $response->getStatusCode());
    }

    public function testReturnsBadRequestForInvalidXml(): void
    {
        $repository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute('<feed>', null);

        self::assertSame(400, $response->getStatusCode());
    }

    public function testSavesSingleValidUpdate(): void
    {
        $body = $this->feed('video-1');
        $repository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('save')
            ->willReturnCallback(static function (PlatformVideoUpdateTarget $target): void {
                self::assertSame(PlatformId::YouTube, $target->getPlatformId());
                self::assertSame('video-1', $target->getVideoId());
                self::assertSame('2026-01-01 00:00:00', $target->getDetectedAt()->format('Y-m-d H:i:s'));
            });
        $repository->expects(self::never())->method('saveAll');

        $response = $this->createUseCase($repository, 'secret')->execute(
            $body,
            'sha1=' . hash_hmac('sha1', $body, 'secret'),
        );

        self::assertSame(200, $response->getStatusCode());
    }

    public function testSavesMultipleValidUpdates(): void
    {
        $body = $this->feed('video-1', 'video-2');
        $repository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('saveAll')
            ->willReturnCallback(static function (array $targets): void {
                self::assertSame(['video-1', 'video-2'], array_map(
                    static fn (PlatformVideoUpdateTarget $target): string => $target->getVideoId(),
                    $targets,
                ));
            });
        $repository->expects(self::never())->method('save');

        $response = $this->createUseCase($repository)->execute($body, null);

        self::assertSame(200, $response->getStatusCode());
    }

    private function createUseCase(
        PlatformVideoUpdateTargetRepositoryInterface $repository,
        ?string $secret = null,
    ): ReceiveYouTubeWebhook {
        return new ReceiveYouTubeWebhook(
            new YouTubeWebhookConfig(
                'https://hub.example.com/subscribe',
                'https://example.com/webhook',
                86_400,
                3_600,
                null,
                $secret,
            ),
            $repository,
            new NullLogger(),
        );
    }

    private function feed(string ...$videoIds): string
    {
        $entries = array_map(
            static fn (string $videoId): string => sprintf(
                '<entry><yt:videoId>%s</yt:videoId><updated>2026-01-01T00:00:00Z</updated></entry>',
                $videoId,
            ),
            $videoIds,
        );

        return '<' . '?xml version="1.0" encoding="UTF-8"?' . '>'
            . '<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://www.youtube.com/xml/schemas/2015">'
            . implode('', $entries)
            . '</feed>';
    }
}
