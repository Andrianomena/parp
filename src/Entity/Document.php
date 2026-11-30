<?php

namespace App\Entity;

use App\Enum\CircuitTypeEnum;
use App\Enum\DocumentStatusEnum;
use App\Enum\DocumentTypeEnum;
use App\Enum\MailActionEnum;
use App\Repository\DocumentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DocumentRepository::class)]
class Document
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    private ?string $number = null;

    #[ORM\Column(length: 255)]
    private ?string $title = null;

    /** Référence propre au document (n° du courrier, de la lettre, du contrat...), saisie librement. */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $reference = null;

    /** Date propre au document (date de signature ou d'émission), différente de la date d'enregistrement. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $documentDate = null;

    #[ORM\Column(length: 60)]
    private ?string $type = null;

    /** Type précisé par l'utilisateur quand il choisit « Autre » (ex. « Note verbale »). */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $typeOther = null;

    #[ORM\ManyToOne]
    private ?Department $department = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $subject = null;

    #[ORM\Column(enumType: DocumentStatusEnum::class)]
    private DocumentStatusEnum $status = DocumentStatusEnum::DRAFT;

    #[ORM\Column(enumType: CircuitTypeEnum::class, nullable: true)]
    private ?CircuitTypeEnum $circuitType = null;

    #[ORM\Column(enumType: MailActionEnum::class, nullable: true)]
    private ?MailActionEnum $mailAction = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $stepIndex = 0;

    /** Date à laquelle l'expéditeur souhaite une réponse (fixée à la soumission). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $responseDueAt = null;

    /** Rappels d'échéance déjà envoyés : pour quelle étape, et jusqu'à quel niveau (1 = J-3, 2 = veille, 3 = jour J, 4 = retard). */
    #[ORM\Column(nullable: true)]
    private ?int $reminderStep = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $reminderLevel = 0;

    #[ORM\Column(nullable: true)]
    private ?int $aiConfidence = null;

    #[ORM\Column]
    private int $fileSize = 0;

    #[ORM\Column(length: 500)]
    private ?string $filePath = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $searchableFilePath = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $ocrContent = null;

    /** Texte corrigé par l'IA à partir du texte OCR (le texte brut reste dans ocrContent). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $correctedContent = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $correctedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $aiSummary = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $embedding = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $encryptedContent = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $isImage = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $archived = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $physicalLocation = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $storageReference = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $keywords = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $author = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, DocumentStep>
     */
    #[ORM\OneToMany(targetEntity: DocumentStep::class, mappedBy: 'document', orphanRemoval: true)]
    #[ORM\OrderBy(['stepOrder' => 'ASC'])]
    private Collection $steps;

    /**
     * @var Collection<int, ValidationLog>
     */
    #[ORM\OneToMany(targetEntity: ValidationLog::class, mappedBy: 'document', orphanRemoval: true)]
    private Collection $validationLogs;

    public function __construct()
    {
        $this->steps = new ArrayCollection();
        $this->validationLogs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function setNumber(string $number): static
    {
        $this->number = $number;
        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): static
    {
        $this->reference = $reference;
        return $this;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getTypeOther(): ?string
    {
        return $this->typeOther;
    }

    public function setTypeOther(?string $typeOther): static
    {
        $this->typeOther = $typeOther;
        return $this;
    }

    /** Libellé affiché : « Note de service », ou « Autre — Note verbale ». */
    public function getTypeLabel(): string
    {
        return DocumentTypeEnum::fullLabel($this->type, $this->typeOther);
    }

    public function getDepartment(): ?Department
    {
        return $this->department;
    }

    public function setDepartment(?Department $department): static
    {
        $this->department = $department;
        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): static
    {
        $this->subject = $subject;
        return $this;
    }

    public function getStatus(): DocumentStatusEnum
    {
        return $this->status;
    }

    public function setStatus(DocumentStatusEnum $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function getCircuitType(): ?CircuitTypeEnum
    {
        return $this->circuitType;
    }

    public function setCircuitType(?CircuitTypeEnum $circuitType): static
    {
        $this->circuitType = $circuitType;
        return $this;
    }

    public function getMailAction(): ?MailActionEnum
    {
        return $this->mailAction;
    }

    public function setMailAction(?MailActionEnum $mailAction): static
    {
        $this->mailAction = $mailAction;
        return $this;
    }

    public function getStepIndex(): int
    {
        return $this->stepIndex;
    }

    public function setStepIndex(int $stepIndex): static
    {
        $this->stepIndex = $stepIndex;
        return $this;
    }

    public function getAiConfidence(): ?int
    {
        return $this->aiConfidence;
    }

    public function setAiConfidence(?int $aiConfidence): static
    {
        $this->aiConfidence = $aiConfidence;
        return $this;
    }

    public function getFileSize(): int
    {
        return $this->fileSize;
    }

    public function setFileSize(int $fileSize): static
    {
        $this->fileSize = $fileSize;
        return $this;
    }

    public function getFilePath(): ?string
    {
        return $this->filePath;
    }

    public function setFilePath(string $filePath): static
    {
        $this->filePath = $filePath;
        return $this;
    }

    public function getSearchableFilePath(): ?string
    {
        return $this->searchableFilePath;
    }

    public function setSearchableFilePath(?string $searchableFilePath): static
    {
        $this->searchableFilePath = $searchableFilePath;
        return $this;
    }

    public function getResponseDueAt(): ?\DateTimeImmutable
    {
        return $this->responseDueAt;
    }

    public function setResponseDueAt(?\DateTimeImmutable $responseDueAt): static
    {
        $this->responseDueAt = $responseDueAt;

        return $this;
    }

    public function getReminderStep(): ?int
    {
        return $this->reminderStep;
    }

    public function setReminderStep(?int $reminderStep): static
    {
        $this->reminderStep = $reminderStep;

        return $this;
    }

    public function getReminderLevel(): int
    {
        return $this->reminderLevel;
    }

    public function setReminderLevel(int $reminderLevel): static
    {
        $this->reminderLevel = $reminderLevel;

        return $this;
    }

    /**
     * Jours restants avant l'échéance (négatif = en retard), ou null sans échéance.
     */
    public function getDaysUntilDue(?\DateTimeImmutable $today = null): ?int
    {
        if ($this->responseDueAt === null) {
            return null;
        }
        $today ??= new \DateTimeImmutable('today');

        return (int) $today->setTime(0, 0)->diff($this->responseDueAt->setTime(0, 0))->format('%r%a');
    }

    public function getDocumentDate(): ?\DateTimeImmutable
    {
        return $this->documentDate;
    }

    public function setDocumentDate(?\DateTimeImmutable $documentDate): static
    {
        $this->documentDate = $documentDate;

        return $this;
    }

    public function getCorrectedContent(): ?string
    {
        return $this->correctedContent;
    }

    public function setCorrectedContent(?string $correctedContent): static
    {
        $this->correctedContent = $correctedContent;

        return $this;
    }

    public function getCorrectedAt(): ?\DateTimeImmutable
    {
        return $this->correctedAt;
    }

    public function setCorrectedAt(?\DateTimeImmutable $correctedAt): static
    {
        $this->correctedAt = $correctedAt;

        return $this;
    }

    /**
     * Le meilleur texte disponible : corrigé par l'IA s'il existe, sinon le texte extrait.
     */
    public function getReadableContent(): ?string
    {
        return trim((string) $this->correctedContent) !== '' ? $this->correctedContent : $this->ocrContent;
    }

    public function getOcrContent(): ?string
    {
        return $this->ocrContent;
    }

    public function setOcrContent(?string $ocrContent): static
    {
        $this->ocrContent = $ocrContent;
        return $this;
    }

    public function getAiSummary(): ?string
    {
        return $this->aiSummary;
    }

    public function setAiSummary(?string $aiSummary): static
    {
        $this->aiSummary = $aiSummary;
        return $this;
    }

    public function getEmbedding(): ?string
    {
        return $this->embedding;
    }

    public function setEmbedding(?string $embedding): static
    {
        $this->embedding = $embedding;
        return $this;
    }

    public function isEncryptedContent(): bool
    {
        return $this->encryptedContent;
    }

    public function setEncryptedContent(bool $encryptedContent): static
    {
        $this->encryptedContent = $encryptedContent;
        return $this;
    }

    public function isImage(): bool
    {
        return $this->isImage;
    }

    public function setIsImage(bool $isImage): static
    {
        $this->isImage = $isImage;
        return $this;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): static
    {
        $this->archived = $archived;
        return $this;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function setArchivedAt(?\DateTimeImmutable $archivedAt): static
    {
        $this->archivedAt = $archivedAt;
        return $this;
    }

    public function getPhysicalLocation(): ?string
    {
        return $this->physicalLocation;
    }

    public function setPhysicalLocation(?string $physicalLocation): static
    {
        $this->physicalLocation = $physicalLocation;
        return $this;
    }

    public function getStorageReference(): ?string
    {
        return $this->storageReference;
    }

    public function setStorageReference(?string $storageReference): static
    {
        $this->storageReference = $storageReference;
        return $this;
    }

    public function getKeywords(): ?string
    {
        return $this->keywords;
    }

    public function setKeywords(?string $keywords): static
    {
        $this->keywords = $keywords;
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

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function setAuthor(?User $author): static
    {
        $this->author = $author;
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

    /**
     * @return Collection<int, DocumentStep>
     */
    public function getSteps(): Collection
    {
        return $this->steps;
    }

    public function addStep(DocumentStep $step): static
    {
        if (!$this->steps->contains($step)) {
            $this->steps->add($step);
            $step->setDocument($this);
        }
        return $this;
    }

    public function removeStep(DocumentStep $step): static
    {
        if ($this->steps->removeElement($step)) {
            if ($step->getDocument() === $this) {
                $step->setDocument(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, ValidationLog>
     */
    public function getValidationLogs(): Collection
    {
        return $this->validationLogs;
    }

    public function addValidationLog(ValidationLog $log): static
    {
        if (!$this->validationLogs->contains($log)) {
            $this->validationLogs->add($log);
            $log->setDocument($this);
        }
        return $this;
    }

    public function removeValidationLog(ValidationLog $log): static
    {
        if ($this->validationLogs->removeElement($log)) {
            if ($log->getDocument() === $this) {
                $log->setDocument(null);
            }
        }
        return $this;
    }
}
