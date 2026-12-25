<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use App\Entity\Quiz;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Quiz> */
class QuizRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Quiz::class);
    }

    /** @return list<Quiz> */
    public function findDueByCourse(Course $course, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        return $this->createQueryBuilder('q')
            ->andWhere('q.course = :course')
            ->andWhere('q.closesAt < :now')
            ->setParameter('course', $course)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
    }

    /** @return list<Quiz> */
    public function findClosingWithinHours(int $hours, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $limit = $now->modify(sprintf('+%d hours', $hours));

        return $this->createQueryBuilder('q')
            ->join('q.course', 'c')
            ->addSelect('c')
            ->andWhere('q.opensAt <= :now')
            ->andWhere('q.closesAt > :now')
            ->andWhere('q.closesAt <= :limit')
            ->setParameter('now', $now)
            ->setParameter('limit', $limit)
            ->getQuery()
            ->getResult();
    }
}
