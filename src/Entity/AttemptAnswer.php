<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AttemptAnswerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AttemptAnswerRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_ATTEMPT_QUESTION', fields: ['attempt', 'question'])]
class AttemptAnswer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $position = 1;

    #[ORM\Column(nullable: true)]
    private ?bool $isCorrect = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    #[ORM\ManyToOne(inversedBy: 'attemptAnswers')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?QuizAttempt $attempt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Question $question = null;

    /** @var Collection<int, Answer> */
    #[ORM\ManyToMany(targetEntity: Answer::class)]
    #[ORM\JoinTable(name: 'attempt_answer_selected')]
    private Collection $selectedAnswers;

    public function __construct()
    {
        $this->selectedAnswers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function isCorrect(): ?bool
    {
        return $this->isCorrect;
    }

    public function setIsCorrect(?bool $isCorrect): static
    {
        $this->isCorrect = $isCorrect;

        return $this;
    }

    public function getAnsweredAt(): ?\DateTimeImmutable
    {
        return $this->answeredAt;
    }

    public function setAnsweredAt(?\DateTimeImmutable $answeredAt): static
    {
        $this->answeredAt = $answeredAt;

        return $this;
    }

    public function getAttempt(): ?QuizAttempt
    {
        return $this->attempt;
    }

    public function setAttempt(?QuizAttempt $attempt): static
    {
        $this->attempt = $attempt;

        return $this;
    }

    public function getQuestion(): ?Question
    {
        return $this->question;
    }

    public function setQuestion(?Question $question): static
    {
        $this->question = $question;

        return $this;
    }

    /** @return Collection<int, Answer> */
    public function getSelectedAnswers(): Collection
    {
        return $this->selectedAnswers;
    }

    public function clearSelectedAnswers(): static
    {
        $this->selectedAnswers->clear();

        return $this;
    }

    public function addSelectedAnswer(Answer $answer): static
    {
        if (!$this->selectedAnswers->contains($answer)) {
            $this->selectedAnswers->add($answer);
        }

        return $this;
    }

    /** @return list<int> */
    public function getSelectedAnswerIds(): array
    {
        $ids = [];
        foreach ($this->selectedAnswers as $answer) {
            if ($answer->getId() !== null) {
                $ids[] = $answer->getId();
            }
        }
        sort($ids);

        return $ids;
    }
}
