<?php

namespace App\Service\Grh;

use App\Entity\Employee;
use App\Entity\TimeOff;
use App\Repository\TimeOffRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Solde de congé annuel : n'est décompté que le type « Congé annuel », en jours ouvrés. */
class LeaveBalanceCalculator
{
    public function __construct(
        private readonly TimeOffRepository $repository,
        #[Autowire('%grh.leave_annual_allowance%')]
        private readonly int $annualAllowance,
    ) {
    }

    public function allowance(): int
    {
        return $this->annualAllowance;
    }

    /**
     * @return array{year: int, allowance: int, approved: int, pending: int, remaining: int}
     */
    public function forEmployee(Employee $employee, int $year, ?TimeOff $exclude = null): array
    {
        $approved = $pending = 0;

        foreach ($this->repository->findAnnualLeaveForYear($employee->getId(), $year, $exclude?->getId()) as $item) {
            if ($item->isPending()) {
                $pending += $item->getDaysInYear($year);
            } else {
                $approved += $item->getDaysInYear($year);
            }
        }

        return [
            'year' => $year,
            'allowance' => $this->annualAllowance,
            'approved' => $approved,
            'pending' => $pending,
            'remaining' => $this->annualAllowance - $approved - $pending,
        ];
    }

    /**
     * @throws \DomainException si la demande dépasse le solde d'une des années qu'elle couvre
     */
    public function assertSufficient(TimeOff $timeOff): void
    {
        if (!$timeOff->getEmployee() || !$timeOff->getStartDate() || !$timeOff->getEndDate()) {
            return;
        }

        foreach (range((int) $timeOff->getStartDate()->format('Y'), (int) $timeOff->getEndDate()->format('Y')) as $year) {
            $requested = $timeOff->getDaysInYear($year);
            $balance = $this->forEmployee($timeOff->getEmployee(), $year, $timeOff);

            if ($requested > $balance['remaining']) {
                throw new \DomainException(sprintf(
                    'Solde de congé annuel insuffisant pour %d : %d jour(s) demandé(s), %d jour(s) disponible(s) sur %d (%d en attente de validation).',
                    $year,
                    $requested,
                    max(0, $balance['remaining']),
                    $balance['allowance'],
                    $balance['pending'],
                ));
            }
        }
    }
}
