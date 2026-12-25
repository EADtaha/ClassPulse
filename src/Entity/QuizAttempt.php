<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AttemptStatus;
use App\Repository\QuizAttemptRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuizAttemptRepository::class)]
class QuizAttempt
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column]
    private \DateTimeImmutable $deadlineAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(nullable: true)]
    private ?float $score = null;

    #[ORM\Column(enumType: AttemptStatus::class)]
    private AttemptStatus $status = AttemptStatus::IN_PROGRESS;

    #[ORM\ManyToOne(inversedBy: 'attempts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Quiz $quiz = null;

    #[ORM\ManyToOne(inversedBy: 'quizAttempts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $student = null;

    /** @var Collection<int, AttemptAnswer> */
    #[ORM\OneToMany(targetEntity: AttemptAnswer::class, mappedBy: 'attempt', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $attemptAnswers;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->startedAt = $now;
        $this->deadlineAt = $now->modify('+20 minutes');
        $this->attemptAnswers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getDeadlineAt(): \DateTimeImmutable
    {
        return $this->deadlineAt;
    }

    public function setDeadlineAt(\DateTimeImmutable $deadlineAt): static
    {
        $this->deadlineAt = $deadlineAt;

        return $this;
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function setSubmittedAt(?\DateTimeImmutable $submittedAt): static
    {
        $this->submittedAt = $submittedAt;

        return $this;
    }

    public function getScore(): ?float
    {
        return $this->score;
    }

    public function setScore(?float $score): static
    {
        $this->score = $score;

        return $this;
    }

    public function getStatus(): AttemptStatus
    {
        return $this->status;
    }

    public function setStatus(AttemptStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isSubmitted(): bool
    {
        return $this->status === AttemptStatus::SUBMITTED;
    }

    public function isPastGracePeriod(?\DateTimeImmutable $now = null, int $graceSeconds = 30): bool
    {
        $now ??= new \DateTimeImmutable();

        return $now > $this->deadlineAt->modify(sprintf('+%d seconds', $graceSeconds));
    }

    public function getQuiz(): ?Quiz
    {
        return $this->quiz;
    }

    public function setQuiz(?Quiz $quiz): static
    {
        $this->quiz = $quiz;

        return $this;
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

    /** @return Collection<int, AttemptAnswer> */
    public function getAttemptAnswers(): Collection
    {
        return $this->attemptAnswers;
    }

    public function addAttemptAnswer(AttemptAnswer $attemptAnswer): static
    {
        if (!$this->attemptAnswers->contains($attemptAnswer)) {
            $this->attemptAnswers->add($attemptAnswer);
            $attemptAnswer->setAttempt($this);
        }

        return $this;
    }

    public function getCorrectCount(): int
    {
        return $this->attemptAnswers->filter(
            static fn (AttemptAnswer $aa): bool => $aa->isCorrect() === true
        )->count();
    }

    public function getAnsweredCount(): int
    {
        return $this->attemptAnswers->filter(
            static fn (AttemptAnswer $aa): bool => $aa->getSelectedAnswers()->count() > 0
        )->count();
    }
}
