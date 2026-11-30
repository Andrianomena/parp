<?php

namespace App\Controller\ReceptionService;

use App\Repository\AccessEventRepository;
use App\Repository\BadgeAssignmentRepository;
use App\Repository\VisitRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_RECEPTION_SERVICE_VIEW')]
#[Route('/reception-service', name: 'reception_service_')]
final class ReceptionServiceController extends AbstractController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(
        VisitRepository $visitRepository,
        BadgeAssignmentRepository $badgeAssignmentRepository,
        AccessEventRepository $accessEventRepository,
    ): Response
    {
        $startOfDay = new \DateTimeImmutable('today');
        $endOfDay = $startOfDay->modify('+1 day');

        $visitsToday = $visitRepository->createQueryBuilder('v')
            ->andWhere('v.scheduledAt >= :start')
            ->andWhere('v.scheduledAt < :end')
            ->setParameter('start', $startOfDay)
            ->setParameter('end', $endOfDay)
            ->orderBy('v.scheduledAt', 'ASC')
            ->getQuery()
            ->getResult();

        $visitorsPresent = $visitRepository->createQueryBuilder('v')
            ->select('COUNT(v.id)')
            ->andWhere('v.status IN (:statuses)')
            ->setParameter('statuses', ['checked_in', 'in_progress'])
            ->getQuery()
            ->getSingleScalarResult();

        $assignedBadges = $badgeAssignmentRepository->createQueryBuilder('ba')
            ->select('COUNT(ba.id)')
            ->andWhere('ba.status = :status')
            ->setParameter('status', 'assigned')
            ->getQuery()
            ->getSingleScalarResult();

        $deniedAccessToday = $accessEventRepository->createQueryBuilder('ae')
            ->select('COUNT(ae.id)')
            ->andWhere('ae.scannedAt >= :start')
            ->andWhere('ae.scannedAt < :end')
            ->andWhere('ae.result = :result')
            ->setParameter('start', $startOfDay)
            ->setParameter('end', $endOfDay)
            ->setParameter('result', 'access_denied')
            ->getQuery()
            ->getSingleScalarResult();

        $fireAlertsToday = $accessEventRepository->createQueryBuilder('ae')
            ->select('COUNT(ae.id)')
            ->andWhere('ae.scannedAt >= :start')
            ->andWhere('ae.scannedAt < :end')
            ->andWhere('ae.fireDetected = :fire')
            ->setParameter('start', $startOfDay)
            ->setParameter('end', $endOfDay)
            ->setParameter('fire', true)
            ->getQuery()
            ->getSingleScalarResult();

        $recentAccessEvents = $accessEventRepository->createQueryBuilder('ae')
            ->leftJoin('ae.person', 'p')
            ->addSelect('p')
            ->orderBy('ae.scannedAt', 'DESC')
            ->setMaxResults(8)
            ->getQuery()
            ->getResult();

        return $this->render('reception_service/index.html.twig', [
            'stats' => [
                'audiences_today' => count($visitsToday),
                'visitors_present' => (int) $visitorsPresent,
                'assigned_badges' => (int) $assignedBadges,
                'denied_access_today' => (int) $deniedAccessToday,
                'fire_alerts_today' => (int) $fireAlertsToday,
            ],
            'visitsToday' => $visitsToday,
            'recentAccessEvents' => $recentAccessEvents,
        ]);
    }
}
