<?php

namespace App\Service\Grh;

use App\Entity\Employee;
use App\Entity\TimeOff;
use App\Enum\TimeOffStatusEnum;
use App\Enum\TimeOffTypeEnum;
use App\Repository\TimeOffRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Circuit de validation : supérieur hiérarchique (PENDING) puis GRH (PENDING_HR).
 * Sans supérieur identifiable, la demande va directement à la GRH.
 */
class TimeOffManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TimeOffRepository $repository,
        private readonly LeaveBalanceCalculator $balances,
    ) {
    }

    /** Supérieur hiérarchique, à défaut responsable du département (jamais l'employé lui-même). */
    public function approverFor(Employee $employee): ?Employee
    {
        $approver = $employee->getSupervisor() ?? $employee->getDepartment()?->getManager();

        return $approver && $approver->getId() !== $employee->getId() ? $approver : null;
    }

    /**
     * @throws \DomainException si la demande chevauche une autre de même catégorie ou dépasse le solde
     */
    public function submit(TimeOff $timeOff, ?Employee $actor): void
    {
        $timeOff->setType($timeOff->getType());

        if ($overlap = $this->repository->findOverlapping($timeOff)) {
            throw new \DomainException(sprintf(
                '%s a déjà une demande « %s » du %s au %s (%s).',
                $timeOff->getEmployee(),
                $timeOff->getType()->label(),
                $overlap->getStartDate()->format('d/m/Y'),
                $overlap->getEndDate()->format('d/m/Y'),
                mb_strtolower($overlap->getStatus()->label()),
            ));
        }

        if ($timeOff->getType() === TimeOffTypeEnum::ANNUAL) {
            $this->balances->assertSufficient($timeOff);
        }

        if (!$timeOff->getCategory()->needsApproval()) {
            $timeOff->setStatus(TimeOffStatusEnum::APPROVED)
                ->setDecidedBy($actor)
                ->setDecidedAt(new \DateTimeImmutable());
        } else {
            $timeOff->setStatus($this->approverFor($timeOff->getEmployee()) ? TimeOffStatusEnum::PENDING : TimeOffStatusEnum::PENDING_HR);
        }

        $this->em->persist($timeOff);
        $this->em->flush();
    }

    /**
     * Valide la demande à l'étape où elle se trouve. Un décideur « GRH » clôt la demande quelle que soit l'étape ;
     * un supérieur la transmet à la GRH.
     */
    public function approve(TimeOff $timeOff, ?Employee $actor, ?string $comment, bool $asHr): void
    {
        $this->assertPending($timeOff);

        if ($timeOff->getStatus() === TimeOffStatusEnum::PENDING && !$asHr) {
            $timeOff->setStatus(TimeOffStatusEnum::PENDING_HR)
                ->setSupervisorDecidedBy($actor)
                ->setSupervisorDecidedAt(new \DateTimeImmutable())
                ->setSupervisorComment($this->clean($comment));
        } else {
            $this->finalize($timeOff, TimeOffStatusEnum::APPROVED, $actor, $comment);
        }

        $this->em->flush();
    }

    public function reject(TimeOff $timeOff, ?Employee $actor, ?string $comment): void
    {
        $this->assertPending($timeOff);
        $this->finalize($timeOff, TimeOffStatusEnum::REJECTED, $actor, $comment);
        $this->em->flush();
    }

    public function cancel(TimeOff $timeOff): void
    {
        if (!$timeOff->isPending() && $timeOff->getStatus() !== TimeOffStatusEnum::APPROVED) {
            throw new \DomainException('Cette demande ne peut plus être annulée.');
        }

        $timeOff->setStatus(TimeOffStatusEnum::CANCELLED);
        $this->em->flush();
    }

    private function assertPending(TimeOff $timeOff): void
    {
        if (!$timeOff->isPending()) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
    }

    private function finalize(TimeOff $timeOff, TimeOffStatusEnum $status, ?Employee $actor, ?string $comment): void
    {
        $timeOff->setStatus($status)
            ->setDecidedBy($actor)
            ->setDecidedAt(new \DateTimeImmutable())
            ->setDecisionComment($this->clean($comment));
    }

    private function clean(?string $comment): ?string
    {
        $comment = trim((string) $comment);

        return $comment !== '' ? mb_substr($comment, 0, 255) : null;
    }
}
