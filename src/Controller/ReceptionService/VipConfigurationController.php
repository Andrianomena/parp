<?php

namespace App\Controller\ReceptionService;

use App\Repository\VipRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/reception-service/vips', name: 'reception_vip_')]
#[IsGranted('ROLE_RECEPTION_SERVICE_VIEW')]
final class VipConfigurationController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, VipRepository $vips, PaginatorInterface $paginator): Response
    {
        return $this->render('reception_service/vip/index.html.twig', [
            'pagination' => $paginator->paginate(
                $vips->orderedWithDecisionMaker(),
                max(1, $request->query->getInt('page', 1)),
                20,
            ),
        ]);
    }
}
