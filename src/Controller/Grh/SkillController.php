<?php

namespace App\Controller\Grh;

use App\Entity\EmployeeSkill;
use App\Entity\Skill;
use App\Form\EmployeeSkillType;
use App\Form\SkillType;
use App\Repository\EmployeeSkillRepository;
use App\Repository\SkillRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/grh/skills', name: 'grh_skills_')]
final class SkillController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(Request $request, PaginatorInterface $paginator, SkillRepository $repository): Response
    {
        $pagination = $paginator->paginate(
            $repository->searchQueryBuilder((string) $request->query->get('q', '')),
            $request->query->getInt('page', 1),
            min(max($request->query->getInt('limit', 15), 1), 100),
        );

        return $this->render('grh/skill/index.html.twig', ['pagination' => $pagination]);
    }

    #[Route('/new', name: 'new')]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $skill = new Skill();
        $form = $this->createForm(SkillType::class, $skill);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($skill);
            $em->flush();
            $this->addFlash('success', 'Compétence enregistrée.');

            return $this->redirectToRoute('grh_skills_show', ['id' => $skill->getId()]);
        }

        return $this->render('grh/skill/form.html.twig', ['form' => $form, 'skill' => null]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit')]
    public function edit(Skill $skill, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(SkillType::class, $skill);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Compétence modifiée.');

            return $this->redirectToRoute('grh_skills_show', ['id' => $skill->getId()]);
        }

        return $this->render('grh/skill/form.html.twig', ['form' => $form, 'skill' => $skill]);
    }

    #[Route('/{id<\d+>}/show', name: 'show')]
    public function show(
        Skill $skill,
        Request $request,
        EntityManagerInterface $em,
        EmployeeSkillRepository $assignments,
    ): Response {
        $assignment = new EmployeeSkill();
        $assignment->setSkill($skill);
        $form = $this->createForm(EmployeeSkillType::class, $assignment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Une compétence n'est attribuée qu'une fois par employé : une nouvelle saisie met à jour la précédente.
            $existing = $assignments->findOneBy(['employee' => $assignment->getEmployee(), 'skill' => $skill]);
            if ($existing) {
                $existing->setLevel($assignment->getLevel())
                    ->setAssessedAt($assignment->getAssessedAt())
                    ->setComment($assignment->getComment());
            } else {
                $em->persist($assignment);
            }
            $em->flush();
            $this->addFlash('success', 'Compétence attribuée à l’employé.');

            return $this->redirectToRoute('grh_skills_show', ['id' => $skill->getId()]);
        }

        return $this->render('grh/skill/show.html.twig', [
            'skill' => $skill,
            'form' => $form,
            'assignments' => $assignments->findBy(['skill' => $skill], ['level' => 'DESC']),
        ]);
    }

    #[Route('/{id<\d+>}/assignments/{assignmentId<\d+>}/remove', name: 'unassign', methods: ['POST'])]
    public function unassign(
        Skill $skill,
        int $assignmentId,
        Request $request,
        EmployeeSkillRepository $assignments,
        EntityManagerInterface $em,
    ): Response {
        $assignment = $assignments->findOneBy(['id' => $assignmentId, 'skill' => $skill]);

        if (!$assignment) {
            throw $this->createNotFoundException();
        }

        if ($this->isCsrfTokenValid('unassign'.$assignment->getId(), (string) $request->request->get('_token'))) {
            $em->remove($assignment);
            $em->flush();
            $this->addFlash('success', 'Compétence retirée du dossier de l’employé.');
        } else {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        }

        return $this->redirectToRoute('grh_skills_show', ['id' => $skill->getId()]);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Skill $skill, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('delete_skill'.$skill->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        } elseif (!$skill->getEmployeeSkills()->isEmpty()) {
            $this->addFlash('danger', sprintf(
                'Suppression impossible : %d employé(s) possèdent cette compétence.',
                $skill->getEmployeeSkills()->count(),
            ));
        } else {
            $em->remove($skill);
            $em->flush();
            $this->addFlash('success', 'Compétence supprimée.');

            return $this->redirectToRoute('grh_skills_index');
        }

        return $this->redirectToRoute('grh_skills_show', ['id' => $skill->getId()]);
    }
}
