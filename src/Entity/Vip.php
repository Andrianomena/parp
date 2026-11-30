<?php

namespace App\Entity;

use App\Repository\VipRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * Personnalité destinataire de demandes d'audience.
 *
 * Seuls les VIP actifs sont proposés dans les formulaires de demande ; un VIP
 * désactivé reste lié aux demandes existantes, que son décisionnaire peut
 * toujours traiter.
 */
#[ORM\Entity(repositoryClass: VipRepository::class)]
#[UniqueEntity(fields: ['name'], message: 'Un VIP porte déjà ce nom.', ignoreNull: true)]
class Vip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $name = null;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Employee $audienceDecisionMaker = null;

    /** Proposé dans les demandes d'audience. Actif par défaut. */
    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name !== null ? trim($name) : null;

        return $this;
    }

    public function getAudienceDecisionMaker(): ?Employee
    {
        return $this->audienceDecisionMaker;
    }

    public function setAudienceDecisionMaker(?Employee $employee): static
    {
        $this->audienceDecisionMaker = $employee;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }

    /** Peut recevoir une nouvelle demande : actif et nommé. */
    public function isSelectable(): bool
    {
        return $this->active && $this->name !== null && $this->name !== '';
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
