<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Agency\Agency;
use App\Domain\Agency\AgencyRepositoryInterface;
use App\Infrastructure\Database\Connection;
use PDO;

final class AgencyRepository implements AgencyRepositoryInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function find(string $id): ?Agency
    {
        $pdo = $this->connection->getConnection();

        $stmt = $pdo->prepare(
            'SELECT
                id,
                name
            FROM agencies
            WHERE id = :id
            LIMIT 1'
        );

        // :id に実際の値をバインドして実行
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
     * @return Agency[]
     */
    public function findAllByTalentId(string $talentId): array
    {
        /*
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
        */
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                agencies.id,
                agencies.name
            FROM agencies
            INNER JOIN agency_talents ON agency_talents.agency_id = agencies.id
            WHERE agency_talents.talent_id = :talentId
            ORDER BY agencies.id'
        );

        // :talentId に実際の値をバインドして実行
        $stmt->execute([
            'talentId' => $talentId,
        ]);

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): Agency => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @param string[] $talentIds,
     * @return array<string, string[]>
     */
    public function findIdsByTalentIds(array $talentIds): array
    {
        if ($talentIds === []) {
            return [];
        }

        /*
            // JSのこれ
            const placeholders = ids.map(() => "?").join(",");
            const { results } = await this.db.prepare(`
                SELECT *
                FROM table_name
                WHERE id IN (${placeholders})
            `).bind(...ids).all();
         */
        $placeholders = substr(str_repeat(',?', count($talentIds)), 1);

        $pdo = $this->connection->getConnection();

        // SELECT DISTINCT で重複排除を行ったID一覧を返す
        $stmt = $pdo->prepare(
            sprintf(
                'SELECT DISTINCT
                    agency_talents.talent_id AS talent_id,
                    agencies.id AS agency_id
                FROM agencies
                INNER JOIN agency_talents ON agency_talents.agency_id = agencies.id
                WHERE agency_talents.talent_id IN(%s)
                ORDER BY agency_talents.talent_id, agencies.id',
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
            $agencyId = (string)$row['agency_id'];

            $result[$talentId][] = $agencyId;
        }
        return $result;
    }

    /**
     * @return Agency[]
     */
    public function findAll(): array
    {
        $pdo = $this->connection->getConnection();
        $stmt = $pdo->query(
            'SELECT
                id,
                name
            FROM agencies
            ORDER BY id'
        );

        // 結果を取得
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(
            fn (array $row): Agency => $this->mapToEntity($row),
            $rows,
        );
    }

    /**
     * @param array{
     *     id: string,
     *     name: string,
     * } $row
     */
    private function mapToEntity(array $row): Agency
    {
        return new Agency(
            id: (string)$row['id'],
            name: (string)$row['name'],
        );
    }
}
