<?php

namespace App\Controller\Grh;

use App\Entity\Department;
use App\Form\DepartmentType;
use App\Repository\DepartmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh/departments', name: 'grh_departments_')]
final class DepartmentController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(
        Request $request,
        PaginatorInterface $paginator,
        DepartmentRepository $repository
    ): Response
    {
        $search = trim((string) $request->query->get('q', ''));

        $qb = $repository->createQueryBuilder('d');
        if ($search !== '') {
            $qb->andWhere(
                'LOWER(d.name) LIKE :search
                OR LOWER(d.abbreviation) LIKE :search'
            )
                ->setParameter('search', '%' . mb_strtolower($search) . '%');
        }

        $qb->orderBy('d.id', 'DESC');

        $pagination = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 12)
        );

        return $this->render('grh/department/index.html.twig', [
            'pagination' => $pagination,
        ]);
    }

    #[Route('/new', name: 'new')]
    public function new(
        Request $request,
        EntityManagerInterface $em
    ): Response
    {
        $department = new Department();
        $form = $this->createForm(DepartmentType::class, $department);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($department);
            $em->flush();

            $this->addFlash(
                'success',
                'Enregistré'
            );

            return $this->redirectToRoute('grh_departments_show', [
                'id' => $department->getId()
            ]);
        }

        return $this->render('grh/department/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id<\d+>}/show', name: 'show')]
    public function show(
        Department $department
    ): Response
    {
        return $this->render('grh/department/show.html.twig', [
            'department' => $department,
        ]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit')]
    public function edit(
        Department $department,
        Request $request,
        EntityManagerInterface $em
    ): Response
    {
        $form = $this->createForm(DepartmentType::class, $department);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            $this->addFlash(
                'success',
                'Modification enregistrée'
            );

            return $this->redirectToRoute('grh_departments_show', [
                'id' => $department->getId()
            ]);
        }

        return $this->render('grh/department/edit.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete')]
    public function delete(
        Request $request,
        Department $department,
        EntityManagerInterface $em
    ): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('delete' . $department->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('danger', 'Jeton de sécurité invalide.');
            } elseif (!$department->getEmployees()->isEmpty()) {
                $this->addFlash('danger', sprintf(
                    'Suppression impossible : ce département compte %d employé(s). Réaffectez-les d\'abord.',
                    $department->getEmployees()->count()
                ));

                return $this->redirectToRoute('grh_departments_show', ['id' => $department->getId()]);
            } else {
                $em->remove($department);
                $em->flush();

                $this->addFlash('success', 'Département supprimé');
            }

            return $this->redirectToRoute('grh_departments_index');
        }

        return $this->render('grh/department/delete.html.twig', [
            'department' => $department,
        ]);
    }
}
