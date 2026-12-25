<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\QuestionDifficulty;
use App\Enum\QuestionType;
use App\Repository\QuestionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: QuestionRepository::class)]
class Question
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'L\'énoncé de la question est obligatoire.')]
    private string $statement = '';

    #[ORM\Column(enumType: QuestionType::class)]
    private QuestionType $type = QuestionType::SINGLE_CHOICE;

    #[ORM\Column(enumType: QuestionDifficulty::class)]
    private QuestionDifficulty $difficulty = QuestionDifficulty::MEDIUM;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $explanation = null;

    #[ORM\ManyToOne(inversedBy: 'questions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Course $course = null;

    /** @var Collection<int, Competency> */
    #[ORM\ManyToMany(targetEntity: Competency::class, inversedBy: 'questions')]
    #[ORM\JoinTable(name: 'question_competency')]
    private Collection $competencies;

    /** @var Collection<int, Answer> */
    #[ORM\OneToMany(targetEntity: Answer::class, mappedBy: 'question', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $answers;

    public function __construct()
    {
        $this->competencies = new ArrayCollection();
        $this->answers = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStatement(): string
    {
        return $this->statement;
    }

    public function setStatement(string $statement): static
    {
        $this->statement = trim($statement);

        return $this;
    }

    public function getType(): QuestionType
    {
        return $this->type;
    }

    public function setType(QuestionType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getDifficulty(): QuestionDifficulty
    {
        return $this->difficulty;
    }

    public function setDifficulty(QuestionDifficulty $difficulty): static
    {
        $this->difficulty = $difficulty;

        return $this;
    }

    public function getExplanation(): ?string
    {
        return $this->explanation;
    }

    public function setExplanation(?string $explanation): static
    {
        $this->explanation = $explanation;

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

    /** @return Collection<int, Competency> */
    public function getCompetencies(): Collection
    {
        return $this->competencies;
    }

    public function addCompetency(Competency $competency): static
    {
        if (!$this->competencies->contains($competency)) {
            $this->competencies->add($competency);
        }

        return $this;
    }

    public function removeCompetency(Competency $competency): static
    {
        $this->competencies->removeElement($competency);

        return $this;
    }

    /** @return Collection<int, Answer> */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addAnswer(Answer $answer): static
    {
        if (!$this->answers->contains($answer)) {
            $this->answers->add($answer);
            $answer->setQuestion($this);
        }

        return $this;
    }

    public function removeAnswer(Answer $answer): static
    {
        if ($this->answers->removeElement($answer)) {
            if ($answer->getQuestion() === $this) {
                $answer->setQuestion(null);
            }
        }

        return $this;
    }

    /** @return list<int> */
    public function getCorrectAnswerIds(): array
    {
        $ids = [];
        foreach ($this->answers as $answer) {
            if ($answer->isCorrect() && $answer->getId() !== null) {
                $ids[] = $answer->getId();
            }
        }
        sort($ids);

        return $ids;
    }
}
