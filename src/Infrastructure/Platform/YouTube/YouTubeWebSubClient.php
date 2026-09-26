<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\YouTube;

use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Http\HttpClientInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class YouTubeWebSubClient implements YouTubeWebSubClientInterface
{
    //private const string HUB_URL = 'https://pubsubhubbub.appspot.com/subscribe';
    private const string HUB_URL = 'http://host.docker.internal:8081/subscribe';

    private const string TOPIC_URL = 'https://www.youtube.com/feeds/videos.xml';

    public function __construct(
        private YouTubeWebhookConfig $config,
        private HttpClientInterface $httpClient,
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

        try {
            $httpResponse = $this->httpClient->post(
                self::HUB_URL,
                $requestBody,
                [
                  'Content-Type: application/x-www-form-urlencoded',
                 'Accept: */*',
                ],
            );
        } catch (\Throwable $e) {
                  $durationMs = (hrtime(true) - $startedAt) / 1_000_000;

            $this->logger->warning(
                '[WebSub] 購読に失敗',
                [
                  'channelId' => $channelId,
                 'durationMs' => $durationMs,
                   'errorMessage' => $e->getMessage(),
                ],
            );

            throw new RuntimeException(
                sprintf(
                    'YouTube WebSub subscription request failed: %s',
                    $e->getMessage(),
                ),
                previous: $e,
            );
        }

        $responseBody = $httpResponse->getBody();
        $statusCode = $httpResponse->getStatusCode();
        $durationMs = (hrtime(true) - $startedAt) / 1_000_000;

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
