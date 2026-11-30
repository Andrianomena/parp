<?php

namespace App\Message\Ged;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Demande de traitement d'un document en arrière-plan :
 * extraction du texte (si absent) puis, si $analyze, analyse IA.
 * Envoyé sur le transport « async » (table messenger_messages).
 */
#[AsMessage('async')]
final class AnalyzeDocumentMessage
{
    public function __construct(
        public readonly int $documentId,
        public readonly bool $analyze = true,
        public readonly ?int $requestedById = null,
    ) {
    }
}
