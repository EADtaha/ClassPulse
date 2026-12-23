<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ChapterRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ChapterRepository::class)]
class Chapter
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\Column]
    private int $position = 0;

    #[ORM\ManyToOne(targetEntity: Course::class, inversedBy: 'chapters')]
    #[ORM\JoinColumn(nullable: false)]
    private Course $course;

    /** @var Collection<int, Resource> */
    #[ORM\OneToMany(targetEntity: Resource::class, mappedBy: 'chapter', orphanRemoval: true)]
    private Collection $resources;

    /** @var Collection<int, Competency> */
    #[ORM\OneToMany(targetEntity: Competency::class, mappedBy: 'chapter')]
    private Collection $competencies;

    public function __construct()
    {
        $this->resources = new ArrayCollection();
        $this->competencies = new ArrayCollection();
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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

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

    /** @return Collection<int, Resource> */
    public function getResources(): Collection
    {
        return $this->resources;
    }

    /** @return Collection<int, Competency> */
    public function getCompetencies(): Collection
    {
        return $this->competencies;
    }
}
