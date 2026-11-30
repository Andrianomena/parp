<?php

namespace App\Controller\Gas;

use App\Repository\CheckpointRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GAS_VIEW')]
#[Route('/gas/access-points', name: 'gas_access_points_index', methods: ['GET'])]
final class AccessPointController extends AbstractController
{
    public function __invoke(
        Request $request,
        CheckpointRepository $checkpoints,
        PaginatorInterface $paginator,
    ): Response {
        $search = trim((string) $request->query->get('q', ''));

        return $this->render('gas/access_point/index.html.twig', [
            'pagination' => $paginator->paginate(
                $checkpoints->openAccessPointsQuery($search),
                max(1, $request->query->getInt('page', 1)),
                20,
            ),
            'search' => $search,
        ]);
    }
}
