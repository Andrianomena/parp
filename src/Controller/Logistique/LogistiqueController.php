<?php

namespace App\Controller\Logistique;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/logistics', name: 'logistique_')]
final class LogistiqueController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(): Response
    {
        return $this->render('logistique/index.html.twig', [
            'controller_name' => 'LogistiqueController',
        ]);
    }
}
