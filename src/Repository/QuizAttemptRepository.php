<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Competency;
use App\Entity\Course;
use App\Entity\Quiz;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\AttemptStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<QuizAttempt> */
class QuizAttemptRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, QuizAttempt::class);
    }

    public function countAttemptsForStudentAndQuiz(User $student, Quiz $quiz): int
    {
        return (int) $this->createQueryBuilder('qa')
            ->select('COUNT(qa.id)')
            ->andWhere('qa.student = :student')
            ->andWhere('qa.quiz = :quiz')
            ->setParameter('student', $student)
            ->setParameter('quiz', $quiz)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findActiveAttempt(User $student, Quiz $quiz): ?QuizAttempt
    {
        return $this->createQueryBuilder('qa')
            ->andWhere('qa.student = :student')
            ->andWhere('qa.quiz = :quiz')
            ->andWhere('qa.status = :status')
            ->setParameter('student', $student)
            ->setParameter('quiz', $quiz)
            ->setParameter('status', AttemptStatus::IN_PROGRESS)
            ->orderBy('qa.startedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** @return list<QuizAttempt> */
    public function findExpiredInProgress(\DateTimeImmutable $now, int $graceSeconds = 30): array
    {
        $cutoff = $now->modify(sprintf('-%d seconds', $graceSeconds));

        return $this->createQueryBuilder('qa')
            ->join('qa.attemptAnswers', 'aa')
            ->addSelect('aa')
            ->andWhere('qa.status = :status')
            ->andWhere('qa.deadlineAt < :cutoff')
            ->setParameter('status', AttemptStatus::IN_PROGRESS)
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->getResult();
    }

    /** @return list<QuizAttempt> */
    public function findSubmittedByStudentAndCourse(User $student, Course $course): array
    {
        return $this->createQueryBuilder('qa')
            ->join('qa.quiz', 'q')
            ->addSelect('q')
            ->andWhere('qa.student = :student')
            ->andWhere('q.course = :course')
            ->andWhere('qa.status = :status')
            ->setParameter('student', $student)
            ->setParameter('course', $course)
            ->setParameter('status', AttemptStatus::SUBMITTED)
            ->orderBy('qa.submittedAt', 'DESC')
            ->addOrderBy('qa.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Returns the last $limit submitted attempts for $student containing at least one question evaluating $competency.
     * Ordered most recent first.
     *
     * @return list<QuizAttempt>
     */
    public function findLatestSubmittedForCompetency(User $student, Competency $competency, int $limit = 2): array
    {
        return $this->createQueryBuilder('qa')
            ->join('qa.attemptAnswers', 'aa')
            ->join('aa.question', 'q')
            ->join('q.competencies', 'comp')
            ->andWhere('qa.student = :student')
            ->andWhere('comp = :competency')
            ->andWhere('qa.status = :status')
            ->setParameter('student', $student)
            ->setParameter('competency', $competency)
            ->setParameter('status', AttemptStatus::SUBMITTED)
            ->groupBy('qa.id')
            ->orderBy('qa.submittedAt', 'DESC')
            ->addOrderBy('qa.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
