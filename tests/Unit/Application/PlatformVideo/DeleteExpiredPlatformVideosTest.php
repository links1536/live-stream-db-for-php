<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\DeleteExpiredPlatformVideos;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class DeleteExpiredPlatformVideosTest extends TestCase
{
    public function testDeletesRecordsExpiredBeforeJstMidnightTwoDaysAgo(): void
    {
        $repository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $logger = $this->createMock(LoggerInterface::class);
        $expectedExpiredBefore = (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))
            ->modify('-2 days')
            ->setTimezone(new DateTimeZone('UTC'));

        $repository->expects(self::once())
            ->method('deleteExpired')
            ->willReturnCallback(function (DateTimeImmutable $videoExpiredBefore, DateTimeImmutable $liveExpiredBefore) use ($expectedExpiredBefore): int {
                self::assertSame($expectedExpiredBefore->format('Y-m-d H:i:s'), $videoExpiredBefore->format('Y-m-d H:i:s'));
                self::assertSame($videoExpiredBefore, $liveExpiredBefore);

                return 2;
            });
        $logger->expects(self::once())
            ->method('debug')
            ->with('期限切れ動画を削除', [
                'operation' => 'platform-video-expiration-delete',
                'deletedCount' => 2,
            ]);

        (new DeleteExpiredPlatformVideos($repository, $logger))->execute();
    }

    public function testDoesNotLogWhenNothingWasDeleted(): void
    {
        $repository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $logger = $this->createMock(LoggerInterface::class);

        $repository->method('deleteExpired')->willReturn(0);
        $logger->expects(self::never())->method('debug');

        (new DeleteExpiredPlatformVideos($repository, $logger))->execute();
    }
}
