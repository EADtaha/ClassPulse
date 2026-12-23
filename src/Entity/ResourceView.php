<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ResourceViewRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ResourceViewRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_resource_view_resource_user', columns: ['resource_id', 'user_id'])]
class ResourceView
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Resource::class, inversedBy: 'resourceViews')]
    #[ORM\JoinColumn(nullable: false)]
    private Resource $resource;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $firstViewedAt;

    public function __construct()
    {
        $this->firstViewedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResource(): Resource
    {
        return $this->resource;
    }

    public function setResource(Resource $resource): static
    {
        $this->resource = $resource;

        return $this;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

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
