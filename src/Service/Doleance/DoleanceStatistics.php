<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use App\Enum\StatutDoleance;
use App\Enum\TypeLitige;
use App\Repository\DoleanceRepository;

/**
 * Agrège les doléances pour le tableau de bord du back-office.
 *
 * Toutes les statistiques portent sur la période demandée : 7 jours, 30 jours,
 * 12 mois glissants ou tout l'historique. La granularité du graphique
 * d'évolution suit la période (jours pour 7/30 jours, mois au-delà).
 */
final readonly class DoleanceStatistics
{
    public const DEFAULT_PERIOD = '12m';

    /**
     * Périodes proposées dans le sélecteur du tableau de bord.
     */
    public const PERIODS = [
        '7d' => '7 derniers jours',
        '30d' => '30 derniers jours',
        '12m' => '12 derniers mois',
        'all' => 'Tout l\'historique',
    ];

    private const MONTHS_SHORT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

    /**
     * Libellés courts des statuts pour les légendes de graphiques.
     */
    private const STATUS_LABELS = [
        'soumise' => 'Soumise',
        'en_cours_etude' => 'En cours d\'étude',
        'attente_pieces' => 'En attente de pièces',
        'traitee' => 'Traitée',
        'rejetee' => 'Rejetée',
    ];

    private const STATUS_COLORS = [
        'soumise' => '#0d6efd',
        'en_cours_etude' => '#0dcaf0',
        'attente_pieces' => '#ffc107',
        'traitee' => '#198754',
        'rejetee' => '#dc3545',
    ];

    public function __construct(private DoleanceRepository $repository)
    {
    }

    public static function normalizePeriod(?string $period): string
    {
        return $period !== null && isset(self::PERIODS[$period]) ? $period : self::DEFAULT_PERIOD;
    }

    /**
     * @return array{
     *     period: string,
     *     periodLabel: string,
     *     periodChoices: array<string, string>,
     *     kpis: array{total: int, new: int, inProgress: int, closed: int},
     *     byStatus: list<array{label: string, value: int, color: string}>,
     *     byType: list<array{label: string, value: int}>,
     *     evolution: list<array{label: string, value: int}>,
     *     latest: list<Doleance>
     * }
     */
    public function dashboard(?string $period): array
    {
        $period = self::normalizePeriod($period);
        [$start, $end, $buckets, $granularity] = $this->window($period);

        $statusCounts = $this->statusCounts($start, $end);
        $byStatus = $this->byStatus($statusCounts);

        return [
            'period' => $period,
            'periodLabel' => self::PERIODS[$period],
            'periodChoices' => self::PERIODS,
            'kpis' => [
                'total' => array_sum($statusCounts),
                'new' => $statusCounts[StatutDoleance::SOUMISE->value] ?? 0,
                'inProgress' => ($statusCounts[StatutDoleance::EN_COURS_ETUDE->value] ?? 0)
                    + ($statusCounts[StatutDoleance::ATTENTE_PIECES->value] ?? 0),
                'closed' => ($statusCounts[StatutDoleance::TRAITEE->value] ?? 0)
                    + ($statusCounts[StatutDoleance::REJETEE->value] ?? 0),
            ],
            'byStatus' => $byStatus,
            'byType' => $this->byType($start, $end),
            'evolution' => $this->evolution($start, $end, $buckets, $granularity),
            'latest' => $this->latest($start, $end),
        ];
    }

    /**
     * Bornes de la période et sous-périodes du graphique d'évolution.
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable, 2: list<array{start: \DateTimeImmutable, end: \DateTimeImmutable, label: string, key: string}>, 3: string}
     */
    private function window(string $period): array
    {
        $now = new \DateTimeImmutable();

        if ($period === '7d' || $period === '30d') {
            $days = $period === '7d' ? 7 : 30;
            $start = $now->modify(sprintf('-%d days', $days - 1))->setTime(0, 0);
            $end = $now->modify('+1 day')->setTime(0, 0);

            $buckets = [];
            for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
                $buckets[] = [
                    'start' => $day,
                    'end' => $day->modify('+1 day'),
                    'label' => $day->format('d/m'),
                    'key' => $day->format('Y-m-d'),
                ];
            }

            return [$start, $end, $buckets, 'day'];
        }

        if ($period === 'all') {
            // Commencer par la plus ancien date existant dans la base de donnee
            $earliest = $this->earliestCreatedAt();
            $cursor = ($earliest ?? $now)->modify('first day of this month')->setTime(0, 0);
        } else {
            $cursor = $now->modify('first day of this month')->setTime(0, 0)->modify('-11 months');
        }

        $start = $cursor;
        $end = $now->modify('first day of this month')->setTime(0, 0)->modify('+1 month');

        $buckets = [];
        for ($month = $start; $month < $end; $month = $month->modify('+1 month')) {
            $buckets[] = [
                'start' => $month,
                'end' => $month->modify('+1 month'),
                'label' => self::MONTHS_SHORT[(int) $month->format('n') - 1].' '.$month->format('Y'),
                'key' => $month->format('Y-m'),
            ];
        }

        return [$start, $end, $buckets, 'month'];
    }

    /**
     * @return array<string, int> nombre de doléances par valeur de statut
     */
    private function statusCounts(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $qb = $this->repository->createQueryBuilder('d')
            ->select('d.status AS status', 'COUNT(d.id) AS nb')
            ->andWhere('d.createdAt >= :start')
            ->andWhere('d.createdAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('d.status');

        $counts = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof StatutDoleance
                ? $row['status']
                : StatutDoleance::tryFrom((string) $row['status']);

            if ($status !== null) {
                $counts[$status->value] = (int) $row['nb'];
            }
        }

        return $counts;
    }

    /**
     * @param array<string, int> $counts
     *
     * @return list<array{label: string, value: int, color: string}>
     */
    private function byStatus(array $counts): array
    {
        $rows = [];
        foreach (StatutDoleance::cases() as $status) {
            $rows[] = [
                'label' => self::STATUS_LABELS[$status->value],
                'value' => $counts[$status->value] ?? 0,
                'color' => self::STATUS_COLORS[$status->value],
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    private function byType(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $qb = $this->repository->createQueryBuilder('d')
            ->select('d.typeLitige AS type', 'COUNT(d.id) AS nb')
            ->andWhere('d.createdAt >= :start')
            ->andWhere('d.createdAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('d.typeLitige')
            ->orderBy('COUNT(d.id)', 'DESC');

        $rows = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $type = $row['type'] instanceof TypeLitige ? $row['type'] : TypeLitige::tryFrom((string) $row['type']);
            $rows[] = [
                'label' => $type?->getLabel() ?? 'Non qualifié',
                'value' => (int) $row['nb'],
            ];
        }

        return $rows;
    }

    /**
     * @param list<array{start: \DateTimeImmutable, end: \DateTimeImmutable, label: string, key: string}> $buckets
     *
     * @return list<array{label: string, value: int}>
     */
    private function evolution(\DateTimeImmutable $start, \DateTimeImmutable $end, array $buckets, string $granularity): array
    {
        $dates = $this->repository->createQueryBuilder('d')
            ->select('d.createdAt')
            ->andWhere('d.createdAt >= :start')
            ->andWhere('d.createdAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getArrayResult();

        $counts = array_fill_keys(array_column($buckets, 'key'), 0);
        $format = $granularity === 'day' ? 'Y-m-d' : 'Y-m';

        foreach ($dates as $row) {
            $value = $row['createdAt'] ?? null;
            if ($value === null) {
                continue;
            }

            $date = $value instanceof \DateTimeInterface
                ? \DateTimeImmutable::createFromInterface($value)
                : new \DateTimeImmutable((string) $value);
            $key = $date->format($format);

            if (isset($counts[$key])) {
                $counts[$key]++;
            }
        }

        $evolution = [];
        foreach ($buckets as $bucket) {
            $evolution[] = [
                'label' => $bucket['label'],
                'value' => $counts[$bucket['key']],
            ];
        }

        return $evolution;
    }

    /**
     * @return list<Doleance>
     */
    private function latest(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        return $this->repository->createQueryBuilder('d')
            ->leftJoin('d.person', 'p')
            ->addSelect('p')
            ->andWhere('d.createdAt >= :start')
            ->andWhere('d.createdAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('d.createdAt', 'DESC')
            ->addOrderBy('d.id', 'DESC')
            ->setMaxResults(5)
            ->getQuery()
            ->getResult();
    }

    private function earliestCreatedAt(): ?\DateTimeImmutable
    {
        $value = $this->repository->createQueryBuilder('d')
            ->select('MIN(d.createdAt)')
            ->getQuery()
            ->getSingleScalarResult();

        if ($value === null) {
            return null;
        }

        return $value instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($value)
            : new \DateTimeImmutable((string) $value);
    }
}
