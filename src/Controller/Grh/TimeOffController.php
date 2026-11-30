<?php

namespace App\Controller\Grh;

use App\Entity\Employee;
use App\Entity\TimeOff;
use App\Enum\TimeOffCategoryEnum;
use App\Enum\TimeOffStatusEnum;
use App\Form\TimeOffType;
use App\Repository\TimeOffRepository;
use App\Security\TimeOffVoter;
use App\Service\Grh\TimeOffManager;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh/time-off', name: 'grh_time_off_')]
final class TimeOffController extends AbstractController
{
    public function __construct(
        private readonly TimeOffManager $manager,
        private readonly TimeOffRepository $repository,
    ) {
    }

    #[Route('/{category}', name: 'index', requirements: ['category' => 'leave|permission|absence'])]
    public function index(TimeOffCategoryEnum $category, Request $request, PaginatorInterface $paginator): Response
    {
        $status = TimeOffStatusEnum::tryFrom((string) $request->query->get('status', ''));
        $year = $request->query->getInt('year', (int) date('Y'));
        $year = $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');
        $mine = $request->query->getBoolean('mine');
        $isHr = $this->isGranted(TimeOffVoter::HR_ROLE);

        $pagination = $paginator->paginate(
            $this->repository->searchQueryBuilder(
                $category,
                (string) $request->query->get('q', ''),
                $status,
                // « À traiter par moi » ignore l'année : une demande en attente reste à traiter.
                $mine ? null : $year,
                $mine ? $this->currentEmployee() : null,
                $isHr,
            ),
            $request->query->getInt('page', 1),
            min(max($request->query->getInt('limit', 15), 1), 100),
        );

        return $this->render('grh/time_off/index.html.twig', [
            'category' => $category,
            'pagination' => $pagination,
            'status' => $status,
            'year' => $year,
            'mine' => $mine,
            'statuses' => TimeOffStatusEnum::cases(),
            'pending' => $this->repository->countPendingByCategory(),
        ]);
    }

    #[Route('/{category}/new', name: 'new', requirements: ['category' => 'leave|permission|absence'])]
    public function new(TimeOffCategoryEnum $category, Request $request, EntityManagerInterface $em): Response
    {
        $timeOff = new TimeOff();
        $timeOff->setCategory($category);

        $employeeId = $request->query->getInt('employee');
        if ($employeeId && $employee = $em->getRepository(Employee::class)->find($employeeId)) {
            $timeOff->setEmployee($employee);
        }

        $form = $this->createForm(TimeOffType::class, $timeOff, ['category' => $category]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->manager->submit($timeOff, $this->currentEmployee());
                $this->addFlash('success', $category->needsApproval()
                    ? 'Demande enregistrée, en attente de validation.'
                    : 'Absence enregistrée.');

                return $this->redirectToRoute('grh_time_off_index', ['category' => $category->value]);
            } catch (\DomainException $e) {
                $form->addError(new \Symfony\Component\Form\FormError($e->getMessage()));
            }
        }

        return $this->render('grh/time_off/new.html.twig', [
            'category' => $category,
            'form' => $form,
        ]);
    }

    #[Route('/{id<\d+>}/approve', name: 'approve', methods: ['POST'])]
    #[IsGranted(TimeOffVoter::DECIDE, subject: 'timeOff')]
    public function approve(TimeOff $timeOff, Request $request): Response
    {
        $asHr = $this->isGranted(TimeOffVoter::HR_ROLE);
        $final = $asHr || $timeOff->getStatus() === TimeOffStatusEnum::PENDING_HR;

        return $this->decide($timeOff, $request, fn () => $this->manager->approve(
            $timeOff,
            $this->currentEmployee(),
            (string) $request->request->get('comment'),
            $asHr,
        ), $final ? 'Demande approuvée.' : 'Demande validée, transmise à la GRH.');
    }

    #[Route('/{id<\d+>}/reject', name: 'reject', methods: ['POST'])]
    #[IsGranted(TimeOffVoter::DECIDE, subject: 'timeOff')]
    public function reject(TimeOff $timeOff, Request $request): Response
    {
        return $this->decide($timeOff, $request, fn () => $this->manager->reject(
            $timeOff,
            $this->currentEmployee(),
            (string) $request->request->get('comment'),
        ), 'Demande refusée.');
    }

    #[Route('/{id<\d+>}/cancel', name: 'cancel', methods: ['POST'])]
    public function cancel(TimeOff $timeOff, Request $request): Response
    {
        return $this->decide($timeOff, $request, fn () => $this->manager->cancel($timeOff), 'Demande annulée.');
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    public function delete(TimeOff $timeOff, Request $request, EntityManagerInterface $em): Response
    {
        $category = $timeOff->getCategory();

        if ($this->isCsrfTokenValid('time_off'.$timeOff->getId(), (string) $request->request->get('_token'))) {
            $em->remove($timeOff);
            $em->flush();
            $this->addFlash('success', 'Enregistrement supprimé.');
        } else {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        }

        return $this->redirectToRoute('grh_time_off_index', ['category' => $category->value]);
    }

    private function decide(TimeOff $timeOff, Request $request, callable $action, string $success): Response
    {
        if (!$this->isCsrfTokenValid('time_off'.$timeOff->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        } else {
            try {
                $action();
                $this->addFlash('success', $success);
            } catch (\DomainException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        $back = (string) $request->request->get('back');
        if (in_array($back, ['my_tasks', 'my_team'], true)) {
            return $this->redirectToRoute($back);
        }

        return $this->redirectToRoute('grh_time_off_index', ['category' => $timeOff->getCategory()->value]);
    }

    private function currentEmployee(): ?Employee
    {
        $user = $this->getUser();

        return $user instanceof Employee ? $user : null;
    }
}
