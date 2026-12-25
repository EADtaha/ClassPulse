<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AttemptAnswer;
use App\Entity\Question;
use App\Entity\Quiz;
use App\Entity\QuizAttempt;
use App\Entity\User;
use App\Enum\AttemptStatus;
use App\Event\QuizSubmittedEvent;
use App\Repository\QuestionRepository;
use App\Repository\QuizAttemptRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Manages the full quiz attempt lifecycle (CDC §6.3):
 *  - Draw random non-duplicate questions per QuizRule
 *  - Freeze questions as AttemptAnswer rows
 *  - Lock quiz on first attempt
 *  - Server-side deadline + 30s grace period
 *  - Exact multi-choice grading (all correct & zero wrong)
 *  - Synchronous QuizSubmittedEvent dispatch on finalization
 */
class QuizAttemptManager
{
    public const GRACE_PERIOD_SECONDS = 30;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly QuestionRepository $questionRepository,
        private readonly QuizAttemptRepository $attemptRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * Pure question grading helper: exact set match of correct answer IDs.
     *
     * @param list<int> $correctIds
     * @param list<int> $selectedIds
     */
    public static function gradeAnswerIds(array $correctIds, array $selectedIds): bool
    {
        $c = array_values(array_unique($correctIds));
        $s = array_values(array_unique($selectedIds));
        sort($c);
        sort($s);

        return $c !== [] && $c === $s;
    }

    /**
     * Pure drawing helper (used by unit tests & startAttempt).
     *
     * @param list<Question> $pool
     * @return list<Question>
     */
    public function pickUniqueRandom(array $pool, int $count): array
    {
        $pool = array_values($pool);
        if ($pool === [] || $count <= 0) {
            return [];
        }

        shuffle($pool);

        return array_slice($pool, 0, min($count, count($pool)));
    }

    public function startAttempt(Quiz $quiz, User $student, ?\DateTimeImmutable $now = null): QuizAttempt
    {
        $now ??= new \DateTimeImmutable();

        $existing = $this->attemptRepository->findActiveAttempt($student, $quiz);
        if ($existing !== null) {
            if ($existing->isPastGracePeriod($now, self::GRACE_PERIOD_SECONDS)) {
                $this->finalizeAttempt($existing, $now);
            } else {
                return $existing;
            }
        }

        if (!$quiz->isOpen($now)) {
            throw new \DomainException('Ce quiz n\'est pas actuellement ouvert.');
        }

        $usedCount = $this->attemptRepository->countAttemptsForStudentAndQuiz($student, $quiz);
        if ($usedCount >= $quiz->getMaxAttempts()) {
            throw new \DomainException('Vous avez atteint le nombre maximal de tentatives pour ce quiz.');
        }

        $course = $quiz->getCourse();
        if ($course === null) {
            throw new \LogicException('Le quiz n\'est rattaché à aucun cours.');
        }

        // Draw questions per rule without duplicates
        $selectedQuestions = [];
        $usedQuestionIds = [];

        foreach ($quiz->getRules() as $rule) {
            $competency = $rule->getCompetency();
            if ($competency === null) {
                continue;
            }
            $candidates = $this->questionRepository->findCandidatesForRule(
                $course,
                $competency,
                $rule->getDifficulty(),
                $usedQuestionIds,
            );
            $picked = $this->pickUniqueRandom($candidates, $rule->getNumberOfQuestions());
            foreach ($picked as $question) {
                $qid = $question->getId();
                if ($qid !== null && !isset($usedQuestionIds[$qid])) {
                    $usedQuestionIds[$qid] = $qid;
                    $selectedQuestions[] = $question;
                }
            }
        }

        if ($selectedQuestions === []) {
            throw new \DomainException('Aucune question disponible pour générer ce quiz. Contactez l\'enseignant.');
        }

        shuffle($selectedQuestions);

        // Compute server-side deadline: min(startedAt + duration, closesAt)
        $durationEnd = $now->modify(sprintf('+%d minutes', $quiz->getDurationMinutes()));
        $deadlineAt = $durationEnd < $quiz->getClosesAt() ? $durationEnd : $quiz->getClosesAt();

        $attempt = new QuizAttempt();
        $attempt
            ->setQuiz($quiz)
            ->setStudent($student)
            ->setStartedAt($now)
            ->setDeadlineAt($deadlineAt)
            ->setStatus(AttemptStatus::IN_PROGRESS);

        foreach ($selectedQuestions as $index => $question) {
            $attemptAnswer = new AttemptAnswer();
            $attemptAnswer
                ->setQuestion($question)
                ->setPosition($index + 1);
            $attempt->addAttemptAnswer($attemptAnswer);
        }

        // Lock quiz as soon as first attempt is created (CDC §6.3)
        $quiz->setIsLocked(true);

        $this->em->persist($attempt);
        $this->em->flush();

        return $attempt;
    }

