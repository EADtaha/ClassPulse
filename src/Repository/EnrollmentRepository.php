<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Course;
use App\Entity\Enrollment;
use App\Entity\User;
use App\Enum\EnrollmentStatus;
use App\Enum\RiskZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Enrollment> */
class EnrollmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Enrollment::class);
    }

    public function findOneByStudentAndCourse(User $student, Course $course): ?Enrollment
    {
        return $this->findOneBy(['student' => $student, 'course' => $course]);
    }

    public function isApproved(User $student, Course $course): bool
    {
        return null !== $this->findOneBy([
            'student' => $student,
            'course' => $course,
            'status' => EnrollmentStatus::APPROVED,
        ]);
    }

    /** @return list<Enrollment> */
    public function findByStudent(User $student, ?EnrollmentStatus $status = null): array
    {
        $qb = $this->createQueryBuilder('e')
            ->join('e.course', 'c')
            ->addSelect('c')
            ->leftJoin('c.teacher', 't')
            ->addSelect('t')
            ->leftJoin('c.category', 'cat')
            ->addSelect('cat')
            ->andWhere('e.student = :student')
            ->setParameter('student', $student)
            ->orderBy('e.enrolledAt', 'DESC');

        if ($status !== null) {
            $qb->andWhere('e.status = :status')->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    /** @return list<Enrollment> */
    public function findApprovedForTeacher(User $teacher, ?Course $course = null, ?RiskZone $zone = null): array
    {
        $qb = $this->createQueryBuilder('e')
            ->join('e.course', 'c')
            ->addSelect('c')
            ->join('e.student', 's')
            ->addSelect('s')
            ->andWhere('e.status = :status')
            ->setParameter('status', EnrollmentStatus::APPROVED)
            ->orderBy('e.riskScore', 'DESC')
            ->addOrderBy('s.lastName', 'ASC');

        if (!$teacher->isAdmin()) {
            $qb->andWhere('c.teacher = :teacher')->setParameter('teacher', $teacher);
        }

        if ($course !== null) {
            $qb->andWhere('c = :course')->setParameter('course', $course);
        }

        /** @var list<Enrollment> $enrollments */
        $enrollments = $qb->getQuery()->getResult();

        if ($zone !== null) {
            $enrollments = array_values(array_filter(
                $enrollments,
                static fn (Enrollment $e): bool => $e->getRiskZone() === $zone
            ));
        }

        return $enrollments;
    }

    /** @return list<Enrollment> */
    public function findAllApproved(): array
    {
        return $this->createQueryBuilder('e')
            ->join('e.student', 's')
            ->addSelect('s')
            ->join('e.course', 'c')
            ->addSelect('c')
            ->andWhere('e.status = :status')
            ->setParameter('status', EnrollmentStatus::APPROVED)
            ->getQuery()
            ->getResult();
    }

    public function countPendingForTeacher(User $teacher): int
    {
        $qb = $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->join('e.course', 'c')
            ->andWhere('e.status = :status')
            ->setParameter('status', EnrollmentStatus::PENDING);

        if (!$teacher->isAdmin()) {
            $qb->andWhere('c.teacher = :teacher')->setParameter('teacher', $teacher);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
