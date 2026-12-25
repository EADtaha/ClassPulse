<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use App\Entity\ResourceView;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<ResourceView> */
class ResourceViewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ResourceView::class);
    }

    /** @return list<int> */
    public function findViewedResourceIdsForStudent(User $student, ?Course $course = null): array
    {
        $qb = $this->createQueryBuilder('rv')
            ->select('IDENTITY(rv.resource) as resourceId')
            ->andWhere('rv.student = :student')
            ->setParameter('student', $student);

        if ($course !== null) {
            $qb->join('rv.resource', 'r')
                ->join('r.chapter', 'ch')
                ->andWhere('ch.course = :course')
                ->setParameter('course', $course);
        }

        $rows = $qb->getQuery()->getScalarResult();

        return array_map(static fn (array $r): int => (int) $r['resourceId'], $rows);
    }
}
