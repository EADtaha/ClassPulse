<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Competency;
use App\Entity\CompetencyMastery;
use App\Entity\Course;
use App\Entity\User;
use App\Enum\MasteryStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CompetencyMastery> */
class CompetencyMasteryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CompetencyMastery::class);
    }

    public function findOneByStudentAndCompetency(User $student, Competency $competency): ?CompetencyMastery
    {
        return $this->findOneBy(['student' => $student, 'competency' => $competency]);
    }

    /** @return list<CompetencyMastery> */
    public function findByStudent(User $student, ?Course $course = null): array
    {
        $qb = $this->createQueryBuilder('cm')
            ->join('cm.competency', 'comp')
            ->addSelect('comp')
            ->join('comp.course', 'c')
            ->addSelect('c')
            ->andWhere('cm.student = :student')
            ->setParameter('student', $student)
            ->orderBy('c.title', 'ASC')
            ->addOrderBy('comp.name', 'ASC');

        if ($course !== null) {
            $qb->andWhere('c = :course')->setParameter('course', $course);
        }

        return $qb->getQuery()->getResult();
    }

    /** @return list<CompetencyMastery> */
    public function findNotAcquiredByStudent(User $student): array
    {
        return $this->createQueryBuilder('cm')
            ->join('cm.competency', 'comp')
            ->addSelect('comp')
            ->join('comp.course', 'c')
            ->addSelect('c')
            ->andWhere('cm.student = :student')
            ->andWhere('cm.status = :status')
            ->setParameter('student', $student)
            ->setParameter('status', MasteryStatus::NOT_ACQUIRED)
            ->orderBy('cm.percentage', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<CompetencyMastery> */
    public function findByCourse(Course $course): array
    {
        return $this->createQueryBuilder('cm')
            ->join('cm.competency', 'comp')
            ->addSelect('comp')
            ->join('cm.student', 's')
            ->addSelect('s')
            ->andWhere('comp.course = :course')
            ->setParameter('course', $course)
            ->getQuery()
            ->getResult();
    }
}
