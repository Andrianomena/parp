<?php

namespace App\Entity;

use App\Enum\MedicalAccessAction;
use App\Repository\MedicalAccessLogRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;


#[ORM\Entity(repositoryClass: MedicalAccessLogRepository::class)]
#[ORM\Table(name: 'medical_access_log')]
#[ORM\Index(name: 'idx_medical_access_log_accessed_at', columns: ['accessed_at'])]
#[ORM\HasLifecycleCallbacks]
class MedicalAccessLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'doctor_id', nullable: false)]
    private ?Doctor $doctor = null;

    #[ORM\Column(length: 20, enumType: MedicalAccessAction::class)]
    private ?MedicalAccessAction $action = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'patient_id', nullable: true, onDelete: 'SET NULL')]
    private ?Person $patient = null;

    #[ORM\Column(name: 'accessed_at', type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $accessedAt = null;

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->accessedAt ??= new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDoctor(): ?Doctor
    {
        return $this->doctor;
    }

    public function setDoctor(Doctor $doctor): static
    {
        $this->doctor = $doctor;

        return $this;
    }

    public function getAction(): ?MedicalAccessAction
    {
        return $this->action;
    }

    public function setAction(MedicalAccessAction $action): static
    {
        $this->action = $action;

        return $this;
    }

    public function getPatient(): ?Person
    {
        return $this->patient;
    }

    public function setPatient(?Person $patient): static
    {
        $this->patient = $patient;

        return $this;
    }

    public function getAccessedAt(): ?\DateTimeImmutable
    {
        return $this->accessedAt;
    }

    public function setAccessedAt(\DateTimeImmutable $accessedAt): static
    {
        $this->accessedAt = $accessedAt;

        return $this;
    }
}
