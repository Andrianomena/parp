<?php

namespace App\Service\Reception;

use App\Entity\Badge;
use App\Entity\BadgeAssignment;
use App\Entity\Employee;
use App\Entity\VisitParticipant;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Enum\BadgeStatusEnum;
use App\Enum\VisitStatusEnum;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final class VisitPresence
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function arrive(VisitParticipant $participant, Badge $badge, Employee $actor): void
    {
        $this->em->wrapInTransaction(function () use ($participant, $badge, $actor): void {
            $visit = $participant->getVisit();
            $this->em->refresh($visit, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($participant, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($badge, LockMode::PESSIMISTIC_WRITE);
            if (!in_array($visit->getStatus(), [VisitStatusEnum::SCHEDULED, VisitStatusEnum::POSTPONED, VisitStatusEnum::CHECKED_IN, VisitStatusEnum::IN_PROGRESS], true)) {
                throw new \DomainException('Cette visite ne permet plus d’enregistrer une arrivée.');
            }
            if ($participant->getCheckedInAt() !== null || $participant->getBadgeAssignment() !== null) {
                throw new \DomainException('Cette arrivée a déjà été enregistrée.');
            }
            $knownArrivals = $this->em->getRepository(VisitParticipant::class)->createQueryBuilder('p')
                ->select('COUNT(p.id)')->andWhere('p.visit = :visit')->andWhere('p.checkedInAt IS NOT NULL')
                ->setParameter('visit', $visit)->getQuery()->getSingleScalarResult();
            if ($visit->getCheckedInAt() !== null && (int) $knownArrivals === 0) {
                throw new \DomainException('La visite présente une arrivée historique non associée à un participant ; une vérification administrative est nécessaire.');
            }
            if ($badge->getStatus() !== BadgeStatusEnum::AVAILABLE || $this->em->getRepository(BadgeAssignment::class)->count(['badge' => $badge, 'status' => BadgeAssignmentStatusEnum::ASSIGNED]) > 0) {
                throw new \DomainException('Ce badge n’est plus disponible.');
            }
            $now = new \DateTimeImmutable();
            $assignment = (new BadgeAssignment())->setBadge($badge)->setPerson($participant->getPerson())
                ->setVisit($visit)->setAssignedBy($actor)->setAssignedAt($now)->setCreatedAt($now);
            $this->em->persist($assignment);
            $participant->checkIn($assignment, $now);
            $badge->setStatus(BadgeStatusEnum::ASSIGNED)->setUpdatedAt($now);
            $visit->setCheckedInAt($visit->getCheckedInAt() ?? $now)->setStatus(VisitStatusEnum::CHECKED_IN)->setUpdatedAt($now);
        });
    }

    public function depart(VisitParticipant $participant, Employee $actor, bool $lost, ?string $reason): void
    {
        if ($lost && trim((string) $reason) === '') {
            throw new \DomainException('Un motif est obligatoire pour déclarer le badge perdu.');
        }
        $this->em->wrapInTransaction(function () use ($participant, $actor, $lost, $reason): void {
            $visit = $participant->getVisit();
            $this->em->refresh($visit, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($participant, LockMode::PESSIMISTIC_WRITE);
            $assignment = $participant->getBadgeAssignment();
            if (!$participant->getCheckedInAt() || $participant->getCheckedOutAt() || !$assignment
                || !in_array($visit->getStatus(), [VisitStatusEnum::CHECKED_IN, VisitStatusEnum::IN_PROGRESS], true)) {
                throw new \DomainException('Ce départ ne peut pas être enregistré.');
            }
            $this->em->refresh($assignment, LockMode::PESSIMISTIC_WRITE);
            $badge = $assignment->getBadge();
            if (!$badge) {
                throw new \DomainException('Le badge associé est introuvable.');
            }
            $this->em->refresh($badge, LockMode::PESSIMISTIC_WRITE);
            if ($assignment->getStatus() !== BadgeAssignmentStatusEnum::ASSIGNED || $badge->getStatus() !== BadgeStatusEnum::ASSIGNED) {
                throw new \DomainException('L’état du badge ou de son attribution a changé. Vérifiez avec la sécurité.');
            }
            $now = new \DateTimeImmutable();
            $assignment->setStatus($lost ? BadgeAssignmentStatusEnum::LOST : BadgeAssignmentStatusEnum::RETURNED)
                ->setReceivedBy($actor)->setUpdatedAt($now);
            if ($lost) {
                $assignment->setLostAt($now)->setLossReason(trim((string) $reason));
            } else {
                $assignment->setReturnedAt($now);
            }
            $badge->setStatus($lost ? BadgeStatusEnum::LOST : BadgeStatusEnum::AVAILABLE)->setUpdatedAt($now);
            $participant->checkOut($actor, $now);
            $this->em->flush();
            $remaining = $this->em->getRepository(VisitParticipant::class)->createQueryBuilder('p')
                ->select('COUNT(p.id)')->andWhere('p.visit = :visit')->andWhere('p.checkedInAt IS NOT NULL')->andWhere('p.checkedOutAt IS NULL')
                ->setParameter('visit', $visit)->getQuery()->getSingleScalarResult();
            if ((int) $remaining === 0) {
                $visit->setStatus(VisitStatusEnum::COMPLETED)->setCheckedOutAt($now)->setUpdatedAt($now);
            }
        });
    }
}
