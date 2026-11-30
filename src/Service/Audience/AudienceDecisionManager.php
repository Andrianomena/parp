<?php

namespace App\Service\Audience;

use App\Entity\AudienceDecision;
use App\Entity\AudienceNotification;
use App\Entity\Employee;
use App\Entity\Visit;
use App\Entity\VisitParticipant;
use App\Enum\VisitStatusEnum;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class AudienceDecisionManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AudienceAuthorization $authorization,
        private readonly AudienceDirectoryRegistrar $directory,
    ) {
    }

    public function choices(string $status): array
    {
        return match ($status) {
            'draft', 'submitted' => ['Accepter' => 'accepted', 'Refuser' => 'rejected', 'Reporter' => 'postponed', 'Annuler' => 'cancelled'],
            'accepted', 'postponed' => ['Reporter' => 'postponed', 'Annuler' => 'cancelled'],
            default => [],
        };
    }

    public function decide(AudienceNotification $notification, Employee $actor, string $action, ?\DateTimeImmutable $date, ?string $reason, string $expectedStatus, ?int $expectedDecisionId): AudienceDecision
    {
        return $this->em->wrapInTransaction(function () use ($notification, $actor, $action, $date, $reason, $expectedStatus, $expectedDecisionId): AudienceDecision {
            $request = $notification->getAudienceRequest();
            $this->em->refresh($request, LockMode::PESSIMISTIC_WRITE);
            if (!$this->authorization->canAccess($notification, $actor)) {
                throw new AccessDeniedException();
            }
            $latest = $this->em->getRepository(AudienceDecision::class)->findOneBy(['audienceRequest' => $request], ['id' => 'DESC']);
            if ($request->getStatus() !== $expectedStatus || $latest?->getId() !== $expectedDecisionId
                || !in_array($action, $this->choices($request->getStatus()), true)) {
                throw new \DomainException('La demande a changé. Rechargez la page avant de prendre une décision.');
            }
            if (in_array($action, ['accepted', 'postponed'], true) && (!$date || $date <= new \DateTimeImmutable())) {
                throw new \DomainException('Indiquez une date et une heure futures.');
            }
            $visits = $this->em->getRepository(Visit::class)->findBy(['audienceRequest' => $request]);
            if (count($visits) > 1) {
                throw new \DomainException('Plusieurs visites sont déjà liées à cette demande. Contactez un administrateur.');
            }
            $visit = $visits[0] ?? null;
            if ($visit) {
                $this->em->refresh($visit, LockMode::PESSIMISTIC_WRITE);
            }
            if ($visit && !in_array($visit->getStatus(), [VisitStatusEnum::SCHEDULED, VisitStatusEnum::POSTPONED], true)) {
                throw new \DomainException('Cette visite ne peut plus être modifiée depuis la demande.');
            }
            if ($visit && $action === 'rejected') {
                throw new \DomainException('Une visite est déjà liée à cette demande ; vérifiez son état avant de poursuivre.');
            }
            $now = new \DateTimeImmutable();
            if (in_array($action, ['accepted', 'postponed'], true)) {
                $this->directory->register($request);
                if (!$visit) {
                    $visit = (new Visit())->setReference('VIS-'.strtoupper(bin2hex(random_bytes(12))))
                        ->setAudienceRequest($request)->setSubject($request->getSubject())
                        ->setDescription($request->getDescription())->setCreatedAt($now);
                    $this->em->persist($visit);
                }
                $visit->setScheduledAt($date)->setStatus($action === 'accepted' ? VisitStatusEnum::SCHEDULED : VisitStatusEnum::POSTPONED)->setUpdatedAt($now);
                $request->setScheduledAt($date);
                $person = $request->getRequester();
                $alreadyPresent = $person && $visit->getId()
                    && $this->em->getRepository(VisitParticipant::class)->findOneBy(['visit' => $visit, 'person' => $person]);
                if ($person && !$alreadyPresent) {
                    $firstName = trim((string) ($request->getRequesterFirstName() ?: $person->getFirstName()));
                    $this->em->persist(new VisitParticipant($visit, $person, $firstName !== '' ? mb_substr($firstName, 0, 60) : '—', $actor));
                }
            } elseif ($visit && $action === 'cancelled') {
                $visit->setStatus(VisitStatusEnum::CANCELLED)->setCancellationReason($reason)->setUpdatedAt($now);
            }
            if (!in_array($action, ['accepted', 'postponed'], true)) {
                $date = null;
            }
            if ($latest && in_array($latest->getEmailStatus(), ['pending', 'failed'], true)) {
                $latest->setEmailStatus('superseded');
            }
            $request->setStatus($action)->setDecision($action)->setDecisionAt($now)->setDecisionReason($reason)
                ->setCancelledAt($action === 'cancelled' ? $now : null)
                ->setCancellationReason($action === 'cancelled' ? $reason : null)
                ->setRejectionReason($action === 'rejected' ? $reason : null)
                ->setUpdatedAt($now);
            $decision = new AudienceDecision($request, $actor, $action, $date, $reason);
            $this->em->persist($decision);

            return $decision;
        });
    }
}
