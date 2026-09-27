<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controller;

use App\Application\Talent\GetTalents;
use App\Domain\Agency\AgencyRepositoryInterface;
use App\Domain\Talent\Talent;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Http\Controller\TalentController;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class TalentControllerTest extends TestCase
{
    public function testIndexWrapsTalentsInApiResponse(): void
    {
        $talentRepository = $this->createMock(TalentRepositoryInterface::class);
        $agencyRepository = $this->createMock(AgencyRepositoryInterface::class);
        $talentRepository->method('findAll')->willReturn([
            new Talent('talent-a', '配信者A', null),
        ]);
        $talentRepository->method('findAllPlatformDisplayIdsByTalentIds')->willReturn([]);
        $agencyRepository->method('findIdsByTalentIds')->willReturn([]);

        $controller = new TalentController(new GetTalents($talentRepository, $agencyRepository));

        $response = $controller->index(new ServerRequest('GET', '/api/talents'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            '{"talents":[{"id":"talent-a","name":"配信者A","colorCode":null,"agencies":[],"platformDisplayIds":[]}]}',
            (string) $response->getBody(),
        );
    }
}
