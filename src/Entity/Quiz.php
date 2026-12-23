<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\QuizRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuizRepository::class)]
class Quiz
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $opensAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $closesAt;

    #[ORM\Column]
    private int $durationMinutes = 30;

    #[ORM\Column]
    private int $maxAttempts = 1;

    #[ORM\Column]
    private bool $isRemediation = false;

    #[ORM\Column]
    private bool $isLocked = false;

    #[ORM\ManyToOne(targetEntity: Course::class, inversedBy: 'quizzes')]
    #[ORM\JoinColumn(nullable: false)]
    private Course $course;

    /** @var Collection<int, QuizRule> */
    #[ORM\OneToMany(targetEntity: QuizRule::class, mappedBy: 'quiz', orphanRemoval: true)]
    private Collection $quizRules;

    /** @var Collection<int, QuizAttempt> */
    #[ORM\OneToMany(targetEntity: QuizAttempt::class, mappedBy: 'quiz')]
    private Collection $quizAttempts;

    public function __construct()
    {
        $this->opensAt = new \DateTimeImmutable();
        $this->closesAt = new \DateTimeImmutable('+7 days');
        $this->quizRules = new ArrayCollection();
        $this->quizAttempts = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getOpensAt(): \DateTimeImmutable
    {
        return $this->opensAt;
    }

    public function setOpensAt(\DateTimeImmutable $opensAt): static
    {
        $this->opensAt = $opensAt;

        return $this;
    }

    public function getClosesAt(): \DateTimeImmutable
    {
        return $this->closesAt;
    }

    public function setClosesAt(\DateTimeImmutable $closesAt): static
    {
        $this->closesAt = $closesAt;

        return $this;
    }

    public function getDurationMinutes(): int
    {
        return $this->durationMinutes;
    }

    public function setDurationMinutes(int $durationMinutes): static
    {
        $this->durationMinutes = $durationMinutes;

        return $this;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function setMaxAttempts(int $maxAttempts): static
    {
        $this->maxAttempts = $maxAttempts;

        return $this;
    }

    public function isRemediation(): bool
    {
        return $this->isRemediation;
    }

    public function setIsRemediation(bool $isRemediation): static
    {
        $this->isRemediation = $isRemediation;

        return $this;
    }

    public function isLocked(): bool
    {
        return $this->isLocked;
    }

    public function setIsLocked(bool $isLocked): static
    {
        $this->isLocked = $isLocked;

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

    /** @return Collection<int, QuizRule> */
    public function getQuizRules(): Collection
    {
        return $this->quizRules;
    }

    /** @return Collection<int, QuizAttempt> */
    public function getQuizAttempts(): Collection
    {
        return $this->quizAttempts;
    }
}
