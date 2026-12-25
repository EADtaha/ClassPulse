<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\RiskZone;
use App\Repository\EnrollmentRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\QuizRepository;
use App\Repository\ResourceRepository;
use App\Repository\ResourceViewRepository;
use App\Service\RiskScoreCalculator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class RiskScoreCalculatorTest extends TestCase
{
    private RiskScoreCalculator $calculator;

    protected function setUp(): void
    {
        $this->calculator = new RiskScoreCalculator(
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(EnrollmentRepository::class),
            $this->createStub(QuizAttemptRepository::class),
            $this->createStub(QuizRepository::class),
            $this->createStub(ResourceRepository::class),
            $this->createStub(ResourceViewRepository::class),
        );
    }

    public function testZeroRiskLowerBound(): void
    {
        $res = $this->calculator->calculateFromMetrics([100.0, 100.0], 0.0, 2, 0, 5, 5);
        self::assertSame(0.0, $res['score']);
        self::assertSame(RiskZone::GREEN, $res['zone']);
    }

    public function testMaxRiskUpperBound(): void
    {
        $res = $this->calculator->calculateFromMetrics([0.0], 30.0, 4, 4, 5, 0);
        self::assertSame(100.0, $res['score']);
        self::assertSame(RiskZone::RED, $res['zone']);
    }

    public function testNoAttemptsNoDueQuizzesNoResources(): void
    {
        $res = $this->calculator->calculateFromMetrics([], 0.0, 0, 0, 0, 0);
        self::assertSame(0.0, $res['score']);
        self::assertSame(0.0, $res['indicators']['E']);
        self::assertSame(0.0, $res['indicators']['N']);
        self::assertSame(0.0, $res['indicators']['P']);
        self::assertSame(RiskZone::GREEN, $res['zone']);
    }

    public function testOrangeAndRedZones(): void
    {
        self::assertSame(RiskZone::GREEN, RiskScoreCalculator::zoneFromScore(34.9));
        self::assertSame(RiskZone::ORANGE, RiskScoreCalculator::zoneFromScore(35.0));
        self::assertSame(RiskZone::ORANGE, RiskScoreCalculator::zoneFromScore(59.9));
        self::assertSame(RiskZone::RED, RiskScoreCalculator::zoneFromScore(60.0));
    }
}
