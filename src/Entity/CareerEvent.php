<?php

namespace App\Entity;

use App\Enum\CareerEventTypeEnum;
use App\Repository\CareerEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CareerEventRepository::class)]
#[ORM\Index(columns: ['effective_date'])]
#[ORM\HasLifecycleCallbacks]
class CareerEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Sélectionnez un employé.')]
    private ?Employee $employee = null;

    #[ORM\Column(length: 30, enumType: CareerEventTypeEnum::class)]
    #[Assert\NotNull(message: 'Sélectionnez un type d’événement.')]
    private ?CareerEventTypeEnum $type = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date d’effet est obligatoire.')]
    private ?\DateTimeImmutable $effectiveDate = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $fromPosition = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Assert\Length(max: 200)]
    private ?string $toPosition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Department $fromDepartment = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Department $toDepartment = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $comment = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): ?Employee
    {
        return $this->employee;
    }

    public function setEmployee(?Employee $employee): static
    {
        $this->employee = $employee;

        return $this;
    }

    public function getType(): ?CareerEventTypeEnum
    {
        return $this->type;
    }

    public function setType(?CareerEventTypeEnum $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getEffectiveDate(): ?\DateTimeImmutable
    {
        return $this->effectiveDate;
    }

    public function setEffectiveDate(?\DateTimeImmutable $effectiveDate): static
    {
        $this->effectiveDate = $effectiveDate;

        return $this;
    }

    public function getFromPosition(): ?string
    {
        return $this->fromPosition;
    }

    public function setFromPosition(?string $fromPosition): static
    {
        $this->fromPosition = $fromPosition;

        return $this;
    }

    public function getToPosition(): ?string
    {
        return $this->toPosition;
    }

    public function setToPosition(?string $toPosition): static
    {
        $this->toPosition = $toPosition;

        return $this;
    }

    public function getFromDepartment(): ?Department
    {
        return $this->fromDepartment;
    }

    public function setFromDepartment(?Department $fromDepartment): static
    {
        $this->fromDepartment = $fromDepartment;

        return $this;
    }

    public function getToDepartment(): ?Department
    {
        return $this->toDepartment;
    }

    public function setToDepartment(?Department $toDepartment): static
    {
        $this->toDepartment = $toDepartment;

        return $this;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): static
    {
        $this->comment = $comment;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
}
