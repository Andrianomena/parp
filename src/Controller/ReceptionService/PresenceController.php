<?php

namespace App\Controller\ReceptionService;

use App\Entity\Badge;
use App\Entity\Employee;
use App\Entity\VisitParticipant;
use App\Enum\BadgeStatusEnum;
use App\Service\Reception\VisitPresence;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;

#[Route('/reception-service/attendance', name: 'reception_presence_')]
#[IsGranted('ROLE_RECEPTION_SERVICE_VIEW')]
final class PresenceController extends AbstractController
{
    #[Route('/arrivals', name: 'today', methods: ['GET'])]
    public function today(Request $request, EntityManagerInterface $em, PaginatorInterface $paginator): Response
    {
        $today = new \DateTimeImmutable('today');
        $query = $em->getRepository(VisitParticipant::class)->createQueryBuilder('p')
            ->join('p.visit', 'v')->addSelect('v')->join('p.person', 'person')->addSelect('person')
            ->andWhere('p.checkedInAt >= :start AND p.checkedInAt < :end')
            ->setParameter('start', $today)->setParameter('end', $today->modify('+1 day'))
            ->orderBy('p.checkedInAt', 'DESC')->addOrderBy('p.id', 'DESC');

        return $this->render('reception_service/visit/arrivals.html.twig', [
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
        ]);
    }

    #[Route('/{id<\d+>}/arrival', name: 'arrive', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTION_SERVICE_EDIT')]
    public function arrive(Request $request, VisitParticipant $participant, VisitPresence $presence): Response
    {
        $actor = $this->actor();
        $form = $this->createFormBuilder(null)
            ->add('badge', EntityType::class, [
                'class' => Badge::class, 'label' => 'Badge disponible', 'placeholder' => 'Sélectionnez un badge',
                'choice_label' => static fn (Badge $badge): string => $badge->getCode().' — '.$badge,
                'query_builder' => static fn (EntityRepository $r) => $r->createQueryBuilder('b')
                    ->andWhere('b.status = :status')->setParameter('status', BadgeStatusEnum::AVAILABLE)->orderBy('b.code'),
                'constraints' => [new Assert\NotNull()],
            ])->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $visitId = $participant->getVisit()->getId();
            try {
                $presence->arrive($participant, $form->get('badge')->getData(), $actor);
                $this->addFlash('success', 'Arrivée administrative et remise du badge enregistrées ; aucun accès physique n’est autorisé par cette action.');
            } catch (\DomainException $exception) {
                $this->addFlash('warning', $exception->getMessage());
            }
            return $this->redirectToRoute('reception_visit_show', ['id' => $visitId], Response::HTTP_SEE_OTHER);
        }
        return $this->render('reception_service/visit/presence_form.html.twig', [
            'participant' => $participant, 'form' => $form, 'title' => 'Enregistrer l’arrivée',
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    #[Route('/{id<\d+>}/departure', name: 'depart', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_RECEPTION_SERVICE_EDIT')]
    public function depart(Request $request, VisitParticipant $participant, VisitPresence $presence): Response
    {
        $actor = $this->actor();
        $form = $this->createFormBuilder(null)
            ->add('outcome', ChoiceType::class, [
                'label' => 'Situation du badge', 'placeholder' => 'Sélectionnez une situation',
                'choices' => ['Badge restitué' => 'returned', 'Badge perdu' => 'lost'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('reason', TextareaType::class, [
                'label' => 'Motif de la perte', 'required' => false,
                'constraints' => [new Assert\Length(max: 2000)],
                'help' => 'Obligatoire si le badge est perdu.',
            ])->getForm()->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $visitId = $participant->getVisit()->getId();
            try {
                $presence->depart($participant, $actor, $form->get('outcome')->getData() === 'lost', $form->get('reason')->getData());
                $this->addFlash('success', 'Départ administratif et situation du badge enregistrés.');
            } catch (\DomainException $exception) {
                $this->addFlash('warning', $exception->getMessage());
            }
            return $this->redirectToRoute('reception_visit_show', ['id' => $visitId], Response::HTTP_SEE_OTHER);
        }
        return $this->render('reception_service/visit/presence_form.html.twig', [
            'participant' => $participant, 'form' => $form, 'title' => 'Enregistrer le départ',
        ], new Response(status: $form->isSubmitted() ? 422 : 200));
    }

    private function actor(): Employee
    {
        $actor = $this->getUser();
        if (!$actor instanceof Employee) {
            throw $this->createAccessDeniedException('Un compte employé est nécessaire.');
        }
        return $actor;
    }
}
