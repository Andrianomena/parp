<?php

namespace App\Entity;

use App\Enum\StatutDoleance;
use App\Repository\DoleanceHistoryRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Trace d'un changement de statut effectué depuis le back-office.
 *
 * Sert de base à l'historique de traitement et, à terme, à la chronologie
 * affichée dans le suivi public.
 */
#[ORM\Entity(repositoryClass: DoleanceHistoryRepository::class)]
#[ORM\Table(name: 'doleance_history')]
class DoleanceHistory
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'history')]
    #[ORM\JoinColumn(name: 'doleance_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Doleance $doleance = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Person $author = null;

    #[ORM\Column(length: 50, nullable: true, enumType: StatutDoleance::class)]
    private ?StatutDoleance $fromStatus = null;

    #[ORM\Column(length: 50, enumType: StatutDoleance::class)]
    private StatutDoleance $toStatus;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $comment = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDoleance(): ?Doleance
    {
        return $this->doleance;
    }
    public function setDoleance(?Doleance $doleance): static
    {
        $this->doleance = $doleance;
        return $this;
    }

    public function getAuthor(): ?Person
    {
        return $this->author;
    }
    public function setAuthor(?Person $author): static
    {
        $this->author = $author;
        return $this;
    }

    public function getFromStatus(): ?StatutDoleance
    {
        return $this->fromStatus;
    }
    public function setFromStatus(?StatutDoleance $fromStatus): static
    {
        $this->fromStatus = $fromStatus;
        return $this;
    }

    public function getToStatus(): StatutDoleance
    {
        return $this->toStatus;
    }
    public function setToStatus(StatutDoleance $toStatus): static
    {
        $this->toStatus = $toStatus;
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
