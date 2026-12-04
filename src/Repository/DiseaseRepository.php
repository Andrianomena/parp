<?php

namespace App\Repository;

use App\Entity\Disease;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Disease>
 */
class DiseaseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Disease::class);
    }

    /** @return Disease[] */
    public function findActive(): array
    {
        return $this->createQueryBuilder('d')
            ->andWhere('d.active = true')
            ->orderBy('d.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
