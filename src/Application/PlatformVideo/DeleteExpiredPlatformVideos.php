<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Infrastructure\Logging\ContextLogger;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use DateTimeZone;

// App\Application\PlatformVideo\DeleteExpiredPlatformVideos
final class DeleteExpiredPlatformVideos
{
    private const RETENTION_DAYS = 2;

    public function __construct(
        private PlatformVideoRepositoryInterface $platformVideoRepository,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'operation' => 'platform-video-expiration-delete',
        ]);
    }

    private LoggerInterface $logger;

    public function execute(): void
    {
        $jst = new DateTimeZone('Asia/Tokyo');
        $utc = new DateTimeZone('UTC');

        // 管理上の日付境界はJST 0:00
        // 2日前のJST 0:00より前に終了した配信を削除対象とする
        $expiredBefore = new DateTimeImmutable('today', $jst);
        $expiredBefore = $expiredBefore
            ->modify('-' . self::RETENTION_DAYS . ' days')
            ->setTimezone($utc);

        // 削除を実行
        // 現状だと動画と配信で分ける理由がないので、同じ値を渡す
        $deleteCount = $this->platformVideoRepository->deleteExpired($expiredBefore, $expiredBefore);

        if ($deleteCount > 0) {
            $this->logger->debug(
                '期限切れ動画を削除',
                [
                    'deletedCount' => $deleteCount,
                ],
            );
        }
    }
}
