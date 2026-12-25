<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CompetencyMastery;
use App\Entity\Resource;
use App\Entity\User;
use App\Repository\CompetencyMasteryRepository;
use App\Repository\ResourceRepository;
use App\Repository\ResourceViewRepository;

class RemediationPathBuilder
{
    public function __construct(
        private readonly CompetencyMasteryRepository $masteryRepository,
        private readonly ResourceRepository $resourceRepository,
        private readonly ResourceViewRepository $resourceViewRepository,
    ) {
    }

    /**
     * Builds targeted remediation items for every non-acquired competency of the student.
     * Unviewed resources are listed first.
     *
     * @return list<array{
     *     mastery: CompetencyMastery,
     *     resources: list<array{resource: Resource, viewed: bool}>
     * }>
     */
    public function buildForStudent(User $student): array
    {
        $notAcquired = $this->masteryRepository->findNotAcquiredByStudent($student);
        if ($notAcquired === []) {
            return [];
        }

        $viewedIds = array_flip($this->resourceViewRepository->findViewedResourceIdsForStudent($student));
        $items = [];

        foreach ($notAcquired as $mastery) {
            $competency = $mastery->getCompetency();
            if ($competency === null) {
                continue;
            }

            $resources = $this->resourceRepository->findPublishedByCompetency($competency);
            $mapped = [];
            foreach ($resources as $resource) {
                $rid = $resource->getId();
                $mapped[] = [
                    'resource' => $resource,
                    'viewed' => $rid !== null && isset($viewedIds[$rid]),
                ];
            }

            // Sort unviewed first
            usort($mapped, static fn (array $a, array $b): int => (int) $a['viewed'] <=> (int) $b['viewed']);

            $items[] = [
                'mastery' => $mastery,
                'resources' => $mapped,
            ];
        }

        return $items;
    }
}
