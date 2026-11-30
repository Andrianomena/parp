<?php

namespace App\Entity;

use App\Repository\OpposingPartyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: OpposingPartyRepository::class)]
#[ORM\Table(name: 'opposing_parties')]
class OpposingParty
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'opposingParties')]
    #[ORM\JoinColumn(name: 'doleance_id', referencedColumnName: 'id', nullable: false)]
    private ?Doleance $doleance = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le nom est requis.')]
    private ?string $nom = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'La fonction ou le rôle est requis.')]
    private ?string $functionRole = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $contact = null;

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

    public function getNom(): ?string
    {
        return $this->nom;
    }
    public function setNom(string $nom): static
    {
        $this->nom = $nom;
        return $this;
    }

    public function getFunctionRole(): ?string
    {
        return $this->functionRole;
    }
    public function setFunctionRole(string $functionRole): static
    {
        $this->functionRole = $functionRole;
        return $this;
    }

    public function getContact(): ?string
    {
        return $this->contact;
    }
    public function setContact(?string $contact): static
    {
        $this->contact = $contact;
        return $this;
    }
}

