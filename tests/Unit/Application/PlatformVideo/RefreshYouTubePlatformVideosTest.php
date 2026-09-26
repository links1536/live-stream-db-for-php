<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use App\Infrastructure\Platform\YouTube\YouTubeVideo;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;

final class RefreshYouTubePlatformVideosTest extends TestCase
{
    public static function knownPrivacyStatuses(): array
    {
        return [
            '公開' => ['public', PrivacyStatus::Public],
            '限定公開' => ['unlisted', PrivacyStatus::Unlisted],
            '非公開' => ['private', PrivacyStatus::Private],
        ];
    }

    #[DataProvider('knownPrivacyStatuses')]
    public function testResolvesKnownPrivacyStatus(string $value, PrivacyStatus $expected): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('warning');

        self::assertSame($expected, $this->resolvePrivacyStatus($logger, 'video-id', $value));
    }

    public function testResolvesUnknownPrivacyStatusAndLogsWarning(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with('[YouTube 動画更新] 公開設定が未知です', [
                'platform' => 'youtube',
                'operation' => 'platform-video-refresh',
                'videoId' => 'video-id',
                'privacyStatus' => 'membersOnly',
            ]);

        self::assertSame(PrivacyStatus::Unknown, $this->resolvePrivacyStatus($logger, 'video-id', 'membersOnly'));
    }

    public function testLogsNoTargetsAndDoesNotRequestYouTubeDataApi(): void
    {
        $platformVideoRepository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $platformVideoRepository->expects(self::once())
            ->method('findIdsByPlatformId')
            ->willReturn([]);

        $updateTargetRepository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $updateTargetRepository->expects(self::once())
            ->method('findIdsByPlatformId')
            ->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('debug')
            ->with('[YouTube 動画更新] 対象なし', [
                'platform' => 'youtube',
                'operation' => 'platform-video-refresh',
                'registeredVideoCount' => 0,
                'updateTargetCount' => 0,
                'requestCount' => 0,
            ]);

        (new RefreshYouTubePlatformVideos(
            $platformVideoRepository,
            $updateTargetRepository,
            $this->createMock(YouTubeDataApiClientInterface::class),
            $logger,
        ))->execute();
    }

    public function testSavesReceivedVideosAndCompletesOnlyReceivedUpdateTargets(): void
    {
        $platformVideoRepository = $this->createMock(PlatformVideoRepositoryInterface::class);
        $platformVideoRepository->method('findIdsByPlatformId')->willReturn(['video-registered']);
        $savedVideos = [];
        $platformVideoRepository->expects(self::once())
            ->method('saveAll')
            ->willReturnCallback(static function (array $videos) use (&$savedVideos): void {
                $savedVideos = $videos;
            });

        $updateTargetRepository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $updateTargetRepository->method('findIdsByPlatformId')->willReturn(['video-update', 'video-missing']);
        $updateTargetRepository->expects(self::once())
            ->method('deleteAllByPlatformIdAndVideoIds')
            ->with(PlatformId::YouTube, ['video-registered', 'video-update']);

        $apiClient = $this->createMock(YouTubeDataApiClientInterface::class);
        $apiClient->expects(self::once())
            ->method('findVideosByIds')
            ->with(['video-registered', 'video-update', 'video-missing'])
            ->willReturn([
                'video-registered' => new YouTubeVideo(
                    'video-registered',
                    'channel-1',
                    '通常動画',
                    'https://example.com/1.jpg',
                    'public',
                    new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
                    null,
                    null,
                    null,
                ),
                'video-update' => new YouTubeVideo(
                    'video-update',
                    'channel-2',
                    '配信予定',
                    'https://example.com/2.jpg',
                    'unlisted',
                    null,
                    new DateTimeImmutable('2026-01-02T00:00:00+00:00'),
                    null,
                    null,
                ),
            ]);

        (new RefreshYouTubePlatformVideos(
            $platformVideoRepository,
            $updateTargetRepository,
            $apiClient,
            new NullLogger(),
        ))->execute();

        self::assertCount(2, $savedVideos);
        self::assertSame(PlatformVideoStatus::Video, $savedVideos[0]->getStatus());
        self::assertSame(PrivacyStatus::Public, $savedVideos[0]->getPrivacyStatus());
        self::assertSame(PlatformVideoStatus::Upcoming, $savedVideos[1]->getStatus());
        self::assertSame(PrivacyStatus::Unlisted, $savedVideos[1]->getPrivacyStatus());
    }

    private function resolvePrivacyStatus(LoggerInterface $logger, string $videoId, string $privacyStatus): PrivacyStatus
    {
        $useCase = new RefreshYouTubePlatformVideos(
            $this->createMock(PlatformVideoRepositoryInterface::class),
            $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class),
            $this->createMock(YouTubeDataApiClientInterface::class),
            $logger,
        );
        $method = new ReflectionMethod($useCase, 'resolvePrivacyStatus');

        return $method->invoke($useCase, $videoId, $privacyStatus);
    }
}
