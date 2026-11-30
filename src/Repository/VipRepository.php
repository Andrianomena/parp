<?php

namespace App\Repository;

use App\Entity\AudienceRequest;
use App\Entity\Vip;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Vip>
 */
class VipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Vip::class);
    }

    /**
     * Liste d'administration, avec le décisionnaire.
     *
     * @param bool|null $active null pour tous, true / false pour filtrer
     */
    public function orderedWithDecisionMaker(?bool $active = null): QueryBuilder
    {
        $query = $this->createQueryBuilder('v')
            ->leftJoin('v.audienceDecisionMaker', 'e')->addSelect('e')
            ->leftJoin('e.person', 'p')->addSelect('p')
            ->orderBy('v.name', 'ASC')->addOrderBy('v.id', 'ASC');
        if ($active !== null) {
            $query->andWhere('v.active = :active')->setParameter('active', $active);
        }

        return $query;
    }

    /**
     * VIP proposés dans les formulaires de demande d'audience : actifs et nommés.
     * Sert aussi de query_builder aux champs de sélection.
     */
    public function selectableForAudience(?QueryBuilder $query = null): QueryBuilder
    {
        return ($query ?? $this->createQueryBuilder('v'))
            ->andWhere('v.active = true')
            ->andWhere("v.name IS NOT NULL AND v.name != ''")
            ->orderBy('v.name', 'ASC');
    }

    /** Nombre de demandes d'audience adressées à ce VIP (bloque la suppression). */
    public function countAudienceRequests(Vip $vip): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(a.id)')->from(AudienceRequest::class, 'a')
            ->andWhere('a.recipientVip = :vip')->setParameter('vip', $vip)
            ->getQuery()->getSingleScalarResult();
    }
}
