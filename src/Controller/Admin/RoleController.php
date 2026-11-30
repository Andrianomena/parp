<?php

namespace App\Controller\Admin;

use App\Entity\Role;
use App\Form\Admin\RoleLabelType;
use App\Repository\RoleRepository;
use App\Service\Admin\RoleCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Consultation des rôles par module et modification de leur libellé. */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/roles', name: 'admin_roles_')]
final class RoleController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(RoleCatalog $catalog, RoleRepository $roles): Response
    {
        return $this->render('admin/role/index.html.twig', [
            'groups' => $catalog->groups(),
            'userCounts' => $roles->countUsersByRole(),
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Role $role, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(RoleLabelType::class, $role);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $role->setName(trim((string) $role->getName()));
            $em->flush();
            $this->addFlash('success', sprintf('Libellé du rôle %s enregistré.', $role->getCode()));

            return $this->redirectToRoute('admin_roles_index', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/role/edit.html.twig', ['role' => $role, 'form' => $form],
            new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
