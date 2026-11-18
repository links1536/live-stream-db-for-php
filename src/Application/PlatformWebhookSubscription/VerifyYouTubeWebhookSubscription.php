<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Http\Response;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

// App\Application\PlatformWebhookSubscription\VerifyYouTubeWebhookSubscription
final class VerifyYouTubeWebhookSubscription
{
    private LoggerInterface $logger;

    public function __construct(
        private YouTubeWebhookConfig $webhookConfig,
        private PlatformWebhookSubscriptionRepositoryInterface $platformWebhookSubscriptionRepository,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'youtube',
            'operation' => 'webhook-verify',
        ]);
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    public function execute(array $queryParameters): ResponseInterface
    {
        // ==============================
        // 1. パラメーターチェック
        // ==============================

        $mode = $queryParameters['hub_mode'] ?? null;
        $topic = $queryParameters['hub_topic'] ?? null;
        $challenge = $queryParameters['hub_challenge'] ?? null;
        $leaseSeconds = $queryParameters['hub_lease_seconds'] ?? null;

        if (
            !is_string($mode)
            || !is_string($topic)
            || !is_string($challenge)
            || !is_string($leaseSeconds)
        ) {
            $this->logger->warning('WebSub検証リクエストのパラメータが不足しています');
            return Response::text('', 400);
        }

        if ($mode !== 'subscribe') {
            $this->logger->warning(
                'WebSub検証リクエストのmodeがsubscribeではありません',
                [
                    'mode' => $mode,
                ]
            );

            return Response::text('', 404);
        }

        if (
            $leaseSeconds === ''
            || !ctype_digit($leaseSeconds)
            || (int)$leaseSeconds <= 0
            || (int)$leaseSeconds > 864000
        ) {
            $this->logger->warning(
                'WebSub検証リクエストのlease_secondsが不正です',
                [
                    'leaseSeconds' => $leaseSeconds,
                ]
            );

            return Response::text('', 400);
        }

        // ==============================
        // 2. VerifyToken検証
        // ==============================

        $verifyToken = $this->webhookConfig->getVerifyToken();
        $requestVerifyToken = $queryParameters['hub_verify_token'] ?? null;

        $hasConfigToken = $verifyToken !== null;
        $hasRequestToken = $requestVerifyToken !== null;

        // トークンの設定状況が食い違うか、トークンの中身が違うなら一致しないと判断する
        if (
            ($hasConfigToken !== $hasRequestToken)
            || ($hasConfigToken && (!is_string($requestVerifyToken) || !hash_equals($verifyToken, $requestVerifyToken)))
        ) {
            $this->logger->warning('VerifyTokenの設定が一致しません');
            return Response::text('', 403);
        }

        // ==============================
        // 3. 対象チャンネル特定
        // ==============================

        // hub.topicからchannel_idを抽出
        $topicParts = parse_url($topic);
        if ($topicParts === false) {
            $this->logger->warning(
                'WebSub検証リクエストのtopicのパースに失敗しました',
                [
                    'topic' => $topic,
                ]
            );

            return Response::text('', 404);
        }

        $topicScheme = $topicParts['scheme'] ?? null;
        $topicHost = $topicParts['host'] ?? null;
        $topicPath = $topicParts['path'] ?? null;
        if (
            $topicScheme !== 'https'
            || $topicHost !== 'www.youtube.com'
            || ($topicPath !== '/feeds/videos.xml' && $topicPath !== '/xml/feeds/videos.xml')
        ) {
            $this->logger->warning(
                'WebSub検証リクエストのtopicが不正です',
                [
                    'topic' => $topic,
                ]
            );

            return Response::text('', 404);
        }

        $topicQuery = [];
        parse_str($topicParts['query'] ?? '', $topicQuery);

        $channelId = $topicQuery['channel_id'] ?? null;

        if (!is_string($channelId) || $channelId === '') {
            $this->logger->warning(
                'WebSub検証リクエストのtopicにchannel_idが存在しません',
                [
                    'topic' => $topic,
                ]
            );

            return Response::text('', 404);
        }

        // ==============================
        // 4. 購読期限保存
        // ==============================

        // 現在時刻 + リース時間
        $expiresAt = new DateTimeImmutable(
            '+' . (int)$leaseSeconds . ' seconds',
            new DateTimeZone('UTC'),
        );

        $this->platformWebhookSubscriptionRepository->save(
            new PlatformWebhookSubscription(
                platformId: PlatformId::YouTube,
                platformUserId: $channelId,
                expiresAt: $expiresAt,
            )
        );

        $this->logger->info(
            'YouTube WebSubの購読を確認しました',
            [
                'channelId' => $channelId,
                'expiresAt' => DatabaseDateTime::format($expiresAt),
            ]
        );

        return Response::text($challenge);
    }
}
