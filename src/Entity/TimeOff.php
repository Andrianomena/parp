<?php

namespace App\Entity;

use App\Enum\TimeOffCategoryEnum;
use App\Enum\TimeOffStatusEnum;
use App\Enum\TimeOffTypeEnum;
use App\Repository\TimeOffRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: TimeOffRepository::class)]
#[ORM\Index(columns: ['category', 'status'])]
#[ORM\Index(columns: ['start_date', 'end_date'])]
#[ORM\HasLifecycleCallbacks]
class TimeOff
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Sélectionnez un employé.')]
    private ?Employee $employee = null;

    #[ORM\Column(length: 20, enumType: TimeOffCategoryEnum::class)]
    private ?TimeOffCategoryEnum $category = null;

    #[ORM\Column(length: 30, enumType: TimeOffTypeEnum::class)]
    #[Assert\NotNull(message: 'Sélectionnez un type.')]
    private ?TimeOffTypeEnum $type = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de début est obligatoire.')]
    private ?\DateTimeImmutable $startDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'La date de fin est obligatoire.')]
    private ?\DateTimeImmutable $endDate = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $startTime = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $endTime = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    private ?string $reason = null;

    #[ORM\Column(length: 20, enumType: TimeOffStatusEnum::class)]
    private TimeOffStatusEnum $status = TimeOffStatusEnum::PENDING;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Employee $decidedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $decisionComment = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Employee $supervisorDecidedBy = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $supervisorDecidedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $supervisorComment = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->createdAt ??= new \DateTimeImmutable();
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->startDate && $this->endDate && $this->endDate < $this->startDate) {
            $context->buildViolation('La date de fin doit être postérieure ou égale à la date de début.')
                ->atPath('endDate')
                ->addViolation();
        }

        if ($this->category !== TimeOffCategoryEnum::PERMISSION) {
            return;
        }

        if ($this->startDate && $this->endDate && $this->startDate != $this->endDate) {
            $context->buildViolation('Une permission porte sur une seule journée.')
                ->atPath('endDate')
                ->addViolation();
        }

        if (!$this->startTime || !$this->endTime) {
            $context->buildViolation('Renseignez l’heure de début et de fin.')
                ->atPath('startTime')
                ->addViolation();
        } elseif ($this->endTime <= $this->startTime) {
            $context->buildViolation('L’heure de fin doit être postérieure à l’heure de début.')
                ->atPath('endTime')
                ->addViolation();
        }
    }

    /** Nombre de jours ouvrés (hors week-ends), bornes incluses. */
    public function getDays(): int
    {
        return $this->countDays($this->startDate, $this->endDate);
    }

    /** Jours ouvrés de la demande tombant dans l'année donnée (une demande peut chevaucher deux années). */
    public function getDaysInYear(int $year): int
    {
        if (!$this->startDate || !$this->endDate) {
            return 0;
        }

        return $this->countDays(
            max($this->startDate, new \DateTimeImmutable($year.'-01-01')),
            min($this->endDate, new \DateTimeImmutable($year.'-12-31')),
        );
    }

    private function countDays(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): int
    {
        if (!$from || !$to || $to < $from) {
            return 0;
        }

        $days = 0;
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            if ((int) $day->format('N') < 6) {
                ++$days;
            }
        }

        return $days;
    }

    /** En cours de validation (supérieur ou GRH). */
    public function isPending(): bool
    {
        return in_array($this->status, TimeOffStatusEnum::pendingCases(), true);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmployee(): ?Employee
    {
        return $this->employee;
    }

    public function setEmployee(?Employee $employee): static
    {
        $this->employee = $employee;

        return $this;
    }

    public function getCategory(): ?TimeOffCategoryEnum
    {
        return $this->category;
    }

    public function setCategory(?TimeOffCategoryEnum $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getType(): ?TimeOffTypeEnum
    {
        return $this->type;
    }

    public function setType(?TimeOffTypeEnum $type): static
    {
        $this->type = $type;
        if ($type) {
            $this->category = $type->category();
        }

        return $this;
    }

    public function getStartDate(): ?\DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(?\DateTimeImmutable $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeImmutable $endDate): static
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getStartTime(): ?\DateTimeImmutable
    {
        return $this->startTime;
    }

    public function setStartTime(?\DateTimeImmutable $startTime): static
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getEndTime(): ?\DateTimeImmutable
    {
        return $this->endTime;
    }

    public function setEndTime(?\DateTimeImmutable $endTime): static
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function getStatus(): TimeOffStatusEnum
    {
        return $this->status;
    }

    public function setStatus(TimeOffStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getDecidedBy(): ?Employee
    {
        return $this->decidedBy;
    }

    public function setDecidedBy(?Employee $decidedBy): static
    {
        $this->decidedBy = $decidedBy;

        return $this;
    }

    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function setDecidedAt(?\DateTimeImmutable $decidedAt): static
    {
        $this->decidedAt = $decidedAt;

        return $this;
    }

    public function getDecisionComment(): ?string
    {
        return $this->decisionComment;
    }

    public function setDecisionComment(?string $decisionComment): static
    {
        $this->decisionComment = $decisionComment;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getSupervisorDecidedBy(): ?Employee
    {
        return $this->supervisorDecidedBy;
    }

    public function setSupervisorDecidedBy(?Employee $supervisorDecidedBy): static
    {
        $this->supervisorDecidedBy = $supervisorDecidedBy;

        return $this;
    }

    public function getSupervisorDecidedAt(): ?\DateTimeImmutable
    {
        return $this->supervisorDecidedAt;
    }

    public function setSupervisorDecidedAt(?\DateTimeImmutable $supervisorDecidedAt): static
    {
        $this->supervisorDecidedAt = $supervisorDecidedAt;

        return $this;
    }

    public function getSupervisorComment(): ?string
    {
        return $this->supervisorComment;
    }

    public function setSupervisorComment(?string $supervisorComment): static
    {
        $this->supervisorComment = $supervisorComment;

        return $this;
    }
}
