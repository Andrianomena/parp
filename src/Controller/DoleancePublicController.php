<?php

namespace App\Controller;

use App\Entity\Doleance;
use App\Entity\OpposingParty;
use App\Form\Data\DoleanceIdentityData;
use App\Form\DoleanceType;
use App\Repository\DoleanceRepository;
use App\Service\Doleance\DoleanceCreator;
use App\Service\Doleance\DoleancePdfGenerator;
use App\Service\Person\ContactAlreadyUsedException;
use App\Service\Person\IdentityMismatchException;
use App\Service\Person\IdentityWarning;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/grievances', name: 'app_doleance_')]
final class DoleancePublicController extends AbstractController
{
    public function __construct(private readonly DoleanceCreator $creator)
    {
    }

    #[Route('/', name: 'index')]
    public function index(): Response
    {
        return $this->render('public/doleance/index.html.twig');
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $doleance = new Doleance();

        if (!$request->isMethod('POST')) {
            $doleance->addOpposingParty(new OpposingParty());
        }

        if ($request->isMethod('POST') && $this->hasOversizedPayload($request)) {
            $this->addFlash('danger', 'Les fichiers envoyés dépassent la taille totale autorisée. Le formulaire a été réinitialisé : veuillez le remplir à nouveau avec des fichiers plus légers.');
        }

        $form = $this->createForm(DoleanceType::class, $doleance);
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('public/doleance/new.html.twig', ['form' => $form]);
        }

        /** @var DoleanceIdentityData $identity */
        $identity = $form->get('identity')->getData();

        try {
            $resolution = $this->creator->create(
                $doleance,
                $identity->toIdentityData(),
                $form->get('attachments')->getData() ?? [],
            );
        } catch (ContactAlreadyUsedException $exception) {
            $form->get('identity')->addError(new FormError($exception->getMessage()));

            return $this->render('public/doleance/new.html.twig', ['form' => $form]);
        } catch (IdentityMismatchException|\InvalidArgumentException $exception) {
            $form->get('identity')->addError(new FormError($exception->getMessage()));

            return $this->render('public/doleance/new.html.twig', ['form' => $form]);
        } catch (\Throwable) {
            $this->addFlash('danger', 'Une erreur est survenue lors de l\'enregistrement. Veuillez réessayer.');

            return $this->render('public/doleance/new.html.twig', ['form' => $form]);
        }

        foreach ($resolution->warnings as $warning) {
            $this->addFlash('warning', $this->identityWarningMessage($warning));
        }

        $request->getSession()->set('last_tracking_code', $doleance->getTrackingCode());

        return $this->redirectToRoute('app_doleance_confirmation');
    }

    #[Route('/confirmation', name: 'confirmation', methods: ['GET'])]
    public function confirmation(Request $request): Response
    {
        $code = $request->getSession()->get('last_tracking_code');

        // Accès direct sans dépôt récent : retour à l'accueil
        if (!$code) {
            return $this->redirectToRoute('app_doleance_index');
        }

        return $this->render('public/doleance/confirmation.html.twig', ['code' => $code]);
    }

    #[Route('/confirmation/pdf', name: 'confirmation_pdf', methods: ['GET'])]
    public function confirmationPdf(
        Request $request,
        DoleanceRepository $doleances,
        DoleancePdfGenerator $generator,
    ): Response {
        $code = $request->getSession()->get('last_tracking_code');

        // Le récapitulatif suit un dépôt : le code vient de la session, jamais
        // de l'URL, donc aucun dossier ne peut être consulté au hasard.
        if (!\is_string($code) || '' === $code) {
            return $this->redirectToRoute('app_doleance_index');
        }

        $doleance = $doleances->findOneByTrackingCode($code);

        if ($doleance === null) {
            return $this->redirectToRoute('app_doleance_index');
        }

        return $generator->download($doleance);
    }

    /**
     * Message affiché après le dépôt lorsqu'un contact non bloquant n'a pas pu
     * être enregistré.
     */
    private function identityWarningMessage(IdentityWarning $warning): string
    {
        return match ($warning) {
            IdentityWarning::PHONE_ALREADY_USED => 'Votre numéro de téléphone n’a pas été enregistré : il est déjà utilisé par une autre personne.',
        };
    }

    /**
     * Détecte un POST dont le corps a été vidé par PHP : signe que la taille
     * totale des fichiers dépasse la limite `post_max_size`.
     */
    private function hasOversizedPayload(Request $request): bool
    {
        return $request->request->count() === 0
            && $request->files->count() === 0
            && (int) $request->server->get('CONTENT_LENGTH') > 0;
    }
}
