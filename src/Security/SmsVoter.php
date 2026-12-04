<?php

namespace App\Security;

use App\Entity\Consultation;
use App\Service\Sms\CurrentDoctor;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Règles d'accès du Service Médico-Social.
 *
 *  - Un médecin actif (ligne active dans la table doctor) a accès à tout le module : aucun rôle à lui attribuer.
 *  - Un non-médecin n'entre que si on lui a donné le rôle correspondant (ROLE_SMS_VIEW, ROLE_SMS_CREATE...).
 *  - Une consultation n'est accessible qu'au médecin qui l'a réalisée (un non-médecin ne la voit
 *    qu'avec ROLE_SMS_MANAGE).
 *  - La gestion de la liste des médecins revient au médecin chef ou à ROLE_SMS_MANAGE.
 */
final class SmsVoter extends Voter
{
    public const VIEW = 'SMS_VIEW';
    public const CREATE = 'SMS_CREATE';
    public const EDIT = 'SMS_EDIT';
    public const DELETE = 'SMS_DELETE';
    public const MANAGE = 'SMS_MANAGE';
    public const DOCTORS = 'SMS_DOCTORS';
    public const CONSULTATION = 'SMS_CONSULTATION';

    private const MODULE_ATTRIBUTES = [self::VIEW, self::CREATE, self::EDIT, self::DELETE, self::MANAGE];

    public function __construct(
        private readonly CurrentDoctor $currentDoctor,
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (self::CONSULTATION === $attribute) {
            return $subject instanceof Consultation;
        }

        return self::DOCTORS === $attribute || in_array($attribute, self::MODULE_ATTRIBUTES, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $roles = $this->roleHierarchy->getReachableRoleNames($token->getRoleNames());
        $doctor = $this->currentDoctor->get();

        if (self::CONSULTATION === $attribute) {
            /** @var Consultation $subject */
            if ($doctor !== null) {
                return $subject->getDoctor()?->getId() === $doctor->getId();
            }

            return in_array('ROLE_SMS_MANAGE', $roles, true);
        }

        if (self::DOCTORS === $attribute) {
            return ($doctor?->isAdmin() ?? false) || in_array('ROLE_SMS_MANAGE', $roles, true);
        }

        return $doctor !== null || in_array('ROLE_' . $attribute, $roles, true);
    }
}
