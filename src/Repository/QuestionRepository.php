<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Competency;
use App\Entity\Course;
use App\Entity\Question;
use App\Enum\QuestionDifficulty;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Question> */
class QuestionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Question::class);
    }

    /** @return list<Question> */
    public function findByCourseWithRelations(Course $course, ?Competency $competency = null, ?QuestionDifficulty $difficulty = null): array
    {
        $qb = $this->createQueryBuilder('q')
            ->leftJoin('q.competencies', 'comp')
            ->addSelect('comp')
            ->leftJoin('q.answers', 'a')
            ->addSelect('a')
            ->andWhere('q.course = :course')
            ->setParameter('course', $course)
            ->orderBy('q.id', 'DESC');

        if ($competency !== null) {
            $qb->andWhere(':comp MEMBER OF q.competencies')
                ->setParameter('comp', $competency);
        }

        if ($difficulty !== null) {
            $qb->andWhere('q.difficulty = :diff')
                ->setParameter('diff', $difficulty);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<int> $excludeIds
     * @return list<Question>
     */
    public function findCandidatesForRule(
        Course $course,
        Competency $competency,
        ?QuestionDifficulty $difficulty = null,
        array $excludeIds = []
    ): array {
        $qb = $this->createQueryBuilder('q')
            ->join('q.competencies', 'comp')
            ->andWhere('q.course = :course')
            ->andWhere('comp = :competency')
            ->setParameter('course', $course)
            ->setParameter('competency', $competency);

        if ($difficulty !== null) {
            $qb->andWhere('q.difficulty = :difficulty')
                ->setParameter('difficulty', $difficulty);
        }

        if ($excludeIds !== []) {
            $qb->andWhere('q.id NOT IN (:excludeIds)')
                ->setParameter('excludeIds', $excludeIds);
        }

        return $qb->getQuery()->getResult();
    }
}
