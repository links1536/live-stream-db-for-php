<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\Talent\GetTalents;
use App\Domain\Talent\Talent;
use App\Http\Response;

final class TalentController
{
	public function __construct(
		private GetTalents $getTalents,
	) {
	}

	/**
	 * @return array<int, array{
	 *     id: string,
	 *     name: string,
	 *     colorCode: string|null
	 * }>
	 */
	public function index(): Response
	{
		$talents = $this->getTalents->execute();

		return Response::json($talents);
	}
}