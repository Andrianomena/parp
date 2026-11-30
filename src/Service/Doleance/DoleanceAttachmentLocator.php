<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use App\Entity\DoleanceAttachement;
use App\Repository\DoleanceAttachementRepository;

/**
 * Retrouve et localise les pièces jointes d'une doléance.
 *
 * Deux règles d'accès coexistent :
 * - back-office : la pièce doit appartenir à la doléance chargée ;
 * - suivi public : le code de suivi sert de secret d'accès.
 */
final class DoleanceAttachmentLocator
{
    public function __construct(
        private readonly DoleanceAttachementRepository $attachments,
        private readonly FileUploader $uploader,
    ) {
    }

    public function findForDoleance(Doleance $doleance, int $attachmentId): ?DoleanceAttachement
    {
        foreach ($doleance->getDoleanceAttachements() as $attachment) {
            if ($attachment instanceof DoleanceAttachement && $attachment->getId() === $attachmentId) {
                return $attachment;
            }
        }

        return null;
    }

    public function findForTrackingCode(string $trackingCode, int $attachmentId): ?DoleanceAttachement
    {
        $attachment = $this->attachments->find($attachmentId);

        return $attachment?->getDoleance()?->getTrackingCode() === $trackingCode ? $attachment : null;
    }

    /**
     * Chemin absolu du fichier, ou `null` s'il a disparu du disque.
     */
    public function path(DoleanceAttachement $attachment): ?string
    {
        $path = $this->uploader->getPath($attachment);

        return is_file($path) ? $path : null;
    }
}
