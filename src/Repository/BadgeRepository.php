<?php

namespace App\Repository;

use App\Entity\Badge;
use App\Enum\BadgeStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Badge>
 */
class BadgeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Badge::class);
    }

    public function withdrawnQuery(?string $term): QueryBuilder
    {
        $query = $this->createQueryBuilder('b')
            ->andWhere('b.status IN (:statuses)')
            ->setParameter('statuses', [
                BadgeStatusEnum::INACTIVE,
                BadgeStatusEnum::LOST,
                BadgeStatusEnum::MAINTENANCE,
                BadgeStatusEnum::OUT_OF_SERVICE,
            ])
            ->orderBy('b.id', 'DESC');

        $term = trim((string) $term);
        if ($term !== '') {
            $query->andWhere('b.code LIKE :term OR b.physicalNumber LIKE :term OR b.notes LIKE :term')
                ->setParameter('term', '%'.addcslashes($term, '%_').'%');
        }

        return $query;
    }

    //    /**
    //     * @return Badge[] Returns an array of Badge objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('b.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Badge
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
