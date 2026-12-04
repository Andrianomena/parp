<?php

namespace App\Repository;

use App\Entity\MedicalHistory;
use App\Entity\Person;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MedicalHistory>
 */
class MedicalHistoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MedicalHistory::class);
    }

    /** @return MedicalHistory[] */
    public function findActiveByPerson(Person $person): array
    {
        return $this->createQueryBuilder('h')
            ->andWhere('h.person = :person')
            ->andWhere('h.active = true')
            ->setParameter('person', $person)
            ->orderBy('h.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
