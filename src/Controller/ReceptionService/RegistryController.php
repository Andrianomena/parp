<?php

namespace App\Controller\ReceptionService;

use App\Entity\AccessEvent;
use App\Entity\Badge;
use App\Entity\Checkpoint;
use App\Entity\Visit;
use App\Enum\VisitStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/reception-service', name: 'reception_registry_')]
#[IsGranted('ROLE_RECEPTION_SERVICE_VIEW')]
final class RegistryController extends AbstractController
{
    #[Route('/scheduled-audiences', name: 'scheduled', methods: ['GET'])]
    public function scheduled(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $query = $em->getRepository(Visit::class)->createQueryBuilder('v')
            ->leftJoin('v.audienceRequest', 'a')->addSelect('a')
            ->leftJoin('v.host', 'h')->addSelect('h')
            ->andWhere('a.id IS NOT NULL')
            ->andWhere('v.status IN (:statuses)')
            ->setParameter('statuses', [VisitStatusEnum::SCHEDULED, VisitStatusEnum::POSTPONED])
            ->orderBy('v.scheduledAt', 'ASC')->addOrderBy('v.id', 'ASC');

        return $this->render('reception_service/registry/visits.html.twig', [
            'title' => 'Audiences programmées',
            'description' => 'Visites liées à une demande d’audience, programmées ou reportées.',
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/audience-schedule', name: 'agenda', methods: ['GET'])]
    public function agenda(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $dateValue = $request->query->get('date', (new \DateTimeImmutable('today'))->format('Y-m-d'));
        if (!is_string($dateValue)) {
            throw $this->createNotFoundException('Date invalide.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue);
        if (!$date || $date->format('Y-m-d') !== $dateValue) {
            throw $this->createNotFoundException('Date invalide.');
        }

        $query = $em->getRepository(Visit::class)->createQueryBuilder('v')
            ->leftJoin('v.audienceRequest', 'a')->addSelect('a')
            ->leftJoin('v.host', 'h')->addSelect('h')
            ->andWhere('a.id IS NOT NULL')
            ->andWhere('v.scheduledAt >= :start AND v.scheduledAt < :end')
            ->setParameter('start', $date)->setParameter('end', $date->modify('+1 day'))
            ->orderBy('v.scheduledAt', 'ASC')->addOrderBy('v.id', 'ASC');

        return $this->render('reception_service/registry/visits.html.twig', [
            'title' => 'Agenda des audiences',
            'description' => 'Visites liées à une demande d’audience pour la date sélectionnée, quel que soit leur statut.',
            'selectedDate' => $dateValue,
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/visit-history', name: 'history', methods: ['GET'])]
    public function history(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $query = $em->getRepository(Visit::class)->createQueryBuilder('v')
            ->leftJoin('v.audienceRequest', 'a')->addSelect('a')
            ->leftJoin('v.host', 'h')->addSelect('h')
            ->andWhere('v.status IN (:statuses)')
            ->setParameter('statuses', [VisitStatusEnum::COMPLETED, VisitStatusEnum::CANCELLED, VisitStatusEnum::NO_SHOW])
            ->orderBy('v.createdAt', 'DESC')->addOrderBy('v.id', 'DESC');

        return $this->render('reception_service/registry/visits.html.twig', [
            'title' => 'Historique des visites',
            'description' => 'Visites terminées, annulées ou marquées absentes.',
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/badges', name: 'badges', methods: ['GET'])]
    public function badges(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $query = $em->getRepository(Badge::class)->createQueryBuilder('b')
            ->orderBy('b.code', 'ASC')->addOrderBy('b.id', 'ASC');

        return $this->render('reception_service/registry/badges.html.twig', [
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/access-points', name: 'checkpoints', methods: ['GET'])]
    public function checkpoints(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $query = $em->getRepository(Checkpoint::class)->createQueryBuilder('c')
            ->orderBy('c.name', 'ASC')->addOrderBy('c.id', 'ASC');

        return $this->render('reception_service/registry/checkpoints.html.twig', [
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/access-checks', name: 'access_events', methods: ['GET'])]
    public function accessEvents(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $query = $em->getRepository(AccessEvent::class)->createQueryBuilder('e')
            ->leftJoin('e.person', 'p')->addSelect('p')
            ->leftJoin('e.location', 'c')->addSelect('c')
            ->orderBy('e.scannedAt', 'DESC')->addOrderBy('e.id', 'DESC');

        return $this->render('reception_service/registry/access_events.html.twig', [
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }
}
