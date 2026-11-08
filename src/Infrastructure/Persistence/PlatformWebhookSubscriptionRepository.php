<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscription;
use App\Domain\PlatformWebhookSubscription\PlatformWebhookSubscriptionRepositoryInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use PDO;
use InvalidArgumentException;
use Throwable;

final class PlatformWebhookSubscriptionRepository implements PlatformWebhookSubscriptionRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(
        PlatformId $platformId,
        string $platformUserId,
        string $eventType = '',
    ): ?PlatformWebhookSubscription {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                platform_user_id,
                event_type,
                lease_expires_at
            FROM platform_webhook_subscriptions
            WHERE platform_id = :platform_id
                AND platform_user_id = :platform_user_id
                AND event_type = :event_type
            LIMIT 1'
        );

        // 値をバインド
        $stmt->execute([
            'platform_id' => $platformId->value,
            'platform_user_id' => $platformUserId,
            'event_type' => $eventType,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false
            ? null
            : $this->mapToEntity($row);
    }

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAllByPlatformId(PlatformId $platformId): array
    {
        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                platform_user_id,
                event_type,
                lease_expires_at
            FROM platform_webhook_subscriptions
            WHERE platform_id = :platform_id'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'platform_id' => $platformId->value,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformWebhookSubscription => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAllByExpired(PlatformId $platformId, DateTimeImmutable $datetime): array
    {
        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                platform_user_id,
                event_type,
                lease_expires_at
            FROM platform_webhook_subscriptions
            WHERE platform_id = :platform_id
                AND lease_expires_at <= :datetime'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'platform_id' => $platformId->value,
            'datetime' => DatabaseDateTime::format($datetime),
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformWebhookSubscription => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @return string[]
     */
    public function findPlatformUserIdsBySubscriptionRequired(
        PlatformId $platformId,
        ?DateTimeImmutable $datetime,
        string $eventType = '',
    ): array {
        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            'SELECT
                users.platform_user_id
            FROM platform_users AS users
            LEFT JOIN platform_webhook_subscriptions AS subscription
                ON subscription.platform_id = users.platform_id
                AND subscription.platform_user_id = users.platform_user_id
                AND subscription.event_type = :event_type
            WHERE users.platform_id = :platform_id
                AND (
                    subscription.platform_user_id IS NULL
                    OR subscription.lease_expires_at <= :datetime
                )
            ORDER BY users.platform_user_id'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'platform_id' => $platformId->value,
            'event_type' => $eventType,
            'datetime' => $datetime === null ? null : DatabaseDateTime::format($datetime),
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): string => (string)$row["platform_user_id"],
            $rows,
        );
    }

    /**
     * @return PlatformWebhookSubscription[]
     */
    public function findAll(): array
    {
        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->query(
            'SELECT
                platform_id,
                platform_user_id,
                event_type,
                lease_expires_at
            FROM platform_webhook_subscriptions'
        );

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformWebhookSubscription => $this->mapToEntity($row),
            $rows,
        );
    }

    public function save(PlatformWebhookSubscription $subscription): void
    {
        $pdo = $this->connection->getConnection();

        // INSERT INTOで新しい行を追加する。
        // ON DUPLICATE KEYはキーの競合を検出する。
        // キーが競合する場合は、UPDATEで既存行を更新する。
        $stmt = $pdo->prepare(
            'INSERT INTO platform_webhook_subscriptions (
                platform_id,
                platform_user_id,
                event_type,
                lease_expires_at
            ) VALUES (
                :platform_id,
                :platform_user_id,
                :event_type,
                :lease_expires_at
            )
            ON DUPLICATE KEY UPDATE
                platform_id = VALUES(platform_id),
                platform_user_id = VALUES(platform_user_id),
                event_type = VALUES(event_type),
                lease_expires_at = VALUES(lease_expires_at)'
        );

        $stmt->execute([
            'platform_id' => $subscription->getPlatformId()->value,
            'platform_user_id' => $subscription->getPlatformUserId(),
            'event_type' => $subscription->getEventType(),
            'lease_expires_at' => DatabaseDateTime::formatNullable($subscription->getExpiresAt()),
        ]);
    }

    /**
     * @param PlatformWebhookSubscription[] $subscriptions
     */
    public function saveAll(array $subscriptions): void
    {
        $pdo = $this->connection->getConnection();

        if ($subscriptions === []) {
            return;
        }

        // カラムを4件ずつ登録するので、 (?, ?, ?, ?) を繰り返す形でつくる
        $placeholders = implode(', ', array_fill(0, count($subscriptions), '(?, ?, ?, ?)'));

        // INSERT INTOで新しい行を追加する。
        // ON DUPLICATE KEYはキーの競合を検出する。
        // キーが競合する場合は、UPDATEで既存行を更新する。
        $stmt = $pdo->prepare(
            sprintf(
                'INSERT INTO platform_webhook_subscriptions (
                    platform_id,
                    platform_user_id,
                    event_type,
                    lease_expires_at
                )
                VALUES %s
                ON DUPLICATE KEY UPDATE
                    platform_id = VALUES(platform_id),
                    platform_user_id = VALUES(platform_user_id),
                    event_type = VALUES(event_type),
                    lease_expires_at = VALUES(lease_expires_at)',
                $placeholders
            )
        );

        $params = [];
        foreach ($subscriptions as $subscription) {
            $params[] =  $subscription->getPlatformId()->value;
            $params[] =  $subscription->getPlatformUserId();
            $params[] =  $subscription->getEventType();
            $params[] =  DatabaseDateTime::formatNullable($subscription->getExpiresAt());
        }

        // 実際の値をバインドして実行
        $stmt->execute($params);
    }

    public function delete(PlatformWebhookSubscription $subscription): void
    {
        $pdo = $this->connection->getConnection();

        $stmt = $pdo->prepare(
            'DELETE FROM platform_webhook_subscriptions
            WHERE platform_id = :platform_id
                AND platform_user_id = :platform_user_id
                AND event_type = :event_type'
        );

        $stmt->execute([
            'platform_id' => $subscription->getPlatformId()->value,
            'platform_user_id' => $subscription->getPlatformUserId(),
            'event_type' => $subscription->getEventType(),
        ]);
    }

    /**
     * @param PlatformWebhookSubscription[] $subscriptions
     */
    public function replaceAllByPlatformId(PlatformId $platformId, array $subscriptions): void
    {
        foreach ($subscriptions as $subscription) {
            if ($subscription->getPlatformId() !== $platformId) {
                throw new InvalidArgumentException('同期対象と異なるプラットフォームの購読情報です');
            }
        }

        $pdo = $this->connection->getConnection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'DELETE FROM platform_webhook_subscriptions
                WHERE platform_id = :platform_id'
            );
            $stmt->execute(['platform_id' => $platformId->value]);
            $this->saveAll($subscriptions);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @param array{
     *     platform_id : string,
     *     platform_user_id : string,
     *     event_type : string,
     *     lease_expires_at : string | null,
     * } $row
     */
    private function mapToEntity(array $row): PlatformWebhookSubscription
    {
        return new PlatformWebhookSubscription(
            platformId: PlatformId::from((int)$row['platform_id']),
            platformUserId: (string)$row['platform_user_id'],
            expiresAt: DatabaseDateTime::parseNullable($row['lease_expires_at']),
            eventType: (string)$row['event_type'],
        );
    }
}
