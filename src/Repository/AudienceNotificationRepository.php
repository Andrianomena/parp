<?php

namespace App\Repository;

use App\Entity\AudienceNotification;
use App\Entity\Employee;
use App\Enum\AudienceRecipientTypeEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AudienceNotification>
 */
class AudienceNotificationRepository extends ServiceEntityRepository
{
    /** Statuts d'une demande qui attend encore une décision. */
    public const PENDING_STATUSES = ['draft', 'submitted'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AudienceNotification::class);
    }

    /**
     * Notifications adressées à l'employé et qu'il peut encore consulter : il doit
     * toujours être le décisionnaire du VIP, ou le responsable ou le secrétaire du
     * département destinataire (un changement de titulaire retire l'accès).
     */
    public function visibleTo(Employee $employee): QueryBuilder
    {
        return $this->createQueryBuilder('n')
            ->join('n.audienceRequest', 'a')->addSelect('a')
            ->leftJoin('a.recipientDepartment', 'd')
            ->leftJoin('a.recipientVip', 'v')
            ->andWhere('n.recipient = :user')
            ->andWhere('(a.recipientType = :department AND (d.manager = :user OR d.secretary = :user)) OR (a.recipientType = :vip AND v.audienceDecisionMaker = :user)')
            ->setParameter('user', $employee)
            ->setParameter('department', AudienceRecipientTypeEnum::DEPARTMENT)
            ->setParameter('vip', AudienceRecipientTypeEnum::VIP);
    }

    /** Nombre de notifications non lues, affiché sur la cloche. */
    public function countUnread(Employee $employee): int
    {
        return (int) $this->visibleTo($employee)
            ->select('COUNT(n.id)')
            ->andWhere('n.readAt IS NULL')
            ->getQuery()->getSingleScalarResult();
    }
}
