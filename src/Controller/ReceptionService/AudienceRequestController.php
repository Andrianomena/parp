<?php

namespace App\Controller\ReceptionService;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_RECEPTION_SERVICE_CREATE')]
final class AudienceRequestController extends AbstractController
{
    #[Route('/reception-service/audiences/new', name: 'reception_audience_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('reception_service/audience/new.html.twig');
    }
}
