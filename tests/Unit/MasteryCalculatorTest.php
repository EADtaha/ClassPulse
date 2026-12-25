<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\MasteryStatus;
use App\Repository\CompetencyMasteryRepository;
use App\Repository\QuizAttemptRepository;
use App\Service\MasteryCalculator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class MasteryCalculatorTest extends TestCase
{
    private MasteryCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new MasteryCalculator(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(QuizAttemptRepository::class),
            $this->createStub(CompetencyMasteryRepository::class),
        );
    }

    public function testZeroAttemptsIsUnassessed(): void
    {
        $res = $this->calculator->calculateFromScores([]);
        self::assertNull($res['percentage']);
        self::assertSame(MasteryStatus::UNASSESSED, $res['status']);
    }

    public function testSingleAttemptUsesLatestScore(): void
    {
        $res = $this->calculator->calculateFromScores([72.5]);
        self::assertSame(72.5, $res['percentage']);
        self::assertSame(MasteryStatus::IN_PROGRESS, $res['status']);
    }

    public function testTwoOrMoreAttemptsUseWeightedSlidingWindow(): void
    {
        // Latest = 90, previous = 60 -> (2*90 + 60) / 3 = 80.0 (ACQUIRED)
        $res = $this->calculator->calculateFromScores([90.0, 60.0, 0.0]);
        self::assertSame(80.0, $res['percentage']);
        self::assertSame(MasteryStatus::ACQUIRED, $res['status']);
    }

    public function testExactThresholds49_50_79_80(): void
    {
        self::assertSame(MasteryStatus::NOT_ACQUIRED, MasteryCalculator::statusFromPercentage(49.0));
        self::assertSame(MasteryStatus::IN_PROGRESS, MasteryCalculator::statusFromPercentage(50.0));
        self::assertSame(MasteryStatus::IN_PROGRESS, MasteryCalculator::statusFromPercentage(79.0));
        self::assertSame(MasteryStatus::ACQUIRED, MasteryCalculator::statusFromPercentage(80.0));
    }
}
