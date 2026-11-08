<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformUser\PlatformUser;
use App\Domain\PlatformUser\PlatformUserRepositoryInterface;
use App\Infrastructure\Database\Connection;
use PDO;

final class PlatformUserRepository implements PlatformUserRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(
        PlatformId $platformId,
        string $platformUserId,
    ): ?PlatformUser {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                platform_user_id,
                talent_id,
                display_id,
                name,
                icon_url
            FROM platform_users
            WHERE platform_id = :platform_id
                AND platform_user_id = :platform_user_id
            LIMIT 1'
        );

        // 値をバインド
        $stmt->execute([
            'platform_id' => $platformId->value,
            'platform_user_id' => $platformUserId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false
            ? null
            : $this->mapToEntity($row);
    }

    /**
     * @return string[]
     */
    public function findPlatformUserIdsByPlatformId(PlatformId $platformId): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_user_id
            FROM platform_users
            WHERE platform_id = :platform_id'
        );

        // 値をバインド
        $stmt->execute([
            'platform_id' => $platformId->value,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): string => $row['platform_user_id'],
            $rows,
        );
    }

    /**
     * @return PlatformUser[]
     */
    public function findAllByTalentId(string $talentId): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                platform_user_id,
                talent_id,
                display_id,
                name,
                icon_url
            FROM platform_users
            WHERE talent_id = :talent_id'
        );

        // 値をバインド
        $stmt->execute([
            'talent_id' => $talentId,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformUser => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @return PlatformUser[]
     */
    public function findAllByPlatformId(PlatformId $platformId): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                platform_user_id,
                talent_id,
                display_id,
                name,
                icon_url
            FROM platform_users
            WHERE platform_id = :platform_id'
        );

        // 値をバインド
        $stmt->execute([
            'platform_id' => $platformId->value,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformUser => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @return PlatformUser[]
     */
    public function findAll(): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->query(
            'SELECT
                platform_id,
                platform_user_id,
                talent_id,
                display_id,
                name,
                icon_url
            FROM platform_users'
        );

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformUser => $this->mapToEntity($row),
            $rows,
        );
    }

    public function save(PlatformUser $user): void
    {
        $pdo = $this->connection->getConnection();

        // INSERT INTOで新しい行を追加する。
        // ON DUPLICATE KEYはキーの競合を検出する。
        // キーが競合する場合は、UPDATEで既存行を更新する。
        $stmt = $pdo->prepare(
            'INSERT INTO platform_users (
                platform_id,
                platform_user_id,
                talent_id,
                display_id,
                name,
                icon_url
            ) VALUES (
                :platform_id,
                :platform_user_id,
                :talent_id,
                :display_id,
                :name,
                :icon_url
            )
            ON DUPLICATE KEY UPDATE
                talent_id = VALUES(talent_id),
                display_id = VALUES(display_id),
                name = VALUES(name),
                icon_url = VALUES(icon_url)'
        );

        $stmt->execute([
            'platform_id' => $user->getPlatformId()->value,
            'platform_user_id' => $user->getPlatformUserId(),
            'talent_id' => $user->getTalentId(),
            'display_id' => $user->getDisplayId(),
            'name' => $user->getName(),
            'icon_url' => $user->getIconUrl(),
        ]);
    }

    /**
     * @param PlatformUser[] $users
     */
    public function saveAll(array $users): void
    {
        $pdo = $this->connection->getConnection();

        // (?, ?, ?...) を繰り返す形でつくる
        $placeholders = implode(', ', array_fill(0, count($users), '(?, ?, ?, ?, ?, ?)'));

        // INSERT INTOで新しい行を追加する。
        // ON DUPLICATE KEYはキーの競合を検出する。
        // キーが競合する場合は、UPDATEで既存行を更新する。
        $stmt = $pdo->prepare(
            sprintf(
                'INSERT INTO platform_users (
                    platform_id,
                    platform_user_id,
                    talent_id,
                    display_id,
                    name,
                    icon_url
                )
                VALUES %s
                ON DUPLICATE KEY UPDATE
                    talent_id = VALUES(talent_id),
                    display_id = VALUES(display_id),
                    name = VALUES(name),
                    icon_url = VALUES(icon_url)',
                $placeholders
            )
        );

        $params = [];
        foreach ($users as $user) {
            $params[] = $user->getPlatformId()->value;
            $params[] = $user->getPlatformUserId();
            $params[] = $user->getTalentId();
            $params[] = $user->getDisplayId();
            $params[] = $user->getName();
            $params[] = $user->getIconUrl();
        }

        // 実際の値をバインドして実行
        $stmt->execute($params);
    }

    public function delete(PlatformUser $user): void
    {
        $pdo = $this->connection->getConnection();

        // 異なるプラットフォームではIDが競合する可能性があるため
        // プラットフォームとユーザーIDの両方が一致するユーザーを削除
        $stmt = $pdo->prepare(
            'DELETE FROM platform_users
            WHERE platform_id = :platform_id
                AND platform_user_id = :platform_user_id'
        );

        $stmt->execute([
            'platform_id' => $user->getPlatformId()->value,
            'platform_user_id' => $user->getPlatformUserId(),
        ]);
    }

    /**
     * @param array{
     *     platform_id : int | string,
     *     platform_user_id : string,
     *     talent_id : string,
     *     display_id : string,
     *     name : string,
     *     icon_url : string | null,
     * } $row
     */
    private function mapToEntity(array $row): PlatformUser
    {
        return new PlatformUser(
            platformId: PlatformId::from((int)$row['platform_id']),
            platformUserId: (string)$row['platform_user_id'],
            talentId: (string)$row['talent_id'],
            displayId: (string)$row['display_id'],
            name: (string)$row['name'],
            iconUrl: $row['icon_url'] === null ? null : (string)$row['icon_url'],
        );
    }
}
