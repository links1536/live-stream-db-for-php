<?php

declare(strict_types=1);

namespace Tests\Unit\Application\PlatformVideo;

use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Domain\YouTube\YouTubeVideoRepositoryInterface;
use App\Domain\YouTube\YouTubeVideoRefreshGroup;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use App\Infrastructure\Platform\YouTube\YouTubeVideo;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class RefreshYouTubePlatformVideosTest extends TestCase
{
    public function testRefreshGroupsMergeWebhookTargetsAndDeduplicateIds(): void
    {
        $repository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $repository->expects(self::never())->method('findIds');
        $repository->expects(self::exactly(2))->method('findIdsForRefresh')
            ->willReturnCallback(static function (YouTubeVideoRefreshGroup $group, DateTimeImmutable $now): array {
                return match ($group) {
                    \App\Domain\YouTube\YouTubeVideoRefreshGroup::Frequent => ['live'],
                    \App\Domain\YouTube\YouTubeVideoRefreshGroup::Normal => ['scheduled'],
                    default => [],
                };
            });
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->method('findIdsByPlatformId')->willReturn(['live', 'webhook']);
        $api = $this->createMock(YouTubeDataApiClientInterface::class);
        $api->expects(self::once())->method('findVideosByIds')
            ->with(['live', 'scheduled', 'webhook'])->willReturn([]);

        self::assertTrue((new RefreshYouTubePlatformVideos(
            $this->createPlatformUserRepository([]),
            $repository,
            $targets,
            $api,
            new NullLogger(),
        ))->execute([
            \App\Domain\YouTube\YouTubeVideoRefreshGroup::Frequent,
            \App\Domain\YouTube\YouTubeVideoRefreshGroup::Normal,
        ]));
    }

    public function testNoGroupPreservesFullRefresh(): void
    {
        $repository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $repository->expects(self::once())->method('findIds')->willReturn(['existing']);
        $repository->expects(self::never())->method('findIdsForRefresh');
        $targets = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $targets->method('findIdsByPlatformId')->willReturn(['webhook']);
        $api = $this->createMock(YouTubeDataApiClientInterface::class);
        $api->expects(self::once())->method('findVideosByIds')
            ->with(['existing', 'webhook'])->willReturn([]);

        self::assertTrue((new RefreshYouTubePlatformVideos(
            $this->createPlatformUserRepository([]),
            $repository,
            $targets,
            $api,
            new NullLogger(),
        ))->execute());
    }

    public function testResolvesUnknownPrivacyStatusAndLogsWarning(): void
    {
        // テストデータ
        // privacyStatusで想定していないものを設定し、Unknownになるか確認する
        $video = new YouTubeVideo(
            id: 'video-id',
            channelId: 'channel-id',
            title: 'タイトル',
            thumbnailUrl: 'https://example.com/thumbnail.jpg',
            privacyStatus: 'membersOnly',
            isLiveStreaming: false,
            publishedAt: null,
            scheduledStartAt: null,
            actualStartAt: null,
            actualEndAt: null,
        );

        // モック作成
        $platformVideoRepository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $updateTargetRepository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $apiClient = $this->createMock(YouTubeDataApiClientInterface::class);
        $platformUserRepository = $this->createPlatformUserRepository(['channel-id']);

        // RefreshYouTubePlatformVideos::execute が呼び出す、
        // それぞれのリポジトリのfindIdsByPlatformIdの返り値を決め打ちで指定する
        $platformVideoRepository->method('findIds')->willReturn(['video-id']);
        $updateTargetRepository->method('findIdsByPlatformId')->willReturn([]);

        $apiClient->expects(self::once())
            ->method('findVideosByIds')
            ->with(['video-id'])
            ->willReturn([
                'video-id' => $video,
            ]);

        // 想定されるログを設定
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('warning')
            ->with(
                '[YouTube 動画更新] 公開設定が未知です',
                [
                    'platform' => 'youtube',
                    'operation' => 'platform-video-refresh',
                    'videoId' => 'video-id',
                    'privacyStatus' => 'membersOnly',
                ]
            );

        (new RefreshYouTubePlatformVideos(
            $platformUserRepository,
            $platformVideoRepository,
            $updateTargetRepository,
            $apiClient,
            $logger,
        ))->execute();

        // 実際に変換したデータのprivacyStatusがUnknownになっているか
        self::assertSame('membersOnly', $video->getPrivacyStatus());
    }

    public function testLogsNoTargetsAndDoesNotRequestYouTubeDataApi(): void
    {
        $platformUserRepository = $this->createPlatformUserRepository([]);
        $platformVideoRepository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $platformVideoRepository->expects(self::once())
            ->method('findIds')
            ->willReturn([]);

        $updateTargetRepository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $updateTargetRepository->expects(self::once())
            ->method('findIdsByPlatformId')
            ->willReturn([]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('debug')
            ->with(
                '[YouTube 動画更新] 対象なし',
                [
                    'platform' => 'youtube',
                    'operation' => 'platform-video-refresh',
                    'registeredVideoCount' => 0,
                    'updateTargetCount' => 0,
                    'requestCount' => 0,
                ]
            );

        (new RefreshYouTubePlatformVideos(
            $platformUserRepository,
            $platformVideoRepository,
            $updateTargetRepository,
            $this->createMock(YouTubeDataApiClientInterface::class),
            $logger,
        ))->execute();
    }

    public function testSavesReceivedVideosAndCompletesOnlyReceivedUpdateTargets(): void
    {
        $platformUserRepository = $this->createPlatformUserRepository(['channel-1', 'channel-2']);
        $platformVideoRepository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $platformVideoRepository->method('findIds')->willReturn(['video-registered']);
        $savedVideos = [];
        $platformVideoRepository->expects(self::once())
            ->method('saveAll')
            ->willReturnCallback(static function (array $videos) use (&$savedVideos): void {
                $savedVideos = $videos;
            });
        $platformVideoRepository->expects(self::once())
            ->method('deleteByVideoIds')
            ->with(['video-missing']);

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
                    false,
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
                    true,
                    null,
                    new DateTimeImmutable('2026-01-02T00:00:00+00:00'),
                    null,
                    null,
                ),
            ]);

        (new RefreshYouTubePlatformVideos(
            $platformUserRepository,
            $platformVideoRepository,
            $updateTargetRepository,
            $apiClient,
            new NullLogger(),
        ))->execute();

        self::assertCount(2, $savedVideos);
        self::assertSame('video-registered', $savedVideos[0]->getId());
        self::assertSame('video-update', $savedVideos[1]->getId());
    }

    public function testSkipsUnregisteredChannelAndCompletesItsUpdateTarget(): void
    {
        $platformUserRepository = $this->createPlatformUserRepository(['channel-registered']);
        $platformVideoRepository = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $platformVideoRepository->method('findIds')->willReturn([]);
        $savedVideos = [];
        $platformVideoRepository->expects(self::once())
            ->method('saveAll')
            ->willReturnCallback(static function (array $videos) use (&$savedVideos): void {
                $savedVideos = $videos;
            });

        $updateTargetRepository = $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class);
        $updateTargetRepository->method('findIdsByPlatformId')
            ->willReturn(['video-registered', 'video-unregistered']);
        $updateTargetRepository->expects(self::once())
            ->method('deleteAllByPlatformIdAndVideoIds')
            ->with(PlatformId::YouTube, ['video-registered', 'video-unregistered']);

        $apiClient = $this->createMock(YouTubeDataApiClientInterface::class);
        $apiClient->expects(self::once())
            ->method('findVideosByIds')
            ->with(['video-registered', 'video-unregistered'])
            ->willReturn([
                'video-registered' => $this->createVideo('video-registered', 'channel-registered'),
                'video-unregistered' => $this->createVideo('video-unregistered', 'channel-unregistered'),
            ]);

        (new RefreshYouTubePlatformVideos(
            $platformUserRepository,
            $platformVideoRepository,
            $updateTargetRepository,
            $apiClient,
            new NullLogger(),
        ))->execute();

        self::assertCount(1, $savedVideos);
        self::assertSame('video-registered', $savedVideos[0]->getId());
    }

    /**
     * @param string[] $platformUserIds
     */
    private function createPlatformUserRepository(array $platformUserIds): PlatformUserRepositoryInterface
    {
        $repository = $this->createMock(PlatformUserRepositoryInterface::class);
        $repository->expects(self::once())
            ->method('findPlatformUserIdsByPlatformId')
            ->with(PlatformId::YouTube)
            ->willReturn($platformUserIds);

        return $repository;
    }

    private function createVideo(string $videoId, string $channelId, bool $isLiveStreaming = false): YouTubeVideo
    {
        return new YouTubeVideo(
            $videoId,
            $channelId,
            '動画タイトル',
            'https://example.com/thumbnail.jpg',
            'public',
            $isLiveStreaming,
            new DateTimeImmutable('2026-01-01T00:00:00+00:00'),
            null,
            null,
            null,
        );
    }
}
