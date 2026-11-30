<?php

namespace App\Controller;

use App\Service\Ged\DocumentQuery;
use App\Service\Ged\DocumentWorkflow;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted("ROLE_USER")]
final class HomeController extends AbstractController
{
    #[Route('/', name: 'homepage')]
    public function index(): Response
    {
        return $this->render('home/index.html.twig', [
        ]);
    }

    #[Route('/my-documents', name: 'my_documents')]
    #[IsGranted('ROLE_USER')]
    public function myDocuments(Request $request, DocumentQuery $query, DocumentWorkflow $workflow): Response
    {
        return $this->render('home/my_documents.html.twig', [
            'result' => $query->search(
                ['author' => $workflow->user(), 'archived' => 'all'],
                $request->query->getInt('page', 1)
            ),
            'filters' => [],
            'route' => 'my_documents',
        ]);
    }

    #[Route('/pending-signatures', name: 'pending_signatures')]
    #[IsGranted('ROLE_USER')]
    public function pendingSignatures(Request $request, DocumentQuery $query, DocumentWorkflow $workflow): Response
    {
        return $this->render('home/pending_signatures.html.twig', [
            'result' => $query->paginate(
                $query->pendingQb($workflow->userDepartment(), $workflow->isAdmin()),
                $request->query->getInt('page', 1)
            ),
            'filters' => [],
            'route' => 'pending_signatures',
        ]);
    }
}
