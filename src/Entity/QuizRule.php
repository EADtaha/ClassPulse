<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\QuestionDifficulty;
use App\Repository\QuizRuleRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuizRuleRepository::class)]
class QuizRule
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Assert\Positive(message: 'Le nombre de questions doit être supérieur à 0.')]
    #[Assert\LessThanOrEqual(50)]
    private int $numberOfQuestions = 2;

    #[ORM\Column(enumType: QuestionDifficulty::class, nullable: true)]
    private ?QuestionDifficulty $difficulty = null;

    #[ORM\ManyToOne(inversedBy: 'rules')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Quiz $quiz = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Competency $competency = null;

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

    public function getQuiz(): ?Quiz
    {
        return $this->quiz;
    }

    public function setQuiz(?Quiz $quiz): static
    {
        $this->quiz = $quiz;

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
}
