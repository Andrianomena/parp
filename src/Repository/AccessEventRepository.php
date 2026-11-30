<?php

namespace App\Repository;

use App\Entity\AccessEvent;
use App\Enum\AccessScanResultEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AccessEvent>
 */
class AccessEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccessEvent::class);
    }

    /**
     * @param 'all'|'open'|'history' $scope
     */
    public function search(
        string $scope,
        ?string $term,
        ?AccessScanResultEnum $result,
        ?\DateTimeImmutable $from,
        ?\DateTimeImmutable $to,
    ): QueryBuilder {
        $query = $this->createQueryBuilder('e')
            ->leftJoin('e.person', 'person')->addSelect('person')
            ->leftJoin('e.location', 'location')->addSelect('location')
            ->leftJoin('e.badge', 'badge')->addSelect('badge');
        $this->restrict($query, $scope, $term, $result, $from, $to);

        return $query->orderBy('e.scannedAt', 'DESC')->addOrderBy('e.id', 'DESC');
    }

    /**
     * @param 'all'|'open'|'history' $scope
     */
    public function countForScope(string $scope): int
    {
        $query = $this->createQueryBuilder('e')->select('COUNT(e.id)');
        $this->restrict($query, $scope, null, null, null, null);

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    /**
     * @param 'all'|'open'|'history' $scope
     */
    private function restrict(
        QueryBuilder $query,
        string $scope,
        ?string $term,
        ?AccessScanResultEnum $result,
        ?\DateTimeImmutable $from,
        ?\DateTimeImmutable $to,
    ): void {
        if ($scope === 'open') {
            $query->andWhere(
                '(e.reportRequired = true AND (e.report IS NULL OR e.report = :emptyReport))
                OR (e.scannedAt >= :openToday AND (e.fireDetected = true OR e.result != :openGranted))'
            )
                ->setParameter('emptyReport', '')
                ->setParameter('openToday', new \DateTimeImmutable('today'))
                ->setParameter('openGranted', AccessScanResultEnum::ACCESS_GRANTED);
        } elseif ($scope === 'history') {
            $query->andWhere('e.fireDetected = true OR e.reportRequired = true OR e.result != :historyGranted')
                ->setParameter('historyGranted', AccessScanResultEnum::ACCESS_GRANTED);
        }

        $term = trim((string) $term);
        if ($term !== '') {
            $query->andWhere(
                'e.scannedBadgeCode LIKE :term
                OR person.lastName LIKE :term
                OR person.firstName LIKE :term
                OR location.name LIKE :term'
            )->setParameter('term', '%'.addcslashes($term, '%_').'%');
        }

        if ($result !== null) {
            $query->andWhere('e.result = :result')->setParameter('result', $result);
        }
        if ($from !== null) {
            $query->andWhere('e.scannedAt >= :from')->setParameter('from', $from->setTime(0, 0));
        }
        if ($to !== null) {
            $query->andWhere('e.scannedAt < :toExclusive')
                ->setParameter('toExclusive', $to->setTime(0, 0)->modify('+1 day'));
        }
    }

    //    /**
    //     * @return AccessEvent[] Returns an array of AccessEvent objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('a')
    //            ->andWhere('a.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('a.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?AccessEvent
    //    {
    //        return $this->createQueryBuilder('a')
    //            ->andWhere('a.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
