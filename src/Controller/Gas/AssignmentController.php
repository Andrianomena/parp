<?php

namespace App\Controller\Gas;

use App\Enum\BadgeAssignmentStatusEnum;
use App\Repository\BadgeAssignmentRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GAS_VIEW')]
#[Route('/gas/assignments', name: 'gas_assignments_index', methods: ['GET'])]
final class AssignmentController extends AbstractController
{
    public function __invoke(
        Request $request,
        BadgeAssignmentRepository $assignments,
        PaginatorInterface $paginator,
    ): Response {
        $search = trim((string) $request->query->get('q', ''));
        $status = BadgeAssignmentStatusEnum::tryFrom(trim((string) $request->query->get('status', '')));

        return $this->render('gas/assignment/index.html.twig', [
            'pagination' => $paginator->paginate(
                $assignments->search($search, $status),
                max(1, $request->query->getInt('page', 1)),
                20,
            ),
            'search' => $search,
            'status' => $status?->value ?? '',
            'statuses' => BadgeAssignmentStatusEnum::cases(),
        ]);
    }
}
