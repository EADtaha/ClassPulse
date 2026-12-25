<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use App\Entity\User;
use App\Enum\CourseStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Course> */
class CourseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Course::class);
    }

    /** @return list<Course> */
    public function findByTeacher(User $teacher): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.category', 'cat')
            ->addSelect('cat')
            ->andWhere('c.teacher = :teacher')
            ->setParameter('teacher', $teacher)
            ->orderBy('c.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Course> */
    public function findPublished(): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.category', 'cat')
            ->addSelect('cat')
            ->leftJoin('c.teacher', 't')
            ->addSelect('t')
            ->andWhere('c.status = :status')
            ->setParameter('status', CourseStatus::PUBLISHED)
            ->orderBy('c.title', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByAccessCode(string $code): ?Course
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.accessCode = :code')
            ->setParameter('code', strtoupper(trim($code)))
            ->getQuery()
            ->getOneOrNullResult();
    }
}
