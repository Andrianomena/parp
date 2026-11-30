<?php

namespace App\Repository;

use App\Entity\BadgeAssignment;
use App\Enum\BadgeAssignmentStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BadgeAssignment>
 */
class BadgeAssignmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BadgeAssignment::class);
    }

    public function search(?string $term, ?BadgeAssignmentStatusEnum $status): QueryBuilder
    {
        $query = $this->createQueryBuilder('a')
            ->leftJoin('a.badge', 'badge')->addSelect('badge')
            ->leftJoin('a.person', 'person')->addSelect('person')
            ->leftJoin('a.visit', 'visit')->addSelect('visit')
            ->orderBy('a.assignedAt', 'DESC')
            ->addOrderBy('a.id', 'DESC');

        $term = trim((string) $term);
        if ($term !== '') {
            $query->andWhere(
                'badge.code LIKE :term
                OR badge.physicalNumber LIKE :term
                OR person.lastName LIKE :term
                OR person.firstName LIKE :term
                OR visit.reference LIKE :term'
            )->setParameter('term', '%'.addcslashes($term, '%_').'%');
        }
        if ($status !== null) {
            $query->andWhere('a.status = :status')->setParameter('status', $status);
        }

        return $query;
    }

    //    /**
    //     * @return BadgeAssignment[] Returns an array of BadgeAssignment objects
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

    //    public function findOneBySomeField($value): ?BadgeAssignment
    //    {
    //        return $this->createQueryBuilder('b')
    //            ->andWhere('b.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
