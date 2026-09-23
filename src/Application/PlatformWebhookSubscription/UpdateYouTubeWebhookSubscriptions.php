<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Infrastructure\Platform\YouTube\YouTubeWebSubClient;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use Throwable;

// App\Application\PlatformWebhookSubscription\UpdateYouTubeWebhookSubscriptions
final class UpdateYouTubeWebhookSubscriptions
{
	public function __construct(
		private PlatformUserRepositoryInterface $platformUserRepository,
		private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
		private YouTubeWebhookConfig $youTubeWebSubConfig,
		private YouTubeWebSubClient $youTubeWebSubClient,
		private LoggerInterface $logger,
	) {
	}

	public function execute(): void
	{
		// 既にDBへ登録されているYouTubeチャンネルを対象に、未登録か指定した日時に期限切れになっているチャンネルを探す
		$renewBeforeSeconds = $this->youTubeWebSubConfig->getRenewBeforeSeconds();
		$currentDateTime = new DateTimeImmutable();
		$subscriptionRequiredBefore = $currentDateTime->modify("+{$renewBeforeSeconds} seconds");
		$platformUserIds = $this->platformWebhookSubscriptionRepository->findPlatformUserIdsBySubscriptionRequired(PlatformId::YouTube, $subscriptionRequiredBefore);
		
		$this->logger->info(DatabaseDateTime::format($currentDateTime));

		foreach ($platformUserIds as $platformUserId) {
			$this->logger->info("Subscribe " . $platformUserId);
			$this->youTubeWebSubClient->subscribe($platformUserId);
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