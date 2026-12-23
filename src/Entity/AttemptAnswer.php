<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AttemptAnswerRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AttemptAnswerRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_attempt_answer_attempt_question', columns: ['quiz_attempt_id', 'question_id'])]
class AttemptAnswer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $position = 0;

    #[ORM\Column(nullable: true)]
    private ?bool $isCorrect = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $answeredAt = null;

    #[ORM\ManyToOne(targetEntity: QuizAttempt::class, inversedBy: 'attemptAnswers')]
    #[ORM\JoinColumn(nullable: false)]
    private QuizAttempt $quizAttempt;

    #[ORM\ManyToOne(targetEntity: Question::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Question $question;

    /** @var Collection<int, Answer> */
    #[ORM\ManyToMany(targetEntity: Answer::class)]
    private Collection $chosenAnswers;

    public function __construct()
    {
        $this->chosenAnswers = new ArrayCollection();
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

    public function getQuizAttempt(): QuizAttempt
    {
        return $this->quizAttempt;
    }

    public function setQuizAttempt(QuizAttempt $quizAttempt): static
    {
        $this->quizAttempt = $quizAttempt;

        return $this;
    }

    public function getQuestion(): Question
    {
        return $this->question;
    }

    public function setQuestion(Question $question): static
    {
        $this->question = $question;

        return $this;
    }

    /** @return Collection<int, Answer> */
    public function getChosenAnswers(): Collection
    {
        return $this->chosenAnswers;
    }

    public function addChosenAnswer(Answer $answer): static
    {
        if (!$this->chosenAnswers->contains($answer)) {
            $this->chosenAnswers->add($answer);
        }

        return $this;
    }

    public function clearChosenAnswers(): static
    {
        $this->chosenAnswers->clear();

        return $this;
    }
}
