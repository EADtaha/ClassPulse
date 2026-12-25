<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CourseStatus;
use App\Enum\EnrollmentStatus;
use App\Repository\CourseRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CourseRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_COURSE_SLUG', fields: ['slug'])]
#[ORM\UniqueConstraint(name: 'UNIQ_COURSE_ACCESS_CODE', fields: ['accessCode'])]
class Course
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Le titre du cours est obligatoire.')]
    #[Assert\Length(max: 180)]
    private string $title = '';

    #[ORM\Column(length: 200)]
    private string $slug = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank(message: 'Le niveau est obligatoire.')]
    private string $level = '3IIR';

    #[ORM\Column(enumType: CourseStatus::class)]
    private CourseStatus $status = CourseStatus::DRAFT;

    #[ORM\Column(length: 32)]
    private string $accessCode = '';

    #[ORM\ManyToOne(inversedBy: 'coursesTaught')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $teacher = null;

    #[ORM\ManyToOne(inversedBy: 'courses')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Category $category = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Chapter> */
    #[ORM\OneToMany(targetEntity: Chapter::class, mappedBy: 'course', orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
    private Collection $chapters;

    /** @var Collection<int, Competency> */
    #[ORM\OneToMany(targetEntity: Competency::class, mappedBy: 'course', orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $competencies;

    /** @var Collection<int, Question> */
    #[ORM\OneToMany(targetEntity: Question::class, mappedBy: 'course', orphanRemoval: true)]
    private Collection $questions;

    /** @var Collection<int, Quiz> */
    #[ORM\OneToMany(targetEntity: Quiz::class, mappedBy: 'course', orphanRemoval: true)]
    #[ORM\OrderBy(['opensAt' => 'DESC', 'id' => 'DESC'])]
    private Collection $quizzes;

    /** @var Collection<int, Enrollment> */
    #[ORM\OneToMany(targetEntity: Enrollment::class, mappedBy: 'course', orphanRemoval: true)]
    private Collection $enrollments;

    public function __construct()
    {
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->chapters = new ArrayCollection();
        $this->competencies = new ArrayCollection();
        $this->questions = new ArrayCollection();
        $this->quizzes = new ArrayCollection();
        $this->enrollments = new ArrayCollection();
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

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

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

    public function getLevel(): string
    {
        return $this->level;
    }

    public function setLevel(string $level): static
    {
        $this->level = trim($level);

        return $this;
    }

    public function getStatus(): CourseStatus
    {
        return $this->status;
    }

    public function setStatus(CourseStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAccessCode(): string
    {
        return $this->accessCode;
    }

    public function setAccessCode(string $accessCode): static
    {
        $this->accessCode = strtoupper(trim($accessCode));

        return $this;
    }

    public function getTeacher(): ?User
    {
        return $this->teacher;
    }

    public function setTeacher(?User $teacher): static
    {
        $this->teacher = $teacher;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): static
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    /** @return Collection<int, Chapter> */
    public function getChapters(): Collection
    {
        return $this->chapters;
    }

    /** @return Collection<int, Competency> */
    public function getCompetencies(): Collection
    {
        return $this->competencies;
    }

    /** @return Collection<int, Question> */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    /** @return Collection<int, Quiz> */
    public function getQuizzes(): Collection
    {
        return $this->quizzes;
    }

    /** @return Collection<int, Enrollment> */
    public function getEnrollments(): Collection
    {
        return $this->enrollments;
    }

    public function getApprovedEnrollmentsCount(): int
    {
        return $this->enrollments->filter(
            static fn (Enrollment $e): bool => $e->getStatus() === EnrollmentStatus::APPROVED
        )->count();
    }

    public function getPendingEnrollmentsCount(): int
    {
        return $this->enrollments->filter(
            static fn (Enrollment $e): bool => $e->getStatus() === EnrollmentStatus::PENDING
        )->count();
    }

    public function getResourcesCount(): int
    {
        $count = 0;
        foreach ($this->chapters as $chapter) {
            $count += $chapter->getResources()->count();
        }

        return $count;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
