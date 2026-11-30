<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PublicAudienceController extends AbstractController
{
    #[Route('/demande-d-audience', name: 'audience_request', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('home/request.html.twig');
    }

    #[Route('/demande-d-audience/confirmation', name: 'audience_request_confirmation', methods: ['GET'])]
    public function confirmation(Request $request): Response
    {
        $reference = $request->getSession()->get('audience_confirmation_reference');
        if (!$reference) {
            return $this->redirectToRoute('audience_request');
        }

        return $this->render('home/audience_confirmation.html.twig', ['reference' => $reference]);
    }
}
