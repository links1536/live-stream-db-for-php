<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Persistence\PlatformUserRepository;
use App\Infrastructure\Persistence\PlatformVideoRepository;
use App\Infrastructure\Persistence\PlatformVideoUpdateTargetRepository;
use App\Infrastructure\Persistence\PlatformWebhookSubscriptionRepository;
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

    public function testPlatformVideoRepositorySavesFindsAndDeletesExpiredVideos(): void
    {
        $this->pdo->exec("INSERT INTO talents (id, name) VALUES ('talent-1', 'タレント')");
        (new PlatformUserRepository($this->connection()))->save(new PlatformUser(
            PlatformId::YouTube,
            'channel-1',
            'talent-1',
            '@channel',
            'チャンネル',
            'https://example.com/icon.png',
        ));
        $repository = new PlatformVideoRepository($this->connection());
        $repository->saveAll([
            $this->video('video-old', PlatformVideoStatus::Video, '2026-01-01T00:00:00Z'),
            $this->video('video-live-ended', PlatformVideoStatus::LiveEnded, '2026-01-03T00:00:00Z', '2026-01-01T00:00:00Z'),
            $this->video('video-current', PlatformVideoStatus::Upcoming, '2026-01-03T00:00:00Z', null, true),
        ]);

        $found = $repository->find(PlatformId::YouTube, 'video-current');
        self::assertNotNull($found);
        self::assertSame(PlatformVideoStatus::Upcoming, $found->getStatus());
        self::assertSame(PrivacyStatus::Public, $found->getPrivacyStatus());
        self::assertTrue($found->getIsRequirePassPhrase());

        $notPassphraseProtected = $repository->find(PlatformId::YouTube, 'video-old');
        self::assertNotNull($notPassphraseProtected);
        self::assertFalse($notPassphraseProtected->getIsRequirePassPhrase());

        self::assertEqualsCanonicalizing(
            ['video-old', 'video-live-ended', 'video-current'],
            $repository->findIdsByPlatformId(PlatformId::YouTube),
        );

        self::assertSame(2, $repository->deleteExpired(
            new DateTimeImmutable('2026-01-02T00:00:00Z'),
            new DateTimeImmutable('2026-01-02T00:00:00Z'),
        ));
        self::assertCount(1, $repository->findAllByPlatformUserId(PlatformId::YouTube, 'channel-1'));

        $repository->delete($found);
        self::assertNull($repository->find(PlatformId::YouTube, 'video-current'));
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

    private function video(
        string $videoId,
        PlatformVideoStatus $status,
        string $publishedAt,
        ?string $actualEndAt = null,
        bool $isRequirePassPhrase = false,
    ): PlatformVideo {
        return new PlatformVideo(
            PlatformId::YouTube,
            $videoId,
            'channel-1',
            $videoId,
            'https://example.com/thumbnail.jpg',
            $status,
            PrivacyStatus::Public,
            $isRequirePassPhrase,
            new DateTimeImmutable($publishedAt),
            null,
            null,
            $actualEndAt === null ? null : new DateTimeImmutable($actualEndAt),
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
