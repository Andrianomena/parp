<?php

namespace App\Controller\Gas;

use App\Entity\Vip;
use App\Form\VipAudienceConfigurationType;
use App\Repository\VipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Gestion des VIP destinataires de demandes d'audience (Accès et sécurité).
 */
#[IsGranted('ROLE_GAS_VIEW')]
#[Route('/gas/vips', name: 'gas_vips_')]
final class VipController extends AbstractController
{
    /** Filtres de la liste : valeur de ?status= → état actif attendu. */
    private const STATUS_FILTERS = ['active' => true, 'inactive' => false];

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, VipRepository $vips, PaginatorInterface $paginator): Response
    {
        $status = $request->query->getString('status');
        $status = array_key_exists($status, self::STATUS_FILTERS) ? $status : 'all';

        return $this->render('gas/vip/index.html.twig', [
            'pagination' => $paginator->paginate(
                $vips->orderedWithDecisionMaker(self::STATUS_FILTERS[$status] ?? null),
                max(1, $request->query->getInt('page', 1)),
                20,
            ),
            'status' => $status,
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_GAS_CREATE')]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        return $this->save($request, $em, new Vip());
    }

    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_GAS_EDIT')]
    public function edit(Request $request, EntityManagerInterface $em, Vip $vip): Response
    {
        return $this->save($request, $em, $vip);
    }

    /** Active ou désactive le VIP depuis la liste. */
    #[Route('/{id<\d+>}/toggle', name: 'toggle', methods: ['POST'])]
    #[IsGranted('ROLE_GAS_EDIT')]
    public function toggle(Request $request, EntityManagerInterface $em, Vip $vip): Response
    {
        if (!$this->isCsrfTokenValid('toggle-vip-'.$vip->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
        $vip->setActive(!$vip->isActive());
        $em->flush();
        $this->addFlash('success', sprintf('VIP « %s » %s.', $vip->getName(), $vip->isActive() ? 'activé : il est proposé dans les demandes d’audience' : 'désactivé : il n’est plus proposé dans les demandes d’audience'));

        return $this->redirectToRoute('gas_vips_index', ['status' => $request->getPayload()->getString('status') ?: null], Response::HTTP_SEE_OTHER);
    }

    /**
     * Supprime un VIP qui n'a reçu aucune demande. Un VIP déjà destinataire de
     * demandes se désactive : le supprimer effacerait le destinataire de ces demandes.
     */
    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    #[IsGranted('ROLE_GAS_DELETE')]
    public function delete(Request $request, EntityManagerInterface $em, VipRepository $vips, Vip $vip): Response
    {
        if (!$this->isCsrfTokenValid('delete-vip-'.$vip->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
        if (($count = $vips->countAudienceRequests($vip)) > 0) {
            $this->addFlash('warning', sprintf('Le VIP « %s » a reçu %d demande(s) d’audience : il ne peut pas être supprimé. Désactivez-le pour qu’il ne soit plus proposé.', $vip->getName(), $count));

            return $this->redirectToRoute('gas_vips_index', status: Response::HTTP_SEE_OTHER);
        }
        $name = $vip->getName();
        $em->remove($vip);
        $em->flush();
        $this->addFlash('success', sprintf('VIP « %s » supprimé.', $name));

        return $this->redirectToRoute('gas_vips_index', status: Response::HTTP_SEE_OTHER);
    }

    private function save(Request $request, EntityManagerInterface $em, Vip $vip): Response
    {
        $form = $this->createForm(VipAudienceConfigurationType::class, $vip);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($vip);
            $em->flush();
            $this->addFlash('success', 'Configuration du VIP enregistrée.');

            return $this->redirectToRoute('gas_vips_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('gas/vip/edit.html.twig', ['form' => $form, 'vip' => $vip],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
