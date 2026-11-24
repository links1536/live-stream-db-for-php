<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Throwable;

// App\Application\PlatformVideo\EndMissedTwitchStreams
// 終了通知（stream.offline）を取りこぼし、終了日時が入らないまま残ったTwitch配信を終了にする
final class EndMissedTwitchStreams
{
    private LoggerInterface $logger;

    /**
     * Twitchを使わない環境では認証情報を読まずに済むよう、
     * APIクライアントは終了日時の無い配信があるときだけ取り出す
     *
     * @param Closure(): TwitchHelixApiClientInterface $twitchHelixApiClientProvider
     */
    public function __construct(
        private TwitchStreamRepositoryInterface $twitchStreamRepository,
        private Closure $twitchHelixApiClientProvider,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'operation' => 'twitch-missed-stream-end',
        ]);
    }

    public function execute(): void
    {
        $streamIdsByUserId = [];
        foreach ($this->twitchStreamRepository->findUnended() as $stream) {
            $streamIdsByUserId[$stream->getUserId()][] = $stream->getId();
        }

        if ($streamIdsByUserId === []) {
            return;
        }

        try {
            $twitchHelixApiClient = ($this->twitchHelixApiClientProvider)();
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Twitch APIクライアントを用意できないため、未終了配信の確認を見送りました',
                [
                    'exception' => $exception::class,
                ],
            );
            return;
        }

        $endedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $endedCount = 0;

        foreach ($streamIdsByUserId as $userId => $streamIds) {
            $userId = (string) $userId;

            try {
                $liveStreamIds = [];
                foreach ($twitchHelixApiClient->findStreamsByUserIds([$userId]) as $liveStream) {
                    $liveStreamIds[$liveStream->getId()] = true;
                }
            } catch (Throwable $exception) {
                // 配信中かどうか確かめられないユーザーの配信は終了にしない
                $this->logger->warning(
                    'Twitch配信情報を取得できないため、未終了配信の確認を見送りました',
                    [
                        'userId' => $userId,
                        'exception' => $exception::class,
                    ],
                );
                continue;
            }

            foreach ($streamIds as $streamId) {
                if (isset($liveStreamIds[$streamId])) {
                    continue;
                }

                $this->twitchStreamRepository->end($streamId, $endedAt);
                $endedCount++;
            }
        }

        if ($endedCount > 0) {
            $this->logger->debug(
                '終了通知の無い配信を終了',
                [
                    'endedCount' => $endedCount,
                ],
            );
        }
    }
}
