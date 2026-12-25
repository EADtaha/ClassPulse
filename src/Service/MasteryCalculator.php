<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Competency;
use App\Entity\CompetencyMastery;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\MasteryStatus;
use App\Repository\CompetencyMasteryRepository;
use App\Repository\QuizAttemptRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Sliding-window competency mastery calculator (CDC §6.1):
 *  - 0 attempt  -> unassessed (null)
 *  - 1 attempt  -> S(latest)
 *  - 2+ attempts -> (2 * S(latest) + S(previous)) / 3
 * Status thresholds:
 *  - < 50%     -> not_acquired (triggers remediation)
 *  - 50..79.99 -> in_progress
 *  - >= 80%    -> acquired
 */
class MasteryCalculator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly QuizAttemptRepository $attemptRepository,
        private readonly CompetencyMasteryRepository $masteryRepository,
    ) {
    }

    /**
     * Pure calculation from ordered attempt scores (most recent first).
     *
     * @param list<float> $attemptPercentages
     * @return array{percentage: ?float, status: MasteryStatus}
     */
    public function calculateFromScores(array $attemptPercentages): array
    {
        $count = count($attemptPercentages);
        if ($count === 0) {
            return ['percentage' => null, 'status' => MasteryStatus::UNASSESSED];
        }

        if ($count === 1) {
            $percentage = $attemptPercentages[0];
        } else {
            $percentage = (2.0 * $attemptPercentages[0] + $attemptPercentages[1]) / 3.0;
        }

        $percentage = round(max(0.0, min(100.0, $percentage)), 1);

        return [
            'percentage' => $percentage,
            'status' => self::statusFromPercentage($percentage),
        ];
    }

    public static function statusFromPercentage(?float $percentage): MasteryStatus
    {
        if ($percentage === null) {
            return MasteryStatus::UNASSESSED;
        }
        if ($percentage < 50.0) {
            return MasteryStatus::NOT_ACQUIRED;
        }
        if ($percentage < 80.0) {
            return MasteryStatus::IN_PROGRESS;
        }

        return MasteryStatus::ACQUIRED;
    }

    /**
     * Recalculates mastery for all competencies touched by a submitted attempt.
     *
     * @return list<CompetencyMastery>
     */
    public function recalculateForAttempt(QuizAttempt $attempt): array
    {
        $student = $attempt->getStudent();
        if ($student === null) {
            return [];
        }

        /** @var array<int, Competency> $competencies */
        $competencies = [];
        foreach ($attempt->getAttemptAnswers() as $aa) {
            $question = $aa->getQuestion();
            if ($question === null) {
                continue;
            }
            foreach ($question->getCompetencies() as $comp) {
                $id = $comp->getId();
                if ($id !== null) {
                    $competencies[$id] = $comp;
                }
            }
        }

        $updated = [];
        foreach ($competencies as $comp) {
            $updated[] = $this->recalculateForStudentAndCompetency($student, $comp);
        }

        $this->em->flush();

        return $updated;
    }

    public function recalculateForStudentAndCompetency(User $student, Competency $competency): CompetencyMastery
    {
        $recentAttempts = $this->attemptRepository->findLatestSubmittedForCompetency($student, $competency, 2);

        $scores = [];
        foreach ($recentAttempts as $attempt) {
            $total = 0;
            $correct = 0;
            foreach ($attempt->getAttemptAnswers() as $aa) {
                $question = $aa->getQuestion();
                if ($question === null) {
                    continue;
                }
                if ($question->getCompetencies()->contains($competency)) {
                    $total++;
                    if ($aa->isCorrect() === true) {
                        $correct++;
                    }
                }
            }
            if ($total > 0) {
                $scores[] = ($correct / $total) * 100.0;
            }
        }

        $result = $this->calculateFromScores($scores);

        $mastery = $this->masteryRepository->findOneByStudentAndCompetency($student, $competency);
        if ($mastery === null) {
            $mastery = new CompetencyMastery();
            $mastery->setStudent($student)->setCompetency($competency);
            $this->em->persist($mastery);
        }

        $mastery
            ->setPercentage($result['percentage'])
            ->setStatus($result['status'])
            ->setUpdatedAt(new \DateTimeImmutable());

        return $mastery;
    }
}
