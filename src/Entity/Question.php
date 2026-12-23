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

#[ORM\Entity(repositoryClass: QuestionRepository::class)]
class Question
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $statement = '';

    #[ORM\Column(enumType: QuestionType::class)]
    private QuestionType $type = QuestionType::SingleChoice;

    #[ORM\Column(enumType: QuestionDifficulty::class)]
    private QuestionDifficulty $difficulty = QuestionDifficulty::Medium;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $explanation = null;

    #[ORM\ManyToOne(targetEntity: Course::class, inversedBy: 'questions')]
    #[ORM\JoinColumn(nullable: false)]
    private Course $course;

    /** @var Collection<int, Competency> */
    #[ORM\ManyToMany(targetEntity: Competency::class, inversedBy: 'questions')]
    private Collection $competencies;

    /** @var Collection<int, Answer> */
    #[ORM\OneToMany(targetEntity: Answer::class, mappedBy: 'question', orphanRemoval: true)]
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
        $this->statement = $statement;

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

    public function getCourse(): Course
    {
        return $this->course;
    }

    public function setCourse(Course $course): static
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
}
