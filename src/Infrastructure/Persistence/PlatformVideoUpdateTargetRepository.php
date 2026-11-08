<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTarget;
use App\Domain\PlatformVideoUpdateTarget\PlatformVideoUpdateTargetRepositoryInterface;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use PDO;

final class PlatformVideoUpdateTargetRepository implements PlatformVideoUpdateTargetRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(
        PlatformId $platformId,
        string $videoId,
    ): ?PlatformVideoUpdateTarget {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                video_id,
                detected_at
            FROM platform_video_update_targets
            WHERE platform_id = :platform_id
                AND video_id = :video_id
            LIMIT 1'
        );

        // 値をバインド
        $stmt->execute([
            'platform_id' => $platformId->value,
            'video_id' => $videoId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false
            ? null
            : $this->mapToEntity($row);
    }

    /**
     * @return string[]
     */
    public function findIdsByPlatformId(PlatformId $platformId): array
    {
        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            'SELECT
                video_id
            FROM platform_video_update_targets
            WHERE platform_id = :platform_id'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'platform_id' => $platformId->value,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): string => (string)$row["video_id"],
            $rows,
        );
    }

    public function save(PlatformVideoUpdateTarget $video): void
    {
        $pdo = $this->connection->getConnection();

        // INSERT INTOで新しい行を追加する。
        // ON DUPLICATE KEYはキーの競合を検出する。
        // キーが競合する場合は、UPDATEで既存行を更新する。
        $stmt = $pdo->prepare(
            'INSERT INTO platform_video_update_targets (
                platform_id,
                video_id,
                detected_at
            ) VALUES (
                :platform_id,
                :video_id,
                :detected_at
            )
            ON DUPLICATE KEY UPDATE
                platform_id = VALUES(platform_id),
                video_id = VALUES(video_id),
                detected_at = VALUES(detected_at)'
        );

        $stmt->execute([
            'platform_id' => $video->getPlatformId()->value,
            'video_id' => $video->getVideoId(),
            'detected_at' => DatabaseDateTime::format($video->getDetectedAt()),
        ]);
    }

    /**
     * @param PlatformVideoUpdateTarget[] $videos
     */
    public function saveAll(array $videos): void
    {
        if ($videos === []) {
            return;
        }

        $pdo = $this->connection->getConnection();

        // カラムを3件ずつ登録するので、 (?, ?, ?) を繰り返す形でつくる
        $placeholders = implode(', ', array_fill(0, count($videos), '(?, ?, ?)'));

        $stmt = $pdo->prepare(
            sprintf(
                'INSERT INTO platform_video_update_targets (
                    platform_id,
                    video_id,
                    detected_at
                )
                VALUES %s
                ON DUPLICATE KEY UPDATE
                    detected_at = GREATEST(platform_video_update_targets.detected_at, VALUES(detected_at))',
                $placeholders
            )
        );

        $params = [];
        foreach ($videos as $video) {
            $params[] =  $video->getPlatformId()->value;
            $params[] =  $video->getVideoId();
            $params[] =  DatabaseDateTime::format($video->getDetectedAt());
        }

        // 実際の値をバインドして実行
        $stmt->execute($params);
    }

    public function delete(PlatformVideoUpdateTarget $video): void
    {
        $pdo = $this->connection->getConnection();

        $stmt = $pdo->prepare(
            'DELETE FROM platform_video_update_targets
            WHERE platform_id = :platform_id
                AND video_id = :video_id'
        );

        $stmt->execute([
            'platform_id' => $video->getPlatformId()->value,
            'video_id' => $video->getVideoId(),
        ]);
    }

    /**
     * @param PlatformVideoUpdateTarget[] $videos
     */
    public function deleteAll(array $videos): void
    {
        if ($videos === []) {
            return;
        }

        $pdo = $this->connection->getConnection();

        // カラムを2件ずつ扱うので、 (?, ?) を繰り返す形でつくる
        $placeholders = implode(', ', array_fill(0, count($videos), '(?, ?)'));

        $stmt = $pdo->prepare(
            sprintf(
                'DELETE FROM platform_video_update_targets
                WHERE (platform_id, video_id) IN (%s)',
                $placeholders
            )
        );

        $params = [];
        foreach ($videos as $video) {
            $params[] =  $video->getPlatformId()->value;
            $params[] =  $video->getVideoId();
        }

        // 実際の値をバインドして実行
        $stmt->execute($params);
    }

    /**
     * @param PlatformId $platformId
     * @param string[] $videoIds
     */
    public function deleteAllByPlatformIdAndVideoIds(PlatformId $platformId, array $videoIds): void
    {
        if ($videoIds === []) {
            return;
        }

        $pdo = $this->connection->getConnection();

        $placeholders = substr(str_repeat(',?', count($videoIds)), 1);
        $stmt = $pdo->prepare(
            sprintf(
                'DELETE FROM platform_video_update_targets
                WHERE platform_id = ?
                    AND video_id IN (%s)',
                $placeholders
            )
        );

        $params = [];
        $params[] =  $platformId->value;
        foreach ($videoIds as $videoId) {
            $params[] =  $videoId;
        }

        // 実際の値をバインドして実行
        $stmt->execute($params);
    }

    /**
     * @param array{
     *     platform_id : string,
     *     video_id : string,
     *     detected_at : string,
     * } $row
     */
    private function mapToEntity(array $row): PlatformVideoUpdateTarget
    {
        return new PlatformVideoUpdateTarget(
            platformId: PlatformId::from((int)$row['platform_id']),
            videoId: (string)$row['video_id'],
            detectedAt: DatabaseDateTime::parse($row['detected_at']),
        );
    }
}
