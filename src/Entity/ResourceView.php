<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ResourceViewRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ResourceViewRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_RESOURCE_VIEW_PAIR', fields: ['resource', 'student'])]
class ResourceView
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'views')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Resource $resource = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $student = null;

    #[ORM\Column]
    private \DateTimeImmutable $firstViewedAt;

    public function __construct()
    {
        $this->firstViewedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResource(): ?Resource
    {
        return $this->resource;
    }

    public function setResource(?Resource $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    public function getStudent(): ?User
    {
        return $this->student;
    }

    public function setStudent(?User $student): static
    {
        $this->student = $student;

        return $this;
    }

    public function getFirstViewedAt(): \DateTimeImmutable
    {
        return $this->firstViewedAt;
    }

    public function setFirstViewedAt(\DateTimeImmutable $firstViewedAt): static
    {
        $this->firstViewedAt = $firstViewedAt;

        return $this;
    }
}
