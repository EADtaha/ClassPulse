<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CompetencyRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CompetencyRepository::class)]
class Competency
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Course::class, inversedBy: 'competencies')]
    #[ORM\JoinColumn(nullable: false)]
    private Course $course;

    #[ORM\ManyToOne(targetEntity: Chapter::class, inversedBy: 'competencies')]
    private ?Chapter $chapter = null;

    /** @var Collection<int, Question> */
    #[ORM\ManyToMany(targetEntity: Question::class, mappedBy: 'competencies')]
    private Collection $questions;

    /** @var Collection<int, Resource> */
    #[ORM\ManyToMany(targetEntity: Resource::class, mappedBy: 'competencies')]
    private Collection $resources;

    /** @var Collection<int, QuizRule> */
    #[ORM\OneToMany(targetEntity: QuizRule::class, mappedBy: 'competency')]
    private Collection $quizRules;

    /** @var Collection<int, CompetencyMastery> */
    #[ORM\OneToMany(targetEntity: CompetencyMastery::class, mappedBy: 'competency', orphanRemoval: true)]
    private Collection $competencyMasteries;

    public function __construct()
    {
        $this->questions = new ArrayCollection();
        $this->resources = new ArrayCollection();
        $this->quizRules = new ArrayCollection();
        $this->competencyMasteries = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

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

    public function getCourse(): Course
    {
        return $this->course;
    }

    public function setCourse(Course $course): static
    {
        $this->course = $course;

        return $this;
    }

    public function getChapter(): ?Chapter
    {
        return $this->chapter;
    }

    public function setChapter(?Chapter $chapter): static
    {
        $this->chapter = $chapter;

        return $this;
    }

    /** @return Collection<int, Question> */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    /** @return Collection<int, Resource> */
    public function getResources(): Collection
    {
        return $this->resources;
    }

    /** @return Collection<int, QuizRule> */
    public function getQuizRules(): Collection
    {
        return $this->quizRules;
    }

    /** @return Collection<int, CompetencyMastery> */
    public function getCompetencyMasteries(): Collection
    {
        return $this->competencyMasteries;
    }
}
