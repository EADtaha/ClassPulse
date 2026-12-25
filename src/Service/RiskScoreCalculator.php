<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Enrollment;
use App\Enum\RiskZone;
use App\Repository\EnrollmentRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\QuizRepository;
use App\Repository\ResourceRepository;
use App\Repository\ResourceViewRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Dropout risk score calculator (CDC §6.2):
 *  - E (Échec, 35%)            : 1 - avg_score / 100 (0 if no attempt)
 *  - I (Inactivité, 25%)       : min(1, days_without_activity / 14) using lastActivityAt ?? enrolledAt
 *  - N (Non-participation, 25%): due_quizzes_not_attempted / due_quizzes (0 if none due)
 *  - P (Progression, 15%)      : 1 - viewed_resources / published_resources (0 if none published)
 * Risk = 100 * (0.35*E + 0.25*I + 0.25*N + 0.15*P)
 * Zones: < 35 green | 35..59 orange | >= 60 red
 */
class RiskScoreCalculator
{
    public const WEIGHT_FAILURE = 0.35;
    public const WEIGHT_INACTIVITY = 0.25;
    public const WEIGHT_NON_PARTICIPATION = 0.25;
    public const WEIGHT_PROGRESSION = 0.15;
    public const INACTIVITY_MAX_DAYS = 14.0;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EnrollmentRepository $enrollmentRepository,
        private readonly QuizAttemptRepository $attemptRepository,
        private readonly QuizRepository $quizRepository,
        private readonly ResourceRepository $resourceRepository,
        private readonly ResourceViewRepository $resourceViewRepository,
    ) {
    }

    /**
     * Pure formula calculation for easy unit testing.
     *
     * @param list<float> $attemptScores Scores between 0 and 100
     * @return array{score: float, zone: RiskZone, indicators: array<string, mixed>}
     */
    public function calculateFromMetrics(
        array $attemptScores,
        float $daysInactive,
        int $dueQuizzesCount,
        int $dueQuizzesNotAttemptedCount,
        int $publishedResourcesCount,
        int $viewedResourcesCount,
    ): array {
        // E: Échec (0 if no attempt)
        if ($attemptScores === []) {
            $e = 0.0;
            $avgScore = null;
        } else {
            $avgScore = array_sum($attemptScores) / count($attemptScores);
            $e = max(0.0, min(1.0, 1.0 - ($avgScore / 100.0)));
        }

        // I: Inactivité (clamped to [0, 1] at 14 days)
        $safeDays = max(0.0, $daysInactive);
        $i = min(1.0, $safeDays / self::INACTIVITY_MAX_DAYS);

        // N: Non-participation (0 if no due quiz)
        if ($dueQuizzesCount <= 0) {
            $n = 0.0;
        } else {
            $n = max(0.0, min(1.0, $dueQuizzesNotAttemptedCount / $dueQuizzesCount));
        }

        // P: Progression (0 if no published resource)
        if ($publishedResourcesCount <= 0) {
            $p = 0.0;
        } else {
            $viewed = min($publishedResourcesCount, max(0, $viewedResourcesCount));
            $p = max(0.0, min(1.0, 1.0 - ($viewed / $publishedResourcesCount)));
        }

        $score = 100.0 * (
            self::WEIGHT_FAILURE * $e
            + self::WEIGHT_INACTIVITY * $i
            + self::WEIGHT_NON_PARTICIPATION * $n
            + self::WEIGHT_PROGRESSION * $p
        );
        $score = round(max(0.0, min(100.0, $score)), 1);

        $zone = self::zoneFromScore($score);

        return [
            'score' => $score,
            'zone' => $zone,
            'indicators' => [
                'E' => round($e, 3),
                'I' => round($i, 3),
                'N' => round($n, 3),
                'P' => round($p, 3),
                'avgScore' => $avgScore !== null ? round($avgScore, 1) : null,
                'daysInactive' => round($safeDays, 1),
                'dueQuizzes' => $dueQuizzesCount,
                'dueQuizzesMissed' => $dueQuizzesNotAttemptedCount,
                'publishedResources' => $publishedResourcesCount,
                'viewedResources' => min($publishedResourcesCount, max(0, $viewedResourcesCount)),
                'zone' => $zone->value,
            ],
        ];
    }

    public static function zoneFromScore(float $score): RiskZone
    {
        if ($score >= 60.0) {
            return RiskZone::RED;
        }
        if ($score >= 35.0) {
            return RiskZone::ORANGE;
        }

        return RiskZone::GREEN;
    }

    public function computeForEnrollment(Enrollment $enrollment, ?\DateTimeImmutable $now = null): Enrollment
    {
        $now ??= new \DateTimeImmutable();
        $student = $enrollment->getStudent();
        $course = $enrollment->getCourse();

        if ($student === null || $course === null) {
            return $enrollment;
        }

        // Attempts scores
        $submittedAttempts = $this->attemptRepository->findSubmittedByStudentAndCourse($student, $course);
        $attemptScores = [];
        $attemptedQuizIds = [];
        foreach ($submittedAttempts as $attempt) {
            if ($attempt->getScore() !== null) {
                $attemptScores[] = $attempt->getScore();
            }
            $quizId = $attempt->getQuiz()?->getId();
            if ($quizId !== null) {
                $attemptedQuizIds[$quizId] = true;
            }
        }

        // Days inactive: lastActivityAt ?? enrolledAt (lastLoginAt is intentionally ignored)
        $referenceDate = $student->getLastActivityAt() ?? $enrollment->getEnrolledAt();
        $secondsInactive = max(0, $now->getTimestamp() - $referenceDate->getTimestamp());
        $daysInactive = $secondsInactive / 86400.0;

        // Due quizzes missed
        $dueQuizzes = $this->quizRepository->findDueByCourse($course, $now);
        $dueMissed = 0;
        foreach ($dueQuizzes as $quiz) {
            $quizId = $quiz->getId();
            if ($quizId !== null && !isset($attemptedQuizIds[$quizId])) {
                $dueMissed++;
            }
        }

        // Resources viewed vs published
        $publishedResources = $this->resourceRepository->findPublishedByCourse($course, $now);
        $publishedIds = [];
        foreach ($publishedResources as $resource) {
            $rid = $resource->getId();
            if ($rid !== null) {
                $publishedIds[$rid] = true;
            }
        }
        $viewedIds = $this->resourceViewRepository->findViewedResourceIdsForStudent($student, $course);
        $viewedPublishedCount = 0;
        foreach ($viewedIds as $vid) {
            if (isset($publishedIds[$vid])) {
                $viewedPublishedCount++;
            }
        }

        $result = $this->calculateFromMetrics(
            attemptScores: $attemptScores,
            daysInactive: $daysInactive,
            dueQuizzesCount: count($dueQuizzes),
            dueQuizzesNotAttemptedCount: $dueMissed,
            publishedResourcesCount: count($publishedResources),
            viewedResourcesCount: $viewedPublishedCount,
        );

        $enrollment
            ->setRiskScore($result['score'])
            ->setRiskIndicators($result['indicators'])
            ->setRiskUpdatedAt($now);

        return $enrollment;
    }

    /** @return array{total: int, green: int, orange: int, red: int} */
    public function computeAllApproved(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $enrollments = $this->enrollmentRepository->findAllApproved();
        $stats = ['total' => 0, 'green' => 0, 'orange' => 0, 'red' => 0];

        foreach ($enrollments as $enrollment) {
            $this->computeForEnrollment($enrollment, $now);
            $stats['total']++;
            $stats[$enrollment->getRiskZone()->value]++;
        }

        $this->em->flush();

        return $stats;
    }
}
