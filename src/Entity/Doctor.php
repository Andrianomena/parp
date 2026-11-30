<?php

namespace App\Entity;

use App\Enum\MedicalRole;
use App\Repository\DoctorRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DoctorRepository::class)]
#[ORM\Table(name: 'doctor')]
#[ORM\HasLifecycleCallbacks]
class Doctor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(name: 'employee_id', nullable: false, unique: true)]
    private ?Employee $employee = null;

    #[ORM\Column(name: 'medical_role', length: 20, enumType: MedicalRole::class)]
    private MedicalRole $medicalRole = MedicalRole::STANDARD;

    #[ORM\Column(name: 'onm_number', length: 30, nullable: true)]
    private ?string $onmNumber = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): ?Employee
    {
        return $this->employee;
    }

    public function setEmployee(Employee $employee): static
    {
        $this->employee = $employee;

        return $this;
    }

    public function getMedicalRole(): MedicalRole
    {
        return $this->medicalRole;
    }

    public function setMedicalRole(MedicalRole $medicalRole): static
    {
        $this->medicalRole = $medicalRole;

        return $this;
    }

    public function isAdmin(): bool
    {
        return $this->medicalRole === MedicalRole::ADMIN;
    }

    public function getOnmNumber(): ?string
    {
        return $this->onmNumber;
    }

    public function setOnmNumber(?string $onmNumber): static
    {
        $this->onmNumber = $onmNumber;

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

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getFullName(): string
    {
        $person = $this->employee?->getPerson();

        return trim(($person?->getLastName() ?? '') . ' ' . ($person?->getFirstName() ?? ''));
    }
}