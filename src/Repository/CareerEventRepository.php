<?php

namespace App\Repository;

use App\Entity\CareerEvent;
use App\Enum\CareerEventTypeEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CareerEvent>
 */
class CareerEventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CareerEvent::class);
    }

    public function searchQueryBuilder(string $search = '', ?CareerEventTypeEnum $type = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('c')
            ->join('c.employee', 'e')->addSelect('e')
            ->join('e.person', 'p')->addSelect('p')
            ->leftJoin('c.fromDepartment', 'fd')->addSelect('fd')
            ->leftJoin('c.toDepartment', 'td')->addSelect('td')
            ->orderBy('c.effectiveDate', 'DESC')
            ->addOrderBy('c.id', 'DESC');

        $search = trim($search);
        if ('' !== $search) {
            $qb->andWhere("LOWER(CONCAT(p.lastName, ' ', p.firstName)) LIKE :search OR LOWER(CONCAT(p.firstName, ' ', p.lastName)) LIKE :search OR LOWER(e.code) LIKE :search OR LOWER(c.toPosition) LIKE :search")
                ->setParameter('search', '%'.addcslashes(mb_strtolower($search), '%_\\').'%');
        }

        if (null !== $type) {
            $qb->andWhere('c.type = :type')->setParameter('type', $type);
        }

        return $qb;
    }
}
