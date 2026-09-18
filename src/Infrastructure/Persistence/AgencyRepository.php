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

	public function find(int $id): ?Agency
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
	 *     id: int | string,
	 *     name: string,
	 * } $row
	 */
	private function mapToEntity(array $row): Agency
	{
		return new Agency(
			id: (int)$row['id'],
			name: (string)$row['name'],
		);
	}
}