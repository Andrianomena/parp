<?php

namespace App\Controller\Gas;

use App\Enum\AccessScanResultEnum;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Enum\BadgeStatusEnum;
use App\Repository\AccessEventRepository;
use App\Repository\BadgeAssignmentRepository;
use App\Repository\BadgeRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GAS_VIEW')]
#[Route('/gas')]
final class AccessEventController extends AbstractController
{
    #[Route('/entries-exits', name: 'gas_access_today', methods: ['GET'])]
    public function today(Request $request, AccessEventRepository $events, PaginatorInterface $paginator): Response
    {
        $today = new \DateTimeImmutable('today');

        return $this->events(
            $request,
            $events,
            $paginator,
            'all',
            'Entrées et sorties',
            'Contrôles enregistrés aujourd’hui. Le scan ne précise pas s’il s’agit d’une entrée ou d’une sortie.',
            'Aucun contrôle enregistré aujourd’hui.',
            $today,
            $today,
        );
    }

    #[Route('/log', name: 'gas_access_journal', methods: ['GET'])]
    public function journal(Request $request, AccessEventRepository $events, PaginatorInterface $paginator): Response
    {
        return $this->events(
            $request,
            $events,
            $paginator,
            'all',
            'Journal des accès',
            'Historique des contrôles d’accès.',
            'Aucun contrôle enregistré.',
        );
    }

    #[Route('/search', name: 'gas_access_search', methods: ['GET'])]
    public function search(Request $request, AccessEventRepository $events, PaginatorInterface $paginator): Response
    {
        return $this->events(
            $request,
            $events,
            $paginator,
            'all',
            'Recherche d’événements',
            'Filtrer les contrôles par badge, personne, point d’accès, résultat ou date.',
            'Aucun contrôle ne correspond à ces critères.',
        );
    }

    #[Route('/incidents', name: 'gas_access_incidents', methods: ['GET'])]
    public function incidents(Request $request, AccessEventRepository $events, PaginatorInterface $paginator): Response
    {
        return $this->events(
            $request,
            $events,
            $paginator,
            'open',
            'Incidents de sécurité',
            'Rapports encore attendus, et anomalies du jour : incendie ou accès non autorisé.',
            'Aucun incident à traiter.',
        );
    }

    #[Route('/incidents/history', name: 'gas_access_incident_history', methods: ['GET'])]
    public function history(Request $request, AccessEventRepository $events, PaginatorInterface $paginator): Response
    {
        return $this->events(
            $request,
            $events,
            $paginator,
            'history',
            'Historique des incidents',
            'Accès refusés, badges anormaux, incendies signalés et rapports demandés.',
            'Aucun incident enregistré.',
        );
    }

    #[Route('/reports', name: 'gas_access_report', methods: ['GET'])]
    public function report(
        AccessEventRepository $events,
        BadgeRepository $badges,
        BadgeAssignmentRepository $assignments,
    ): Response {
        $today = new \DateTimeImmutable('today');
        $tomorrow = $today->modify('+1 day');
        $countToday = static function (AccessEventRepository $events, \DateTimeImmutable $today, \DateTimeImmutable $tomorrow, ?AccessScanResultEnum $result = null, bool $fire = false): int {
            $query = $events->createQueryBuilder('e')
                ->select('COUNT(e.id)')
                ->where('e.scannedAt >= :today')
                ->andWhere('e.scannedAt < :tomorrow')
                ->setParameter('today', $today)
                ->setParameter('tomorrow', $tomorrow);
            if ($fire) {
                $query->andWhere('e.fireDetected = true');
            }
            if ($result !== null) {
                $query->andWhere('e.result = :result')->setParameter('result', $result);
            }

            return (int) $query->getQuery()->getSingleScalarResult();
        };

        $byResult = [];
        foreach (AccessScanResultEnum::cases() as $case) {
            $byResult[$case->value] = ['label' => $case->label(), 'total' => 0];
        }
        foreach ($events->createQueryBuilder('e')->select('e.result AS result, COUNT(e.id) AS total')->groupBy('e.result')->getQuery()->getResult() as $row) {
            $result = $row['result'] instanceof AccessScanResultEnum ? $row['result']->value : (string) $row['result'];
            if (isset($byResult[$result])) {
                $byResult[$result]['total'] = (int) $row['total'];
            }
        }

        $withdrawn = [];
        foreach ([BadgeStatusEnum::INACTIVE, BadgeStatusEnum::LOST, BadgeStatusEnum::MAINTENANCE, BadgeStatusEnum::OUT_OF_SERVICE] as $status) {
            $withdrawn[] = ['label' => $status->label(), 'total' => $badges->count(['status' => $status])];
        }

        return $this->render('gas/access/report.html.twig', [
            'authorizedToday' => $countToday($events, $today, $tomorrow, AccessScanResultEnum::ACCESS_GRANTED),
            'deniedToday' => $countToday($events, $today, $tomorrow, AccessScanResultEnum::ACCESS_DENIED),
            'fireToday' => $countToday($events, $today, $tomorrow, fire: true),
            'openIncidents' => $events->countForScope('open'),
            'activeAssignments' => $assignments->count(['status' => BadgeAssignmentStatusEnum::ASSIGNED]),
            'byResult' => $byResult,
            'byCheckpoint' => $events->createQueryBuilder('e')
                ->select('location.name AS name, COUNT(e.id) AS total')
                ->join('e.location', 'location')
                ->where('e.scannedAt >= :today')
                ->andWhere('e.scannedAt < :tomorrow')
                ->groupBy('location.id')
                ->addGroupBy('location.name')
                ->orderBy('total', 'DESC')
                ->setParameter('today', $today)
                ->setParameter('tomorrow', $tomorrow)
                ->setMaxResults(8)
                ->getQuery()
                ->getResult(),
            'withdrawn' => $withdrawn,
        ]);
    }

    private function events(
        Request $request,
        AccessEventRepository $events,
        PaginatorInterface $paginator,
        string $scope,
        string $title,
        string $description,
        string $emptyMessage,
        ?\DateTimeImmutable $lockedFrom = null,
        ?\DateTimeImmutable $lockedTo = null,
    ): Response {
        $term = trim((string) $request->query->get('q', ''));
        $resultValue = trim((string) $request->query->get('result', ''));
        $result = AccessScanResultEnum::tryFrom($resultValue);
        $from = $lockedFrom ?? $this->day($request, 'from');
        $to = $lockedTo ?? $this->day($request, 'to');

        return $this->render('gas/access/events.html.twig', [
            'pagination' => $paginator->paginate(
                $events->search($scope, $term, $result, $from, $to),
                max(1, $request->query->getInt('page', 1)),
                20,
            ),
            'title' => $title,
            'description' => $description,
            'emptyMessage' => $emptyMessage,
            'incidentView' => $scope !== 'all',
            'results' => AccessScanResultEnum::cases(),
            'filters' => [
                'q' => $term,
                'result' => $result?->value ?? '',
                'from' => $from?->format('Y-m-d') ?? '',
                'to' => $to?->format('Y-m-d') ?? '',
                'route' => (string) $request->attributes->get('_route'),
                'lockDates' => $lockedFrom !== null,
            ],
        ]);
    }

    private function day(Request $request, string $key): ?\DateTimeImmutable
    {
        $value = trim((string) $request->query->get($key, ''));
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }
}
