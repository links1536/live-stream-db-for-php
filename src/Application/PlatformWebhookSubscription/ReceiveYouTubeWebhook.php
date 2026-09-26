<?php

declare(strict_types=1);

namespace App\Application\PlatformWebhookSubscription;

use App\Domain\Platform\PlatformId;
use App\Infrastructure\Platform\YouTube\YouTubeWebhookConfig;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Database\DatabaseDateTime;
use App\Infrastructure\Http\RequestBodyProviderInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Http\Response;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use SimpleXMLElement;

// App\Application\PlatformWebhookSubscription\ReceiveYouTubeWebhook
final class ReceiveYouTubeWebhook
{
    public function __construct(
        private YouTubeWebhookConfig $webhookConfig,
        private PlatformVideoUpdateTargetRepositoryInterface $platformVideoUpdateTargetRepository,
        private RequestBodyProviderInterface $requestBodyProvider,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'youtube',
            'operation' => 'webhook-receive',
        ]);
    }

    private LoggerInterface $logger;

    /**
     * @return Response
     */
    public function execute(): Response
    {
        // ==============================
        // 1. 通知受信（POST）
        // ==============================

        // 生データ取得（※署名検証のため加工禁止）
        $rawBody = $this->requestBodyProvider->getBody();
        if ($rawBody === false || $rawBody === '') {
            return Response::text('', 400);
        }

        // ------------------------------
        // 2. 署名検証（hub.secret）
        // ------------------------------

        $webhookSecret = $this->webhookConfig->getSecret();
        $signatureHeader = $_SERVER['HTTP_X_HUB_SIGNATURE'] ?? null;

        $hasWebhookSecret = $webhookSecret !== null;
        $hasSignatureHeader = $signatureHeader !== null;

        // 片方だけ存在する場合は不一致
        if ($hasWebhookSecret !== $hasSignatureHeader) {
            if ($webhookSecret === null) {
                $this->logger->error('署名検証用Secretが未設定です');
            }
            if ($signatureHeader === null) {
                $this->logger->error('署名ヘッダーがありません');
            }
            return Response::text('', 403);
        }

        if ($hasWebhookSecret && $hasSignatureHeader) {
            $expectedSignature = 'sha1=' . hash_hmac('sha1', $rawBody, $webhookSecret);

            if (!hash_equals($expectedSignature, $signatureHeader)) {
                // 署名不一致 → 偽通知
                $this->logger->error('署名が一致しません');
                return Response::text('', 403);
            }
        }

        // ==============================
        // 3. XML 解析
        // ==============================
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($rawBody);
        if ($xml === false) {
            libxml_clear_errors();
            $this->logger->error('Webhook XMLの解析に失敗');
            return Response::text('', 400);
        }


        // ==============================
        // 4. パース
        // ==============================

        // 名前空間
        $xml->registerXPathNamespace('atom', 'http://www.w3.org/2005/Atom');
        $xml->registerXPathNamespace('yt', 'http://www.youtube.com/xml/schemas/2015');

        $entries = $xml->entry;
        if ($this->invalidNode($entries)) {
            return Response::text('', 200);
        }

        $updates = [];
        foreach ($entries as $entry) {
            $videoIdNodes = $entry->xpath("yt:videoId");
            $updatedNodes = $entry->updated;

            if (
                $this->invalidNode($videoIdNodes)
                || $this->invalidNode($updatedNodes)
            ) {
                continue;
            }

            $videoId = trim((string)$videoIdNodes[0]);
            $updatedAt = trim((string)$updatedNodes[0]);

            if ($videoId === '' || $updatedAt === '') {
                continue;
            }

            $this->logger->debug(
                'Webhook動画更新を受信',
                [
                  'videoId' => $videoId,
                 'updatedAt' => $updatedAt,
                ],
            );

            $updates[] = new PlatformVideoUpdateTarget(
                platformId: PlatformId::YouTube,
                videoId: $videoId,
                detectedAt: new DateTimeImmutable($updatedAt),
            );
        }

        if (count($updates) === 1) {
            $this->platformVideoUpdateTargetRepository->save($updates[0]);
        } elseif (count($updates) > 1) {
            $this->platformVideoUpdateTargetRepository->saveAll($updates);
        }
        // 通知するものがない場合も 200 を返す
        return Response::text('', 200);
    }

    private function invalidNode(mixed $node): bool
    {
        return $node === false
            || $node === null
            || $node === [];
    }
}
