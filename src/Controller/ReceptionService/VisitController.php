<?php

namespace App\Controller\ReceptionService;

use App\Entity\Employee;
use App\Entity\Visit;
use App\Entity\VisitParticipant;
use App\Enum\VisitStatusEnum;
use App\Form\Data\ReceptionVisitorData;
use App\Form\Data\SpontaneousVisitData;
use App\Form\ReceptionVisitorType;
use App\Form\SpontaneousVisitType;
use App\Service\Person\IdentityMismatchException;
use App\Service\Reception\VisitRegistration;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/reception-service/visits', name: 'reception_visit_')]
#[IsGranted('ROLE_RECEPTION_SERVICE_VIEW')]
final class VisitController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $query = $em->getRepository(Visit::class)->createQueryBuilder('v')
            ->leftJoin('v.host', 'h')->addSelect('h')
            ->orderBy('v.createdAt', 'DESC')->addOrderBy('v.id', 'DESC');

        return $this->render('reception_service/visit/index.html.twig', [
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTION_SERVICE_CREATE')]
    public function new(Request $request, VisitRegistration $registration): Response
    {
        $actor = $this->getUser();
        if (!$actor instanceof Employee) {
            throw $this->createAccessDeniedException('Un compte employé est nécessaire.');
        }
        $data = new SpontaneousVisitData();
        $form = $this->createForm(SpontaneousVisitType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $visit = $registration->create($data, $actor);
                $this->addFlash('success', 'Visite enregistrée. Cet enregistrement ne constitue pas une autorisation d’accès.');
                return $this->redirectToRoute('reception_visit_show', ['id' => $visit->getId()], Response::HTTP_SEE_OTHER);
            } catch (IdentityMismatchException|\DomainException $exception) {
                $this->addFlash('warning', $exception->getMessage());
                return $this->redirectToRoute('reception_visit_new', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('reception_service/visit/new.html.twig', ['form' => $form], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(Visit $visit, EntityManagerInterface $em): Response
    {
        return $this->render('reception_service/visit/show.html.twig', [
            'visit' => $visit,
            'participants' => $em->getRepository(VisitParticipant::class)->findBy(['visit' => $visit], ['id' => 'ASC']),
            'canAdd' => in_array($visit->getStatus(), [VisitStatusEnum::SCHEDULED, VisitStatusEnum::POSTPONED, VisitStatusEnum::CHECKED_IN, VisitStatusEnum::IN_PROGRESS], true),
        ]);
    }

    #[Route('/{id<\d+>}/participant', name: 'participant', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTION_SERVICE_EDIT')]
    public function participant(Request $request, Visit $visit, VisitRegistration $registration): Response
    {
        $actor = $this->getUser();
        if (!$actor instanceof Employee) {
            throw $this->createAccessDeniedException('Un compte employé est nécessaire.');
        }
        $data = new ReceptionVisitorData();
        $form = $this->createForm(ReceptionVisitorType::class, $data)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $visitId = $visit->getId();
            try {
                $registration->addParticipant($visit, $data, $actor);
                $this->addFlash('success', 'Participant enregistré. Aucun accès physique n’a été autorisé.');
            } catch (IdentityMismatchException|\DomainException $exception) {
                $this->addFlash('warning', $exception->getMessage());
            }
            return $this->redirectToRoute('reception_visit_show', ['id' => $visitId], Response::HTTP_SEE_OTHER);
        }
        return $this->render('reception_service/visit/participant.html.twig', ['visit' => $visit, 'form' => $form], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
