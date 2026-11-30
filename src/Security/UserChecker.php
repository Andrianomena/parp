<?php

namespace App\Security;

use App\Entity\User;
use App\Enum\UserStatusEnum;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Refuse la connexion d'un compte qui n'est pas actif (désactivé ou suspendu
 * depuis l'administration). Déclaré sur le pare-feu `main` (security.yaml).
 */
final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && $user->getStatus() !== UserStatusEnum::ACTIVE) {
            throw new CustomUserMessageAccountStatusException('Votre compte est désactivé. Contactez l’administrateur de l’application.');
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
