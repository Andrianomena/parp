<?php

namespace App\Entity;

use App\Repository\DoleanceNoteRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Note interne ajoutée par le service instructeur.
 *
 * Ces notes ne sont jamais exposées dans le suivi public : elles restent
 * visibles uniquement depuis le back-office.
 */
#[ORM\Entity(repositoryClass: DoleanceNoteRepository::class)]
#[ORM\Table(name: 'doleance_notes')]
class DoleanceNote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'notes')]
    #[ORM\JoinColumn(name: 'doleance_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?Doleance $doleance = null;

    #[ORM\ManyToOne(targetEntity: Person::class)]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Person $author = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'La note ne peut pas être vide.')]
    #[Assert\Length(
        max: 5000,
        maxMessage: 'La note ne peut pas dépasser {{ limit }} caractères.',
        normalizer: 'trim'
    )]
    private ?string $content = null;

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

    public function getContent(): ?string
    {
        return $this->content;
    }
    public function setContent(string $content): static
    {
        $this->content = $content;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