    /**
     * Saves the student's selected answers for a single question inside their attempt.
     * Silently ignores (returns false) if past deadline + 30s grace period or already finalized.
     *
     * @param list<int> $selectedAnswerIds
     */
    public function saveAnswer(
        QuizAttempt $attempt,
        int $questionId,
        array $selectedAnswerIds,
        ?\DateTimeImmutable $now = null,
    ): bool {
        $now ??= new \DateTimeImmutable();

        if ($attempt->isSubmitted()) {
            return false;
        }

        if ($attempt->isPastGracePeriod($now, self::GRACE_PERIOD_SECONDS)) {
            return false;
        }

        $targetAttemptAnswer = null;
        foreach ($attempt->getAttemptAnswers() as $aa) {
            if ($aa->getQuestion()?->getId() === $questionId) {
                $targetAttemptAnswer = $aa;
                break;
            }
        }

        if ($targetAttemptAnswer === null) {
            throw new \InvalidArgumentException('Cette question n\'appartient pas à cette tentative.');
        }

        $question = $targetAttemptAnswer->getQuestion();
        if ($question === null) {
            return false;
        }

        $targetAttemptAnswer->clearSelectedAnswers();
        $allowedAnswers = [];
        foreach ($question->getAnswers() as $answer) {
            if ($answer->getId() !== null) {
                $allowedAnswers[$answer->getId()] = $answer;
            }
        }

        foreach (array_unique(array_map('intval', $selectedAnswerIds)) as $answerId) {
            if (isset($allowedAnswers[$answerId])) {
                $targetAttemptAnswer->addSelectedAnswer($allowedAnswers[$answerId]);
            }
        }

        $targetAttemptAnswer->setAnsweredAt($now);
        $this->em->flush();

        return true;
    }

    public function finalizeAttempt(QuizAttempt $attempt, ?\DateTimeImmutable $now = null): QuizAttempt
    {
        if ($attempt->isSubmitted()) {
            return $attempt;
        }

        $now ??= new \DateTimeImmutable();
        $total = 0;
        $correct = 0;

        foreach ($attempt->getAttemptAnswers() as $aa) {
            $question = $aa->getQuestion();
            if ($question === null) {
                continue;
            }
            $total++;
            $isCorrect = self::gradeAnswerIds(
                $question->getCorrectAnswerIds(),
                $aa->getSelectedAnswerIds(),
            );
            $aa->setIsCorrect($isCorrect);
            if ($isCorrect) {
                $correct++;
            }
        }

        $score = $total > 0 ? round(($correct / $total) * 100.0, 1) : 0.0;

        $attempt
            ->setScore($score)
            ->setStatus(AttemptStatus::SUBMITTED)
            ->setSubmittedAt($now);

        $this->em->flush();

        $this->eventDispatcher->dispatch(new QuizSubmittedEvent($attempt));

        return $attempt;
    }

    public function finalizeIfExpired(QuizAttempt $attempt, ?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();
        if (!$attempt->isSubmitted() && $attempt->isPastGracePeriod($now, self::GRACE_PERIOD_SECONDS)) {
            $this->finalizeAttempt($attempt, $now);

            return true;
        }

        return false;
    }

    public function finalizeExpiredAttempts(?\DateTimeImmutable $now = null): int
    {
        $now ??= new \DateTimeImmutable();
        $expired = $this->attemptRepository->findExpiredInProgress($now, self::GRACE_PERIOD_SECONDS);
        $count = 0;
        foreach ($expired as $attempt) {
            $this->finalizeAttempt($attempt, $now);
            $count++;
        }

        return $count;
    }
}
