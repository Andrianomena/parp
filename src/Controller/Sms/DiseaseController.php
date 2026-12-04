<?php

namespace App\Controller\Sms;

use App\Entity\Disease;
use App\Form\DiseaseType;
use App\Repository\DiseaseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use App\Security\SmsVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(SmsVoter::VIEW)]
#[Route('/sms/diseases', name: 'sms_diseases_')]
final class DiseaseController extends AbstractController
{
    #[Route('/', name: 'index')]
    public function index(Request $request, PaginatorInterface $paginator, DiseaseRepository $repository): Response
    {
        $search = trim((string) $request->query->get('q', ''));

        $qb = $repository->createQueryBuilder('d');
        if ($search !== '') {
            $qb->andWhere('LOWER(d.name) LIKE :search')
                ->setParameter('search', '%' . mb_strtolower($search) . '%');
        }
        $qb->orderBy('d.name', 'ASC');

        $pagination = $paginator->paginate(
            $qb,
            $request->query->getInt('page', 1),
            $request->query->getInt('limit', 20)
        );

        return $this->render('sms/disease/index.html.twig', ['pagination' => $pagination]);
    }

    #[IsGranted(SmsVoter::MANAGE)]
    #[Route('/new', name: 'new')]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $disease = new Disease();
        $form = $this->createForm(DiseaseType::class, $disease);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->persist($disease);
            $em->flush();

            $this->addFlash('success', 'Maladie enregistrée');

            return $this->redirectToRoute('sms_diseases_index');
        }

        return $this->render('sms/disease/form.html.twig', [
            'form' => $form,
            'title' => 'Nouvelle maladie',
        ]);
    }

    #[IsGranted(SmsVoter::MANAGE)]
    #[Route('/{id<\d+>}/edit', name: 'edit')]
    public function edit(Disease $disease, Request $request, EntityManagerInterface $em): Response
    {
        $form = $this->createForm(DiseaseType::class, $disease);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();

            $this->addFlash('success', 'Modification enregistrée');

            return $this->redirectToRoute('sms_diseases_index');
        }

        return $this->render('sms/disease/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier la maladie',
        ]);
    }

    #[IsGranted(SmsVoter::MANAGE)]
    #[Route('/{id<\d+>}/toggle', name: 'toggle', methods: ['POST'])]
    public function toggle(Disease $disease, Request $request, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('toggle_disease_' . $disease->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide.');
        } else {
            $disease->setActive(!$disease->isActive());
            $em->flush();

            $this->addFlash('success', $disease->isActive() ? 'Maladie réactivée' : 'Maladie désactivée');
        }

        return $this->redirectToRoute('sms_diseases_index');
    }
}
