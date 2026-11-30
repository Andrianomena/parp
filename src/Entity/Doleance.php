<?php

namespace App\Entity;

use App\Enum\StatutDoleance;
use App\Enum\TypeLitige;
use App\Repository\DoleanceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: DoleanceRepository::class)]
#[ORM\Table(name: 'doleances')]
#[ORM\HasLifecycleCallbacks]
class Doleance
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'person_id', referencedColumnName: 'id', nullable: false)]
    private ?Person $person = null;

    #[ORM\Column(length: 50, unique: true)]
    private ?string $trackingCode = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'L\'objet est requis.')]
    private ?string $object = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'La chronologie est requise.')]
    #[Assert\Length(
        min: 20,
        minMessage: 'Le récit des faits doit contenir au moins {{ limit }} caractères.',
        normalizer: 'trim'
    )]
    private ?string $chronology = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'La situation actuelle est requise.')]
    private ?string $actualSituation = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Les violations sont requises.')]
    private ?string $violations = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'La requête est requise.')]
    private ?string $request = null;

    #[ORM\Column(length: 50, enumType: StatutDoleance::class)]
    private StatutDoleance $status = StatutDoleance::SOUMISE;

    #[ORM\Column(length: 50, nullable: true, enumType: TypeLitige::class)]
    private ?TypeLitige $typeLitige = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    /**
     * @var Collection<int, OpposingParty>
     */
    #[ORM\OneToMany(mappedBy: 'doleance', targetEntity: OpposingParty::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Assert\Count(min: 1, minMessage: 'Vous devez indiquer au moins une partie adverse.')]
    #[Assert\Valid]
    private Collection $opposingParties;

    /**
     * @var Collection<int, PreviousAction>
     */
    #[ORM\OneToMany(mappedBy: 'doleance', targetEntity: PreviousAction::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $previousActions;

    /**
     * @var Collection<int, DoleanceAttachement>
     */
    #[ORM\OneToMany(mappedBy: 'doleance', targetEntity: DoleanceAttachement::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $doleanceAttachements;

    /**
     * @var Collection<int, DoleanceNote>
     */
    #[ORM\OneToMany(mappedBy: 'doleance', targetEntity: DoleanceNote::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $notes;

    /**
     * @var Collection<int, DoleanceHistory>
     */
    #[ORM\OneToMany(mappedBy: 'doleance', targetEntity: DoleanceHistory::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $history;

    public function __construct()
    {
        $this->opposingParties = new ArrayCollection();
        $this->previousActions = new ArrayCollection();
        $this->doleanceAttachements = new ArrayCollection();
        $this->notes = new ArrayCollection();
        $this->history = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->status = StatutDoleance::SOUMISE;
    }

    #[ORM\PreUpdate]
    public function setUpdatedAtValue(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getTrackingCode(): ?string
    {
        return $this->trackingCode;
    }
    public function setTrackingCode(string $trackingCode): static
    {
        $this->trackingCode = $trackingCode;
        return $this;
    }

    public function getObject(): ?string
    {
        return $this->object;
    }
    public function setObject(string $object): static
    {
        $this->object = $object;
        return $this;
    }

    public function getChronology(): ?string
    {
        return $this->chronology;
    }
    public function setChronology(string $chronology): static
    {
        $this->chronology = $chronology;
        return $this;
    }

    public function getActualSituation(): ?string
    {
        return $this->actualSituation;
    }
    public function setActualSituation(string $actualSituation): static
    {
        $this->actualSituation = $actualSituation;
        return $this;
    }

    public function getViolations(): ?string
    {
        return $this->violations;
    }
    public function setViolations(string $violations): static
    {
        $this->violations = $violations;
        return $this;
    }

    public function getRequest(): ?string
    {
        return $this->request;
    }
    public function setRequest(string $request): static
    {
        $this->request = $request;
        return $this;
    }

    public function getStatus(): StatutDoleance
    {
        return $this->status;
    }
    public function setStatus(StatutDoleance $status): static
    {
        $this->status = $status;
        return $this;
    }

    public function getTypeLitige(): ?TypeLitige
    {
        return $this->typeLitige;
    }
    public function setTypeLitige(?TypeLitige $typeLitige): static
    {
        $this->typeLitige = $typeLitige;
        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @return Collection<int, OpposingParty>
     */
    public function getOpposingParties(): Collection
    {
        return $this->opposingParties;
    }
    public function addOpposingParty(OpposingParty $opposingParty): static
    {
        if (!$this->opposingParties->contains($opposingParty)) {
            $this->opposingParties->add($opposingParty);
            $opposingParty->setDoleance($this);
        }
        return $this;
    }
    public function removeOpposingParty(OpposingParty $opposingParty): static
    {
        if ($this->opposingParties->removeElement($opposingParty)) {
            if ($opposingParty->getDoleance() === $this) {
                $opposingParty->setDoleance(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, PreviousAction>
     */
    public function getPreviousActions(): Collection
    {
        return $this->previousActions;
    }
    public function addPreviousAction(PreviousAction $previousAction): static
    {
        if (!$this->previousActions->contains($previousAction)) {
            $this->previousActions->add($previousAction);
            $previousAction->setDoleance($this);
        }
        return $this;
    }
    public function removePreviousAction(PreviousAction $previousAction): static
    {
        if ($this->previousActions->removeElement($previousAction)) {
            if ($previousAction->getDoleance() === $this) {
                $previousAction->setDoleance(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, DoleanceAttachement>
     */
    public function getDoleanceAttachements(): Collection
    {
        return $this->doleanceAttachements;
    }
    public function addDoleanceAttachement(DoleanceAttachement $doleanceAttachement): static
    {
        if (!$this->doleanceAttachements->contains($doleanceAttachement)) {
            $this->doleanceAttachements->add($doleanceAttachement);
            $doleanceAttachement->setDoleance($this);
        }
        return $this;
    }
    public function removeDoleanceAttachement(DoleanceAttachement $doleanceAttachement): static
    {
        if ($this->doleanceAttachements->removeElement($doleanceAttachement)) {
            if ($doleanceAttachement->getDoleance() === $this) {
                $doleanceAttachement->setDoleance(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, DoleanceNote>
     */
    public function getNotes(): Collection
    {
        return $this->notes;
    }
    public function addNote(DoleanceNote $note): static
    {
        if (!$this->notes->contains($note)) {
            $this->notes->add($note);
            $note->setDoleance($this);
        }
        return $this;
    }
    public function removeNote(DoleanceNote $note): static
    {
        if ($this->notes->removeElement($note)) {
            if ($note->getDoleance() === $this) {
                $note->setDoleance(null);
            }
        }
        return $this;
    }

    /**
     * @return Collection<int, DoleanceHistory>
     */
    public function getHistory(): Collection
    {
        return $this->history;
    }
    public function addHistory(DoleanceHistory $history): static
    {
        if (!$this->history->contains($history)) {
            $this->history->add($history);
            $history->setDoleance($this);
        }
        return $this;
    }
    public function removeHistory(DoleanceHistory $history): static
    {
        if ($this->history->removeElement($history)) {
            if ($history->getDoleance() === $this) {
                $history->setDoleance(null);
            }
        }
        return $this;
    }
}
