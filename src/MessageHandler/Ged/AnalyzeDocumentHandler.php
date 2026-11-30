<?php

namespace App\MessageHandler\Ged;

use App\Entity\Document;
use App\Entity\User;
use App\Message\Ged\AnalyzeDocumentMessage;
use App\Service\Ged\DocumentAiQueue;
use App\Service\Ged\GedNotifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Traite un document en arrière-plan (lancé par : php bin/console messenger:consume async).
 * Une erreur « métier » (Ollama arrêté, texte illisible...) est signalée à l'utilisateur
 * sans relancer le traitement en boucle.
 */
#[AsMessageHandler]
final class AnalyzeDocumentHandler
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentAiQueue $queue,
        private readonly GedNotifier $notifier,
    ) {
    }

    public function __invoke(AnalyzeDocumentMessage $message): void
    {
        $document = $this->em->find(Document::class, $message->documentId);
        if ($document === null) {
            return; // document supprimé entre-temps
        }

        $requester = $message->requestedById ? $this->em->find(User::class, $message->requestedById) : null;
        $recipient = $requester ?? $document->getAuthor();

        try {
            $this->queue->runNow($document, $requester, $message->analyze);

            if ($message->analyze) {
                $this->notifier->notifyUser($recipient, $document, 'ai_done',
                    sprintf('Analyse IA terminée : %s — %s', $document->getNumber(), $document->getTitle()));
            }
        } catch (\RuntimeException $e) {
            $this->queue->setError($document, $e->getMessage());
            $this->notifier->notifyUser($recipient, $document, 'ai_error',
                sprintf('Échec de l\'analyse IA de %s : %s', $document->getNumber(), mb_substr($e->getMessage(), 0, 150)));
        } finally {
            $this->queue->clearPending($document);
            $this->em->flush();
        }
    }
}
