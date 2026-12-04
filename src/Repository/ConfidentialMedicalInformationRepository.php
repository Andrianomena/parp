<?php

namespace App\Repository;

use App\Entity\ConfidentialMedicalInformation;
use App\Entity\Person;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ConfidentialMedicalInformation>
 */
class ConfidentialMedicalInformationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConfidentialMedicalInformation::class);
    }

    /** @return ConfidentialMedicalInformation[] */
    public function findByPerson(Person $person): array
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.person = :person')
            ->setParameter('person', $person)
            ->orderBy('c.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
