<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MasteryStatus;
use App\Repository\CompetencyMasteryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CompetencyMasteryRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_mastery_user_competency', columns: ['user_id', 'competency_id'])]
class CompetencyMastery
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private float $percentage = 0.0;

    #[ORM\Column(enumType: MasteryStatus::class)]
    private MasteryStatus $status = MasteryStatus::NotEvaluated;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: Competency::class, inversedBy: 'competencyMasteries')]
    #[ORM\JoinColumn(nullable: false)]
    private Competency $competency;

    public function __construct()
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPercentage(): float
    {
        return $this->percentage;
    }

    public function setPercentage(float $percentage): static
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

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getCompetency(): Competency
    {
        return $this->competency;
    }

    public function setCompetency(Competency $competency): static
    {
        $this->competency = $competency;

        return $this;
    }
}
