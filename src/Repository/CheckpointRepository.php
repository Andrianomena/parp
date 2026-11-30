<?php

namespace App\Repository;

use App\Entity\Checkpoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Checkpoint>
 */
class CheckpointRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Checkpoint::class);
    }

    public function openAccessPointsQuery(?string $term): QueryBuilder
    {
        $query = $this->createQueryBuilder('c')
            ->andWhere('c.status = :open')
            ->setParameter('open', true)
            ->orderBy('c.name', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        $term = trim((string) $term);
        if ($term !== '') {
            $query->andWhere('c.name LIKE :term OR c.location LIKE :term OR c.description LIKE :term')
                ->setParameter('term', '%'.addcslashes($term, '%_').'%');
        }

        return $query;
    }

    //    /**
    //     * @return Checkpoint[] Returns an array of Checkpoint objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('c.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Checkpoint
    //    {
    //        return $this->createQueryBuilder('c')
    //            ->andWhere('c.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
