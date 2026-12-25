<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ResourceType;
use App\Repository\ResourceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ResourceRepository::class)]
class Resource
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Le titre de la ressource est obligatoire.')]
    #[Assert\Length(max: 180)]
    private string $title = '';

    #[ORM\Column(enumType: ResourceType::class)]
    private ResourceType $type = ResourceType::FILE;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Assert\Url(message: 'URL invalide.')]
    private ?string $url = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $storageKey = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $originalName = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $mimeType = null;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?string $sizeBytes = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $checksum = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\ManyToOne(inversedBy: 'resources')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Chapter $chapter = null;

    /** @var Collection<int, Competency> */
    #[ORM\ManyToMany(targetEntity: Competency::class, inversedBy: 'resources')]
    #[ORM\JoinTable(name: 'resource_competency')]
    private Collection $competencies;

    /** @var Collection<int, ResourceView> */
    #[ORM\OneToMany(targetEntity: ResourceView::class, mappedBy: 'resource', orphanRemoval: true)]
    private Collection $views;

    public function __construct()
    {
        $this->publishedAt = new \DateTimeImmutable();
        $this->competencies = new ArrayCollection();
        $this->views = new ArrayCollection();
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

    public function getType(): ResourceType
    {
        return $this->type;
    }

    public function setType(ResourceType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = $url !== null ? trim($url) : null;

        return $this;
    }

    public function getStorageKey(): ?string
    {
        return $this->storageKey;
    }

    public function setStorageKey(?string $storageKey): static
    {
        $this->storageKey = $storageKey;

        return $this;
    }

    public function getOriginalName(): ?string
    {
        return $this->originalName;
    }

    public function setOriginalName(?string $originalName): static
    {
        $this->originalName = $originalName;

        return $this;
    }

    public function getMimeType(): ?string
    {
        return $this->mimeType;
    }

    public function setMimeType(?string $mimeType): static
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function getSizeBytes(): ?int
    {
        return $this->sizeBytes !== null ? (int) $this->sizeBytes : null;
    }

    public function setSizeBytes(?int $sizeBytes): static
    {
        $this->sizeBytes = $sizeBytes !== null ? (string) $sizeBytes : null;

        return $this;
    }

    public function getFormattedSize(): string
    {
        $bytes = $this->getSizeBytes();
        if ($bytes === null || $bytes === 0) {
            return '—';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2, ',', ' ') . ' Mo';
        }

        return number_format(max(1, (int) round($bytes / 1024)), 0, ',', ' ') . ' Ko';
    }

    public function getChecksum(): ?string
    {
        return $this->checksum;
    }

    public function setChecksum(?string $checksum): static
    {
        $this->checksum = $checksum;

        return $this;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(?\DateTimeImmutable $publishedAt): static
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }

    public function isPublished(?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();

        return $this->publishedAt !== null && $this->publishedAt <= $now;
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

    public function getCourse(): ?Course
    {
        return $this->chapter?->getCourse();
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

    /** @return Collection<int, ResourceView> */
    public function getViews(): Collection
    {
        return $this->views;
    }

    public function getFileExtension(): string
    {
        if ($this->originalName !== null) {
            return strtoupper(pathinfo($this->originalName, PATHINFO_EXTENSION));
        }

        return $this->type === ResourceType::LINK ? 'LIEN' : 'DOC';
    }
}
