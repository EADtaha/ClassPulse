<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\EnrollmentStatus;
use App\Repository\EnrollmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EnrollmentRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_enrollment_user_course', columns: ['user_id', 'course_id'])]
class Enrollment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'enrollments')]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Course::class, inversedBy: 'enrollments')]
    #[ORM\JoinColumn(nullable: false)]
    private Course $course;

    #[ORM\Column(enumType: EnrollmentStatus::class)]
    private EnrollmentStatus $status = EnrollmentStatus::Pending;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $enrolledAt;

    #[ORM\Column(nullable: true)]
    private ?float $riskScore = null;

    /** @var array<string, float|int>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $riskIndicators = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $riskUpdatedAt = null;

    public function __construct()
    {
        $this->enrolledAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getCourse(): Course
    {
        return $this->course;
    }

    public function setCourse(Course $course): static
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

    /** @return array<string, float|int>|null */
    public function getRiskIndicators(): ?array
    {
        return $this->riskIndicators;
    }

    /** @param array<string, float|int>|null $riskIndicators */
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
}
