<?php

namespace App\Repository;

use App\Entity\Employee;
use App\Entity\TimeOff;
use App\Enum\TimeOffCategoryEnum;
use App\Enum\TimeOffStatusEnum;
use App\Enum\TimeOffTypeEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TimeOff>
 */
class TimeOffRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TimeOff::class);
    }

    public function searchQueryBuilder(
        TimeOffCategoryEnum $category,
        string $search = '',
        ?TimeOffStatusEnum $status = null,
        ?int $year = null,
        ?Employee $awaitingBy = null,
        bool $awaitingAsHr = false,
    ): QueryBuilder {
        $qb = $this->createQueryBuilder('t')
            ->join('t.employee', 'e')->addSelect('e')
            ->join('e.person', 'p')->addSelect('p')
            ->andWhere('t.category = :category')->setParameter('category', $category)
            ->orderBy('t.startDate', 'DESC')
            ->addOrderBy('t.id', 'DESC');

        $search = trim($search);
        if ('' !== $search) {
            $qb->andWhere("LOWER(CONCAT(p.lastName, ' ', p.firstName)) LIKE :search OR LOWER(CONCAT(p.firstName, ' ', p.lastName)) LIKE :search OR LOWER(e.code) LIKE :search")
                ->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        if (null !== $status) {
            $qb->andWhere('t.status = :status')->setParameter('status', $status);
        }

        // « À traiter par moi » : la GRH voit toutes les demandes en cours, un supérieur celles de ses subordonnés.
        if (null !== $awaitingBy) {
            if ($awaitingAsHr) {
                $qb->andWhere('t.status IN (:awaiting)')->setParameter('awaiting', TimeOffStatusEnum::pendingCases());
            } else {
                $qb->leftJoin('e.department', 'd')
                    ->andWhere('t.status = :awaitingSupervisor')
                    ->andWhere('e != :me')
                    ->andWhere('e.supervisor = :me OR (e.supervisor IS NULL AND d.manager = :me)')
                    ->setParameter('awaitingSupervisor', TimeOffStatusEnum::PENDING)
                    ->setParameter('me', $awaitingBy);
            }
        }

        if (null !== $year) {
            $qb->andWhere('t.startDate <= :yearEnd AND t.endDate >= :yearStart')
                ->setParameter('yearStart', new \DateTimeImmutable($year.'-01-01'))
                ->setParameter('yearEnd', new \DateTimeImmutable($year.'-12-31'));
        }

        return $qb;
    }

    /** Nombre de demandes en attente par catégorie. */
    public function countPendingByCategory(): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.category AS category, COUNT(t.id) AS total')
            ->andWhere('t.status IN (:status)')->setParameter('status', TimeOffStatusEnum::pendingCases())
            ->groupBy('t.category')
            ->getQuery()->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $category = $row['category'] instanceof TimeOffCategoryEnum ? $row['category']->value : $row['category'];
            $counts[$category] = (int) $row['total'];
        }

        return $counts;
    }

    /** Demande en attente ou approuvée de l'employé qui chevauche la période donnée. */
    public function findOverlapping(TimeOff $timeOff): ?TimeOff
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.employee = :employee')->setParameter('employee', $timeOff->getEmployee())
            ->andWhere('t.category = :category')->setParameter('category', $timeOff->getCategory())
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('statuses', TimeOffStatusEnum::activeCases())
            ->andWhere('t.startDate <= :end AND t.endDate >= :start')
            ->setParameter('start', $timeOff->getStartDate())
            ->setParameter('end', $timeOff->getEndDate())
            ->setMaxResults(1);

        if (null !== $timeOff->getId()) {
            $qb->andWhere('t.id != :id')->setParameter('id', $timeOff->getId());
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Demandes (hors refusées et annulées) recouvrant la période, pour le calendrier.
     *
     * @return list<TimeOff>
     */
    public function findForPeriod(\DateTimeImmutable $from, \DateTimeImmutable $to, ?int $departmentId = null, ?array $employeeIds = null): array
    {
        if ([] === $employeeIds) {
            return [];
        }

        $qb = $this->createQueryBuilder('t')
            ->join('t.employee', 'e')->addSelect('e')
            ->join('e.person', 'p')->addSelect('p')
            ->andWhere('t.startDate <= :to AND t.endDate >= :from')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->andWhere('t.status IN (:statuses)')
            ->setParameter('statuses', TimeOffStatusEnum::activeCases())
            ->orderBy('p.lastName', 'ASC');

        if (null !== $departmentId) {
            $qb->andWhere('e.department = :department')->setParameter('department', $departmentId);
        }

        if (null !== $employeeIds) {
            $qb->andWhere('e.id IN (:employeeIds)')->setParameter('employeeIds', $employeeIds);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Demandes d'un employé, les plus récentes d'abord.
     *
     * @param list<TimeOffCategoryEnum>|null $categories
     *
     * @return list<TimeOff>
     */
    public function findByEmployee(Employee $employee, ?array $categories = null, ?int $year = null, ?TimeOffStatusEnum $status = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.employee = :employee')->setParameter('employee', $employee)
            ->orderBy('t.startDate', 'DESC')
            ->addOrderBy('t.id', 'DESC');

        if (null !== $categories) {
            $qb->andWhere('t.category IN (:categories)')->setParameter('categories', $categories);
        }

        if (null !== $year) {
            $qb->andWhere('t.startDate <= :yearEnd AND t.endDate >= :yearStart')
                ->setParameter('yearStart', new \DateTimeImmutable($year.'-01-01'))
                ->setParameter('yearEnd', new \DateTimeImmutable($year.'-12-31'));
        }

        if (null !== $status) {
            $qb->andWhere('t.status = :status')->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Demandes en attente de décision de l'employé : celles de son équipe (étape « supérieur »),
     * ou toutes les demandes en cours pour la GRH. Ses propres demandes sont exclues.
     *
     * @return list<TimeOff>
     */
    public function findAwaitingFor(Employee $me, bool $asHr): array
    {
        $qb = $this->createQueryBuilder('t')
            ->join('t.employee', 'e')->addSelect('e')
            ->join('e.person', 'p')->addSelect('p')
            ->leftJoin('e.department', 'd')
            ->andWhere('e != :me')->setParameter('me', $me)
            ->orderBy('t.startDate', 'ASC')
            ->addOrderBy('t.id', 'ASC');

        if ($asHr) {
            $qb->andWhere('t.status IN (:awaiting)')->setParameter('awaiting', TimeOffStatusEnum::pendingCases());
        } else {
            $qb->andWhere('t.status = :awaiting')->setParameter('awaiting', TimeOffStatusEnum::PENDING)
                ->andWhere('e.supervisor = :me OR (e.supervisor IS NULL AND d.manager = :me)');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Congés annuels de l'employé touchant l'année donnée (demandes en cours ou approuvées).
     *
     * @return list<TimeOff>
     */
    public function findAnnualLeaveForYear(int $employeeId, int $year, ?int $excludeId = null): array
    {
        $qb = $this->createQueryBuilder('t')
            ->andWhere('t.employee = :employee')->setParameter('employee', $employeeId)
            ->andWhere('t.type = :type')->setParameter('type', TimeOffTypeEnum::ANNUAL)
            ->andWhere('t.status IN (:statuses)')->setParameter('statuses', TimeOffStatusEnum::activeCases())
            ->andWhere('t.startDate <= :end AND t.endDate >= :start')
            ->setParameter('start', new \DateTimeImmutable($year.'-01-01'))
            ->setParameter('end', new \DateTimeImmutable($year.'-12-31'));

        if (null !== $excludeId) {
            $qb->andWhere('t.id != :excluded')->setParameter('excluded', $excludeId);
        }

        return $qb->getQuery()->getResult();
    }
}
