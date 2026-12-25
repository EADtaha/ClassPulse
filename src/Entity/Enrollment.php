<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EnrollmentStatus;
use App\Enum\RiskZone;
use App\Repository\EnrollmentRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EnrollmentRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_ENROLLMENT_STUDENT_COURSE', fields: ['student', 'course'])]
class Enrollment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'enrollments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $student = null;

    #[ORM\ManyToOne(inversedBy: 'enrollments')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Course $course = null;

    #[ORM\Column(enumType: EnrollmentStatus::class)]
    private EnrollmentStatus $status = EnrollmentStatus::PENDING;

    #[ORM\Column]
    private \DateTimeImmutable $enrolledAt;

    #[ORM\Column(nullable: true)]
    private ?float $riskScore = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(nullable: true)]
    private ?array $riskIndicators = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $riskUpdatedAt = null;

    public function __construct()
    {
        $this->enrolledAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStudent(): ?User
    {
        return $this->student;
    }

    public function setStudent(?User $student): static
    {
        $this->student = $student;

        return $this;
    }

    public function getCourse(): ?Course
    {
        return $this->course;
    }

    public function setCourse(?Course $course): static
    {
        $this->course = $course;

        return $this;
    }

    public function getStatus(): EnrollmentStatus
    {
        return $this->status;
    }

    public function setStatus(EnrollmentStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getEnrolledAt(): \DateTimeImmutable
    {
        return $this->enrolledAt;
    }

    public function setEnrolledAt(\DateTimeImmutable $enrolledAt): static
    {
        $this->enrolledAt = $enrolledAt;

        return $this;
    }

    public function getRiskScore(): ?float
    {
        return $this->riskScore;
    }

    public function setRiskScore(?float $riskScore): static
    {
        $this->riskScore = $riskScore;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getRiskIndicators(): ?array
    {
        return $this->riskIndicators;
    }

    /** @param array<string, mixed>|null $riskIndicators */
    public function setRiskIndicators(?array $riskIndicators): static
    {
        $this->riskIndicators = $riskIndicators;

        return $this;
    }

    public function getRiskUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->riskUpdatedAt;
    }

    public function setRiskUpdatedAt(?\DateTimeImmutable $riskUpdatedAt): static
    {
        $this->riskUpdatedAt = $riskUpdatedAt;

        return $this;
    }

    public function getRiskZone(): RiskZone
    {
        if ($this->riskScore === null) {
            return RiskZone::GREEN;
        }
        if ($this->riskScore >= 60.0) {
            return RiskZone::RED;
        }
        if ($this->riskScore >= 35.0) {
            return RiskZone::ORANGE;
        }

        return RiskZone::GREEN;
    }
}
