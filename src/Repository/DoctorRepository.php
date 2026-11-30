<?php

namespace App\Repository;

use App\Entity\Doctor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Doctor>
 */
class DoctorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Doctor::class);
    }

    /** @return Doctor[] */
    public function findActive(): array
    {
        return $this->createQueryBuilder('d')
            ->innerJoin('d.employee', 'e')->addSelect('e')
            ->innerJoin('e.person', 'p')->addSelect('p')
            ->andWhere('d.active = true')
            ->orderBy('p.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }
}