<?php

namespace App\Controller\Ged;

use App\Entity\Document;
use App\Enum\ValidationActionEnum;
use App\Service\Ged\DocumentAi;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\DocumentFiles;
use App\Service\Ged\DocumentPageData;
use App\Service\Ged\DocumentWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Actions IA sur un document : extraction du texte, analyse, application des suggestions, questions.
 */
#[Route('/ged/documents/{id<\d+>}/ai', name: 'ged_ai_')]
#[IsGranted('ROLE_USER')]
final class AiController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentWorkflow $workflow,
        private readonly DocumentFiles $files,
        private readonly DocumentAi $ai,
        private readonly DocumentPageData $pageData,
        private readonly DocumentAiQueue $aiQueue,
    ) {
    }

    #[Route('/extract', name: 'extract', methods: ['POST'])]
    public function extract(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->isOwner($document) || $this->workflow->isAdmin() || $this->workflow->canAct($document));

        $result = $this->files->extractText($document);
        if ($result['text'] === null) {
            $this->addFlash('error', 'Texte non extrait : '.$result['error']);
        } else {
            $document->setUpdatedAt(new \DateTimeImmutable());
            $this->em->flush();
            $this->addFlash('success', sprintf('Texte extrait (%s caractères, méthode : %s).', number_format(mb_strlen($result['text']), 0, ',', ' '), $result['method'] === 'ocr' ? 'OCR' : $result['method']));
        }

        return $this->back($document);
    }

    #[Route('/correct', name: 'correct', methods: ['POST'])]
    public function correct(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->isOwner($document) || $this->workflow->isAdmin() || $this->workflow->canAct($document));

        if (!$this->ai->enabled()) {
            $this->addFlash('error', 'L\'IA est désactivée sur ce serveur.');

            return $this->back($document);
        }
        if (trim((string) $document->getOcrContent()) === '') {
            $this->addFlash('error', 'Aucun texte à corriger : cliquez d\'abord sur « Extraire le texte ».');

            return $this->back($document);
        }
        if ($this->aiQueue->correctionPendingSince($document)) {
            $this->addFlash('success', 'Une correction est déjà en cours pour ce document.');

            return $this->back($document);
        }

        try {
            if ($this->aiQueue->scheduleCorrection($document, $this->workflow->user())) {
                $this->addFlash('success', 'Correction du texte lancée en arrière-plan. Comptez environ une minute par page ; vous recevrez une notification à la fin.');
            } else {
                $this->addFlash('success', 'Texte corrigé par l\'IA.');
            }
        } catch (\RuntimeException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($document);
    }

    #[Route('/analyze', name: 'analyze', methods: ['POST'])]
    public function analyze(Document $document, Request $request): Response
    {
        $this->guard($request, $document, true);

        if ($this->aiQueue->isAsync()) {
            if ($this->aiQueue->pendingSince($document)) {
                $this->addFlash('success', 'Une analyse est déjà en cours pour ce document.');
            } else {
                $this->aiQueue->schedule($document, true, $this->workflow->user());
                $this->addFlash('success', 'Analyse IA lancée en arrière-plan. Vous recevrez une notification à la fin (1 à 3 minutes).');
            }

            return $this->back($document);
        }

        try {
            $this->aiQueue->clearError($document);
            $this->aiQueue->runNow($document, $this->workflow->user(), true);
            $this->addFlash('success', 'Analyse IA terminée. Consultez le résumé et les suggestions.');
        } catch (\RuntimeException $e) {
            $this->em->flush(); // conserve le texte extrait même si l'IA a échoué
            $this->addFlash('error', $e->getMessage());
        }

        return $this->back($document);
    }

    #[Route('/apply', name: 'apply', methods: ['POST'])]
    public function apply(Document $document, Request $request): Response
    {
        $this->guard($request, $document, $this->workflow->canEdit($document));

        $insight = $this->ai->insightFor($document);
        if (!$insight) {
            $this->addFlash('error', 'Aucune analyse IA pour ce document.');

            return $this->back($document);
        }

        $fields = array_values(array_filter((array) $request->request->all('fields'), 'is_string'));
        $changed = $this->ai->apply($document, $insight, $fields);

        // Ajouter l'entité suggérée comme étape du circuit
        if ($request->request->getBoolean('add_step') && $insight->getSuggestedDepartment()) {
            $exists = false;
            foreach ($document->getSteps() as $step) {
                $exists = $exists || $step->getDepartment()?->getId() === $insight->getSuggestedDepartment()->getId();
            }
            if (!$exists) {
                $this->workflow->addStep($document, $insight->getSuggestedDepartment());
                $changed[] = 'étape « '.$insight->getSuggestedDepartment()->getName().' » ajoutée au circuit';
            }
        }

        if (!$changed) {
            $this->addFlash('warning', 'Aucune suggestion sélectionnée.');

            return $this->back($document);
        }

        $this->workflow->log($document, ValidationActionEnum::UPDATE, null, null, 'Suggestions IA appliquées : '.implode(', ', $changed));
        $this->em->flush();
        $this->addFlash('success', 'Suggestions appliquées : '.implode(', ', $changed).'.');

        return $this->back($document);
    }

    #[Route('/ask', name: 'ask', methods: ['POST'])]
    public function ask(Document $document, Request $request): Response
    {
        $this->guard($request, $document, true);
        @set_time_limit(900);

        $question = trim((string) $request->request->get('question', ''));
        $answer = null;
        $error = null;

        if ($question === '') {
            $error = 'Saisissez une question.';
        } else {
            try {
                $answer = $this->ai->ask($document, mb_substr($question, 0, 1000));
            } catch (\RuntimeException $e) {
                $error = $e->getMessage();
            }
        }

        return $this->render('ged/document/show.html.twig', $this->pageData->build($document, [
            'aiQuestion' => $question,
            'aiAnswer' => $answer,
            'aiAnswerInfo' => $answer !== null ? $this->ai->lastAskInfo() : null,
            'aiError' => $error,
        ]));
    }

    private function guard(Request $request, Document $document, bool $allowed): void
    {
        if (!$this->isCsrfTokenValid('ged'.$document->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide. Rechargez la page et réessayez.');
        }
        if (!$allowed) {
            throw $this->createAccessDeniedException('Vous n\'avez pas le droit d\'effectuer cette action sur ce document.');
        }
    }

    private function back(Document $document): Response
    {
        return $this->redirectToRoute('ged_documents_show', ['id' => $document->getId()], Response::HTTP_SEE_OTHER);
    }
}
