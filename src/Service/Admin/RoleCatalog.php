<?php

namespace App\Service\Admin;

use App\Entity\Role;
use App\Entity\User;
use App\Repository\RoleRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Catalogue des rôles regroupés par module, d'après la hiérarchie déclarée
 * dans security.yaml (ROLE_HR → ROLE_HR_VIEW, ROLE_HR_EDIT…).
 *
 * Les codes de rôle sont fixés par le code (fixtures et hiérarchie) :
 * l'administration n'en modifie que le libellé.
 */
final class RoleCatalog
{
    /** Rôles d'administration : seuls les super administrateurs les attribuent. */
    public const PRIVILEGED = ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_ALLOWED_TO_SWITCH'];

    private const ADMINISTRATION = 'ROLE_ADMIN';

    /**
     * @param array<string, list<string>> $hierarchy
     */
    public function __construct(
        private readonly RoleRepository $roles,
        #[Autowire('%security.role_hierarchy.roles%')]
        private readonly array $hierarchy,
    ) {
    }

    public static function isPrivileged(string $code): bool
    {
        return in_array($code, self::PRIVILEGED, true);
    }

    /** L'utilisateur détient-il, directement, un rôle d'administration ? */
    public static function holdsPrivilegedRole(User $user): bool
    {
        return array_intersect($user->getRoles(), self::PRIVILEGED) !== [];
    }

    /**
     * Rôles groupés par module, dans l'ordre de la hiérarchie.
     *
     * @return array<string, array{code: string, label: string, roles: list<Role>}>
     */
    public function groups(): array
    {
        $all = $this->roles->findBy([], ['code' => 'ASC']);
        $byCode = [];
        foreach ($all as $role) {
            $byCode[(string) $role->getCode()] = $role;
        }

        // Modules : entrées de la hiérarchie hors administration.
        $modules = array_values(array_diff(array_keys($this->hierarchy), self::PRIVILEGED));
        $groups = [self::ADMINISTRATION => ['code' => self::ADMINISTRATION, 'label' => 'Administration', 'roles' => []]];
        foreach ($modules as $module) {
            // Le rôle de module peut être absent de la base : on affiche alors son code.
            $groups[$module] = ['code' => $module, 'label' => isset($byCode[$module]) ? (string) $byCode[$module]->getName() : $module, 'roles' => []];
        }
        $groups['other'] = ['code' => 'other', 'label' => 'Autres rôles', 'roles' => []];

        foreach ($all as $role) {
            $groups[$this->moduleOf((string) $role->getCode(), $modules)]['roles'][] = $role;
        }

        return array_filter($groups, static fn (array $group): bool => $group['roles'] !== []);
    }

    /** @param list<string> $modules */
    private function moduleOf(string $code, array $modules): string
    {
        if (self::isPrivileged($code)) {
            return self::ADMINISTRATION;
        }
        foreach ($modules as $module) {
            if ($code === $module || in_array($code, $this->hierarchy[$module] ?? [], true) || str_starts_with($code, $module.'_')) {
                return $module;
            }
        }

        return 'other';
    }
}
