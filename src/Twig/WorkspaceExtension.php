<?php

namespace App\Twig;

use App\Entity\Employee;
use App\Repository\EmployeeRepository;
use App\Repository\TimeOffRepository;
use App\Security\TimeOffVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Données de la barre latérale « My Workspace » : équipe de l'utilisateur et demandes à traiter. */
final class WorkspaceExtension extends AbstractExtension
{
    private ?int $teamSize = null;
    private ?int $tasks = null;

    public function __construct(
        private readonly Security $security,
        private readonly EmployeeRepository $employees,
        private readonly TimeOffRepository $timeOffs,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('workspace_team_size', $this->teamSize(...)),
            new TwigFunction('workspace_task_count', $this->taskCount(...)),
        ];
    }

    public function teamSize(): int
    {
        return $this->teamSize ??= ($me = $this->me()) ? \count($this->employees->findTeamOf($me)) : 0;
    }

    public function taskCount(): int
    {
        return $this->tasks ??= ($me = $this->me())
            ? \count($this->timeOffs->findAwaitingFor($me, $this->security->isGranted(TimeOffVoter::HR_ROLE)))
            : 0;
    }

    private function me(): ?Employee
    {
        $user = $this->security->getUser();

        return $user instanceof Employee ? $user : null;
    }
}
