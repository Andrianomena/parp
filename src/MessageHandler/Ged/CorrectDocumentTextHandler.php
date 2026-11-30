<?php

namespace App\MessageHandler\Ged;

use App\Entity\Document;
use App\Entity\User;
use App\Message\Ged\CorrectDocumentTextMessage;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\GedNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Corrige le texte OCR d'un document en arrière-plan, puis prévient la personne qui l'a demandé.
 */
#[AsMessageHandler]
final class CorrectDocumentTextHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentAiQueue $queue,
        private readonly GedNotifier $notifier,
    ) {
    }

    public function __invoke(CorrectDocumentTextMessage $message): void
    {
        $document = $this->em->find(Document::class, $message->documentId);
        if ($document === null) {
            return;
        }

        $requester = $message->requestedById ? $this->em->find(User::class, $message->requestedById) : null;
        $recipient = $requester ?? $document->getAuthor();

        try {
            $stats = $this->queue->runCorrection($document, $requester);
            $this->notifier->notifyUser($recipient, $document, 'ai_done', sprintf(
                'Texte corrigé par l\'IA : %s — lisibilité %d %% → %d %%',
                $document->getNumber(), round($stats['before'] * 100), round($stats['after'] * 100)
            ));
        } catch (\RuntimeException $e) {
            $this->queue->setError($document, 'Correction du texte : '.$e->getMessage());
            $this->notifier->notifyUser($recipient, $document, 'ai_error',
                sprintf('Échec de la correction du texte de %s : %s', $document->getNumber(), mb_substr($e->getMessage(), 0, 150)));
        } finally {
            $this->queue->clearCorrectionPending($document);
            $this->em->flush();
        }
    }
}
