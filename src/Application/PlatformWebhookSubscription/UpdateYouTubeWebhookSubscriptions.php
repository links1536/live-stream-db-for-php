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
}