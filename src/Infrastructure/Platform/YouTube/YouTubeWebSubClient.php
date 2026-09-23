<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use Psr\Log\LoggerInterface;
use RuntimeException;

final class YouTubeWebSubClient
{
	//private const string HUB_URL = 'https://pubsubhubbub.appspot.com/subscribe';
	private const string HUB_URL = 'http://host.docker.internal:8081/subscribe';

	private const string TOPIC_URL = 'https://www.youtube.com/feeds/videos.xml';

	public function __construct(
		private YouTubeWebhookConfig $config,
		private LoggerInterface $logger,
	) {
	}

	public function subscribe(
		string $channelId,
	): void {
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

			curl_close($curl);

			throw new RuntimeException(
				sprintf(
					'YouTube WebSub subscription request failed: %s',
					$errorMessage,
				),
			);
		}

		$statusCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

		curl_close($curl);

		if ($statusCode < 200 || $statusCode >= 300) {
			throw new RuntimeException(
				sprintf(
					'YouTube WebSub subscription request returned HTTP %d: %s',
					$statusCode,
					$responseBody,
				),
			);
		}
	}
}