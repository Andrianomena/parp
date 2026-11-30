<?php

namespace App\Repository;

use App\Entity\Employee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\QueryBuilder;

/**
 * @extends ServiceEntityRepository<Employee>
 */
class EmployeeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Employee::class);
    }

    /**
     * Équipe d'un employé : ses subordonnés directs, ou à défaut les membres du département qu'il dirige.
     *
     * @return list<Employee>
     */
    public function findTeamOf(Employee $me): array
    {
        return $this->createQueryBuilder('e')
            ->join('e.person', 'p')->addSelect('p')
            ->leftJoin('e.department', 'd')->addSelect('d')
            ->andWhere('e != :me')
            ->andWhere('e.supervisor = :me OR (e.supervisor IS NULL AND d.manager = :me)')
            ->setParameter('me', $me)
            ->orderBy('p.lastName', 'ASC')
            ->addOrderBy('p.firstName', 'ASC')
            ->getQuery()->getResult();
    }

    public function searchQueryBuilder(string $search = ''): QueryBuilder
    {
        $qb = $this->createQueryBuilder('e')
            ->leftJoin('e.person', 'p')
            ->addSelect('p')
            ->leftJoin('e.department', 'd')
            ->addSelect('d')
            ->orderBy('e.id', 'DESC');

        $search = trim($search);
        if ('' !== $search) {
            $qb->andWhere(
                "LOWER(p.firstName) LIKE :search
                OR LOWER(p.lastName) LIKE :search
                OR LOWER(CONCAT(p.lastName, ' ', p.firstName)) LIKE :search
                OR LOWER(CONCAT(p.firstName, ' ', p.lastName)) LIKE :search
                OR LOWER(e.email) LIKE :search
                OR LOWER(e.code) LIKE :search
                OR LOWER(e.position) LIKE :search
                OR LOWER(d.name) LIKE :search"
            )->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        return $qb;
    }

    public function findOneByIdentityDocumentNumber(
        string $identityDocumentNumber
    ): ?Employee {
        return $this->createQueryBuilder('e')
            ->innerJoin('e.person', 'p')
            ->andWhere('p.identityDocumentNumber = :cin')
            ->setParameter('cin', $identityDocumentNumber)
            ->getQuery()
            ->getOneOrNullResult();
    }

    //    /**
    //     * @return Employee[] Returns an array of Employee objects
    //     */
    //    public function findByExampleField($value): array
    //    {
    //        return $this->createQueryBuilder('e')
    //            ->andWhere('e.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->orderBy('e.id', 'ASC')
    //            ->setMaxResults(10)
    //            ->getQuery()
    //            ->getResult()
    //        ;
    //    }

    //    public function findOneBySomeField($value): ?Employee
    //    {
    //        return $this->createQueryBuilder('e')
    //            ->andWhere('e.exampleField = :val')
    //            ->setParameter('val', $value)
    //            ->getQuery()
    //            ->getOneOrNullResult()
    //        ;
    //    }
}
