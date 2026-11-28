<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiResponseMapper;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookConfig;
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
    private LoggerInterface $logger;

    public function __construct(
        private TwitCastingWebhookConfig $webhookConfig,
        private TwitCastingMovieRepositoryInterface $twitCastingMovieRepository,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitcasting',
            'operation' => 'webhook-receive',
        ]);
    }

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
        } catch (JsonException) {
            $this->logger->warning('[TwitCasting Webhook] JSON以外のレスポンスを受信');

            return Response::text('', 400);
        }

        if (!is_array($response) || array_is_list($response)) {
            return Response::text('', 400);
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

        // ツイキャスのWebhookは直接情報を組み立てられるので、ムービーを保存まで行う
        $now = new DateTimeImmutable();
        if (array_key_exists('movie', $response)) {
            if (!is_array($response['movie']) || array_is_list($response['movie'])) {
                $this->logger->warning('[TwitCasting Webhook] movieがオブジェクトではない通知を受信');

                return Response::text('', 400);
            }
            try {
                $movie = TwitCastingApiResponseMapper::mapToMovie($response['movie']);
            } catch (RuntimeException | \TypeError | \DateMalformedStringException $e) {
                $this->logger->warning(
                    '[TwitCasting Webhook] movieの形式が不正な通知を受信',
                    [
                        'exception' => $e,
                    ],
                );

                return Response::text('', 400);
            }

            $this->logger->info(
                'Webhook動画更新を受信',
                [
                    'videoId' => $movie->getId(),
                    'title' =>  $movie->getTitle(),
                    'updatedAt' =>  $now,
                ],
            );

            $this->twitCastingMovieRepository->saveAll([$movie]);
        }

        // 通知するものがない場合も 200 を返す
        return Response::text('', 200);
    }
}
