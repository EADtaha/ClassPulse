<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Entity\Question;
use App\Entity\QuizAttempt;
use App\Repository\QuestionRepository;
use App\Repository\QuizAttemptRepository;
use App\Service\QuizAttemptManager;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

class QuizAttemptManagerTest extends TestCase
{
    private QuizAttemptManager $manager;

    protected function setUp(): void
    {
        $this->manager = new QuizAttemptManager(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(QuestionRepository::class),
            $this->createStub(QuizAttemptRepository::class),
            $this->createStub(EventDispatcherInterface::class),
        );
    }

    public function testPickUniqueRandomReturnsRequestedCountWithoutDuplicates(): void
    {
        $pool = [];
        for ($i = 1; $i <= 10; $i++) {
            $q = new Question();
            $q->setStatement('Question ' . $i);
            $pool[] = $q;
        }

        $picked = $this->manager->pickUniqueRandom($pool, 4);
        self::assertCount(4, $picked);
        $ids = array_map(static fn (Question $q): int => spl_object_id($q), $picked);
        self::assertCount(4, array_unique($ids));
    }

    public function testExactMultipleChoiceGrading(): void
    {
        self::assertTrue(QuizAttemptManager::gradeAnswerIds([1, 3], [3, 1]));
        self::assertFalse(QuizAttemptManager::gradeAnswerIds([1, 3], [1])); // missing one
        self::assertFalse(QuizAttemptManager::gradeAnswerIds([1, 3], [1, 2, 3])); // extra wrong
        self::assertFalse(QuizAttemptManager::gradeAnswerIds([1], [])); // empty
    }

    public function testAnswerAfterGracePeriodIsIgnored(): void
    {
        $attempt = new QuizAttempt();
        $deadline = new \DateTimeImmutable('2026-01-01 12:00:00');
        $attempt->setDeadlineAt($deadline);

        // 31 seconds past deadline -> ignored (returns false)
        $late = $deadline->modify('+31 seconds');
        self::assertFalse($this->manager->saveAnswer($attempt, 999, [1], $late));
    }
}
