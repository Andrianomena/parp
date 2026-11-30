<?php

namespace App\Controller\Gas;

use App\Entity\AccessEvent;
use App\Entity\Checkpoint;
use App\Form\CheckpointType;
use App\Repository\CheckpointRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GAS_VIEW')]
#[Route('/gas/checkpoints', name: 'gas_checkpoints_')]
final class CheckpointController extends AbstractController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        CheckpointRepository $checkpointRepository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('q', ''));
        $statusFilter = $request->query->get('status', '');

        $queryBuilder = $checkpointRepository->createQueryBuilder('c');

        // Recherche par nom, emplacement ou description.
        if ($search !== '') {
            $queryBuilder
                ->andWhere(
                    'c.name LIKE :search
                    OR c.location LIKE :search
                    OR c.description LIKE :search'
                )
                ->setParameter('search', '%' . $search . '%');
        }

        // Filtre par statut.
        $selectedStatus = null;

        if ($statusFilter !== '') {
            if (in_array($statusFilter, ['1', '0'], true)) {
                $selectedStatus = (bool) (int) $statusFilter;

                $queryBuilder
                    ->andWhere('c.status = :status')
                    ->setParameter('status', $selectedStatus);
            } else {
                $statusFilter = '';
            }
        }

        $queryBuilder
            ->orderBy('c.createdAt', 'DESC')
            ->addOrderBy('c.id', 'DESC');

        $pagination = $paginator->paginate(
            $queryBuilder,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 20),
        );

        return $this->render('gas/checkpoint/index.html.twig', [
            'pagination' => $pagination,
            'search' => $search,
            'statusFilter' => $statusFilter,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_GAS_CREATE')]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager
    ): Response {
        $checkpoint = new Checkpoint();
        $checkpoint->setStatus(true);

        $form = $this->createForm(CheckpointType::class, $checkpoint);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($checkpoint);
            $entityManager->flush();

            $this->addFlash(
                'success',
                'Le point de contrôle a été créé avec succès.'
            );

            return $this->redirectToRoute('gas_checkpoints_show', [
                'id' => $checkpoint->getId(),
            ]);
        }

        return $this->render('gas/checkpoint/new.html.twig', [
            'checkpoint' => $checkpoint,
            'form' => $form,
        ]);
    }

    #[Route(
        '/{id}',
        name: 'show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    public function show(Checkpoint $checkpoint): Response
    {
        return $this->render('gas/checkpoint/show.html.twig', [
            'checkpoint' => $checkpoint,
        ]);
    }

    #[Route(
        '/{id}/edit',
        name: 'edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST']
    )]
    #[IsGranted('ROLE_GAS_EDIT')]
    public function edit(
        Request $request,
        Checkpoint $checkpoint,
        EntityManagerInterface $entityManager
    ): Response {
        $form = $this->createForm(CheckpointType::class, $checkpoint);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash(
                'success',
                'Le point de contrôle a été modifié avec succès.'
            );

            return $this->redirectToRoute('gas_checkpoints_show', [
                'id' => $checkpoint->getId(),
            ]);
        }

        return $this->render('gas/checkpoint/edit.html.twig', [
            'checkpoint' => $checkpoint,
            'form' => $form,
        ]);
    }

    #[Route(
        '/{id}/delete',
        name: 'delete',
        requirements: ['id' => '\d+'],
        methods: ['POST']
    )]
    #[IsGranted('ROLE_GAS_DELETE')]
    public function delete(
        Request $request,
        Checkpoint $checkpoint,
        EntityManagerInterface $entityManager
    ): Response {
        if (!$this->isCsrfTokenValid(
            'delete' . $checkpoint->getId(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Jeton CSRF invalide.'
            );
        }

        // Vérifier si le checkpoint possède un historique de passages.
        $eventCount = $entityManager
            ->getRepository(AccessEvent::class)
            ->count(['location' => $checkpoint]);

        if ($eventCount > 0) {
            $this->addFlash(
                'warning',
                'Ce point de contrôle possède un historique de passages. '
                . 'Il ne peut pas être supprimé. Désactivez-le plutôt.'
            );

            return $this->redirectToRoute('gas_checkpoints_index');
        }

        $entityManager->remove($checkpoint);
        $entityManager->flush();

        $this->addFlash(
            'success',
            'Le point de contrôle a été supprimé avec succès.'
        );

        return $this->redirectToRoute('gas_checkpoints_index');
    }
}