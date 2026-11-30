<?php

namespace App\Command;

use App\Service\Ged\GedDeadlineReminder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Envoie les rappels d'échéance de réponse (J-3, veille, jour J, retard).
 * Sans danger si lancée plusieurs fois par jour : chaque rappel n'est envoyé qu'une fois.
 *
 *   php bin/console ged:reminders
 */
#[AsCommand(name: 'ged:reminders', description: 'Envoie les rappels d\'échéance de réponse des documents en circuit.')]
final class GedRemindersCommand extends Command
{
    public function __construct(private readonly GedDeadlineReminder $reminder)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sent = $this->reminder->run();

        foreach ($sent as $row) {
            $io->writeln(sprintf('  %s : %s', $row['document']->getNumber(), match ($row['level']) {
                GedDeadlineReminder::LEVEL_OVERDUE => sprintf('en retard de %d jour(s)', -$row['daysLeft']),
                GedDeadlineReminder::LEVEL_TODAY => 'échéance aujourd\'hui',
                GedDeadlineReminder::LEVEL_TOMORROW => 'échéance demain',
                default => sprintf('échéance dans %d jours', $row['daysLeft']),
            }));
        }
        $io->success(sprintf('%d rappel(s) envoyé(s).', \count($sent)));

        return Command::SUCCESS;
    }
}
