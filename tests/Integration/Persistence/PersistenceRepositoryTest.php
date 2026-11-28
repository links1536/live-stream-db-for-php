<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Persistence\PlatformUserRepository;
use App\Infrastructure\Persistence\PlatformVideoUpdateTargetRepository;
use App\Infrastructure\Persistence\PlatformWebhookSubscriptionRepository;
use App\Infrastructure\Persistence\TwitchStreamRepository;
use App\Infrastructure\Platform\Twitch\TwitchStream;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchWebhookClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingWebhookClientInterface;
use App\Application\PlatformWebhookSubscription\SyncTwitchWebhookSubscriptions;
use App\Application\PlatformWebhookSubscription\SyncTwitCastingWebhookSubscriptions;
use App\Infrastructure\Lock\JobLock;
use App\Infrastructure\Lock\JobLockName;
use App\Console\Command\SyncAllPlatformWebhookSubscriptionCommand;
use App\Console\Command\SyncTwitchWebhookSubscriptionCommand;
use App\Console\Command\SyncTwitCastingWebhookSubscriptionCommand;
use App\Console\Command\DeleteExpiredPlatformVideosCommand;
use App\Console\Command\UpdateAllPlatformVideosCommand;
use App\Console\Command\UpdateTwitchPlatformStreamsCommand;
use App\Application\PlatformVideo\DeleteExpiredPlatformVideos;
use App\Application\PlatformVideo\RefreshTwitCastingPlatformVideos;
use App\Application\PlatformVideo\RefreshTwitchPlatformStreams;
use App\Application\PlatformVideo\RefreshTwitchPlatformVideos;
use App\Application\PlatformVideo\RefreshYouTubePlatformVideos;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Domain\Twitch\TwitchStreamRepositoryInterface;
use App\Domain\Twitch\TwitchVideoRepositoryInterface;
use App\Domain\TwitCasting\TwitCastingMovieRepositoryInterface;
use App\Domain\YouTube\YouTubeVideoRepositoryInterface;
use App\Infrastructure\Platform\Twitch\TwitchHelixApiClientInterface;
use App\Infrastructure\Platform\TwitCasting\TwitCastingApiClientInterface;
use App\Infrastructure\Platform\YouTube\YouTubeDataApiClientInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use RuntimeException;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class PersistenceRepositoryTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = $this->connection()->getConnection();

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (
                [
                    'platform_webhook_subscriptions',
                    'youtube_videos',
                    'twitcasting_movies',
                    'twitch_streams',
                    'twitch_videos',
                    'platform_users',
                    'platform_video_update_targets',
                    'agency_talents',
                    'talent_platform_display_ids',
                    'agencies',
                    'talents',
                ] as $table
            ) {
                $this->pdo->exec("DELETE FROM {$table}");
            }
        } finally {
            $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    public function testPlatformUserRepositorySavesUpdatesFindsAndDeletes(): void
    {
        $this->pdo->exec("INSERT INTO talents (id, name) VALUES ('talent-1', 'タレント')");
        $repository = new PlatformUserRepository($this->connection());
        $user = new PlatformUser(
            PlatformId::YouTube,
            'channel-1',
            'talent-1',
            '@channel',
            '初期名称',
            'https://example.com/initial.png',
        );

        $repository->save($user);

        $found = $repository->find(PlatformId::YouTube, 'channel-1');
        self::assertNotNull($found);
        self::assertSame('https://example.com/initial.png', $found->getIconUrl());

        $repository->save(new PlatformUser(
            PlatformId::YouTube,
            'channel-1',
            'talent-1',
            '@channel',
            '更新後名称',
            null,
        ));

        $found = $repository->find(PlatformId::YouTube, 'channel-1');
        self::assertNotNull($found);
        self::assertSame('更新後名称', $found->getName());
        self::assertNull($found->getIconUrl());
        self::assertSame(['channel-1'], array_map(
            static fn (PlatformUser $platformUser): string => $platformUser->getPlatformUserId(),
            $repository->findAllByTalentId('talent-1'),
        ));

        $repository->delete($user);
        self::assertNull($repository->find(PlatformId::YouTube, 'channel-1'));
    }

    public function testPlatformVideoUpdateTargetRepositoryKeepsLatestDetectionAndDeletesTargets(): void
    {
        $repository = new PlatformVideoUpdateTargetRepository($this->connection());
        $repository->saveAll([
            new PlatformVideoUpdateTarget(PlatformId::YouTube, 'video-1', new DateTimeImmutable('2026-01-01T00:00:00Z')),
            new PlatformVideoUpdateTarget(PlatformId::YouTube, 'video-2', new DateTimeImmutable('2026-01-01T00:00:00Z')),
        ]);
        $repository->save(new PlatformVideoUpdateTarget(
            PlatformId::YouTube,
            'video-1',
            new DateTimeImmutable('2026-01-02T00:00:00Z'),
        ));

        $target = $repository->find(PlatformId::YouTube, 'video-1');
        self::assertNotNull($target);
        self::assertSame('2026-01-02 00:00:00', $target->getDetectedAt()->format('Y-m-d H:i:s'));
        self::assertEqualsCanonicalizing(['video-1', 'video-2'], $repository->findIdsByPlatformId(PlatformId::YouTube));

        $repository->deleteAllByPlatformIdAndVideoIds(PlatformId::YouTube, ['video-1', 'video-2']);
        self::assertSame([], $repository->findIdsByPlatformId(PlatformId::YouTube));
    }

    public function testPlatformWebhookSubscriptionRepositoryFindsMissingAndExpiredSubscriptions(): void
    {
        $this->pdo->exec("INSERT INTO talents (id, name) VALUES ('talent-1', 'タレント')");
        $userRepository = new PlatformUserRepository($this->connection());
        foreach (['channel-missing', 'channel-expired', 'channel-current'] as $channelId) {
            $userRepository->save(new PlatformUser(
                PlatformId::YouTube,
                $channelId,
                'talent-1',
                '@' . $channelId,
                $channelId,
                'https://example.com/icon.png',
            ));
        }

        $repository = new PlatformWebhookSubscriptionRepository($this->connection());
        $repository->save(new PlatformWebhookSubscription(
            PlatformId::YouTube,
            'channel-expired',
            new DateTimeImmutable('2026-01-01T00:00:00Z'),
        ));
        $repository->save(new PlatformWebhookSubscription(
            PlatformId::YouTube,
            'channel-current',
            new DateTimeImmutable('2026-01-03T00:00:00Z'),
        ));

        self::assertSame(
            ['channel-expired', 'channel-missing'],
            $repository->findPlatformUserIdsBySubscriptionRequired(
                PlatformId::YouTube,
                new DateTimeImmutable('2026-01-02T00:00:00Z'),
            ),
        );

        $subscription = $repository->find(PlatformId::YouTube, 'channel-current');
        self::assertNotNull($subscription);
        self::assertSame('2026-01-03 00:00:00', $subscription->getExpiresAt()?->format('Y-m-d H:i:s'));
    }

    public function testMigrationSplitsExistingSubscriptionsAndPreservesYouTubeLease(): void
    {
        $this->pdo->exec(
            "CREATE TEMPORARY TABLE platform_webhook_subscriptions (
                platform_id INT UNSIGNED NOT NULL,
                platform_user_id VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                lease_expires_at DATETIME NULL,
                PRIMARY KEY (platform_id, platform_user_id)
            ) ENGINE=InnoDB"
        );
        try {
            $this->pdo->exec(
                "INSERT INTO platform_webhook_subscriptions VALUES
                    (1, 'same-user', '2026-10-10 12:00:00'),
                    (2, 'same-user', NULL),
                    (3, 'same-user', NULL)"
            );
            $sql = file_get_contents(__DIR__ . '/../../../database/migrations/08_manage_webhook_subscriptions_by_event.sql');
            self::assertIsString($sql);
            $this->pdo->exec($sql);
            $rows = $this->pdo->query(
                'SELECT platform_id, event_type, lease_expires_at
                FROM platform_webhook_subscriptions
                ORDER BY platform_id, event_type'
            )->fetchAll(PDO::FETCH_ASSOC);
            self::assertSame(['', 'liveend', 'livestart', 'stream.offline', 'stream.online'], array_column($rows, 'event_type'));
            self::assertSame('2026-10-10 12:00:00', $rows[0]['lease_expires_at']);
            foreach (array_slice($rows, 1) as $row) {
                self::assertNull($row['lease_expires_at']);
            }
        } finally {
            $this->pdo->exec('DROP TEMPORARY TABLE platform_webhook_subscriptions');
        }
    }

    public function testSubscriptionsAreSavedSelectedAndDeletedByEvent(): void
    {
        $this->pdo->exec("INSERT INTO talents (id, name) VALUES ('talent-1', 'タレント')");
        $userRepository = new PlatformUserRepository($this->connection());
        foreach ([PlatformId::Twitch, PlatformId::TwitCasting] as $platformId) {
            $userRepository->save(new PlatformUser($platformId, 'user-1', 'talent-1', '@user', 'user', null));
        }
        $repository = new PlatformWebhookSubscriptionRepository($this->connection());
        $online = new PlatformWebhookSubscription(PlatformId::Twitch, 'user-1', null, 'stream.online');
        $offline = new PlatformWebhookSubscription(PlatformId::Twitch, 'user-1', null, 'stream.offline');
        $repository->save($online);
        self::assertSame([], $repository->findPlatformUserIdsBySubscriptionRequired(PlatformId::Twitch, null, 'stream.online'));
        self::assertSame(['user-1'], $repository->findPlatformUserIdsBySubscriptionRequired(PlatformId::Twitch, null, 'stream.offline'));
        $repository->saveAll([
            $offline,
            new PlatformWebhookSubscription(PlatformId::TwitCasting, 'user-1', null, 'livestart'),
            new PlatformWebhookSubscription(PlatformId::TwitCasting, 'user-1', null, 'liveend'),
        ]);
        $repository->save($online);
        self::assertCount(4, $repository->findAll());
        self::assertCount(2, $repository->findAllByPlatformId(PlatformId::Twitch));
        self::assertSame('liveend', $repository->find(PlatformId::TwitCasting, 'user-1', 'liveend')?->getEventType());
        $repository->delete($offline);
        self::assertNull($repository->find(PlatformId::Twitch, 'user-1', 'stream.offline'));
        self::assertNotNull($repository->find(PlatformId::Twitch, 'user-1', 'stream.online'));
        self::assertSame(['user-1'], $repository->findPlatformUserIdsBySubscriptionRequired(PlatformId::Twitch, null, 'stream.offline'));
        $repository->saveAll([]);
        self::assertCount(3, $repository->findAll());

        // 未知のイベント名も構造変更なしで保存でき、他プラットフォームや大文字小文字と混同しない。
        $future = new PlatformWebhookSubscription(PlatformId::Twitch, 'user-1', null, 'future.event');
        $repository->saveAll([
            $future,
            new PlatformWebhookSubscription(PlatformId::Twitch, 'user-1', null, 'Future.Event'),
            new PlatformWebhookSubscription(PlatformId::TwitCasting, 'user-1', null, 'future.event'),
        ]);
        $repository->delete($future);
        self::assertNull($repository->find(PlatformId::Twitch, 'user-1', 'future.event'));
        self::assertNotNull($repository->find(PlatformId::Twitch, 'user-1', 'Future.Event'));
        self::assertNotNull($repository->find(PlatformId::TwitCasting, 'user-1', 'future.event'));
    }

    public function testSubscriptionSnapshotIsPlatformScopedAndAtomic(): void
    {
        $this->pdo->exec("INSERT INTO talents (id, name) VALUES ('talent-1', 'タレント')");
        $users = new PlatformUserRepository($this->connection());
        foreach (PlatformId::cases() as $platform) {
            $users->save(new PlatformUser($platform, 'user-1', 'talent-1', '@user', 'user', null));
        }
        $repository = new PlatformWebhookSubscriptionRepository($this->connection());
        $youtube = new PlatformWebhookSubscription(PlatformId::YouTube, 'user-1', new DateTimeImmutable('2026-10-10'));
        $twitCasting = new PlatformWebhookSubscription(PlatformId::TwitCasting, 'user-1', null, 'livestart');
        $old = new PlatformWebhookSubscription(PlatformId::Twitch, 'user-1', null, 'stream.offline');
        $current = new PlatformWebhookSubscription(PlatformId::Twitch, 'user-1', null, 'stream.online');
        $repository->saveAll([$youtube, $twitCasting, $old]);
        $repository->replaceAllByPlatformId(PlatformId::Twitch, [$current]);
        self::assertNull($repository->find(PlatformId::Twitch, 'user-1', 'stream.offline'));
        self::assertNotNull($repository->find(PlatformId::Twitch, 'user-1', 'stream.online'));
        self::assertNotNull($repository->find(PlatformId::TwitCasting, 'user-1', 'livestart'));
        self::assertSame('2026-10-10', $repository->find(PlatformId::YouTube, 'user-1')?->getExpiresAt()?->format('Y-m-d'));
        try {
            $repository->replaceAllByPlatformId(PlatformId::Twitch, [
                new PlatformWebhookSubscription(PlatformId::Twitch, 'missing-user', null, 'stream.online'),
            ]);
            self::fail('Missing user must violate the foreign key');
        } catch (\PDOException) {
            self::assertNotNull($repository->find(PlatformId::Twitch, 'user-1', 'stream.online'));
        }
        try {
            $repository->replaceAllByPlatformId(PlatformId::Twitch, [$twitCasting]);
            self::fail('Mixed platforms must be rejected');
        } catch (\InvalidArgumentException) {
            self::assertNotNull($repository->find(PlatformId::Twitch, 'user-1', 'stream.online'));
        }
        $repository->replaceAllByPlatformId(PlatformId::Twitch, []);
        self::assertSame([], $repository->findAllByPlatformId(PlatformId::Twitch));
        self::assertCount(2, $repository->findAll());
    }

    public static function syncCommandScenarios(): array
    {
        return [
            'all' => ['all', false, false],
            'Twitch' => ['twitch', false, false],
            'TwitCasting' => ['twitcasting', false, false],
            'all failure' => ['all', true, false],
            'Twitch failure' => ['twitch', true, false],
            'TwitCasting failure' => ['twitcasting', true, false],
            // lockedはTwitchの購読ロックだけが使用中
            'all locked' => ['all', false, true],
            'Twitch locked' => ['twitch', false, true],
            'TwitCasting while Twitch locked' => ['twitcasting', false, true],
        ];
    }

    #[DataProvider('syncCommandScenarios')]
    public function testSyncCommandsRespectTargetsAndReleaseLocks(string $target, bool $failure, bool $locked): void
    {
        $logger = new NullLogger();
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn([]);
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $twitchFetched = $target !== 'twitcasting' && !$locked;
        $twitCastingFetched = $target !== 'twitch';
        $failedPlatform = $failure ? ($target === 'twitch' ? 'twitch' : 'twitcasting') : null;
        $replacementCount = (int) ($twitchFetched && $failedPlatform !== 'twitch')
            + (int) ($twitCastingFetched && $failedPlatform !== 'twitcasting');
        $repository->expects(self::exactly($replacementCount))
            ->method('replaceAllByPlatformId');
        $twitchClient = $this->createMock(TwitchWebhookClientInterface::class);
        $twitCastingClient = $this->createMock(TwitCastingWebhookClientInterface::class);
        $twitchFetch = $twitchClient->expects($twitchFetched ? self::once() : self::never())
            ->method('findAllSubscriptions');
        $twitCastingFetch = $twitCastingClient->expects($twitCastingFetched ? self::once() : self::never())
            ->method('findAllSubscriptions');
        $twitchFetch->willReturn([]);
        $twitCastingFetch->willReturn([]);
        if ($failure) {
            ($target === 'twitch' ? $twitchFetch : $twitCastingFetch)->willThrowException(new RuntimeException('fetch failed'));
        }
        $twitchSync = new SyncTwitchWebhookSubscriptions($users, $repository, $twitchClient, $logger);
        $twitCastingSync = new SyncTwitCastingWebhookSubscriptions($users, $repository, $twitCastingClient, $logger);
        $jobLock = new JobLock($this->connection(), $logger);
        $command = match ($target) {
            'all' => new SyncAllPlatformWebhookSubscriptionCommand($jobLock, $twitchSync, $twitCastingSync),
            'twitch' => new SyncTwitchWebhookSubscriptionCommand($jobLock, $twitchSync),
            'twitcasting' => new SyncTwitCastingWebhookSubscriptionCommand($jobLock, $twitCastingSync),
        };
        $otherLock = new JobLock($this->connection(), $logger);
        if ($locked) {
            self::assertTrue($otherLock->acquire(JobLockName::UpdateTwitchWebhooks));
        }
        try {
            if ($failure) {
                try {
                    $command->execute();
                    self::fail('Fetch failure must propagate');
                } catch (RuntimeException $exception) {
                    self::assertSame('fetch failed', $exception->getMessage());
                }
            } else {
                self::assertSame(0, $command->execute());
            }
        } finally {
            $otherLock->release();
        }

        $this->assertLocksAreFree([JobLockName::UpdateTwitchWebhooks, JobLockName::UpdateTwitCastingWebhooks]);
    }

    /**
     * @param list<JobLockName> $lockNames
     */
    private function assertLocksAreFree(array $lockNames): void
    {
        foreach ($lockNames as $lockName) {
            $checker = new JobLock($this->connection(), new NullLogger());
            try {
                self::assertTrue($checker->acquire($lockName), $lockName->value . ' must be released');
            } finally {
                $checker->release();
            }
        }
    }

    public function testTwitchStreamRepositoryBulkUpsertsAndPreservesEndTime(): void
    {
        // 実際の移行SQLと同じ構造の一時テーブルで検証する。
        $migration = file_get_contents(__DIR__ . '/../../../database/migrations/07_split_platform_videos.sql');
        self::assertIsString($migration);
        $start = strpos($migration, 'CREATE TABLE twitch_streams (');
        self::assertNotFalse($start);
        $end = strpos($migration, ';', $start);
        self::assertNotFalse($end);
        $schema = substr($migration, $start, $end - $start + 1);
        $schema = str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', $schema);
        $connection = $this->connection();
        $pdo = $connection->getConnection();
        $pdo->exec($schema);
        try {
            $repository = new TwitchStreamRepository($connection);
            $first = new TwitchStream('stream-1', 'user-1', '配信1', 'https://example.com/1.jpg', new DateTimeImmutable('2026-10-04T00:00:00Z'));
            $second = new TwitchStream('stream-2', 'user-2', '配信2', 'https://example.com/2.jpg', new DateTimeImmutable('2026-10-04T01:00:00Z'));
            $repository->saveAll([$first, $second]);
            self::assertSame('配信1', $repository->find('stream-1')?->getTitle());
            self::assertSame('配信2', $repository->find('stream-2')?->getTitle());
            $repository->end('stream-1', new DateTimeImmutable('2026-10-04T02:00:00Z'));
            $updated = new TwitchStream('stream-1', 'user-1', '更新後', 'https://example.com/updated.jpg', $first->getStartedAt());
            $repository->saveAll([$updated, $second]);
            self::assertSame('更新後', $repository->find('stream-1')?->getTitle());
            self::assertSame('https://example.com/updated.jpg', $repository->find('stream-1')?->getThumbnailUrl());
            $stmt = $pdo->query("SELECT ended_at FROM twitch_streams WHERE stream_id = 'stream-1'");
            self::assertSame('2026-10-04 02:00:00', $stmt->fetchColumn());
            $repository->saveAll([$updated, $second], new DateTimeImmutable('2026-10-04T03:00:00Z'));
            $stmt = $pdo->query('SELECT ended_at FROM twitch_streams ORDER BY stream_id');
            self::assertSame(['2026-10-04 03:00:00', '2026-10-04 03:00:00'], $stmt->fetchAll(PDO::FETCH_COLUMN));
            $repository->saveAll([]);
            $stmt = $pdo->query('SELECT COUNT(*) FROM twitch_streams');
            self::assertSame(2, (int)$stmt->fetchColumn());
        } finally {
            $pdo->exec('DROP TEMPORARY TABLE twitch_streams');
        }
    }

    public function testTwitchStreamRepositoryFindsOnlyStreamsWithoutEndTime(): void
    {
        // 実際の移行SQLと同じ構造の一時テーブルで検証する
        $migration = file_get_contents(__DIR__ . '/../../../database/migrations/07_split_platform_videos.sql');
        self::assertIsString($migration);
        $start = strpos($migration, 'CREATE TABLE twitch_streams (');
        self::assertNotFalse($start);
        $end = strpos($migration, ';', $start);
        self::assertNotFalse($end);
        $schema = str_replace('CREATE TABLE', 'CREATE TEMPORARY TABLE', substr($migration, $start, $end - $start + 1));
        $connection = $this->connection();
        $pdo = $connection->getConnection();
        $pdo->exec($schema);
        try {
            $repository = new TwitchStreamRepository($connection);
            self::assertSame([], $repository->findUnended());

            $repository->saveAll([
                new TwitchStream('stream-b', 'user-2', '未終了2', 'https://example.com/b.jpg', new DateTimeImmutable('2026-10-21T11:58:00Z')),
                new TwitchStream('stream-a', 'user-1', '未終了1', 'https://example.com/a.jpg', new DateTimeImmutable('2026-10-20T00:00:00Z')),
                new TwitchStream('stream-c', 'user-1', '終了済み', 'https://example.com/c.jpg', new DateTimeImmutable('2026-10-22T00:00:00Z')),
            ]);
            $repository->end('stream-c', new DateTimeImmutable('2026-10-22T01:00:00Z'));

            $streams = $repository->findUnended();
            self::assertSame(['stream-a', 'stream-b'], array_map(static fn (TwitchStream $stream): string => $stream->getId(), $streams));
            self::assertSame(['user-1', 'user-2'], array_map(static fn (TwitchStream $stream): string => $stream->getUserId(), $streams));
            self::assertSame('未終了2', $streams[1]->getTitle());
            self::assertSame('2026-10-21 11:58:00', $streams[1]->getStartedAt()->format('Y-m-d H:i:s'));

            // 終了日時を入れた配信は対象から外れる
            $repository->end('stream-a', new DateTimeImmutable('2026-11-23T03:40:00Z'));
            self::assertSame(['stream-b'], array_map(static fn (TwitchStream $stream): string => $stream->getId(), $repository->findUnended()));
        } finally {
            $pdo->exec('DROP TEMPORARY TABLE twitch_streams');
        }
    }

    public function testDeleteExpiredCommandSkipsOnlyTablesWhoseUpdateLockIsHeld(): void
    {
        /** @var array<string, DateTimeImmutable> $deleted */
        $deleted = [];
        $youTube = $this->createMock(YouTubeVideoRepositoryInterface::class);
        $youTube->method('deleteExpiredBefore')->willReturnCallback(
            static function (DateTimeImmutable $expiredBefore) use (&$deleted): int {
                $deleted['youtube_videos'] = $expiredBefore;
                return 0;
            },
        );
        $twitCasting = $this->createMock(TwitCastingMovieRepositoryInterface::class);
        $twitCasting->method('deleteExpiredBefore')->willReturnCallback(
            static function (DateTimeImmutable $expiredBefore) use (&$deleted): int {
                $deleted['twitcasting_movies'] = $expiredBefore;
                return 0;
            },
        );
        $streams = $this->createMock(TwitchStreamRepositoryInterface::class);
        $streams->method('deleteExpiredBefore')->willReturnCallback(
            static function (DateTimeImmutable $expiredBefore) use (&$deleted): int {
                $deleted['twitch_streams'] = $expiredBefore;
                return 0;
            },
        );
        $videos = $this->createMock(TwitchVideoRepositoryInterface::class);
        $videos->method('deleteExpiredBefore')->willReturnCallback(
            static function (DateTimeImmutable $expiredBefore) use (&$deleted): int {
                $deleted['twitch_videos'] = $expiredBefore;
                return 0;
            },
        );
        $logger = new NullLogger();
        $command = new DeleteExpiredPlatformVideosCommand(
            new JobLock($this->connection(), $logger),
            new DeleteExpiredPlatformVideos($youTube, $twitCasting, $streams, $videos, $logger),
        );

        $otherLock = new JobLock($this->connection(), $logger);
        self::assertTrue($otherLock->acquire(JobLockName::UpdateTwitchStreams));
        try {
            self::assertSame(0, $command->execute());
        } finally {
            $otherLock->release();
        }

        self::assertSame(['youtube_videos', 'twitcasting_movies', 'twitch_videos'], array_keys($deleted));
        self::assertCount(1, array_unique(array_map(
            static fn (DateTimeImmutable $expiredBefore): string => $expiredBefore->format(DATE_ATOM),
            $deleted,
        )));
        $this->assertLocksAreFree([
            JobLockName::UpdateYouTubeVideos,
            JobLockName::UpdateTwitCastingVideos,
            JobLockName::UpdateTwitchStreams,
            JobLockName::UpdateTwitchVideos,
        ]);
    }

    public function testTwitchStreamCommandIsNotBlockedByAnotherPlatformVideoLock(): void
    {
        $calls = [];
        $logger = new NullLogger();
        $command = new UpdateTwitchPlatformStreamsCommand(
            new JobLock($this->connection(), $logger),
            new RefreshTwitchPlatformStreams(
                $this->recordingPlatformUsers('twitch-streams', $calls),
                $this->createMock(TwitchStreamRepositoryInterface::class),
                $this->createMock(TwitchHelixApiClientInterface::class),
                $logger,
            ),
        );

        $otherLock = new JobLock($this->connection(), $logger);
        self::assertTrue($otherLock->acquire(JobLockName::UpdateYouTubeVideos));
        try {
            self::assertSame(0, $command->execute());
        } finally {
            $otherLock->release();
        }

        self::assertSame(['twitch-streams'], $calls);
        $this->assertLocksAreFree([JobLockName::UpdateTwitchStreams]);
    }

    public function testUpdateAllVideosSkipsOnlyThePlatformWhoseLockIsHeld(): void
    {
        $calls = [];
        $logger = new NullLogger();
        $command = new UpdateAllPlatformVideosCommand(
            new JobLock($this->connection(), $logger),
            new RefreshYouTubePlatformVideos(
                $this->recordingPlatformUsers('youtube', $calls),
                $this->createMock(YouTubeVideoRepositoryInterface::class),
                $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class),
                $this->createMock(YouTubeDataApiClientInterface::class),
                $logger,
            ),
            new RefreshTwitCastingPlatformVideos(
                $this->recordingPlatformUsers('twitcasting', $calls),
                $this->createMock(TwitCastingMovieRepositoryInterface::class),
                $this->createMock(PlatformVideoUpdateTargetRepositoryInterface::class),
                $this->createMock(TwitCastingApiClientInterface::class),
                $logger,
            ),
            new RefreshTwitchPlatformStreams(
                $this->recordingPlatformUsers('twitch-streams', $calls),
                $this->createMock(TwitchStreamRepositoryInterface::class),
                $this->createMock(TwitchHelixApiClientInterface::class),
                $logger,
            ),
            new RefreshTwitchPlatformVideos(
                $this->recordingPlatformUsers('twitch-videos', $calls),
                $this->createMock(TwitchVideoRepositoryInterface::class),
                $this->createMock(TwitchHelixApiClientInterface::class),
                $logger,
            ),
        );

        $otherLock = new JobLock($this->connection(), $logger);
        self::assertTrue($otherLock->acquire(JobLockName::UpdateTwitchStreams));
        try {
            self::assertSame(0, $command->execute());
        } finally {
            $otherLock->release();
        }

        self::assertSame(['youtube', 'twitcasting', 'twitch-videos'], $calls);
        $this->assertLocksAreFree([
            JobLockName::UpdateYouTubeVideos,
            JobLockName::UpdateTwitCastingVideos,
            JobLockName::UpdateTwitchStreams,
            JobLockName::UpdateTwitchVideos,
        ]);
    }

    /**
     * @param list<string> $calls
     */
    private function recordingPlatformUsers(string $label, array &$calls): PlatformUserRepositoryInterface
    {
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturnCallback(
            static function () use ($label, &$calls): array {
                $calls[] = $label;
                return [];
            },
        );

        return $users;
    }

    public function testYouTubeRefreshGroupsCoverBoundariesAndMoveWithTime(): void
    {
        $connection = $this->connection();
        $pdo = $connection->getConnection();
        $pdo->beginTransaction();
        try {
            $pdo->exec('DELETE FROM youtube_videos');
            $statement = $pdo->prepare(
                'INSERT INTO youtube_videos
                (video_id, channel_id, title, thumbnail_url, privacy_status,
                    is_live_streaming, scheduled_start_at, actual_start_at, actual_end_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            );
            foreach (
                [
                ['ordinary', 0, null, null, null],
                ['ended', 1, null, '2026-01-01 00:00:00', '2026-01-01 01:00:00'],
                ['live', 1, '2026-01-03 00:00:00', '2026-01-01 00:00:00', null],
                ['unknown', 1, null, null, null],
                ['overdue', 1, '2025-12-31 00:00:00', null, null],
                ['hour', 1, '2026-01-01 01:00:00', null, null],
                ['after-hour', 1, '2026-01-01 01:00:01', null, null],
                ['day', 1, '2026-01-02 00:00:00', null, null],
                ['after-day', 1, '2026-01-02 00:00:01', null, null],
                ] as [$id, $live, $scheduled, $started, $ended]
            ) {
                $statement->execute([$id, 'channel', '動画', '', 'public', $live, $scheduled, $started, $ended]);
            }
            $repository = new \App\Infrastructure\Persistence\YouTubeVideoRepository($connection);
            $now = new DateTimeImmutable('2026-01-01T09:00:00+09:00');
            self::assertEqualsCanonicalizing(
                ['live', 'unknown', 'overdue', 'hour'],
                $repository->findIdsForRefresh(\App\Domain\YouTube\YouTubeVideoRefreshGroup::Frequent, $now),
            );
            self::assertEqualsCanonicalizing(
                ['after-hour', 'day'],
                $repository->findIdsForRefresh(\App\Domain\YouTube\YouTubeVideoRefreshGroup::Normal, $now),
            );
            self::assertEqualsCanonicalizing(
                ['ordinary', 'ended', 'after-day'],
                $repository->findIdsForRefresh(\App\Domain\YouTube\YouTubeVideoRefreshGroup::Slow, $now),
            );
            self::assertEqualsCanonicalizing(
                ['live', 'unknown', 'overdue', 'hour', 'after-hour'],
                $repository->findIdsForRefresh(
                    \App\Domain\YouTube\YouTubeVideoRefreshGroup::Frequent,
                    $now->modify('+1 second'),
                ),
            );
        } finally {
            $pdo->rollBack();
        }
    }

    private function connection(): Connection
    {
        return TestDatabase::connection();
    }
}
