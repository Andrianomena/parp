<?php

namespace App\Controller\Gas;

use App\Entity\AccessEvent;
use App\Entity\Badge;
use App\Entity\BadgeAssignment;
use App\Enum\AccessScanResultEnum;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Enum\BadgeStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/gas', name: 'gas_')]
final class GasController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(
        EntityManagerInterface $entityManager
    ): Response
    {
        $badgeRepository = $entityManager->getRepository(Badge::class);
        $assignmentRepository = $entityManager->getRepository(BadgeAssignment::class);
        $eventRepository = $entityManager->getRepository(AccessEvent::class);

        // Bornes de la journée : [minuit, minuit du lendemain[
        $today = new \DateTimeImmutable('today');
        $tomorrow = $today->modify('+1 day');

        /*
         * Événements d'accès enregistrés aujourd'hui.
         */
        $authorizedToday = $eventRepository->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.scannedAt >= :today')
            ->andWhere('e.scannedAt < :tomorrow')
            ->andWhere('e.result = :result')
            ->setParameter('today', $today)
            ->setParameter('tomorrow', $tomorrow)
            ->setParameter('result', AccessScanResultEnum::ACCESS_GRANTED)
            ->getQuery()
            ->getSingleScalarResult();

        $deniedToday = $eventRepository->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.scannedAt >= :today')
            ->andWhere('e.scannedAt < :tomorrow')
            ->andWhere('e.result = :result')
            ->setParameter('today', $today)
            ->setParameter('tomorrow', $tomorrow)
            ->setParameter('result', AccessScanResultEnum::ACCESS_DENIED)
            ->getQuery()
            ->getSingleScalarResult();

        $fireAlertsToday = $eventRepository->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.scannedAt >= :today')
            ->andWhere('e.scannedAt < :tomorrow')
            ->andWhere('e.fireDetected = :detected')
            ->setParameter('today', $today)
            ->setParameter('tomorrow', $tomorrow)
            ->setParameter('detected', true)
            ->getQuery()
            ->getSingleScalarResult();

        /*
         * État du parc de badges.
         */
        $totalBadges = $badgeRepository->count([]);

        $availableBadges = $badgeRepository->count([
            'status' => BadgeStatusEnum::AVAILABLE,
        ]);

        $lostBadges = $badgeRepository->count([
            'status' => BadgeStatusEnum::LOST,
        ]);

        $outOfServiceBadges = $badgeRepository->count([
            'status' => BadgeStatusEnum::OUT_OF_SERVICE,
        ]);

        /*
         * Attributions de badges toujours actives.
         */
        $assignedBadges = $assignmentRepository->count([
            'status' => BadgeAssignmentStatusEnum::ASSIGNED,
        ]);

        /*
         * Derniers contrôles d'accès.
         */
        $recentAccessEvents = $eventRepository->createQueryBuilder('e')
            ->orderBy('e.scannedAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();

        /*
         * Événements nécessitant une attention particulière :
         * accès refusés, incendies signalés ou rapport requis.
         */
        $securityAlerts = $eventRepository->createQueryBuilder('e')
            ->where(
                'e.fireDetected = :fireDetected
                OR e.result = :denied
                OR e.reportRequired = :reportRequired'
            )
            ->setParameter('fireDetected', true)
            ->setParameter('denied', AccessScanResultEnum::ACCESS_DENIED)
            ->setParameter('reportRequired', true)
            ->orderBy('e.scannedAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setMaxResults(8)
            ->getQuery()
            ->getResult();

        return $this->render('gas/index.html.twig', [
            'stats' => [
                'authorized_today' => (int) $authorizedToday,
                'denied_today' => (int) $deniedToday,
                'assigned_badges' => $assignedBadges,
                'fire_alerts_today' => (int) $fireAlertsToday,
                'total_badges' => $totalBadges,
                'available_badges' => $availableBadges,
                'lost_badges' => $lostBadges,
                'out_of_service_badges' => $outOfServiceBadges,
            ],
            'recentAccessEvents' => $recentAccessEvents,
            'securityAlerts' => $securityAlerts,
        ]);
    }
}
