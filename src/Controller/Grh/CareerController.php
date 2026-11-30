<?php

namespace App\Controller\Grh;

use App\Entity\CareerEvent;
use App\Entity\Employee;
use App\Enum\CareerEventTypeEnum;
use App\Form\CareerEventType;
use App\Repository\CareerEventRepository;
use App\Service\Grh\CareerManager;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh/careers', name: 'grh_careers_')]
final class CareerController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(Request $request, PaginatorInterface $paginator, CareerEventRepository $repository): Response
    {
        $type = CareerEventTypeEnum::tryFrom((string) $request->query->get('type', ''));

        $pagination = $paginator->paginate(
            $repository->searchQueryBuilder((string) $request->query->get('q', ''), $type),
            $request->query->getInt('page', 1),
            min(max($request->query->getInt('limit', 15), 1), 100),
        );

        return $this->render('grh/career/index.html.twig', [
            'pagination' => $pagination,
            'type' => $type,
            'types' => CareerEventTypeEnum::cases(),
        ]);
    }

    #[Route('/new', name: 'new')]
    public function new(Request $request, EntityManagerInterface $em, CareerManager $manager): Response
    {
        $event = new CareerEvent();

        $employeeId = $request->query->getInt('employee');
        if ($employeeId && $employee = $em->getRepository(Employee::class)->find($employeeId)) {
            $event->setEmployee($employee);
        }

        $form = $this->createForm(CareerEventType::class, $event);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $manager->record($event, (bool) $form->get('apply')->getData());
            $this->addFlash('success', 'Événement de carrière enregistré.');

            return $this->redirectToRoute('grh_employees_show', ['id' => $event->getEmployee()->getId()]);
        }

        return $this->render('grh/career/new.html.twig', ['form' => $form]);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    public function delete(CareerEvent $event, Request $request, EntityManagerInterface $em): Response
    {
        if ($this->isCsrfTokenValid('career'.$event->getId(), (string) $request->request->get('_token'))) {
            $em->remove($event);
            $em->flush();
            $this->addFlash('success', 'Événement supprimé de l’historique (le dossier de l’employé n’est pas modifié).');
        } else {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        }

        return $this->redirectToRoute('grh_careers_index');
    }
}
