<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Application\PlatformVideo\PlatformVideoMapper;
use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiResponseMapper;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Logging\ContextLogger;
use App\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use JsonException;
use RuntimeException;

// App\Application\PlatformWebhookSubscription\ReceiveTwitCastingWebhook
final class ReceiveTwitCastingWebhook
{
    public function __construct(
        private TwitCastingWebhookConfig $webhookConfig,
        private PlatformVideoRepositoryInterface $platformVideoRepository,
        private PlatformVideoUpdateTargetRepositoryInterface $platformVideoUpdateTargetRepository,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitcasting',
            'operation' => 'webhook-receive',
        ]);
    }

    private LoggerInterface $logger;

    public function execute(
        string $rawBody,
    ): ResponseInterface {
        
        // ==============================
        // 1. 通知受信（POST）
        // ==============================

        // 生データ取得（※署名検証のため加工禁止）
        if ($rawBody === '') {
            return Response::text('', 400);
        }

        try {
            $response = json_decode($rawBody, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->logger->warning('[TwitCasting Webhook] JSON以外のレスポンスを受信');

            throw new RuntimeException('TwitCastingのWebhookをJSONとして解析できませんでした', previous: $e);
        }


        // ------------------------------
        // 2. 署名検証（signature）
        // ------------------------------

        $configSignature = $this->webhookConfig->getSignature() ?? null;
        $webhookSignature = $response['signature'] ?? null;
        $hasConfigSignature = $configSignature !== null;
        $hasWebhookSignature = $webhookSignature !== null;

        // 片方だけ存在する場合は不一致
        if ($hasConfigSignature !== $hasWebhookSignature) {
            if ($configSignature === null) {
                $this->logger->error('環境変数にSignatureが設定されていません');
            }
            if ($webhookSignature === null) {
                $this->logger->error('受信データにSignatureが設定されていません');
            }
            return Response::text('', 403);
        }

        if ($hasConfigSignature && $hasWebhookSignature) {
            if ($configSignature !== $webhookSignature) {
                // 署名不一致 → 偽通知
                $this->logger->error('署名が一致しません');
                return Response::text('', 403);
            }
        }

        // ==============================
        // 3. パース
        // ==============================

        // ツイキャスのWebhookは直接情報を組み立てられるので、PlatformVideoを保存まで行う
        $now = new DateTimeImmutable();
        if (isset($response['movie'])) {
            $movie = TwitCastingApiResponseMapper::mapToMovie($response['movie']);

            $this->logger->debug(
                'Webhook動画更新を受信',
                [
                    'videoId' => $movie->getId(),
                    'title' =>  $movie->getTitle(),
                    'updatedAt' =>  $now,
                ],
            );

            $platformVideo = PlatformVideoMapper::fromTwitCasting($movie);
            $this->platformVideoRepository->save($platformVideo);
        }

        // 通知するものがない場合も 200 を返す
        return Response::text('', 200);
    }
}
