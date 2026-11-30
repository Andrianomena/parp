<?php

namespace App\Service\Admin;

use App\Entity\Employee;
use App\Entity\Role;
use App\Entity\User;
use App\Entity\UserRole;
use App\Enum\UserStatusEnum;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Gestion des comptes par l'administration : création, statut, mot de passe
 * et rôles.
 *
 * Règles appliquées à chaque action :
 * - seul un super administrateur attribue ou retire ROLE_ADMIN,
 *   ROLE_SUPER_ADMIN ou ROLE_ALLOWED_TO_SWITCH, et gère le compte d'un
 *   utilisateur qui en détient un ;
 * - personne ne désactive son propre compte ni ne retire ses propres droits
 *   d'administration (pas de verrouillage accidentel).
 */
final class UserAdministration
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    /** Le compte peut-il se connecter (e-mail et mot de passe définis) ? */
    public static function hasAccount(User $user): bool
    {
        return trim((string) $user->getEmail()) !== '' && trim((string) $user->getPassword()) !== '';
    }

    public function actorIsSuperAdmin(): bool
    {
        return $this->authorization->isGranted('ROLE_SUPER_ADMIN');
    }

    /** L'administrateur courant peut-il gérer ce compte ? */
    public function canManage(User $target): bool
    {
        return !RoleCatalog::holdsPrivilegedRole($target) || $this->actorIsSuperAdmin();
    }

    /**
     * Ouvre un compte à un employé qui n'en a pas : e-mail, mot de passe
     * provisoire, statut actif et rôles initiaux.
     *
     * @param list<Role> $roles
     */
    public function createAccount(Employee $employee, string $email, string $plainPassword, array $roles, User $actor): void
    {
        if (self::hasAccount($employee)) {
            throw new AdminRuleException('Cet employé a déjà un compte : modifiez-le depuis sa fiche.');
        }
        $email = mb_strtolower(trim($email));
        $existing = $this->users->findOneBy(['email' => $email]);
        if ($existing !== null && $existing !== $employee) {
            throw new AdminRuleException('Cette adresse e-mail est déjà utilisée par un autre compte.');
        }

        $this->em->wrapInTransaction(function () use ($employee, $email, $plainPassword, $roles, $actor): void {
            $employee->setEmail($email)
                ->setPassword($this->hasher->hashPassword($employee, $plainPassword))
                ->setStatus(UserStatusEnum::ACTIVE);
            $this->applyRoles($employee, $roles, $actor);
        });
    }

    public function setStatus(User $target, UserStatusEnum $status, User $actor): void
    {
        $this->assertCanManage($target);
        if ($target->getId() === $actor->getId() && $status !== UserStatusEnum::ACTIVE) {
            throw new AdminRuleException('Vous ne pouvez pas désactiver votre propre compte.');
        }
        $target->setStatus($status);
        $this->em->flush();
    }

    public function resetPassword(User $target, string $plainPassword): void
    {
        $this->assertCanManage($target);
        if (trim((string) $target->getEmail()) === '') {
            throw new AdminRuleException('Ce compte n’a pas d’adresse e-mail : ouvrez d’abord un compte pour cet employé.');
        }
        $target->setPassword($this->hasher->hashPassword($target, $plainPassword));
        $this->em->flush();
    }

    /**
     * Remplace les rôles attribués directement à l'utilisateur.
     *
     * @param list<Role> $roles
     */
    public function updateRoles(User $target, array $roles, User $actor): void
    {
        $this->assertCanManage($target);
        $this->em->wrapInTransaction(fn () => $this->applyRoles($target, $roles, $actor));
    }

    /** @param list<Role> $roles */
    private function applyRoles(User $target, array $roles, User $actor): void
    {
        $wanted = [];
        foreach ($roles as $role) {
            $wanted[(string) $role->getCode()] = $role;
        }
        $current = [];
        foreach ($target->getUserRoles() as $link) {
            $current[(string) $link->getRole()?->getCode()] = $link;
        }

        $added = array_diff_key($wanted, $current);
        $removed = array_diff_key($current, $wanted);
        $privilegedChanges = array_filter(array_keys($added + $removed), RoleCatalog::isPrivileged(...));
        if ($privilegedChanges !== [] && !$this->actorIsSuperAdmin()) {
            throw new AdminRuleException(sprintf('Seul un super administrateur peut attribuer ou retirer : %s.', implode(', ', $privilegedChanges)));
        }
        if ($target->getId() === $actor->getId() && array_filter(array_keys($removed), RoleCatalog::isPrivileged(...)) !== []) {
            throw new AdminRuleException('Vous ne pouvez pas retirer vos propres droits d’administration.');
        }

        foreach ($removed as $link) {
            $target->getUserRoles()->removeElement($link);
            $this->em->remove($link);
        }
        foreach ($added as $role) {
            $link = (new UserRole())->setUser($target)->setRole($role);
            $target->getUserRoles()->add($link);
            $this->em->persist($link);
        }
    }

    private function assertCanManage(User $target): void
    {
        if (!$this->canManage($target)) {
            throw new AdminRuleException('Ce compte détient des droits d’administration : seul un super administrateur peut le modifier.');
        }
    }
}
