<?php

namespace App\Controller\Doleance;

use App\Entity\Doleance;
use App\Entity\DoleanceNote;
use App\Enum\StatutDoleance;
use App\Enum\TypeLitige;
use App\Form\DoleanceNoteType;
use App\Form\DoleanceStatusType;
use App\Service\Doleance\DoleanceAttachmentLocator;
use App\Service\Doleance\DoleanceDashboardCharts;
use App\Service\Doleance\DoleanceFilter;
use App\Service\Doleance\DoleanceNoteManager;
use App\Service\Doleance\DoleancePdfGenerator;
use App\Service\Doleance\DoleanceQuery;
use App\Service\Doleance\DoleanceStatistics;
use App\Service\Doleance\DoleanceStatusUpdater;
use App\Service\Person\CurrentPerson;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/grievances/admin', name: 'app_doleance_admin_')]
#[IsGranted('ROLE_RECEPTION_SERVICE')]
final class AdminController extends AbstractController
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly DoleanceQuery $query,
        private readonly DoleanceStatistics $statistics,
        private readonly DoleanceDashboardCharts $charts,
        private readonly DoleanceStatusUpdater $statusUpdater,
        private readonly DoleanceNoteManager $notes,
        private readonly CurrentPerson $currentPerson,
    ) {}

    #[Route('/', name: 'index', methods: ['GET'])]
    public function dashboard(Request $request): Response
    {
        $period = $request->query->get('period');
        $stats = $this->statistics->dashboard(\is_string($period) ? $period : null);

        return $this->render('doleance/admin/dashboard.html.twig', [
            'stats' => $stats,
            'charts' => $this->charts->build($stats),
        ]);
    }

    #[Route('/liste', name: 'list', methods: ['GET'])]
    public function listDossiers(
        Request $request,
        #[MapQueryString(mapWhenEmpty: true)] DoleanceFilter $filter,
        PaginatorInterface $paginator,
    ): Response {
        $pagination = $paginator->paginate(
            $this->query->filtered($filter),
            max(1, $request->query->getInt('page', 1)),
            self::PER_PAGE,
        );

        return $this->render('doleance/admin/list.html.twig', [
            'pagination' => $pagination,
            'filter' => $filter,
            'statuses' => StatutDoleance::cases(),
            'types' => TypeLitige::cases(),
        ]);
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    public function show(Doleance $doleance): Response
    {
        $statusForm = $this->createForm(DoleanceStatusType::class, $doleance, [
            'action' => $this->generateUrl('app_doleance_admin_update_status', ['id' => $doleance->getId()]),
            'method' => 'POST',
        ]);

        $noteForm = $this->createForm(DoleanceNoteType::class, new DoleanceNote(), [
            'action' => $this->generateUrl('app_doleance_admin_add_note', ['id' => $doleance->getId()]),
            'method' => 'POST',
        ]);

        return $this->render('doleance/admin/show.html.twig', [
            'doleance' => $doleance,
            'statusForm' => $statusForm,
            'noteForm' => $noteForm,
        ]);
    }

    #[Route('/{id<\d+>}/pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(Doleance $doleance, DoleancePdfGenerator $generator): Response
    {
        return $generator->download($doleance);
    }

    #[Route('/{id<\d+>}/note', name: 'add_note', methods: ['POST'])]
    public function addNote(Request $request, Doleance $doleance): Response
    {
        $note = new DoleanceNote();
        $form = $this->createForm(DoleanceNoteType::class, $note);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'La note interne est vide ou trop longue.');

            return $this->redirectToRoute('app_doleance_admin_show', [
                'id' => $doleance->getId(),
                '_fragment' => 'notes',
            ]);
        }

        $this->notes->add($doleance, $note, $this->currentPerson->get());

        $this->addFlash('success', 'Note interne ajoutée.');

        return $this->redirectToRoute('app_doleance_admin_show', [
            'id' => $doleance->getId(),
            '_fragment' => 'notes',
        ]);
    }

    #[Route('/{id<\d+>}/status', name: 'update_status', methods: ['POST'])]
    public function updateStatus(Request $request, Doleance $doleance): Response
    {
        $form = $this->createForm(DoleanceStatusType::class, $doleance, [
            'action' => $this->generateUrl('app_doleance_admin_update_status', ['id' => $doleance->getId()]),
            'method' => 'POST',
        ]);
        $previousStatus = $doleance->getStatus();

        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('danger', 'Le statut sélectionné est invalide.');

            return $this->redirectToRoute('app_doleance_admin_show', ['id' => $doleance->getId()]);
        }

        $newStatus = $doleance->getStatus();
        $comment = $form->get('comment')->getData();

        $changed = $this->statusUpdater->update(
            $doleance,
            $previousStatus,
            \is_string($comment) ? $comment : null,
            $this->currentPerson->get(),
        );

        if (!$changed) {
            $this->addFlash('info', sprintf(
                'Le statut de la doléance %s est déjà « %s » : aucun changement enregistré.',
                $doleance->getTrackingCode(),
                $newStatus->getLabel(),
            ));

            return $this->redirectToRoute('app_doleance_admin_show', ['id' => $doleance->getId()]);
        }

        $this->addFlash('success', sprintf(
            'Le statut de la doléance %s est passé à « %s ».',
            $doleance->getTrackingCode(),
            $newStatus->getLabel(),
        ));

        return $this->redirectToRoute('app_doleance_admin_show', ['id' => $doleance->getId()]);
    }

    #[Route('/{id<\d+>}/attachment/{attachmentId<\d+>}', name: 'attachment', methods: ['GET'])]
    public function attachment(
        Doleance $doleance,
        int $attachmentId,
        DoleanceAttachmentLocator $attachments,
    ): Response {
        $attachment = $attachments->findForDoleance($doleance, $attachmentId);

        if ($attachment === null) {
            throw $this->createNotFoundException('Pièce jointe introuvable.');
        }

        $path = $attachments->path($attachment);

        if ($path === null) {
            throw $this->createNotFoundException('Fichier introuvable sur le serveur.');
        }

        $response = $this->file($path, $attachment->getOriginalName());
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $attachment->getOriginalName() ?? 'piece-jointe',
            ),
        );

        return $response;
    }
}
