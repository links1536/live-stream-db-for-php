<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\PlatformVideo\PlatformVideo;
use App\Domain\PlatformVideo\PlatformVideoStatus;
use App\Domain\PlatformVideo\PlatformVideoRepositoryInterface;
use App\Domain\PlatformVideo\PrivacyStatus;
use App\Infrastructure\Database\Connection;
use App\Infrastructure\Database\DatabaseDateTime;
use DateTimeImmutable;
use PDO;

final class PlatformVideoRepository implements PlatformVideoRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(
        PlatformId $platformId,
        string $videoId,
    ): ?PlatformVideo {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                video_id,
                platform_user_id,
                title,
                thumbnail_url,
                status,
                privacy_status,
                is_require_passphrase,
                published_at,
                scheduled_start_at,
                actual_start_at,
                actual_end_at
            FROM platform_videos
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
        $stmt = $pdo->prepare(
            'SELECT
                video_id
            FROM platform_videos
            WHERE platform_id = :platform_id'
        );

        // 値をバインド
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

    /**
     * @return PlatformVideo[]
     */
    public function findAllByPlatformUserId(
        PlatformId $platformId,
        string $platformUserId
    ): array {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                platform_id,
                video_id,
                platform_user_id,
                title,
                thumbnail_url,
                status,
                privacy_status,
                is_require_passphrase,
                published_at,
                scheduled_start_at,
                actual_start_at,
                actual_end_at
            FROM platform_videos
            WHERE platform_id = :platform_id
                AND platform_user_id = :platform_user_id
            ORDER BY published_at DESC'
        );

        // 値をバインド
        $stmt->execute([
            'platform_id' => $platformId->value,
            'platform_user_id' => $platformUserId,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformVideo => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @return PlatformVideo[]
     */
    public function findAll(): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->query(
            'SELECT
                platform_id,
                video_id,
                platform_user_id,
                title,
                thumbnail_url,
                status,
                privacy_status,
                is_require_passphrase,
                published_at,
                scheduled_start_at,
                actual_start_at,
                actual_end_at
            FROM platform_videos
            ORDER BY published_at DESC'
        );

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): PlatformVideo => $this->mapToEntity($row),
            $rows,
        );
    }

    public function save(PlatformVideo $video): void
    {
        $pdo = $this->connection->getConnection();

        // INSERT INTO は新規追加
        // ON DUPLICATE KEY は主キーの競合
        // 主キー競合時は UPDATE に切り替える
        $stmt = $pdo->prepare(
            'INSERT INTO platform_videos (
                platform_id,
                video_id,
                platform_user_id,
                title,
                thumbnail_url,
                status,
                privacy_status,
                is_require_passphrase,
                published_at,
                scheduled_start_at,
                actual_start_at,
                actual_end_at
            ) VALUES (
                :platform_id,
                :video_id,
                :platform_user_id,
                :title,
                :thumbnail_url,
                :status,
                :privacy_status,
                :is_require_passphrase,
                :published_at,
                :scheduled_start_at,
                :actual_start_at,
                :actual_end_at
            )
            ON DUPLICATE KEY UPDATE
                platform_user_id = VALUES(platform_user_id),
                title = VALUES(title),
                thumbnail_url = VALUES(thumbnail_url),
                status = VALUES(status),
                privacy_status = VALUES(privacy_status),
                is_require_passphrase = VALUES(is_require_passphrase),
                published_at = VALUES(published_at),
                scheduled_start_at = VALUES(scheduled_start_at),
                actual_start_at = VALUES(actual_start_at),
                actual_end_at = VALUES(actual_end_at)'
        );

        $stmt->execute([
            'platform_id' => $video->getPlatformId()->value,
            'video_id' => $video->getVideoId(),
            'platform_user_id' => $video->getPlatformUserId(),
            'title' => $video->getTitle(),
            'thumbnail_url' => $video->getThumbnailUrl(),
            'status' => $video->getStatus()->value,
            'privacy_status' => $video->getPrivacyStatus()->value,
            'is_require_passphrase' => $video->getIsRequirePassPhrase() ? 1 : 0,
            'published_at' => DatabaseDateTime::formatNullable($video->getPublishedAt()),
            'scheduled_start_at' => DatabaseDateTime::formatNullable($video->getScheduledStartAt()),
            'actual_start_at' => DatabaseDateTime::formatNullable($video->getActualStartAt()),
            'actual_end_at' => DatabaseDateTime::formatNullable($video->getActualEndAt()),
        ]);
    }

    /**
     * @param PlatformVideo[] $videos
     */
    public function saveAll(array $videos): void
    {
        if ($videos === []) {
            return;
        }

        $pdo = $this->connection->getConnection();

        // (?, ?, ?...) を繰り返す形でつくる
        $placeholders = implode(', ', array_fill(0, count($videos), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'));

        // INSERT INTO は新規追加
        // ON DUPLICATE KEY は主キーの競合
        // 主キー競合時は UPDATE に切り替える
        $stmt = $pdo->prepare(
            sprintf(
                'INSERT INTO platform_videos (
                    platform_id,
                    video_id,
                    platform_user_id,
                    title,
                    thumbnail_url,
                    status,
                    privacy_status,
                    is_require_passphrase,
                    published_at,
                    scheduled_start_at,
                    actual_start_at,
                    actual_end_at
                )
                VALUES %s
                ON DUPLICATE KEY UPDATE
                    platform_user_id = VALUES(platform_user_id),
                    title = VALUES(title),
                    thumbnail_url = VALUES(thumbnail_url),
                    status = VALUES(status),
                    privacy_status = VALUES(privacy_status),
                    is_require_passphrase = VALUES(is_require_passphrase),
                    published_at = VALUES(published_at),
                    scheduled_start_at = VALUES(scheduled_start_at),
                    actual_start_at = VALUES(actual_start_at),
                    actual_end_at = VALUES(actual_end_at)',
                $placeholders
            )
        );

        $params = [];
        foreach ($videos as $video) {
            $params[] = $video->getPlatformId()->value;
            $params[] = $video->getVideoId();
            $params[] = $video->getPlatformUserId();
            $params[] = $video->getTitle();
            $params[] = $video->getThumbnailUrl();
            $params[] = $video->getStatus()->value;
            $params[] = $video->getPrivacyStatus()->value;
            $params[] = $video->getIsRequirePassPhrase() ? 1 : 0;
            $params[] = DatabaseDateTime::formatNullable($video->getPublishedAt());
            $params[] = DatabaseDateTime::formatNullable($video->getScheduledStartAt());
            $params[] = DatabaseDateTime::formatNullable($video->getActualStartAt());
            $params[] = DatabaseDateTime::formatNullable($video->getActualEndAt());
        }

        // 実際の値をバインドして実行
        $stmt->execute($params);
    }

    public function delete(PlatformVideo $video): void
    {
        $pdo = $this->connection->getConnection();

        // 異なるプラットフォームではIDが競合する可能性があるため
        // プラットフォームと動画IDの両方が一致する動画を削除
        $stmt = $pdo->prepare(
            'DELETE FROM platform_videos
            WHERE platform_id = :platform_id
                AND video_id = :video_id'
        );

        $stmt->execute([
            'platform_id' => $video->getPlatformId()->value,
            'video_id' => $video->getVideoId(),
        ]);
    }

    /**
     * @param string[] $videoIds,
     */
    public function deletByVideoIds(PlatformId $platformId, array $videoIds): void
    {
        if ($videoIds === []) {
            return;
        }

        $pdo = $this->connection->getConnection();

        $placeholders = substr(str_repeat(',?', count($videoIds)), 1);
        $stmt = $pdo->prepare(
            sprintf(
                'DELETE FROM platform_videos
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

    public function deleteExpired(
        DateTimeImmutable $videoExpiredBefore,
        DateTimeImmutable $liveExpiredBefore,
    ): int {
        $pdo = $this->connection->getConnection();

        // ステータスが動画なら公開から〇日、配信終了なら実終了時間から〇日といった形で削除する
        $stmt = $pdo->prepare(
            'DELETE FROM platform_videos
            WHERE  (status = :status_video AND published_at <= :video_expired_before)
                OR (status = :status_archive AND actual_end_at <= :live_expired_before)'
        );

        $stmt->execute([
            'status_video' => PlatformVideoStatus::Video->value,
            'video_expired_before' => DatabaseDateTime::format($videoExpiredBefore),

            'status_archive' => PlatformVideoStatus::LiveEnded->value,
            'live_expired_before' => DatabaseDateTime::format($liveExpiredBefore),
        ]);

        // 削除件数とかみたいので、更新行数を返す
        return $stmt->rowCount();
    }

    /**
     * @param array{
     *     platform_id : int | string,
     *     video_id : string,
     *     platform_user_id : string,
     *     title : string,
     *     thumbnail_url : string,
     *     status : int,
     *     privacy_status : int,
     *     is_require_passphrase : int,
     *     published_at : string | null,
     *     scheduled_start_at : string | null,
     *     actual_start_at : string | null,
     *     actual_end_at : string | null,
     * } $row
     */
    private function mapToEntity(array $row): PlatformVideo
    {
        return new PlatformVideo(
            platformId: PlatformId::from((int)$row['platform_id']),
            videoId: (string)$row['video_id'],
            platformUserId: (string)$row['platform_user_id'],
            title: (string)$row['title'],
            thumbnailUrl: (string)$row['thumbnail_url'],
            status: PlatformVideoStatus::from((int)$row['status']),
            privacyStatus: PrivacyStatus::from((int)$row['privacy_status']),
            isRequirePassPhrase: (bool)$row['is_require_passphrase'],
            publishedAt: DatabaseDateTime::parseNullable($row['published_at']),
            scheduledStartAt: DatabaseDateTime::parseNullable($row['scheduled_start_at']),
            actualStartAt: DatabaseDateTime::parseNullable($row['actual_start_at']),
            actualEndAt: DatabaseDateTime::parseNullable($row['actual_end_at']),
        );
    }
}
