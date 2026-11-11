<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Platform\PlatformId;
use App\Domain\Talent\Talent;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Infrastructure\Database\Connection;
use PDO;

final class TalentRepository implements TalentRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id): ?Talent
    {
        $pdo = $this->connection->getConnection();

        $stmt = $pdo->prepare(
            'SELECT id, name, color_code
            FROM talents
            WHERE id = :id
            LIMIT 1'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'id' => $id,
        ]);

        // 結果を取得
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false
            ? null
            : $this->mapToEntity($row);
    }

    /**
     * @return Talent[]
     */
    public function findAllByAgencyId(string $agencyId): array
    {
        $pdo = $this->connection->getConnection();

        // 所属事務所が一致するタレント情報を取得する
        $stmt = $pdo->prepare(
            'SELECT
                talents.id,
                talents.name,
                talents.color_code
            FROM talents
            INNER JOIN agency_talents ON agency_talents.talent_id = talents.id
            WHERE agency_talents.agency_id = :agency_id
            ORDER BY talents.id'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'agency_id' => $agencyId,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): Talent => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @return TalentPlatformDisplayId[]
     */
    public function findAllPlatformDisplayIdsByTalentId(string $talentId): array
    {
        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            'SELECT
                talent_id,
                serial,
                platform_id,
                display_id
            FROM talent_platform_display_ids
            WHERE talent_id = :talent_id'
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'talent_id' => $talentId,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): TalentPlatformDisplayId => $this->mapToTalentPlatformDisplayId($row),
            $rows,
        );
    }

    /**
     * @param string[] $talentIds,
     * @return array<string, TalentPlatformDisplayId[]>
     */
    public function findAllPlatformDisplayIdsByTalentIds(array $talentIds): array
    {
        if ($talentIds === []) {
            return [];
        }

        $placeholders = substr(str_repeat(',?', count($talentIds)), 1);

        $pdo = $this->connection->getConnection();

        // タレント情報に紐付くプラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            sprintf(
                'SELECT
                    talent_id,
                    serial,
                    platform_id,
                    display_id
                FROM talent_platform_display_ids
                WHERE talent_id IN(%s)',
                $placeholders
            )
        );

        // 実際の値をバインドして実行
        $stmt->execute($talentIds);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // タレントIDで引けるようにする
        $result = [];
        foreach ($rows as $row) {
            $talentId = (string)$row['talent_id'];
            $displayIds = $this->mapToTalentPlatformDisplayId($row);

            $result[$talentId][] = $displayIds;
        }
        return $result;
    }

    /**
     * @return TalentPlatformDisplayId[]
     */
    public function findAllPlatformDisplayIdsByPlatformId(PlatformId $platformId): array
    {
        $pdo = $this->connection->getConnection();

        // プラットフォームごとの表示ID
        $stmt = $pdo->prepare(
            'SELECT
                talent_id,
                serial,
                platform_id,
                display_id
            FROM talent_platform_display_ids
            WHERE platform_id = :platform_id',
        );

        // 実際の値をバインドして実行
        $stmt->execute([
            'platform_id' => $platformId->value,
        ]);


        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            fn (array $row): TalentPlatformDisplayId => $this->mapToTalentPlatformDisplayId($row),
            $rows,
        );
    }

    /**
     * @return Talent[]
     */
    public function findAll(): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->query(
            'SELECT id, name, color_code
            FROM talents'
        );

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): Talent => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @param array{
     *     id: string,
     *     name: string,
     *     color_code: string
     * } $row
     */
    private function mapToEntity(array $row): Talent
    {
        return new Talent(
            id: (string) $row['id'],
            name: $row['name'],
            colorCode: $row['color_code'],
        );
    }

    /**
     * @param array{
     *     talent_id: string,
     *     serial: string,
     *     platform_id: string,
     *     display_id: string
     * } $row
     */
    private function mapToTalentPlatformDisplayId(array $row): TalentPlatformDisplayId
    {
        return new TalentPlatformDisplayId(
            talentId: (string)$row['talent_id'],
            serial: (int)$row['serial'],
            platformId: PlatformId::from((int)$row['platform_id']),
            displayId: $row['display_id'],
        );
    }
}
