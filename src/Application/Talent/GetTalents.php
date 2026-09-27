<?php

declare(strict_types=1);

namespace App\Application\Talent;

use App\Domain\Talent\Talent;
use App\Domain\Talent\TalentPlatformDisplayId;
use App\Domain\Talent\TalentRepositoryInterface;
use App\Domain\Agency\Agency;
use App\Domain\Agency\AgencyRepositoryInterface;

final class GetTalents
{
    public function __construct(
        private TalentRepositoryInterface $talentRepository,
        private AgencyRepositoryInterface $agencyRepository,
    ) {
    }

    /**
     * @return array<int, array{
     *     id: string,
     *     name: string,
     *     colorCode: string|null,
     *     agencies: string[],
     *     platformDisplayIds: array<int, array{
     *         platform: string,
     *         displayId: string,
     *     }>,
     * }>
     */
    public function execute(): array
    {
        // Talent[]
        $talents = $this->talentRepository->findAll();

        // string[]
        $talentIds = array_map(
            static fn (Talent $talent): string => $talent->getId(),
            $talents,
        );

        // array<string, string[]>
        $agencyIds = $this->agencyRepository->findIdsByTalentIds($talentIds);

        // array<string, TalentPlatformDisplayId[]>
        $platformDisplayIdsByTalentId = $this->talentRepository->findAllPlatformDisplayIdsByTalentIds($talentIds);

        return array_map(
            static function (
                Talent $talent,
            ) use (
                $agencyIds,
                $platformDisplayIdsByTalentId,
            ): array {

                $platformDisplayIds = array_map(
                    static fn (
                        TalentPlatformDisplayId $platformDisplayId,
                    ): array => [
                        'platform' => $platformDisplayId->getPlatformId()->name,
                        'displayId' => $platformDisplayId->getDisplayId(),
                    ],
                    $platformDisplayIdsByTalentId[$talent->getId()] ?? [],
                );

                return [
                    'id' => $talent->getId(),
                    'name' => $talent->getName(),
                    'colorCode' => $talent->getColorCode(),
                    'agencies' => $agencyIds[$talent->getId()] ?? [],
                    'platformDisplayIds' => $platformDisplayIds,
                ];
            },
            $talents,
        );
    }
}
