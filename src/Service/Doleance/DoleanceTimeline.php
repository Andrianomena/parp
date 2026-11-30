<?php

namespace App\Service\Doleance;

use App\Entity\Doleance;
use App\Entity\DoleanceHistory;
use App\Enum\StatutDoleance;

/**
 * Construit la chronologie publique d'une doléance.
 *
 * Seuls les événements destinés au plaignant sont exposés : le dépôt et les
 * changements de statut. Les commentaires, les auteurs et les notes internes
 * restent hors de la réponse publique.
 */
final readonly class DoleanceTimeline
{
    /**
     * @return list<array{date: \DateTimeInterface, title: string, description: string, status: ?StatutDoleance}>
     */
    public function forDoleance(Doleance $doleance): array
    {
        $events = [[
            'date' => $doleance->getCreatedAt() ?? new \DateTimeImmutable(),
            'title' => 'Dossier déposé',
            'description' => 'Votre doléance a bien été enregistrée. Conservez votre code de suivi pour consulter son avancement.',
            'status' => null,
        ]];

        foreach ($doleance->getHistory() as $entry) {
            $events[] = $this->fromHistory($entry);
        }

        // Tri croissant sur la date de l'événement.
        // -1 => la valeur de gauche est antérieure
        // 0  => les deux valeurs sont égales
        // 1  => la valeur de gauche est postérieure
        usort(
            $events,
            static fn (array $left, array $right): int => $left['date'] <=> $right['date'],
        );

        return $events;
    }

    /**
     * @return array{date: \DateTimeInterface, title: string, description: string, status: StatutDoleance}
     */
    private function fromHistory(DoleanceHistory $entry): array
    {
        return [
            'date' => $entry->getCreatedAt(),
            'title' => $entry->getToStatus()->getPublicTitle(),
            'description' => $entry->getToStatus()->getPublicDescription(),
            'status' => $entry->getToStatus(),
        ];
    }
}
