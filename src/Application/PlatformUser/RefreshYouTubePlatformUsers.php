<?php

declare(strict_types=1);

namespace App\Application\PlatformUser;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClient;
use Psr\Log\LoggerInterface;
use Throwable;

final class RefreshYouTubePlatformUsers
{
	private const int MAX_CHANNEL_IDS_PER_REQUEST = 50;

	public function __construct(
		private TalentRepositoryInterface $talentRepository,
		private PlatformUserRepositoryInterface $platformUserRepository,
		private YouTubeDataApiClient $youTubeDataApiClient,
		private LoggerInterface $logger,
	) {
	}

	public function execute(): void
	{
		// マスターデータに登録されているYouTubeの表示IDを取得
		$platformDisplayIds = $this->talentRepository->findAllPlatformDisplayIdsByPlatformId(PlatformId::YouTube);

		// 既にDBへ登録されているYouTubeユーザーを取得
		$platformUsers = $this->platformUserRepository->findAllByPlatformId(PlatformId::YouTube);

		$platformUsersByDisplayId = [];

		foreach ($platformUsers as $platformUser) {
			$platformUsersByDisplayId[
				$platformUser->getDisplayId()
			] = $platformUser;
		}

		$registeredPlatformUsers = [];

		foreach ($platformDisplayIds as $platformDisplayId) {
			$platformUser = $platformUsersByDisplayId[$platformDisplayId->getDisplayId()] ?? null;

			// platform_usersへ未登録の場合は表示IDからチャンネル情報を取得
			if ($platformUser === null) {
				$this->createPlatformUser(
					$platformDisplayId,
				);

				continue;
			}

			$registeredPlatformUsers[] = $platformUser;
		}

		// platform_user_idが判明しているものはまとめて取得
		$chunks = array_chunk(
			$registeredPlatformUsers,
			self::MAX_CHANNEL_IDS_PER_REQUEST,
		);

		foreach ($chunks as $platformUserChunk) {
			$this->updatePlatformUsers(
				$platformUserChunk,
			);
		}
	}

	private function createPlatformUser(
		TalentPlatformDisplayId $platformDisplayId,
	): void {
		try {
			$channel = $this->youTubeDataApiClient->findChannelByHandle(
				$platformDisplayId->getDisplayId(),
			);

			if ($channel === null) {
				return;
			}

			$this->platformUserRepository->save(
				new PlatformUser(
					platformId: PlatformId::YouTube,
					platformUserId: $channel->getId(),
					talentId: $platformDisplayId->getTalentId(),
					displayId: $platformDisplayId->getDisplayId(),
					name: $channel->getName(),
					iconUrl: $channel->getIconUrl(),
				),
			);
		} catch (Throwable $e) {
			$this->logger->error(
				sprintf(
					'Failed to get YouTube channel: displayId=%s message=%s',
					$platformDisplayId->getDisplayId(),
					$e->getMessage(),
				),
			);
		}
	}

	/**
	 * @param PlatformUser[] $platformUsers
	 */
	private function updatePlatformUsers(
		array $platformUsers,
	): void {
		$platformUserIds = array_map(
			static fn (
				PlatformUser $platformUser,
			): string => $platformUser->getPlatformUserId(),
			$platformUsers,
		);

		try {
			$channels = $this->youTubeDataApiClient->findChannelsByIds(
				$platformUserIds,
			);
		} catch (Throwable $e) {
			$this->logger->error(
				sprintf(
					'Failed to get YouTube channels: message=%s',
					$e->getMessage(),
				),
			);

			return;
		}

		foreach ($platformUsers as $platformUser) {
			$channel = $channels[
				$platformUser->getPlatformUserId()
			] ?? null;

			if ($channel === null) {
				continue;
			}

			$this->platformUserRepository->save(
				new PlatformUser(
					platformId: PlatformId::YouTube,
					platformUserId: $platformUser->getPlatformUserId(),
					talentId: $platformUser->getTalentId(),
					displayId: $platformUser->getDisplayId(),
					name: $channel->getName(),
					iconUrl: $channel->getIconUrl(),
				),
			);
		}
	}
}