<?php

namespace App\Controller\Doleance;

use App\Form\TrackingType;
use App\Repository\DoleanceRepository;
use App\Service\Doleance\DoleanceAttachmentLocator;
use App\Service\Doleance\DoleanceTimeline;
use App\Service\Doleance\TrackingCode;
use App\Service\Http\ClientRateLimiter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/grievances', name: 'app_doleance_')]
class SuiviController extends AbstractController
{
    #[Route('/tracking', name: 'suivi', methods: ['GET', 'POST'])]
    public function suivi(Request $request): Response
    {
        $form = $this->createForm(TrackingType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->redirectToRoute('app_doleance_show', [
                'tracking_code' => TrackingCode::normalize((string) $form->get('code')->getData()),
            ]);
        }

        return $this->render('public/doleance/suivi/suivi.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/tracking/{tracking_code}', name: 'show', methods: ['GET'])]
    public function show(
        string $tracking_code,
        Request $request,
        DoleanceRepository $repository,
        RateLimiterFactoryInterface $trackingLimiter,
        ClientRateLimiter $rateLimiter,
        DoleanceTimeline $timeline,
    ): Response {
        try {
            // URL saisie à la main : normalise puis vérifie le format.
            $code = TrackingCode::fromString($tracking_code);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('danger', $exception->getMessage());

            return $this->redirectToRoute('app_doleance_suivi');
        }

        if (!$rateLimiter->consume($trackingLimiter, $request)) {
            return $this->render('public/doleance/suivi/show.html.twig', [
                'tracking_code' => $code->value,
                'doleance' => null,
                'timeline' => [],
                'limited' => true,
            ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
        }

        $doleance = $repository->findOneByTrackingCode($code->value);

        return $this->render('public/doleance/suivi/show.html.twig', [
            'tracking_code' => $code->value,
            'doleance' => $doleance,
            'timeline' => $doleance !== null ? $timeline->forDoleance($doleance) : [],
            'limited' => false,
        ], new Response(status: $doleance ? Response::HTTP_OK : Response::HTTP_NOT_FOUND));
    }

    #[Route(
        '/tracking/{tracking_code}/attachment/{id}',
        name: 'attachment',
        methods: ['GET'],
        requirements: ['tracking_code' => 'DOL-\d{8}-[A-F0-9]{6}', 'id' => '\d+'],
    )]
    public function download(
        string $tracking_code,
        int $id,
        Request $request,
        DoleanceAttachmentLocator $attachments,
        RateLimiterFactoryInterface $attachmentLimiter,
        ClientRateLimiter $rateLimiter,
    ): BinaryFileResponse {
        // Le code de suivi est le secret d'accès : sans lui, l'identifiant seul ne suffit pas.
        $code = TrackingCode::normalize($tracking_code);

        if (!$rateLimiter->consume($attachmentLimiter, $request)) {
            throw new TooManyRequestsHttpException();
        }

        $attachment = $attachments->findForTrackingCode($code, $id);

        if ($attachment === null) {
            throw new NotFoundHttpException('Pièce jointe introuvable.');
        }

        $path = $attachments->path($attachment);

        if ($path === null) {
            throw new NotFoundHttpException('Fichier introuvable.');
        }

        return $this->file($path, $attachment->getOriginalName(), ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }
}
