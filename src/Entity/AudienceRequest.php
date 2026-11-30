<?php

namespace App\Entity;

use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\AudienceRequestSourceEnum;
use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Repository\AudienceRequestRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AudienceRequestRepository::class)]
class AudienceRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // =========================================================
    // 1. IDENTIFICATION DE LA DEMANDE
    // =========================================================

    #[ORM\Column(length: 30, unique: true)]
    private ?string $reference = null;

    #[ORM\Column(length: 180)]
    private ?string $subject = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(enumType: AudienceRequestCategoryEnum::class, length: 50)]
    private ?AudienceRequestCategoryEnum $category = null;

    #[ORM\Column(enumType: AudienceRequestSourceEnum::class, length: 30)]
    private AudienceRequestSourceEnum $source = AudienceRequestSourceEnum::RECEPTION;

    // =========================================================
    // 2. DEMANDEUR ET ORGANISATION
    // =========================================================

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Person $requester = null;

    #[ORM\ManyToOne]
    private ?Organization $organization = null;

    #[ORM\ManyToOne]
    private ?Person $representative = null;

    // =========================================================
    // DESTINATAIRE DE LA DEMANDE
    // =========================================================

    #[ORM\Column(length: 20, enumType: AudienceRecipientTypeEnum::class)]
    private ?AudienceRecipientTypeEnum $recipientType = AudienceRecipientTypeEnum::VIP;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $recipientEmployee = null;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Department $recipientDepartment = null;

    #[ORM\ManyToOne(targetEntity: Vip::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Vip $recipientVip = null;

    // =========================================================
    // 3. PLANIFICATION
    // =========================================================

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $requestedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $requestedDate = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $scheduledAt = null;

    #[ORM\Column(nullable: true)]
    private ?int $durationMinutes = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $location = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $meetingMode = null;

    // =========================================================
    // 4. TRAITEMENT ADMINISTRATIF
    // =========================================================

    #[ORM\Column(length: 30)]
    private string $status = 'submitted';

    #[ORM\Column(length: 20)]
    private string $priority = 'normal';

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $assignedTo = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $decision = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decisionAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $decisionReason = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $rejectionReason = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $internalNotes = null;

    // =========================================================
    // 5. CONFIRMATION, ANNULATION ET CLÔTURE
    // =========================================================

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $cancellationReason = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    // =========================================================
    // 6. AUDIT
    // =========================================================

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, AudienceRequestPerson>
     */
    #[ORM\OneToMany(targetEntity: AudienceRequestPerson::class, mappedBy: 'audienceRequest', orphanRemoval: true)]
    private Collection $additionalPeople;

    #[ORM\Column(type: Types::SMALLINT)]
    private ?int $numberOfPeople = 1;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $requesterKind = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $requesterOrganizationName = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $recipientName = null;

    #[ORM\Column(length: 140, nullable: true)]
    private ?string $requesterEmail = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $requesterPhone = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $requesterLastName = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $requesterFirstName = null;

    #[ORM\Column(enumType: IdentityDocumentTypeEnum::class, length: 30, nullable: true)]
    private ?IdentityDocumentTypeEnum $requesterIdentityDocumentType = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $requesterIdentityDocumentNumber = null;

    /** Date de délivrance de la pièce déclarée au dépôt public. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $requesterIdentityDocumentDate = null;

    /** Lieu de délivrance de la pièce déclarée au dépôt public. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $requesterIdentityDocumentPlace = null;

    /** Sexe déclaré au dépôt public. */
    #[ORM\Column(enumType: GenderEnum::class, length: 20, nullable: true)]
    private ?GenderEnum $requesterGender = null;

    /** Date de naissance déclarée au dépôt public. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $requesterBirthDate = null;

    /** Lieu de naissance déclaré au dépôt public. */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $requesterBirthPlace = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $identityVerification = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $notificationState = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $identityDocumentCheckedAt = null;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $identityDocumentCheckedBy = null;

    public function __construct()
    {
        $now = new \DateTimeImmutable();

        $this->requestedAt = $now;
        $this->createdAt = $now;
        $this->additionalPeople = new ArrayCollection();
    }

    // =========================================================
    // 7. GETTERS ET SETTERS
    // =========================================================

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNotificationState(): ?string
    {
        return $this->notificationState;
    }

    public function getIdentityDocumentCheckedAt(): ?\DateTimeImmutable
    {
        return $this->identityDocumentCheckedAt;
    }

    public function getIdentityDocumentCheckedBy(): ?Employee
    {
        return $this->identityDocumentCheckedBy;
    }

    public function recordIdentityDocumentCheck(Employee $employee, \DateTimeImmutable $checkedAt): void
    {
        if ($this->identityDocumentCheckedAt !== null) {
            throw new \LogicException('Le contrôle de la pièce est déjà enregistré.');
        }
        $this->identityDocumentCheckedAt = $checkedAt;
        $this->identityDocumentCheckedBy = $employee;
    }

    public function setNotificationState(?string $state): static
    {
        $this->notificationState = $state;

        return $this;
    }

    public function getRequesterKind(): ?string
    {
        return $this->requesterKind;
    }

    public function setRequesterKind(?string $requesterKind): static
    {
        $this->requesterKind = $requesterKind;

        return $this;
    }

    public function getRequesterOrganizationName(): ?string
    {
        return $this->requesterOrganizationName;
    }

    public function setRequesterOrganizationName(?string $name): static
    {
        $this->requesterOrganizationName = $name;

        return $this;
    }

    public function getRecipientName(): ?string
    {
        return $this->recipientName;
    }

    public function setRecipientName(?string $recipientName): static
    {
        $this->recipientName = $recipientName;

        return $this;
    }

    public function getRequesterEmail(): ?string
    {
        return $this->requesterEmail;
    }

    public function getIdentityVerification(): ?string
    {
        return $this->identityVerification;
    }

    public function setIdentityVerification(?string $identityVerification): static
    {
        $this->identityVerification = $identityVerification;

        return $this;
    }

    public function setRequesterEmail(?string $email): static
    {
        $this->requesterEmail = $email;

        return $this;
    }

    public function getRequesterPhone(): ?string
    {
        return $this->requesterPhone;
    }

    public function setRequesterPhone(?string $phone): static
    {
        $this->requesterPhone = $phone;

        return $this;
    }

    public function getRequesterLastName(): ?string
    {
        return $this->requesterLastName;
    }

    public function setRequesterLastName(?string $lastName): static
    {
        $this->requesterLastName = $lastName;

        return $this;
    }

    public function getRequesterFirstName(): ?string
    {
        return $this->requesterFirstName;
    }

    public function setRequesterFirstName(?string $firstName): static
    {
        $this->requesterFirstName = $firstName;

        return $this;
    }

    public function getRequesterIdentityDocumentType(): ?IdentityDocumentTypeEnum
    {
        return $this->requesterIdentityDocumentType;
    }

    public function setRequesterIdentityDocumentType(?IdentityDocumentTypeEnum $type): static
    {
        $this->requesterIdentityDocumentType = $type;

        return $this;
    }

    public function getRequesterIdentityDocumentNumber(): ?string
    {
        return $this->requesterIdentityDocumentNumber;
    }

    public function setRequesterIdentityDocumentNumber(?string $number): static
    {
        $this->requesterIdentityDocumentNumber = $number;

        return $this;
    }

    public function getRequesterIdentityDocumentDate(): ?\DateTimeImmutable
    {
        return $this->requesterIdentityDocumentDate;
    }

    public function setRequesterIdentityDocumentDate(?\DateTimeImmutable $date): static
    {
        $this->requesterIdentityDocumentDate = $date;

        return $this;
    }

    public function getRequesterIdentityDocumentPlace(): ?string
    {
        return $this->requesterIdentityDocumentPlace;
    }

    public function setRequesterIdentityDocumentPlace(?string $place): static
    {
        $this->requesterIdentityDocumentPlace = $place;

        return $this;
    }

    public function getRequesterGender(): ?GenderEnum
    {
        return $this->requesterGender;
    }

    public function setRequesterGender(?GenderEnum $gender): static
    {
        $this->requesterGender = $gender;

        return $this;
    }

    public function getRequesterBirthDate(): ?\DateTimeImmutable
    {
        return $this->requesterBirthDate;
    }

    public function setRequesterBirthDate(?\DateTimeImmutable $birthDate): static
    {
        $this->requesterBirthDate = $birthDate;

        return $this;
    }

    public function getRequesterBirthPlace(): ?string
    {
        return $this->requesterBirthPlace;
    }

    public function setRequesterBirthPlace(?string $birthPlace): static
    {
        $this->requesterBirthPlace = $birthPlace;

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getCategory(): ?AudienceRequestCategoryEnum
    {
        return $this->category;
    }

    public function setCategory(?AudienceRequestCategoryEnum $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getSource(): AudienceRequestSourceEnum
    {
        return $this->source;
    }

    public function setSource(AudienceRequestSourceEnum $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function getRequestedAt(): ?\DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function setRequestedAt(\DateTimeImmutable $requestedAt): self
    {
        $this->requestedAt = $requestedAt;

        return $this;
    }

    public function getRequestedDate(): ?\DateTimeImmutable
    {
        return $this->requestedDate;
    }

    public function setRequestedDate(?\DateTimeImmutable $requestedDate): self
    {
        $this->requestedDate = $requestedDate;

        return $this;
    }

    public function getScheduledAt(): ?\DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function setScheduledAt(?\DateTimeImmutable $scheduledAt): self
    {
        $this->scheduledAt = $scheduledAt;

        return $this;
    }

    public function getDurationMinutes(): ?int
    {
        return $this->durationMinutes;
    }

    public function setDurationMinutes(?int $durationMinutes): self
    {
        $this->durationMinutes = $durationMinutes;

        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getMeetingMode(): ?string
    {
        return $this->meetingMode;
    }

    public function setMeetingMode(?string $meetingMode): self
    {
        $this->meetingMode = $meetingMode;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /** Libellé du statut pour l'affichage. */
    public function getStatusLabel(): string
    {
        return match ($this->status) {
            // Dépôt public (draft) ou saisie à l'accueil (submitted) : en attente de décision.
            'draft', 'submitted' => 'À traiter',
            'accepted' => 'Acceptée',
            'rejected' => 'Refusée',
            'postponed' => 'Reportée',
            'cancelled' => 'Annulée',
            default => $this->status,
        };
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getPriority(): string
    {
        return $this->priority;
    }

    public function setPriority(string $priority): self
    {
        $this->priority = $priority;

        return $this;
    }

    public function getAssignedTo(): ?Employee
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?Employee $assignedTo): self
    {
        $this->assignedTo = $assignedTo;

        return $this;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function setReviewedAt(?\DateTimeImmutable $reviewedAt): self
    {
        $this->reviewedAt = $reviewedAt;

        return $this;
    }

    public function getDecision(): ?string
    {
        return $this->decision;
    }

    public function setDecision(?string $decision): self
    {
        $this->decision = $decision;

        return $this;
    }

    public function getDecisionAt(): ?\DateTimeImmutable
    {
        return $this->decisionAt;
    }

    public function setDecisionAt(?\DateTimeImmutable $decisionAt): self
    {
        $this->decisionAt = $decisionAt;

        return $this;
    }

    public function getDecisionReason(): ?string
    {
        return $this->decisionReason;
    }

    public function setDecisionReason(?string $decisionReason): self
    {
        $this->decisionReason = $decisionReason;

        return $this;
    }

    public function getRejectionReason(): ?string
    {
        return $this->rejectionReason;
    }

    public function setRejectionReason(?string $rejectionReason): self
    {
        $this->rejectionReason = $rejectionReason;

        return $this;
    }

    public function getInternalNotes(): ?string
    {
        return $this->internalNotes;
    }

    public function setInternalNotes(?string $internalNotes): self
    {
        $this->internalNotes = $internalNotes;

        return $this;
    }

    public function getConfirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function setConfirmedAt(?\DateTimeImmutable $confirmedAt): self
    {
        $this->confirmedAt = $confirmedAt;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): self
    {
        $this->cancelledAt = $cancelledAt;

        return $this;
    }

    public function getCancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function setCancellationReason(?string $cancellationReason): self
    {
        $this->cancellationReason = $cancellationReason;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): self
    {
        $this->completedAt = $completedAt;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeImmutable $updatedAt): self
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getRequester(): ?Person
    {
        return $this->requester;
    }

    public function setRequester(?Person $requester): static
    {
        $this->requester = $requester;

        return $this;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function setOrganization(?Organization $organization): static
    {
        $this->organization = $organization;

        return $this;
    }

    public function getRepresentative(): ?Person
    {
        return $this->representative;
    }

    public function setRepresentative(?Person $representative): static
    {
        $this->representative = $representative;

        return $this;
    }

    /**
     * @return Collection<int, AudienceRequestPerson>
     */
    public function getAdditionalPeople(): Collection
    {
        return $this->additionalPeople;
    }

    public function addAdditionalPerson(AudienceRequestPerson $additionalPerson): static
    {
        if (!$this->additionalPeople->contains($additionalPerson)) {
            $this->additionalPeople->add($additionalPerson);
            $additionalPerson->setAudienceRequest($this);
        }

        return $this;
    }

    public function removeAdditionalPerson(AudienceRequestPerson $additionalPerson): static
    {
        if ($this->additionalPeople->removeElement($additionalPerson)) {
            // set the owning side to null (unless already changed)
            if ($additionalPerson->getAudienceRequest() === $this) {
                $additionalPerson->setAudienceRequest(null);
            }
        }

        return $this;
    }

    public function getRecipientType(): ?AudienceRecipientTypeEnum
    {
        return $this->recipientType;
    }

    public function setRecipientType(?AudienceRecipientTypeEnum $recipientType): static
    {
        $this->recipientType = $recipientType;

        return $this;
    }

    public function getRecipientEmployee(): ?Employee
    {
        return $this->recipientEmployee;
    }

    public function setRecipientEmployee(?Employee $recipientEmployee): static
    {
        $this->recipientEmployee = $recipientEmployee;

        return $this;
    }

    public function getRecipientDepartment(): ?Department
    {
        return $this->recipientDepartment;
    }

    public function setRecipientDepartment(?Department $recipientDepartment): static
    {
        $this->recipientDepartment = $recipientDepartment;

        return $this;
    }

    public function getRecipientVip(): ?Vip
    {
        return $this->recipientVip;
    }

    public function setRecipientVip(?Vip $recipientVip): static
    {
        $this->recipientVip = $recipientVip;

        return $this;
    }

    public function getNumberOfPeople(): ?int
    {
        return $this->numberOfPeople;
    }

    public function setNumberOfPeople(?int $numberOfPeople): static
    {
        $this->numberOfPeople = $numberOfPeople;

        return $this;
    }
}