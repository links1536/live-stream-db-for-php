<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\Talent\GetTalents;
use App\Http\Response;

final class TalentController
{
    public function __construct(
        private GetTalents $getTalents,
    ) {
    }

    public function index(): Response
    {
        $talents = $this->getTalents->execute();

        return Response::json([
            "talents" => $talents,
        ]);
    }
}
