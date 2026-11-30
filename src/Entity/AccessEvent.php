<?php

namespace App\Entity;

use App\Enum\AccessScanResult;
use App\Enum\AccessScanResultEnum;
use App\Repository\AccessEventRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AccessEventRepository::class)]
class AccessEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * Code lu sur le badge lors du scan.
     * Permet de conserver les tentatives avec un badge inconnu.
     */
    #[ORM\Column(length: 100)]
    private string $scannedBadgeCode;

    /**
     * Badge reconnu dans la base de données, si disponible.
     */
    #[ORM\ManyToOne(targetEntity: Badge::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Badge $badge = null;

    /**
     * Personne identifiée à partir du badge, si disponible.
     */
    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Person $person = null;

    /**
     * Attribution concernée par le contrôle, si disponible.
     */
    #[ORM\ManyToOne(targetEntity: BadgeAssignment::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?BadgeAssignment $badgeAssignment = null;

    /**
     * Agent de sécurité qui a effectué le scan.
     */
    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?Employee $scannedBy = null;

    /**
     * Réponse du système après le scan.
     */
    #[ORM\Column(
        length: 30,
        enumType: AccessScanResultEnum::class
    )]
    private AccessScanResultEnum $result = AccessScanResultEnum::ACCESS_DENIED;

    /**
     * Indique si un incendie a été signalé pendant le contrôle.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $fireDetected = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $fireDetails = null;

    /**
     * Indique si un rapport complémentaire est nécessaire.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $reportRequired = false;

    /**
     * Commentaire ou rapport de l'agent.
     */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $report = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $scannedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Checkpoint $location = null;

    public function __construct()
    {
        $now = new \DateTimeImmutable();

        $this->scannedAt = $now;
        $this->createdAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getScannedBadgeCode(): string
    {
        return $this->scannedBadgeCode;
    }

    public function setScannedBadgeCode(string $code): static
    {
        $this->scannedBadgeCode = $code;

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

    public function getBadgeAssignment(): ?BadgeAssignment
    {
        return $this->badgeAssignment;
    }

    public function setBadgeAssignment(
        ?BadgeAssignment $badgeAssignment
    ): static {
        $this->badgeAssignment = $badgeAssignment;

        return $this;
    }

    public function getScannedBy(): ?Employee
    {
        return $this->scannedBy;
    }

    public function setScannedBy(?Employee $scannedBy): static
    {
        $this->scannedBy = $scannedBy;

        return $this;
    }

    public function getResult(): AccessScanResultEnum
    {
        return $this->result;
    }

    public function setResult(AccessScanResultEnum $result): static
    {
        $this->result = $result;

        return $this;
    }

    public function isFireDetected(): bool
    {
        return $this->fireDetected;
    }

    public function setFireDetected(bool $fireDetected): static
    {
        $this->fireDetected = $fireDetected;

        if (!$fireDetected) {
            $this->fireDetails = null;
        }

        return $this;
    }

    public function getFireDetails(): ?string
    {
        return $this->fireDetails;
    }

    public function setFireDetails(?string $fireDetails): static
    {
        $this->fireDetails = $fireDetails;

        return $this;
    }

    public function isReportRequired(): bool
    {
        return $this->reportRequired;
    }

    public function setReportRequired(bool $reportRequired): static
    {
        $this->reportRequired = $reportRequired;

        return $this;
    }

    public function getReport(): ?string
    {
        return $this->report;
    }

    public function setReport(?string $report): static
    {
        $this->report = $report;

        return $this;
    }

    public function getScannedAt(): \DateTimeImmutable
    {
        return $this->scannedAt;
    }

    public function setScannedAt(
        \DateTimeImmutable $scannedAt
    ): static {
        $this->scannedAt = $scannedAt;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(
        \DateTimeImmutable $createdAt
    ): static {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getLocation(): ?Checkpoint
    {
        return $this->location;
    }

    public function setLocation(?Checkpoint $location): static
    {
        $this->location = $location;

        return $this;
    }
}