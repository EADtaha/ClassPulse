<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Competency;
use App\Entity\Course;
use App\Entity\Resource;
use App\Enum\ResourceType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Resource> */
class ResourceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Resource::class);
    }

    /** @return list<Resource> */
    public function findPublishedByCourse(Course $course, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        return $this->createQueryBuilder('r')
            ->join('r.chapter', 'ch')
            ->addSelect('ch')
            ->leftJoin('r.competencies', 'comp')
            ->addSelect('comp')
            ->andWhere('ch.course = :course')
            ->andWhere('r.publishedAt IS NOT NULL AND r.publishedAt <= :now')
            ->setParameter('course', $course)
            ->setParameter('now', $now)
            ->orderBy('ch.position', 'ASC')
            ->addOrderBy('r.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Resource> */
    public function findPublishedByCompetency(Competency $competency, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();

        return $this->createQueryBuilder('r')
            ->join('r.competencies', 'comp')
            ->join('r.chapter', 'ch')
            ->addSelect('ch')
            ->andWhere('comp = :competency')
            ->andWhere('r.publishedAt IS NOT NULL AND r.publishedAt <= :now')
            ->setParameter('competency', $competency)
            ->setParameter('now', $now)
            ->orderBy('r.publishedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return array{count: int, totalBytes: int} */
    public function getFileStorageStats(): array
    {
        $row = $this->createQueryBuilder('r')
            ->select('COUNT(r.id) as cnt, COALESCE(SUM(r.sizeBytes), 0) as totalBytes')
            ->andWhere('r.type = :type')
            ->andWhere('r.storageKey IS NOT NULL')
            ->setParameter('type', ResourceType::FILE)
            ->getQuery()
            ->getSingleResult();

        return [
            'count' => (int) ($row['cnt'] ?? 0),
            'totalBytes' => (int) ($row['totalBytes'] ?? 0),
        ];
    }

    /** @return list<array{courseId: int, title: string, fileCount: int, totalBytes: int}> */
    public function getFileStorageStatsByCourse(): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('c.id as courseId, c.title as title, COUNT(r.id) as fileCount, COALESCE(SUM(r.sizeBytes), 0) as totalBytes')
            ->join('r.chapter', 'ch')
            ->join('ch.course', 'c')
            ->andWhere('r.type = :type')
            ->andWhere('r.storageKey IS NOT NULL')
            ->setParameter('type', ResourceType::FILE)
            ->groupBy('c.id, c.title')
            ->orderBy('totalBytes', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(static fn (array $row): array => [
            'courseId' => (int) $row['courseId'],
            'title' => (string) $row['title'],
            'fileCount' => (int) $row['fileCount'],
            'totalBytes' => (int) $row['totalBytes'],
        ], $rows);
    }
}
