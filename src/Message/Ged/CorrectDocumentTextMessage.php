<?php

namespace App\Message\Ged;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Demande de correction par l'IA du texte OCR d'un document (en arrière-plan).
 * Envoyé sur le transport « async » (table messenger_messages) : messenger.yaml n'est pas modifié.
 */
#[AsMessage('async')]
final class CorrectDocumentTextMessage
{
    public function __construct(
        public readonly int $documentId,
        public readonly ?int $requestedById = null,
    ) {
    }
}
