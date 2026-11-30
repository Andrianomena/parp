<?php

namespace App\Controller\Grh;

use App\Service\Grh\GrhStatsProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh', name: 'grh_')]
final class GrhController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(GrhStatsProvider $stats): Response
    {
        return $this->render('grh/index.html.twig', $stats->dashboard());
    }
}
