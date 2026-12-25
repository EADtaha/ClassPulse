<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Competency;
use App\Entity\Course;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Competency> */
class CompetencyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Competency::class);
    }

    /** @return list<Competency> */
    public function findByCourseOrdered(Course $course): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.chapter', 'ch')
            ->addSelect('ch')
            ->andWhere('c.course = :course')
            ->setParameter('course', $course)
            ->orderBy('ch.position', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
