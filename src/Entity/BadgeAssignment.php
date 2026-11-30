<?php

namespace App\Entity;

use App\Enum\BadgeAssignmentStatusEnum;
use App\Repository\BadgeAssignmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BadgeAssignmentRepository::class)]
class BadgeAssignment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Badge attribué.
     */
    #[ORM\ManyToOne(targetEntity: Badge::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Badge $badge = null;

    /**
     * Personne qui reçoit le badge.
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Person $person = null;

    /**
     * Visite concernée.
     */
    #[ORM\ManyToOne(targetEntity: Visit::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Visit $visit = null;

    /**
     * Agent ayant remis le badge.
     */
    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $assignedBy = null;

    /**
     * Agent ayant réceptionné le badge lors du retour.
     */
    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $receivedBy = null;

    #[ORM\Column(
        type: Types::STRING,
        length: 20,
        enumType: BadgeAssignmentStatusEnum::class
    )]
    private BadgeAssignmentStatusEnum $status = BadgeAssignmentStatusEnum::ASSIGNED;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $assignedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lostAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $lossReason = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStatus(): ?BadgeAssignmentStatusEnum
    {
        return $this->status;
    }

    public function setStatus(BadgeAssignmentStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getAssignedAt(): ?\DateTimeImmutable
    {
        return $this->assignedAt;
    }

    public function setAssignedAt(\DateTimeImmutable $assignedAt): static
    {
        $this->assignedAt = $assignedAt;

        return $this;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function setReturnedAt(?\DateTimeImmutable $returnedAt): static
    {
        $this->returnedAt = $returnedAt;

        return $this;
    }

    public function getLostAt(): ?\DateTimeImmutable
    {
        return $this->lostAt;
    }

    public function setLostAt(?\DateTimeImmutable $lostAt): static
    {
        $this->lostAt = $lostAt;

        return $this;
    }

    public function getLossReason(): ?string
    {
        return $this->lossReason;
    }

    public function setLossReason(?string $lossReason): static
    {
        $this->lossReason = $lossReason;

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

    public function getBadge(): ?Badge
    {
        return $this->badge;
    }

    public function setBadge(?Badge $badge): static
    {
        $this->badge = $badge;

        return $this;
    }

    public function getPerson(): ?Person
    {
        return $this->person;
    }

    public function setPerson(?Person $person): static
    {
        $this->person = $person;

        return $this;
    }

    public function getVisit(): ?Visit
    {
        return $this->visit;
    }

    public function setVisit(?Visit $visit): static
    {
        $this->visit = $visit;

        return $this;
    }

    public function getAssignedBy(): ?Employee
    {
        return $this->assignedBy;
    }

    public function setAssignedBy(?Employee $assignedBy): static
    {
        $this->assignedBy = $assignedBy;

        return $this;
    }

    public function getReceivedBy(): ?Employee
    {
        return $this->receivedBy;
    }

    public function setReceivedBy(?Employee $receivedBy): static
    {
        $this->receivedBy = $receivedBy;

        return $this;
    }
}
