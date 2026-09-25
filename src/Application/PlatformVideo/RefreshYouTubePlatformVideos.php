<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClient;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshYouTubePlatformVideos
{
	private const int MAX_CHANNEL_IDS_PER_REQUEST = 50;

	public function __construct(
		private PlatformVideoRepositoryInterface $platformVideoRepository,
		private PlatformVideoUpdateTargetRepositoryInterface $platformVideoUpdateTargetRepository,
		private YouTubeDataApiClient $youTubeDataApiClient,
		private LoggerInterface $logger,
	) {
	}

	public function execute(): void
	{
		$this->logger->debug("App\Application\PlatformVideo\RefreshYouTubePlatformVideos START");

		// 既にDBへ登録されている動画情報を取得
		$platformVideoIds = $this->platformVideoRepository->findIdsByPlatformId(PlatformId::YouTube);
		$updateTargetIds = $this->platformVideoUpdateTargetRepository->findIdsByPlatformId(PlatformId::YouTube);

		$requestIds = array_merge($platformVideoIds, $updateTargetIds);
		$requestIds = array_unique($requestIds);

		// platform_user_idが判明しているものはまとめて取得
		$chunks = array_chunk(
			$requestIds,
			self::MAX_CHANNEL_IDS_PER_REQUEST,
		);

		foreach ($chunks as $videoIdChunk) {
			$this->updatePlatformVideos($videoIdChunk);
		}
	}

	/**
	 * @param string[] $platformVideoIds
	 */
	private function updatePlatformVideos(array $platformVideoIds): void
	{
		$this->logger->debug("Request Count: " . count($platformVideoIds));

		try {
			$videos = $this->youTubeDataApiClient->findVideosByIds($platformVideoIds);
		} catch (Throwable $e) {
			$this->logger->error(
				sprintf(
					'Failed to get YouTube videos: message=%s',
					$e->getMessage(),
				),
			);

			return;
		}

		$platformVideos = [];
		$receivedIds = [];

		foreach ($platformVideoIds as $platformVideoId) {
			$this->logger->debug("Video Id: " . $platformVideoId);

			$video = $videos[$platformVideoId] ?? null;

			if ($video === null) {
				continue;
			}

			$status = PlatformVideoStatus::Video;

			$privacyStatus = $this->resolvePrivacyStatus(
				$video->getId(),
				$video->getPrivacyStatus(),
			);
			
			if ($video->getActualEndAt() !== null) {
				$status = PlatformVideoStatus::LiveEnded;
			}
			else if ($video->getActualStartAt() !== null) {
				$status = PlatformVideoStatus::Live;
			}
			else if ($video->getScheduledStartAt() !== null) {
				$status = PlatformVideoStatus::Upcoming;
			}

			$receivedIds[] = $video->getId();

			$platformVideos[] = new PlatformVideo(
				platformId: PlatformId::YouTube,
				videoId: $video->getId(),
				platformUserId: $video->getChannelId(),
				title: $video->getTitle(),
				thumbnailUrl: $video->getThumbnailUrl(),
				status: $status,
				privacyStatus: $privacyStatus,
				publishedAt: $video->getPublishedAt(),
				scheduledStartAt: $video->getScheduledStartAt(),
				actualStartAt: $video->getActualStartAt(),
				actualEndAt: $video->getActualEndAt(),
			);
		}

		$this->platformVideoRepository->saveAll($platformVideos);
		$this->platformVideoUpdateTargetRepository->deleteAllByPlatformIdAndVideoIds(PlatformId::YouTube, $receivedIds);
	}

	private function resolvePrivacyStatus(
		string $videoId,
		string $privacyStatus,
	): PrivacyStatus {
		return match($privacyStatus) {
			'unlisted' => PrivacyStatus::Unlisted,
			'private' => PrivacyStatus::Private,
			'public' => PrivacyStatus::Public,
			default => $this->resolveUnknownPrivacyStatus($videoId, $privacyStatus),
		};
	}

	private function resolveUnknownPrivacyStatus(
		string $videoId,
		string $privacyStatus,
	): PrivacyStatus {
		$this->logger->warning(
			'Unknown YouTube video privacy status',
			[
				'videoId' => $videoId,
				'privacyStatus' => $privacyStatus,
			],
		);

		return PrivacyStatus::Unknown;
	}
}
