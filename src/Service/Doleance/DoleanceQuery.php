<?php

namespace App\Service\Doleance;

use App\Enum\StatutDoleance;
use App\Repository\DoleanceRepository;
use Doctrine\ORM\QueryBuilder;

/**
 * Construit la requête de la liste des doléances à partir des filtres saisis.
 */
final readonly class DoleanceQuery
{
    public function __construct(private DoleanceRepository $repository)
    {
    }

    public function filtered(DoleanceFilter $filter): QueryBuilder
    {
        $direction = $filter->order === 'oldest' ? 'ASC' : 'DESC';

        $qb = $this->repository->createQueryBuilder('d')
            ->leftJoin('d.person', 'p')
            ->addSelect('p')
            ->orderBy('d.createdAt', $direction)
            ->addOrderBy('d.id', $direction);

        if ($filter->q !== '') {
            $qb
                ->andWhere(
                    'LOWER(p.lastName) LIKE :q
                    OR LOWER(COALESCE(p.firstName, \'\')) LIKE :q
                    OR LOWER(COALESCE(p.identityDocumentNumber, \'\')) LIKE :q
                    OR LOWER(CONCAT(COALESCE(p.lastName, \'\'), \' \', COALESCE(p.firstName, \'\'))) LIKE :q
                    OR LOWER(d.trackingCode) LIKE :q
                    OR LOWER(d.object) LIKE :q'
                )
                ->setParameter('q', '%'.mb_strtolower($filter->q).'%');
        }

        if ($filter->statuses !== []) {
            $qb
                ->andWhere('d.status IN (:statuses)')
                ->setParameter('statuses', array_map(
                    static fn (StatutDoleance $status): string => $status->value,
                    $filter->statuses,
                ));
        }

        if ($filter->unqualified) {
            $qb->andWhere('d.typeLitige IS NULL');
        } elseif ($filter->type !== null) {
            $qb
                ->andWhere('d.typeLitige = :type')
                ->setParameter('type', $filter->type);
        }

        [$from, $to] = $this->periodBounds($filter->period);

        if ($from !== null) {
            $qb
                ->andWhere('d.createdAt >= :from')
                ->setParameter('from', $from);
        }

        if ($to !== null) {
            $qb
                ->andWhere('d.createdAt < :to')
                ->setParameter('to', $to);
        }

        return $qb;
    }

    /**
     * Bornes de la période, alignées sur celles du tableau de bord.
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable}
     */
    private function periodBounds(string $period): array
    {
        $now = new \DateTimeImmutable();

        return match ($period) {
            '7d' => [
                $now->modify('-6 days')->setTime(0, 0),
                $now->modify('+1 day')->setTime(0, 0),
            ],
            '30d' => [
                $now->modify('-29 days')->setTime(0, 0),
                $now->modify('+1 day')->setTime(0, 0),
            ],
            'month' => [
                $now->modify('first day of this month')->setTime(0, 0),
                $now->modify('first day of this month')->setTime(0, 0)->modify('+1 month'),
            ],
            '12m' => [
                $now->modify('first day of this month')->setTime(0, 0)->modify('-11 months'),
                $now->modify('first day of this month')->setTime(0, 0)->modify('+1 month'),
            ],
            default => [null, null],
        };
    }
}
