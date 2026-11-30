<?php

namespace App\Controller;

use App\Entity\AudienceNotification;
use App\Entity\AudienceDecision;
use App\Entity\Employee;
use App\Form\AudienceDecisionType;
use App\Repository\AudienceNotificationRepository;
use App\Service\Audience\AudienceAuthorization;
use App\Service\Audience\AudienceDecisionManager;
use App\Service\Audience\AudienceDecisionMailer;
use Doctrine\ORM\EntityManagerInterface;
use Knp\Component\Pager\PaginatorInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/my-audience-notifications', name: 'audience_notification_')]
#[IsGranted('ROLE_USER')]
final class AudienceNotificationController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, AudienceNotificationRepository $notifications, PaginatorInterface $paginator): Response
    {
        $user = $this->getUser();
        if (!$user instanceof Employee) {
            throw $this->createAccessDeniedException();
        }
        // « À traiter » : demandes encore sans décision ; sinon toutes.
        $pendingOnly = $request->query->get('filter') === 'pending';
        $query = $notifications->visibleTo($user)
            ->orderBy('n.createdAt', 'DESC')->addOrderBy('n.id', 'DESC');
        if ($pendingOnly) {
            $query->andWhere('a.status IN (:pending)')->setParameter('pending', AudienceNotificationRepository::PENDING_STATUSES);
        }

        return $this->render('audience_notification/index.html.twig', [
            'pagination' => $paginator->paginate($query, max(1, $request->query->getInt('page', 1)), 20),
            'pendingOnly' => $pendingOnly,
        ]);
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET', 'POST'])]
    public function show(AudienceNotification $notification, Request $request, AudienceAuthorization $authorization, AudienceDecisionManager $manager, AudienceDecisionMailer $mailer, EntityManagerInterface $em, LoggerInterface $logger): Response
    {
        $user = $this->getUser();
        $audience = $notification->getAudienceRequest();
        if (!$user instanceof Employee || !$authorization->canAccess($notification, $user)) {
            throw $this->createNotFoundException();
        }
        if (!$notification->isRead()) {
            $notification->markRead();
            $em->flush();
        }
        $latest = $em->getRepository(AudienceDecision::class)->findOneBy(['audienceRequest' => $audience], ['id' => 'DESC']);
        $choices = $manager->choices($audience->getStatus());
        $form = $choices ? $this->createForm(AudienceDecisionType::class, null, ['choices' => $choices]) : null;
        if ($request->isMethod('POST') && !$form) {
            throw $this->createAccessDeniedException('Cette demande ne peut plus être modifiée.');
        }
        $form?->handleRequest($request);
        if ($form?->isSubmitted() && $form->isValid()) {
            $data = $form->getData();
            if (in_array($data['action'], ['accepted', 'postponed'], true) && (!$data['scheduledAt'] || $data['scheduledAt'] <= new \DateTimeImmutable())) {
                $form->get('scheduledAt')->addError(new FormError('Indiquez une date et une heure futures.'));
            } else {
                try {
                    $decision = $manager->decide($notification, $user, $data['action'], $data['scheduledAt'], $data['reason'],
                        (string) $request->request->get('expected_status'), $request->request->getInt('expected_decision') ?: null);
                } catch (\DomainException $exception) {
                    $this->addFlash('warning', $exception->getMessage());
                    return $this->redirectToRoute('audience_notification_show', ['id' => $notification->getId()], Response::HTTP_SEE_OTHER);
                }
                try {
                    $status = $mailer->send($decision);
                    $this->addFlash($status === 'failed' ? 'warning' : 'success', match ($status) {
                        'sent' => 'Décision enregistrée et e-mail envoyé au demandeur.',
                        'no_email' => 'Décision enregistrée. Aucune adresse e-mail : informer le demandeur par un autre moyen.',
                        default => 'Décision enregistrée, mais l’e-mail au demandeur n’a pas pu être envoyé.',
                    });
                } catch (\Throwable $exception) {
                    $logger->error('Notification du demandeur impossible après décision enregistrée.', ['exception' => $exception, 'decision' => $decision->getId()]);
                    $this->addFlash('warning', 'Décision enregistrée, mais l’e-mail au demandeur n’a pas pu être envoyé.');
                }
                return $this->redirectToRoute('audience_notification_show', ['id' => $notification->getId()], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('audience_notification/show.html.twig', [
            'audience' => $audience, 'form' => $form, 'latest' => $latest,
        ], new Response(status: $form?->isSubmitted() && !$form->isValid() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
