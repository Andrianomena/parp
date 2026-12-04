<?php

namespace App\Entity;

use App\Repository\ConsultationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ConsultationRepository::class)]
#[ORM\Table(name: 'consultation')]
#[ORM\Index(name: 'idx_consultation_consulted_at', columns: ['consulted_at'])]
#[ORM\HasLifecycleCallbacks]
class Consultation
{
    #[Assert\Callback]
    public function validateReturnDate(ExecutionContextInterface $context): void
    {
        if (
            $this->consultedAt
            && $this->returnDate
            && $this->returnDate < $this->consultedAt->setTime(0, 0)
        ) {
            $context->buildViolation('La date de retour ne peut pas précéder la date de consultation.')
                ->atPath('returnDate')
                ->addViolation();
        }
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'doctor_id', nullable: true, onDelete: 'SET NULL')]
    private ?Doctor $doctor = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'department_id', nullable: true, onDelete: 'SET NULL')]
    private ?Department $department = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'patient_id', nullable: false)]
    #[Assert\NotNull(message: 'Le patient est obligatoire.')]
    private ?Person $patient = null;

    #[ORM\Column(name: 'consulted_at', type: Types::DATETIME_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de consultation est obligatoire.')]
    private ?\DateTimeImmutable $consultedAt = null;

    #[ORM\Column(name: 'return_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $returnDate = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $diagnosis = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $treatment = null;

    #[ORM\Column(name: 'treatment_notes', type: Types::TEXT, nullable: true)]
    private ?string $treatmentNotes = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /**
     * @var Collection<int, Disease>
     */
    #[ORM\ManyToMany(targetEntity: Disease::class)]
    #[ORM\JoinTable(name: 'consultation_disease')]
    private Collection $diseases;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->diseases = new ArrayCollection();
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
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

    public function getDoctor(): ?Doctor
    {
        return $this->doctor;
    }

    public function setDoctor(?Doctor $doctor): static
    {
        $this->doctor = $doctor;

        return $this;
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

    public function getPatient(): ?Person
    {
        return $this->patient;
    }

    public function setPatient(?Person $patient): static
    {
        $this->patient = $patient;

        return $this;
    }

    public function getConsultedAt(): ?\DateTimeImmutable
    {
        return $this->consultedAt;
    }

    public function setConsultedAt(?\DateTimeImmutable $consultedAt): static
    {
        $this->consultedAt = $consultedAt;

        return $this;
    }

    public function getReturnDate(): ?\DateTimeImmutable
    {
        return $this->returnDate;
    }

    public function setReturnDate(?\DateTimeImmutable $returnDate): static
    {
        $this->returnDate = $returnDate;

        return $this;
    }

    public function getDiagnosis(): ?string
    {
        return $this->diagnosis;
    }

    public function setDiagnosis(?string $diagnosis): static
    {
        $this->diagnosis = $diagnosis;

        return $this;
    }

    public function getTreatment(): ?string
    {
        return $this->treatment;
    }

    public function setTreatment(?string $treatment): static
    {
        $this->treatment = $treatment;

        return $this;
    }

    public function getTreatmentNotes(): ?string
    {
        return $this->treatmentNotes;
    }

    public function setTreatmentNotes(?string $treatmentNotes): static
    {
        $this->treatmentNotes = $treatmentNotes;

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

    /**
     * @return Collection<int, Disease>
     */
    public function getDiseases(): Collection
    {
        return $this->diseases;
    }

    public function addDisease(Disease $disease): static
    {
        if (!$this->diseases->contains($disease)) {
            $this->diseases->add($disease);
        }

        return $this;
    }

    public function removeDisease(Disease $disease): static
    {
        $this->diseases->removeElement($disease);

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
}
