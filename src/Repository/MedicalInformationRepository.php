<?php

namespace App\Repository;

use App\Entity\MedicalInformation;
use App\Entity\Person;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MedicalInformation>
 */
class MedicalInformationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MedicalInformation::class);
    }

    /** @return MedicalInformation[] */
    public function findByPerson(Person $person): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.person = :person')
            ->setParameter('person', $person)
            ->orderBy('m.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
