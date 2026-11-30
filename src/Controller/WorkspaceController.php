<?php

namespace App\Controller;

use App\Entity\Employee;
use App\Entity\TimeOff;
use App\Enum\TimeOffCategoryEnum;
use App\Enum\TimeOffStatusEnum;
use App\Form\TimeOffType;
use App\Repository\EmployeeRepository;
use App\Repository\TimeOffRepository;
use App\Security\TimeOffVoter;
use App\Service\Ged\DocumentQuery;
use App\Service\Ged\DocumentWorkflow;
use App\Service\Grh\CalendarBuilder;
use App\Service\Grh\LeaveBalanceCalculator;
use App\Service\Grh\TimeOffManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Espace employé : tout ce que l'utilisateur connecté voit et fait pour lui-même. */
#[IsGranted('ROLE_USER')]
final class WorkspaceController extends AbstractController
{
    private const SELF_CATEGORIES = [TimeOffCategoryEnum::LEAVE, TimeOffCategoryEnum::PERMISSION];

    public function __construct(
        private readonly TimeOffRepository $timeOffs,
        private readonly EmployeeRepository $employees,
        private readonly TimeOffManager $manager,
        private readonly LeaveBalanceCalculator $balances,
    ) {
    }

    #[Route('/my-tasks', name: 'my_tasks')]
    public function tasks(DocumentQuery $documents, DocumentWorkflow $workflow): Response
    {
        $me = $this->employee();

        return $this->render('workspace/tasks.html.twig', [
            'employee' => $me,
            'awaiting' => $me ? $this->timeOffs->findAwaitingFor($me, $this->isHr()) : [],
            'documentsToSign' => $documents->paginate(
                $documents->pendingQb($workflow->userDepartment(), $workflow->isAdmin()),
            )['total'],
        ]);
    }

    #[Route('/my-calendar', name: 'my_calendar')]
    public function calendar(Request $request, CalendarBuilder $calendar): Response
    {
        $me = $this->employee();
        if (!$me) {
            return $this->noEmployee();
        }

        $team = $this->employees->findTeamOf($me);
        $scope = (string) $request->query->get('scope', 'me');
        $scopes = ['me' => 'Moi'];
        if ($team) {
            $scopes['team'] = 'Mon équipe';
        }
        if ($me->getDepartment()) {
            $scopes['department'] = 'Mon département';
        }
        $scope = isset($scopes[$scope]) ? $scope : 'me';

        $month = $calendar->parseMonth((string) $request->query->get('month', ''));
        $data = match ($scope) {
            'team' => $calendar->build($month, null, array_map(static fn (Employee $e) => $e->getId(), [...$team, $me])),
            'department' => $calendar->build($month, $me->getDepartment()->getId()),
            default => $calendar->build($month, null, [$me->getId()]),
        };

        return $this->render('workspace/calendar.html.twig', $data + [
            'scope' => $scope,
            'scopes' => $scopes,
        ]);
    }

    #[Route('/my-requests', name: 'my_requests')]
    public function requests(Request $request): Response
    {
        $me = $this->employee();
        if (!$me) {
            return $this->noEmployee();
        }

        $status = TimeOffStatusEnum::tryFrom((string) $request->query->get('status', ''));

        return $this->render('workspace/requests.html.twig', [
            'items' => $this->timeOffs->findByEmployee($me, null, null, $status),
            'status' => $status,
            'statuses' => TimeOffStatusEnum::cases(),
            'approver' => $this->manager->approverFor($me),
        ]);
    }

    #[Route('/my-requests/new/{category}', name: 'my_request_new', requirements: ['category' => 'leave|permission'])]
    public function newRequest(TimeOffCategoryEnum $category, Request $request): Response
    {
        $me = $this->employee();
        if (!$me) {
            return $this->noEmployee();
        }

        $timeOff = (new TimeOff())->setCategory($category)->setEmployee($me);
        $form = $this->createForm(TimeOffType::class, $timeOff, ['category' => $category, 'with_employee' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->manager->submit($timeOff, $me);
                $this->addFlash('success', 'Demande envoyée, en attente de validation.');

                return $this->redirectToRoute($request->query->get('from') === 'leaves' ? 'my_leaves' : 'my_requests');
            } catch (\DomainException $e) {
                $form->addError(new FormError($e->getMessage()));
            }
        }

        return $this->render('workspace/request_new.html.twig', [
            'category' => $category,
            'form' => $form,
            'approver' => $this->manager->approverFor($me),
            'balance' => $this->balances->forEmployee($me, (int) date('Y')),
        ]);
    }

    #[Route('/my-requests/{id<\d+>}/cancel', name: 'my_request_cancel', methods: ['POST'])]
    public function cancelRequest(TimeOff $timeOff, Request $request): Response
    {
        $me = $this->employee();
        if (!$me || $timeOff->getEmployee()?->getId() !== $me->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('time_off'.$timeOff->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        } else {
            try {
                $this->manager->cancel($timeOff);
                $this->addFlash('success', 'Demande annulée.');
            } catch (\DomainException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        return $this->redirectToRoute($request->request->get('back') === 'my_leaves' ? 'my_leaves' : 'my_requests');
    }

    #[Route('/my-leaves', name: 'my_leaves')]
    public function leaves(Request $request): Response
    {
        $me = $this->employee();
        if (!$me) {
            return $this->noEmployee();
        }

        $year = $request->query->getInt('year', (int) date('Y'));
        $year = $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');

        return $this->render('workspace/leaves.html.twig', [
            'year' => $year,
            'balance' => $this->balances->forEmployee($me, $year),
            'items' => $this->timeOffs->findByEmployee($me, self::SELF_CATEGORIES, $year),
            'approver' => $this->manager->approverFor($me),
        ]);
    }

    #[Route('/my-team', name: 'my_team')]
    public function team(): Response
    {
        $me = $this->employee();
        if (!$me) {
            return $this->noEmployee();
        }

        $team = $this->employees->findTeamOf($me);
        if (!$team) {
            throw $this->createNotFoundException();
        }

        $ids = array_map(static fn (Employee $e) => $e->getId(), $team);
        $today = new \DateTimeImmutable('today');
        $upcoming = [];
        foreach ($this->timeOffs->findForPeriod($today, $today->modify('+30 days'), null, $ids) as $timeOff) {
            $upcoming[$timeOff->getEmployee()->getId()][] = $timeOff;
        }

        return $this->render('workspace/team.html.twig', [
            'team' => $team,
            'upcoming' => $upcoming,
            'today' => $today,
            'awaiting' => $this->timeOffs->findAwaitingFor($me, false),
        ]);
    }

    private function employee(): ?Employee
    {
        $user = $this->getUser();

        return $user instanceof Employee ? $user : null;
    }

    private function isHr(): bool
    {
        return $this->isGranted(TimeOffVoter::HR_ROLE);
    }

    private function noEmployee(): Response
    {
        return $this->render('workspace/no_employee.html.twig');
    }
}
