<?php

namespace App\Security;

use App\Entity\Employee;
use App\Entity\TimeOff;
use App\Enum\TimeOffStatusEnum;
use App\Service\Grh\TimeOffManager;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Qui peut statuer sur une demande de congé / permission :
 * - étape « supérieur » : le supérieur hiérarchique (ou responsable du département) de l'employé ;
 * - étape « GRH » : les détenteurs de ROLE_HR_APPROVE, qui peuvent aussi statuer à l'étape précédente ;
 * - personne ne statue sur sa propre demande.
 */
final class TimeOffVoter extends Voter
{
    public const DECIDE = 'TIME_OFF_DECIDE';
    public const HR_ROLE = 'ROLE_HR_APPROVE';

    public function __construct(
        private readonly TimeOffManager $manager,
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::DECIDE === $attribute && $subject instanceof TimeOff;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Employee || !$subject->isPending()) {
            return false;
        }

        if ($user->getId() === $subject->getEmployee()?->getId()) {
            return false;
        }

        if (in_array(self::HR_ROLE, $this->roleHierarchy->getReachableRoleNames($token->getRoleNames()), true)) {
            return true;
        }

        return $subject->getStatus() === TimeOffStatusEnum::PENDING
            && $this->manager->approverFor($subject->getEmployee())?->getId() === $user->getId();
    }
}
