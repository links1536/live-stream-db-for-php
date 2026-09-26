<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Talent;

use App\Application\Talent\GetTalents;
use App\Domain\Agency\AgencyRepositoryInterface;
use App\Domain\Platform\PlatformId;
use App\Domain\Talent\Talent;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class GetTalentsTest extends TestCase
{
    public function testMapsTalentsWithAgenciesAndPlatformDisplayIds(): void
    {
        $talentRepository = $this->createMock(TalentRepositoryInterface::class);
        $agencyRepository = $this->createMock(AgencyRepositoryInterface::class);

        $talentRepository->method('findAll')->willReturn([
            new Talent('talent-a', '配信者A', '#ffffff'),
            new Talent('talent-b', '配信者B', null),
        ]);
        $talentRepository->expects(self::once())
            ->method('findAllPlatformDisplayIdsByTalentIds')
            ->with(['talent-a', 'talent-b'])
            ->willReturn([
                'talent-a' => [
                    new TalentPlatformDisplayId('talent-a', 1, PlatformId::YouTube, '@talent-a'),
                ],
            ]);
        $agencyRepository->expects(self::once())
            ->method('findIdsByTalentIds')
            ->with(['talent-a', 'talent-b'])
            ->willReturn([
                'talent-a' => ['agency-a'],
            ]);

        $actual = (new GetTalents($talentRepository, $agencyRepository))->execute();

        self::assertSame([
            [
                'id' => 'talent-a',
                'name' => '配信者A',
                'colorCode' => '#ffffff',
                'agencies' => ['agency-a'],
                'platformDisplayIds' => [
                    ['platform' => 'YouTube', 'displayId' => '@talent-a'],
                ],
            ],
            [
                'id' => 'talent-b',
                'name' => '配信者B',
                'colorCode' => null,
                'agencies' => [],
                'platformDisplayIds' => [],
            ],
        ], $actual);
    }
}
