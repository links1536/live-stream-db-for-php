<?php

declare(strict_types=1);

namespace App\Application\PlatformVideo;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Infrastructure\Logging\ContextLogger;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Throwable;

// App\Application\PlatformVideo\RefreshTwitchPlatformStreams
final class RefreshTwitchPlatformStreams
{
    // Get Streamsへの反映遅れを見込む
    private const int MIN_MINUTES_BEFORE_MISSING_STREAM_END = 10;

    private LoggerInterface $logger;

    public function __construct(
        private PlatformUserRepositoryInterface $platformUserRepository,
        private TwitchStreamRepositoryInterface $twitchStreamRepository,
        private TwitchHelixApiClientInterface $twitchHelixApiClient,
        LoggerInterface $logger,
    ) {
        $this->logger = new ContextLogger($logger, [
            'platform' => 'twitch',
            'operation' => 'platform-stream-refresh',
        ]);
    }

    public function execute(): void
    {
        $checkedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $endableStartedBefore = $checkedAt->modify('-' . self::MIN_MINUTES_BEFORE_MISSING_STREAM_END . ' minutes');

        $registeredUserIds = $this->platformUserRepository->findPlatformUserIdsByPlatformId(PlatformId::Twitch);
        $registered = array_fill_keys($registeredUserIds, true);
        $unendedStreamsByUserId = $this->findUnendedStreamsByUserId();

        // 登録解除したユーザーの未終了配信も確認する
        $userIds = array_values(array_unique([
            ...$registeredUserIds,
            ...array_map('strval', array_keys($unendedStreamsByUserId)),
        ]));

        $endedCount = 0;
        foreach ($userIds as $userId) {
            try {
                $liveStreams = $this->twitchHelixApiClient->findStreamsByUserIds([$userId]);
            } catch (Throwable $e) {
                $this->logger->error(
                    '[Twitch 配信更新] 取得に失敗',
                    [
                        'userId' => $userId,
                        'exception' => $e,
                    ],
                );
                continue;
            }

            if (isset($registered[$userId])) {
                try {
                    $this->twitchStreamRepository->saveAll($liveStreams);
                } catch (Throwable $e) {
                    $this->logger->error(
                        '[Twitch 配信更新] 保存に失敗',
                        [
                            'userId' => $userId,
                            'exception' => $e,
                        ],
                    );
                }
            }

            $endedCount += $this->endMissingStreams(
                $unendedStreamsByUserId[$userId] ?? [],
                $liveStreams,
                $endableStartedBefore,
                $checkedAt,
            );
        }

        if ($endedCount > 0) {
            $this->logger->debug(
                '[Twitch 配信更新] 配信中に見つからない配信を終了',
                [
                    'endedCount' => $endedCount,
                ],
            );
        }
    }

    /**
     * @return array<string, list<TwitchStream>>
     */
    private function findUnendedStreamsByUserId(): array
    {
        try {
            $streams = $this->twitchStreamRepository->findUnended();
        } catch (Throwable $e) {
            $this->logger->error(
                '[Twitch 配信更新] 未終了配信の取得に失敗',
                [
                    'exception' => $e,
                ],
            );
            return [];
        }

        $streamsByUserId = [];
        foreach ($streams as $stream) {
            $streamsByUserId[$stream->getUserId()][] = $stream;
        }

        return $streamsByUserId;
    }

    /**
     * @param list<TwitchStream> $unendedStreams
     * @param array<TwitchStream> $liveStreams
     */
    private function endMissingStreams(
        array $unendedStreams,
        array $liveStreams,
        DateTimeImmutable $endableStartedBefore,
        DateTimeImmutable $checkedAt,
    ): int {
        $liveStreamIds = [];
        foreach ($liveStreams as $liveStream) {
            $liveStreamIds[$liveStream->getId()] = true;
        }

        $endedCount = 0;
        foreach ($unendedStreams as $stream) {
            if (isset($liveStreamIds[$stream->getId()]) || $stream->getStartedAt() > $endableStartedBefore) {
                continue;
            }

            try {
                $this->twitchStreamRepository->end($stream->getId(), $checkedAt);
                $endedCount++;
            } catch (Throwable $e) {
                $this->logger->error(
                    '[Twitch 配信更新] 終了の記録に失敗',
                    [
                        'userId' => $stream->getUserId(),
                        'streamId' => $stream->getId(),
                        'exception' => $e,
                    ],
                );
            }
        }

        return $endedCount;
    }
}
