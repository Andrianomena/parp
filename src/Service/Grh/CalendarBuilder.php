<?php

namespace App\Service\Grh;

use App\Repository\TimeOffRepository;

/** Construit la grille mensuelle (semaines du lundi au dimanche) des congés, permissions et absences. */
class CalendarBuilder
{
    public function __construct(private readonly TimeOffRepository $repository)
    {
    }

    public function parseMonth(string $value): \DateTimeImmutable
    {
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $m) && (int) $m[1] >= 2000 && (int) $m[1] <= 2100) {
            return new \DateTimeImmutable($value.'-01');
        }

        return new \DateTimeImmutable('first day of this month midnight');
    }

    /**
     * @param list<int>|null $employeeIds limite aux employés donnés (null : tout le personnel)
     *
     * @return array{month: \DateTimeImmutable, previous: string, next: string, weeks: array, events: array, today: \DateTimeImmutable}
     */
    public function build(\DateTimeImmutable $month, ?int $departmentId = null, ?array $employeeIds = null): array
    {
        $gridStart = $month->modify('monday this week');
        $lastDay = $month->modify('last day of this month');
        $gridEnd = $lastDay->format('N') === '7' ? $lastDay : $lastDay->modify('sunday this week');

        $events = [];
        foreach ($this->repository->findForPeriod($gridStart, $gridEnd, $departmentId, $employeeIds) as $timeOff) {
            $from = max($timeOff->getStartDate(), $gridStart);
            $to = min($timeOff->getEndDate(), $gridEnd);
            for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
                $events[$day->format('Y-m-d')][] = $timeOff;
            }
        }

        $weeks = [];
        for ($day = $gridStart; $day <= $gridEnd; $day = $day->modify('+1 day')) {
            $weeks[(int) floor($day->diff($gridStart)->days / 7)][] = $day;
        }

        return [
            'month' => $month,
            'previous' => $month->modify('-1 month')->format('Y-m'),
            'next' => $month->modify('+1 month')->format('Y-m'),
            'weeks' => $weeks,
            'events' => $events,
            'today' => new \DateTimeImmutable('today'),
        ];
    }
}
