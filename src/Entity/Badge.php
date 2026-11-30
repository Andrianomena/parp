<?php

namespace App\Entity;

use App\Enum\BadgeColorEnum;
use App\Enum\BadgeStatusEnum;
use App\Repository\BadgeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BadgeRepository::class)]
class Badge
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40, unique: true)]
    private ?string $code = null;

    #[ORM\Column(type: Types::BLOB, nullable: true)]
    private mixed $qr = null;

    #[ORM\Column(length: 40, unique: true, nullable: true)]
    private ?string $physicalNumber = null;

    #[ORM\Column(enumType: BadgeColorEnum::class)]
    private BadgeColorEnum $color = BadgeColorEnum::BLUE;

    #[ORM\Column(enumType: BadgeStatusEnum::class)]
    private BadgeStatusEnum $status = BadgeStatusEnum::AVAILABLE;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(string $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function getQr(): mixed
    {
        return $this->qr;
    }

    public function setQr(mixed $qr): static
    {
        $this->qr = $qr;

        return $this;
    }

    public function getPhysicalNumber(): ?string
    {
        return $this->physicalNumber;
    }

    public function setPhysicalNumber(?string $physicalNumber): static
    {
        $this->physicalNumber = $physicalNumber;

        return $this;
    }

    public function getColor(): ?BadgeColorEnum
    {
        return $this->color;
    }

    public function setColor(BadgeColorEnum $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function getStatus(): ?BadgeStatusEnum
    {
        return $this->status;
    }

    public function setStatus(BadgeStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function __toString(): string
    {
        return sprintf(
            'Badge %s N°%s',
            $this->color?->label() ?? 'inconnu',
            $this->physicalNumber ?? '—'
        );
    }
}
