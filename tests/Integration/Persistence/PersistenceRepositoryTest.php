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
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use RuntimeException;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class PersistenceRepositoryTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = $this->connection()->getConnection();

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (
            [
            'platform_webhook_subscriptions',
            'platform_videos',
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
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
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
            'all locked' => ['all', false, true],
        ];
    }

    #[DataProvider('syncCommandScenarios')]
    public function testSyncCommandsRespectTargetsAndReleaseLocks(string $target, bool $failure, bool $locked): void
    {
        $logger = new NullLogger();
        $users = $this->createMock(PlatformUserRepositoryInterface::class);
        $users->method('findPlatformUserIdsByPlatformId')->willReturn([]);
        $repository = $this->createMock(PlatformWebhookSubscriptionRepositoryInterface::class);
        $replacementCount = $locked || ($failure && $target !== 'all')
            ? 0
            : ($target === 'all' && !$failure ? 2 : 1);
        $repository->expects(self::exactly($replacementCount))
            ->method('replaceAllByPlatformId');
        $twitchClient = $this->createMock(TwitchWebhookClientInterface::class);
        $twitCastingClient = $this->createMock(TwitCastingWebhookClientInterface::class);
        $twitchFetch = $twitchClient->expects(!$locked && $target !== 'twitcasting' ? self::once() : self::never())
            ->method('findAllSubscriptions');
        $twitCastingFetch = $twitCastingClient->expects(!$locked && $target !== 'twitch' ? self::once() : self::never())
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
            self::assertTrue($otherLock->acquire(JobLockName::UpdateWebhooks));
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
            if (!$locked) {
                self::assertTrue($otherLock->acquire(JobLockName::UpdateWebhooks));
            }
        } finally {
            $otherLock->release();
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
            foreach ([
                ['ordinary', 0, null, null, null],
                ['ended', 1, null, '2026-01-01 00:00:00', '2026-01-01 01:00:00'],
                ['live', 1, '2026-01-03 00:00:00', '2026-01-01 00:00:00', null],
                ['unknown', 1, null, null, null],
                ['overdue', 1, '2025-12-31 00:00:00', null, null],
                ['hour', 1, '2026-01-01 01:00:00', null, null],
                ['after-hour', 1, '2026-01-01 01:00:01', null, null],
                ['day', 1, '2026-01-02 00:00:00', null, null],
                ['after-day', 1, '2026-01-02 00:00:01', null, null],
            ] as [$id, $live, $scheduled, $started, $ended]) {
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
        return new Connection(
            sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $this->testEnvironment('DB_HOST'),
                $this->testEnvironment('DB_PORT'),
                $this->testEnvironment('DB_NAME'),
            ),
            $this->testEnvironment('DB_USER'),
            $this->testEnvironment('DB_PASSWORD'),
        );
    }

    private function testEnvironment(string $name): string
    {
        $value = getenv('TEST_' . $name);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        $value = $this->requiredEnvironment($name);

        return $name === 'DB_NAME'
            ? $value . '_test'
            : $value;
    }

    private function requiredEnvironment(string $name): string
    {
        $value = getenv($name);
        self::assertIsString($value, "{$name} must be set for integration tests");
        self::assertNotSame('', $value, "{$name} must not be empty for integration tests");

        return $value;
    }
}
