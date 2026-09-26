<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use App\Infrastructure\Logging\ContextLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class YouTubeWebSubClient implements YouTubeWebSubClientInterface
{
	//private const string HUB_URL = 'https://pubsubhubbub.appspot.com/subscribe';
	private const string HUB_URL = 'http://host.docker.internal:8081/subscribe';

	private const string TOPIC_URL = 'https://www.youtube.com/feeds/videos.xml';

	public function __construct(
		private YouTubeWebhookConfig $config,
		LoggerInterface $logger,
	) {
		$this->logger = new ContextLogger(
			$logger,
			[
				'platform' => 'youtube',
				'operation' => 'websub',
			],
		);
	}

	private LoggerInterface $logger;

	public function subscribe(
		string $channelId,
	): void {
		$startedAt = hrtime(true);

		$this->logger->debug(
			'[WebSub] 購読開始',
			[
				'channelId' => $channelId,
			],
		);

		$topicUrl = self::TOPIC_URL . '?' . http_build_query([ 'channel_id' => $channelId, ], '', '&', PHP_QUERY_RFC3986);

		$params = [
			'hub.callback' => $this->config->getCallbackUrl(),
			'hub.mode' => 'subscribe',
			'hub.topic' => $topicUrl,
			'hub.lease_seconds' => $this->config->getLeaseSeconds(),
			"hub.verify" => "async",
		];

		$verifyToken = $this->config->getVerifyToken();
		if ($verifyToken !== null && $verifyToken !== '') {
			$params['hub.verify_token'] = $verifyToken;
		}

		$secret = $this->config->getSecret();
		if ($secret !== null && $secret !== '') {
			$params['hub.secret'] = $secret;
		}

		// 登録処理用クエリを作成
		$requestBody = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

		$curl = curl_init(self::HUB_URL);

		if ($curl === false) {
			$this->logger->warning(
				'[WebSub] cURL初期化に失敗',
				[
					'channelId' => $channelId,
				],
			);

			throw new RuntimeException('Failed to initialize cURL');
		}

		curl_setopt_array(
			$curl,
			[
				CURLOPT_POST => true,
				CURLOPT_POSTFIELDS => $requestBody,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT => 30,
				CURLOPT_HTTPHEADER => [
					'Content-Type: application/x-www-form-urlencoded',
					'Accept: */*',
				],
			],
		);

		$responseBody = curl_exec($curl);

		if ($responseBody === false) {
			$errorMessage = curl_error($curl);
			$durationMs = (hrtime(true) - $startedAt) / 1_000_000;

			curl_close($curl);

			$this->logger->warning(
				'[WebSub] 購読に失敗',
				[
					'channelId' => $channelId,
					'durationMs' => $durationMs,
					'errorMessage' => $errorMessage,
				],
			);

			throw new RuntimeException(
				sprintf(
					'YouTube WebSub subscription request failed: %s',
					$errorMessage,
				),
			);
		}

		$statusCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
		$durationMs = (hrtime(true) - $startedAt) / 1_000_000;

		curl_close($curl);

		$this->logger->debug(
			'[WebSub] 購読レスポンス受信',
			[
				'channelId' => $channelId,
				'statusCode' => $statusCode,
				'durationMs' => $durationMs,
				'responseLength' => strlen($responseBody),
			],
		);

		if ($statusCode < 200 || $statusCode >= 300) {
			$this->logger->warning(
				'[WebSub] エラーレスポンスを受信',
				[
					'channelId' => $channelId,
					'statusCode' => $statusCode,
					'responseLength' => strlen($responseBody),
				],
			);

			throw new RuntimeException(
				sprintf(
					'YouTube WebSub subscription request returned HTTP %d: %s',
					$statusCode,
					$responseBody,
				),
			);
		}

		$this->logger->debug(
			'[WebSub] 購読成功',
			[
				'channelId' => $channelId,
				'statusCode' => $statusCode,
				'durationMs' => $durationMs,
			],
		);
	}
}
