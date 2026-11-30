<?php

namespace App\Service\Ged;

use App\Entity\Document;
use App\Enum\DocumentStatusEnum;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rappels d'échéance : quand l'expéditeur a fixé une date de réponse souhaitée, l'entité de l'étape
 * en cours est prévenue à l'avance (3 jours avant, la veille, le jour même), puis en cas de retard
 * (l'expéditeur est alors prévenu aussi). Chaque rappel n'est envoyé qu'une fois par étape.
 *
 * Lancé par la commande ged:reminders (le worker bin\ged-worker.bat l'exécute à chaque redémarrage, soit toutes les heures).
 */
final class GedDeadlineReminder
{
    public const LEVEL_SOON = 1;      // J-3
    public const LEVEL_TOMORROW = 2;  // veille
    public const LEVEL_TODAY = 3;     // jour J
    public const LEVEL_OVERDUE = 4;   // retard

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentWorkflow $workflow,
        private readonly GedNotifier $notifier,
    ) {
    }

    /**
     * Niveau de rappel attendu selon le nombre de jours restants (0 = rien à envoyer).
     */
    public static function levelFor(int $daysLeft): int
    {
        return match (true) {
            $daysLeft < 0 => self::LEVEL_OVERDUE,
            $daysLeft === 0 => self::LEVEL_TODAY,
            $daysLeft === 1 => self::LEVEL_TOMORROW,
            $daysLeft <= 3 => self::LEVEL_SOON,
            default => 0,
        };
    }

    /**
     * @return list<array{document: Document, level: int, daysLeft: int}> rappels envoyés
     */
    public function run(?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');

        /** @var Document[] $documents */
        $documents = $this->em->createQueryBuilder()
            ->select('d')
            ->from(Document::class, 'd')
            ->where('d.status = :inCircuit')
            ->andWhere('d.archived = false')
            ->andWhere('d.responseDueAt IS NOT NULL')
            ->setParameter('inCircuit', DocumentStatusEnum::IN_CIRCUIT->value)
            ->getQuery()
            ->getResult();

        $sent = [];
        foreach ($documents as $document) {
            $daysLeft = $document->getDaysUntilDue($today);
            $level = self::levelFor((int) $daysLeft);

            // Nouvelle étape depuis le dernier rappel : on repart de zéro pour la nouvelle entité
            if ($document->getReminderStep() !== $document->getStepIndex()) {
                $document->setReminderStep($document->getStepIndex())->setReminderLevel(0);
            }
            if ($level === 0 || $level <= $document->getReminderLevel()) {
                continue;
            }

            // Étapes en parallèle (avis) : chaque département qui n'a pas encore répondu est relancé
            $waiting = $this->workflow->pendingCurrentSteps($document);
            $due = $document->getResponseDueAt()?->format('d/m/Y');
            $label = sprintf('%s — %s', $document->getNumber(), $document->getTitle());
            $message = match ($level) {
                self::LEVEL_OVERDUE => sprintf('En retard de %d jour(s) : %s (réponse souhaitée avant le %s)', -$daysLeft, $label, $due),
                self::LEVEL_TODAY => sprintf('Échéance aujourd’hui : %s', $label),
                self::LEVEL_TOMORROW => sprintf('Échéance demain (%s) : %s', $due, $label),
                default => sprintf('Échéance dans %d jours (%s) : %s', $daysLeft, $due, $label),
            };

            foreach ($waiting as $step) {
                $this->notifier->notifyDepartment($step->getDepartment(), $document, $level === self::LEVEL_OVERDUE ? 'overdue' : 'deadline', $message);
            }
            if ($level === self::LEVEL_OVERDUE) {
                $names = implode(', ', array_filter(array_map(static fn ($s) => $s->getDepartment()?->getName(), $waiting)));
                $this->notifier->notifyUser($document->getAuthor(), $document, 'overdue', sprintf(
                    '%s attend toujours une réponse de %s (échéance du %s dépassée).',
                    $document->getNumber(), $names !== '' ? $names : 'l’entité concernée', $due
                ));
            }

            $document->setReminderLevel($level);
            $sent[] = ['document' => $document, 'level' => $level, 'daysLeft' => (int) $daysLeft];
        }

        $this->em->flush();

        return $sent;
    }
}
