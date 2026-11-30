<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use App\Entity\DoleanceHistory;
use App\Entity\Person;
use App\Enum\StatutDoleance;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Enregistre un changement de statut et son historique.
 *
 * Un statut inchangé n'écrit aucun historique : c'est une règle métier qui ne
 * doit pas dépendre du contrôleur.
 */
final readonly class DoleanceStatusUpdater
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    /**
     * @return bool `true` si un changement a été enregistré, `false` si le statut était identique
     */
    public function update(
        Doleance $doleance,
        ?StatutDoleance $previousStatus,
        ?string $comment,
        ?Person $author,
    ): bool {
        $newStatus = $doleance->getStatus();

        if ($newStatus === null || $previousStatus === $newStatus) {
            return false;
        }

        $comment = $comment !== null ? trim($comment) : '';

        $history = (new DoleanceHistory())
            ->setAuthor($author)
            ->setFromStatus($previousStatus)
            ->setToStatus($newStatus)
            ->setComment($comment !== '' ? $comment : null);

        $doleance->addHistory($history);
        $this->entityManager->persist($history);
        $this->entityManager->flush();

        return true;
    }
}
