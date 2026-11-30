<?php

namespace App\Entity;

use App\Repository\PreviousActionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PreviousActionRepository::class)]
#[ORM\Table(name: 'previous_actions')]
class PreviousAction
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'previousActions')]
    #[ORM\JoinColumn(name: 'doleance_id', referencedColumnName: 'id', nullable: false)]
    private ?Doleance $doleance = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le département consulté est requis.')]
    private ?string $consultedDepartment = null;

    #[ORM\Column(type: Types::DATE_MUTABLE)]
    #[Assert\NotBlank(message: 'La date est requise.')]
    #[Assert\LessThanOrEqual('today', message: 'La date de la démarche ne peut pas être dans le futur.')]
    private ?\DateTimeInterface $date = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Le résultat est requis.')]
    private ?string $result = null;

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

    public function getConsultedDepartment(): ?string
    {
        return $this->consultedDepartment;
    }
    public function setConsultedDepartment(string $consultedDepartment): static
    {
        $this->consultedDepartment = $consultedDepartment;
        return $this;
    }

    public function getDate(): ?\DateTimeInterface
    {
        return $this->date;
    }
    public function setDate(\DateTimeInterface $date): static
    {
        $this->date = $date;
        return $this;
    }

    public function getResult(): ?string
    {
        return $this->result;
    }
    public function setResult(string $result): static
    {
        $this->result = $result;
        return $this;
    }
}
