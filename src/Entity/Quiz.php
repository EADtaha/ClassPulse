<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\QuizRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuizRepository::class)]
class Quiz
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Le titre du quiz est obligatoire.')]
    #[Assert\Length(max: 180)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column]
    private \DateTimeImmutable $opensAt;

    #[ORM\Column]
    private \DateTimeImmutable $closesAt;

    #[ORM\Column]
    #[Assert\Positive(message: 'La durée doit être supérieure à 0 minute.')]
    #[Assert\LessThanOrEqual(240)]
    private int $durationMinutes = 20;

    #[ORM\Column]
    #[Assert\Positive(message: 'Le nombre de tentatives doit être supérieur à 0.')]
    #[Assert\LessThanOrEqual(20)]
    private int $maxAttempts = 2;

    #[ORM\Column]
    private bool $isRemediation = false;

    #[ORM\Column]
    private bool $isLocked = false;

    #[ORM\ManyToOne(inversedBy: 'quizzes')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Course $course = null;

    /** @var Collection<int, QuizRule> */
    #[ORM\OneToMany(targetEntity: QuizRule::class, mappedBy: 'quiz', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $rules;

    /** @var Collection<int, QuizAttempt> */
    #[ORM\OneToMany(targetEntity: QuizAttempt::class, mappedBy: 'quiz', orphanRemoval: true)]
    #[ORM\OrderBy(['startedAt' => 'DESC'])]
    private Collection $attempts;

    public function __construct()
    {
        $this->opensAt = new \DateTimeImmutable();
        $this->closesAt = new \DateTimeImmutable('+7 days');
        $this->rules = new ArrayCollection();
        $this->attempts = new ArrayCollection();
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
        $this->title = trim($title);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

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

    public function isOpen(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return $this->opensAt <= $now && $now <= $this->closesAt;
    }

    public function isClosed(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return $now > $this->closesAt;
    }

    public function isUpcoming(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return $now < $this->opensAt;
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

    public function getCourse(): ?Course
    {
        return $this->course;
    }

    public function setCourse(?Course $course): static
    {
        $this->course = $course;

        return $this;
    }

    /** @return Collection<int, QuizRule> */
    public function getRules(): Collection
    {
        return $this->rules;
    }

    public function addRule(QuizRule $rule): static
    {
        if (!$this->rules->contains($rule)) {
            $this->rules->add($rule);
            $rule->setQuiz($this);
        }

        return $this;
    }

    public function removeRule(QuizRule $rule): static
    {
        if ($this->rules->removeElement($rule)) {
            if ($rule->getQuiz() === $this) {
                $rule->setQuiz(null);
            }
        }

        return $this;
    }

    /** @return Collection<int, QuizAttempt> */
    public function getAttempts(): Collection
    {
        return $this->attempts;
    }

    public function getTotalPlannedQuestions(): int
    {
        $total = 0;
        foreach ($this->rules as $rule) {
            $total += $rule->getNumberOfQuestions();
        }

        return $total;
    }
}
