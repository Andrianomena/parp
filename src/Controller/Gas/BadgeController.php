<?php

namespace App\Controller\Gas;

use App\Entity\AccessEvent;
use App\Entity\Badge;
use App\Entity\BadgeAssignment;
use App\Enum\BadgeStatusEnum;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Form\BadgeType;
use App\Repository\BadgeRepository;
use App\Service\Sequence\SequenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_GAS_VIEW')]
#[Route('/gas/badges', name: 'gas_badges_')]
final class BadgeController extends AbstractController
{
    #[Route('/', name: 'index', methods: ['GET'])]
    public function index(
        Request $request,
        BadgeRepository $badgeRepository,
        PaginatorInterface $paginator
    ): Response {
        $search = trim((string) $request->query->get('q', ''));
        $statusFilter = trim((string) $request->query->get('status', ''));

        $queryBuilder = $badgeRepository->createQueryBuilder('b');

        // Recherche par code, numéro physique ou notes.
        if ($search !== '') {
            $queryBuilder
                ->andWhere(
                    'b.code LIKE :search
                    OR b.physicalNumber LIKE :search
                    OR b.notes LIKE :search'
                )
                ->setParameter('search', '%' . $search . '%');
        }

        // Filtre par statut, si une valeur valide est fournie.
        $selectedStatus = null;

        if ($statusFilter !== '') {
            $selectedStatus = BadgeStatusEnum::tryFrom($statusFilter);

            if ($selectedStatus !== null) {
                $queryBuilder
                    ->andWhere('b.status = :status')
                    ->setParameter('status', $selectedStatus);
            } else {
                // Une valeur invalide ne doit pas filtrer silencieusement
                // sur une autre valeur.
                $statusFilter = '';
            }
        }

        $queryBuilder
            ->orderBy('b.createdAt', 'DESC')
            ->addOrderBy('b.id', 'DESC');

        $pagination = $paginator->paginate(
            $queryBuilder,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 20),
        );

        return $this->render('gas/badge/index.html.twig', [
            'pagination' => $pagination,
            'statuses' => BadgeStatusEnum::cases(),
            'search' => $search,
            'statusFilter' => $selectedStatus?->value ?? '',
        ]);
    }

    #[Route('/suspended', name: 'suspended', methods: ['GET'])]
    public function suspended(
        Request $request,
        BadgeRepository $badgeRepository,
        PaginatorInterface $paginator,
    ): Response {
        $search = trim((string) $request->query->get('q', ''));

        return $this->render('gas/badge/suspended.html.twig', [
            'pagination' => $paginator->paginate(
                $badgeRepository->withdrawnQuery($search),
                max(1, $request->query->getInt('page', 1)),
                20,
            ),
            'search' => $search,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_GAS_CREATE')]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        SequenceGenerator $sequences,
    ): Response {
        $badge = new Badge();
        $badge->setCreatedAt(new \DateTimeImmutable());

        $form = $this->createForm(BadgeType::class, $badge);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Code scanné : aléatoire ; numéro physique (imprimé) : séquence.
            $badge->setCode('BAD-'.strtoupper(bin2hex(random_bytes(12))))
                ->setPhysicalNumber($sequences->nextBadgePhysicalNumber());
            $entityManager->persist($badge);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Le badge n° %s a été créé avec succès.', $badge->getPhysicalNumber()));

            return $this->redirectToRoute('gas_badges_show', [
                'id' => $badge->getId(),
            ]);
        }

        return $this->render('gas/badge/new.html.twig', [
            'badge' => $badge,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Badge $badge): Response
    {
        return $this->render('gas/badge/show.html.twig', [
            'badge' => $badge,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_GAS_EDIT')]
    public function edit(
        Request $request,
        Badge $badge,
        EntityManagerInterface $entityManager
    ): Response {
        $originalStatus = $badge->getStatus();
        $originalColor = $badge->getColor();
        $originalNotes = $badge->getNotes();
        $form = $this->createForm(BadgeType::class, $badge);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $status = $badge->getStatus();
            $color = $badge->getColor();
            $notes = $badge->getNotes();
            $updated = $entityManager->wrapInTransaction(function () use ($entityManager, $badge, $originalStatus, $originalColor, $originalNotes, $status, $color, $notes): bool {
                $entityManager->refresh($badge, LockMode::PESSIMISTIC_WRITE);
                if ($badge->getStatus() !== $originalStatus || $badge->getColor() !== $originalColor
                    || $badge->getNotes() !== $originalNotes) {
                    return false;
                }
                $active = $entityManager->getRepository(BadgeAssignment::class)->count([
                    'badge' => $badge, 'status' => BadgeAssignmentStatusEnum::ASSIGNED,
                ]);
                if ($active > 0 && ($status !== BadgeStatusEnum::ASSIGNED || $color !== $originalColor)) {
                    return false;
                }
                $badge->setStatus($status)->setColor($color)->setNotes($notes)->setUpdatedAt(new \DateTimeImmutable());
                return true;
            });
            if (!$updated) {
                $this->addFlash('warning', 'Le badge a changé ou possède une attribution active. Rechargez la page et vérifiez son état avant modification.');
                return $this->redirectToRoute('gas_badges_show', ['id' => $badge->getId()]);
            }

            $this->addFlash('success', 'Le badge a été modifié avec succès.');

            return $this->redirectToRoute('gas_badges_show', [
                'id' => $badge->getId(),
            ]);
        }

        return $this->render('gas/badge/edit.html.twig', [
            'badge' => $badge,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_GAS_DELETE')]
    public function delete(
        Request $request,
        Badge $badge,
        EntityManagerInterface $entityManager
    ): Response {
        if (!$this->isCsrfTokenValid(
            'delete' . $badge->getId(),
            (string) $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Jeton CSRF invalide.'
            );
        }

        $deleted = $entityManager->wrapInTransaction(function () use ($entityManager, $badge): bool {
            $entityManager->refresh($badge, LockMode::PESSIMISTIC_WRITE);
            if ($entityManager->getRepository(BadgeAssignment::class)->count(['badge' => $badge]) > 0
                || $entityManager->getRepository(AccessEvent::class)->count(['badge' => $badge]) > 0) {
                return false;
            }
            $entityManager->remove($badge);
            return true;
        });
        if (!$deleted) {
            $this->addFlash(
                'warning',
                'Ce badge possède un historique d’attributions ou de contrôles. '
                . 'Il ne peut pas être supprimé. Passez-le plutôt hors service.'
            );

            return $this->redirectToRoute('gas_badges_index');
        }

        $this->addFlash('success', 'Le badge a été supprimé avec succès.');

        return $this->redirectToRoute('gas_badges_index');
    }
}