<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MasteryStatus;
use App\Repository\CompetencyMasteryRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CompetencyMasteryRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_MASTERY_STUDENT_COMPETENCY', fields: ['student', 'competency'])]
class CompetencyMastery
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $student = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Competency $competency = null;

    #[ORM\Column(nullable: true)]
    private ?float $percentage = null;

    #[ORM\Column(enumType: MasteryStatus::class)]
    private MasteryStatus $status = MasteryStatus::UNASSESSED;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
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

    public function getCompetency(): ?Competency
    {
        return $this->competency;
    }

    public function setCompetency(?Competency $competency): static
    {
        $this->competency = $competency;

        return $this;
    }

    public function getPercentage(): ?float
    {
        return $this->percentage;
    }

    public function setPercentage(?float $percentage): static
    {
        $this->percentage = $percentage;

        return $this;
    }

    public function getStatus(): MasteryStatus
    {
        return $this->status;
    }

    public function setStatus(MasteryStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }
}
