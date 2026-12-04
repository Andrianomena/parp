<?php

namespace App\Repository;

use App\Entity\Consultation;
use App\Entity\Disease;
use App\Entity\Doctor;
use App\Entity\Person;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Consultation>
 */
class ConsultationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consultation::class);
    }

    /** @return Consultation[] */
    public function findByPatient(Person $patient): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.doctor', 'd')->addSelect('d')
            ->leftJoin('d.employee', 'de')->addSelect('de')
            ->leftJoin('de.person', 'dp')->addSelect('dp')
            ->andWhere('c.patient = :patient')
            ->andWhere('c.active = true')
            ->setParameter('patient', $patient)
            ->orderBy('c.consultedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Consultations de plusieurs personnes (historique de la famille), les plus récentes d'abord.
     *
     * @param Person[] $patients
     *
     * @return Consultation[]
     */
    public function findByPatients(array $patients, int $limit = 30): array
    {
        if ($patients === []) {
            return [];
        }

        return $this->createQueryBuilder('c')
            ->innerJoin('c.patient', 'p')->addSelect('p')
            ->leftJoin('c.doctor', 'd')->addSelect('d')
            ->leftJoin('d.employee', 'de')->addSelect('de')
            ->leftJoin('de.person', 'dp')->addSelect('dp')
            ->andWhere('c.patient IN (:patients)')
            ->andWhere('c.active = true')
            ->setParameter('patients', $patients)
            ->orderBy('c.consultedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /** @return Consultation[] */
    public function findRecent(int $limit = 5, ?Doctor $doctor = null): array
    {
        return $this->createFilteredQueryBuilder(['doctor' => $doctor])
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countSince(\DateTimeImmutable $since, ?Doctor $doctor = null): int
    {
        $qb = $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.active = true')
            ->andWhere('c.consultedAt >= :since')
            ->setParameter('since', $since);

        if ($doctor !== null) {
            $qb->andWhere('c.doctor = :doctor')->setParameter('doctor', $doctor);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Requête partagée par la liste (filtres multi-critères) et le tableau de bord.
     *
     * @param array{q?: string, doctor?: ?Doctor, disease?: ?Disease, from?: ?\DateTimeImmutable, to?: ?\DateTimeImmutable} $filters
     */
    public function createFilteredQueryBuilder(array $filters = []): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c')
            ->innerJoin('c.patient', 'p')->addSelect('p')
            ->leftJoin('c.doctor', 'd')->addSelect('d')
            ->leftJoin('d.employee', 'de')->addSelect('de')
            ->leftJoin('de.person', 'dp')->addSelect('dp')
            ->andWhere('c.active = true');

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $qb->andWhere('(LOWER(p.lastName) LIKE :q OR LOWER(p.firstName) LIKE :q OR LOWER(p.identityDocumentNumber) LIKE :q)')
                ->setParameter('q', '%' . mb_strtolower($q) . '%');
        }

        if (($filters['doctor'] ?? null) instanceof Doctor) {
            $qb->andWhere('c.doctor = :doctor')->setParameter('doctor', $filters['doctor']);
        }

        if (($filters['disease'] ?? null) instanceof Disease) {
            $qb->andWhere(':disease MEMBER OF c.diseases')->setParameter('disease', $filters['disease']);
        }

        if (($filters['from'] ?? null) instanceof \DateTimeImmutable) {
            $qb->andWhere('c.consultedAt >= :from')->setParameter('from', $filters['from']->setTime(0, 0));
        }

        if (($filters['to'] ?? null) instanceof \DateTimeImmutable) {
            $qb->andWhere('c.consultedAt < :toEnd')->setParameter('toEnd', $filters['to']->setTime(0, 0)->modify('+1 day'));
        }

        return $qb->orderBy('c.consultedAt', 'DESC');
    }
}
