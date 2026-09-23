<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Http\Response;
use Psr\Log\LoggerInterface;

// App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription
final class VerifyYouTubeWebhookSubscription
{
	public function __construct(
		private YouTubeWebhookConfig $webhookConfig,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return Response
	 */
	public function execute(): Response
	{
		$challenge = $_GET['hub_challenge'] ?? null;

		$this->logger->debug("Challenge: " . $challenge);

		if (!is_string($challenge)) {
			return Response::text('', 400);
		}

		$verifyToken = $this->webhookConfig->getVerifyToken();
		$requestVerifyToken = $_GET['hub_verify_token'] ?? null;
		
		$this->logger->debug("ConfigVerifyToken: " . $verifyToken);
		$this->logger->debug("RequestVerifyToken: " . $requestVerifyToken);

		$hasConfigToken = $verifyToken !== null;
		$hasRequestToken = $requestVerifyToken !== null;

		// トークンの設定状況が食い違うか、トークンの中身が違うなら一致しないと判断する
		if ($hasConfigToken !== $hasRequestToken
		|| ($hasConfigToken && (!is_string($requestVerifyToken)|| !hash_equals($verifyToken, $requestVerifyToken)))) {
			$this->logger->error('VerifyTokenの設定が一致しません');
			return Response::text('', 403);
		}

		return Response::text($challenge);
	}
}