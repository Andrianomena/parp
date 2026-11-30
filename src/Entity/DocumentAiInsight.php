<?php

namespace App\Entity;

use App\Enum\MailActionEnum;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Résultat de l'analyse IA d'un document : résumé et suggestions de classement.
 * Le résumé et le score de confiance sont aussi recopiés sur Document (aiSummary, aiConfidence).
 */
#[ORM\Entity]
#[ORM\Table(name: 'document_ai_insight')]
class DocumentAiInsight
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Document::class)]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private ?Document $document = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $summary = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $suggestedTitle = null;

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $suggestedType = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $suggestedReference = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $suggestedTypeOther = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $suggestedSubject = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $suggestedDate = null;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Department $suggestedDepartment = null;

    #[ORM\Column(enumType: MailActionEnum::class, nullable: true)]
    private ?MailActionEnum $suggestedMailAction = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $suggestedKeywords = null;

    #[ORM\Column(nullable: true)]
    private ?int $confidence = null;

    #[ORM\Column(length: 100)]
    private ?string $model = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    public function getId(): ?int { return $this->id; }

    public function getDocument(): ?Document { return $this->document; }
    public function setDocument(?Document $document): static { $this->document = $document; return $this; }

    public function getSummary(): ?string { return $this->summary; }
    public function setSummary(?string $summary): static { $this->summary = $summary; return $this; }

    public function getSuggestedTitle(): ?string { return $this->suggestedTitle; }
    public function setSuggestedTitle(?string $suggestedTitle): static { $this->suggestedTitle = $suggestedTitle; return $this; }

    public function getSuggestedType(): ?string { return $this->suggestedType; }
    public function setSuggestedType(?string $suggestedType): static { $this->suggestedType = $suggestedType; return $this; }

    public function getSuggestedDate(): ?\DateTimeImmutable { return $this->suggestedDate; }
    public function setSuggestedDate(?\DateTimeImmutable $suggestedDate): static { $this->suggestedDate = $suggestedDate; return $this; }
    public function getSuggestedTypeOther(): ?string { return $this->suggestedTypeOther; }
    public function setSuggestedTypeOther(?string $suggestedTypeOther): static { $this->suggestedTypeOther = $suggestedTypeOther; return $this; }
    public function getSuggestedReference(): ?string { return $this->suggestedReference; }
    public function setSuggestedReference(?string $suggestedReference): static { $this->suggestedReference = $suggestedReference; return $this; }

    public function getSuggestedSubject(): ?string { return $this->suggestedSubject; }
    public function setSuggestedSubject(?string $suggestedSubject): static { $this->suggestedSubject = $suggestedSubject; return $this; }

    public function getSuggestedDepartment(): ?Department { return $this->suggestedDepartment; }
    public function setSuggestedDepartment(?Department $suggestedDepartment): static { $this->suggestedDepartment = $suggestedDepartment; return $this; }

    public function getSuggestedMailAction(): ?MailActionEnum { return $this->suggestedMailAction; }
    public function setSuggestedMailAction(?MailActionEnum $suggestedMailAction): static { $this->suggestedMailAction = $suggestedMailAction; return $this; }

    public function getSuggestedKeywords(): ?string { return $this->suggestedKeywords; }
    public function setSuggestedKeywords(?string $suggestedKeywords): static { $this->suggestedKeywords = $suggestedKeywords; return $this; }

    public function getConfidence(): ?int { return $this->confidence; }
    public function setConfidence(?int $confidence): static { $this->confidence = $confidence; return $this; }

    public function getModel(): ?string { return $this->model; }
    public function setModel(string $model): static { $this->model = $model; return $this; }

    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $createdAt): static { $this->createdAt = $createdAt; return $this; }
}
