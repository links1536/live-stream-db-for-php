<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Controller;

use App\Application\Talent\GetTalents;
use App\Domain\Agency\AgencyRepositoryInterface;
use App\Domain\Talent\Talent;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Http\Controller\TalentController;
use App\Http\Response;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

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

        $response = $controller->index();

        self::assertSame(200, $this->responseProperty($response, 'statusCode'));
        self::assertSame(
            '{"talents":[{"id":"talent-a","name":"配信者A","colorCode":null,"agencies":[],"platformDisplayIds":[]}]}',
            $this->responseProperty($response, 'body'),
        );
    }

    private function responseProperty(Response $response, string $property): mixed
    {
        $reflectionProperty = new ReflectionProperty($response, $property);

        return $reflectionProperty->getValue($response);
    }
}
