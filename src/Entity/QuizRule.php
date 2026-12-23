<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\QuestionDifficulty;
use App\Repository\QuizRuleRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: QuizRuleRepository::class)]
class QuizRule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $numberOfQuestions = 1;

    #[ORM\Column(enumType: QuestionDifficulty::class, nullable: true)]
    private ?QuestionDifficulty $difficulty = null;

    #[ORM\ManyToOne(targetEntity: Quiz::class, inversedBy: 'quizRules')]
    #[ORM\JoinColumn(nullable: false)]
    private Quiz $quiz;

    #[ORM\ManyToOne(targetEntity: Competency::class, inversedBy: 'quizRules')]
    #[ORM\JoinColumn(nullable: false)]
    private Competency $competency;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumberOfQuestions(): int
    {
        return $this->numberOfQuestions;
    }

    public function setNumberOfQuestions(int $numberOfQuestions): static
    {
        $this->numberOfQuestions = $numberOfQuestions;

        return $this;
    }

    public function getDifficulty(): ?QuestionDifficulty
    {
        return $this->difficulty;
    }

    public function setDifficulty(?QuestionDifficulty $difficulty): static
    {
        $this->difficulty = $difficulty;

        return $this;
    }

    public function getQuiz(): Quiz
    {
        return $this->quiz;
    }

    public function setQuiz(Quiz $quiz): static
    {
        $this->quiz = $quiz;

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
