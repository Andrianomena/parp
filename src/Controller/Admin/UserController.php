<?php

namespace App\Controller\Admin;

use App\Entity\Employee;
use App\Entity\User;
use App\Enum\UserStatusEnum;
use App\Form\Admin\PasswordResetType;
use App\Form\Admin\UserAccountType;
use App\Form\Admin\UserRolesType;
use App\Repository\UserRepository;
use App\Service\Admin\AdminRuleException;
use App\Service\Admin\RoleCatalog;
use App\Service\Admin\UserAdministration;
use Knp\Component\Pager\PaginatorInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes utilisateurs : ouverture, statut, rôles et mot de passe. Les règles
 * (élévation de privilèges, verrouillage de son propre compte) sont dans
 * {@see UserAdministration}.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/users', name: 'admin_users_')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserAdministration $administration,
        private readonly RoleCatalog $catalog,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request, UserRepository $users, PaginatorInterface $paginator): Response
    {
        $search = $request->query->getString('q');
        $account = in_array($request->query->getString('account'), ['with', 'without'], true) ? $request->query->getString('account') : null;
        $status = UserStatusEnum::tryFrom($request->query->getString('status'));

        return $this->render('admin/user/index.html.twig', [
            'pagination' => $paginator->paginate($users->adminSearch($search, $account, $status), max(1, $request->query->getInt('page', 1)), 25),
            'filters' => ['q' => $search, 'account' => $account, 'status' => $status?->value],
            'statuses' => UserStatusEnum::cases(),
        ]);
    }

    #[Route('/{id<\d+>}', name: 'show', methods: ['GET', 'POST'])]
    public function show(Employee $employee, Request $request, FormFactoryInterface $forms): Response
    {
        $actor = $this->currentUser();
        $canManage = $this->administration->canManage($employee);
        $hasAccount = UserAdministration::hasAccount($employee);
        $roleOptions = ['groups' => $this->catalog->groups(), 'allow_privileged' => $this->administration->actorIsSuperAdmin()];
        $currentRoles = array_values(array_filter(array_map(static fn ($link) => $link->getRole(), $employee->getUserRoles()->toArray())));

        $accountForm = $canManage && !$hasAccount
            ? $forms->createNamed('account', UserAccountType::class, ['email' => $employee->getEmail(), 'access' => ['roles' => $currentRoles]], $roleOptions)
            : null;
        $rolesForm = $canManage && $hasAccount
            ? $forms->createNamed('roles', UserRolesType::class, ['roles' => $currentRoles], $roleOptions)
            : null;
        $passwordForm = $canManage && $hasAccount ? $forms->createNamed('password_reset', PasswordResetType::class) : null;

        foreach (array_filter([$accountForm, $rolesForm, $passwordForm]) as $form) {
            $form->handleRequest($request);
            if (!$form->isSubmitted() || !$form->isValid()) {
                continue;
            }
            $data = $form->getData();
            try {
                match ($form) {
                    $accountForm => $this->administration->createAccount($employee, $data['email'], $data['password'], $this->privilegedKept($data['access']['roles'], $currentRoles), $actor),
                    $rolesForm => $this->administration->updateRoles($employee, $this->privilegedKept($data['roles'], $currentRoles), $actor),
                    $passwordForm => $this->administration->resetPassword($employee, $data['password']),
                };
                $this->addFlash('success', match ($form) {
                    $accountForm => 'Compte ouvert : communiquez le mot de passe provisoire à l’utilisateur.',
                    $rolesForm => 'Rôles enregistrés. Ils s’appliquent à la prochaine requête de l’utilisateur.',
                    $passwordForm => 'Mot de passe réinitialisé : communiquez-le à l’utilisateur.',
                });

                return $this->redirectToRoute('admin_users_show', ['id' => $employee->getId()], Response::HTTP_SEE_OTHER);
            } catch (AdminRuleException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        $invalid = array_filter(array_filter([$accountForm, $rolesForm, $passwordForm]), static fn ($form) => $form->isSubmitted() && !$form->isValid());

        return $this->render('admin/user/show.html.twig', [
            'employee' => $employee,
            'hasAccount' => $hasAccount,
            'canManage' => $canManage,
            'isSelf' => $employee->getId() === $actor->getId(),
            'accountForm' => $accountForm,
            'rolesForm' => $rolesForm,
            'passwordForm' => $passwordForm,
            'statuses' => UserStatusEnum::cases(),
        ], new Response(status: $invalid !== [] ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/{id<\d+>}/status', name: 'status', methods: ['POST'])]
    public function status(Employee $employee, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('user-status-'.$employee->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton de sécurité invalide.');
        }
        $status = UserStatusEnum::tryFrom($request->getPayload()->getString('status'))
            ?? throw $this->createNotFoundException('Statut inconnu.');
        try {
            $this->administration->setStatus($employee, $status, $this->currentUser());
            $this->addFlash('success', sprintf('Statut du compte : %s.', $status->label()));
        } catch (AdminRuleException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_users_show', ['id' => $employee->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * Sans le droit de super administrateur, les cases des rôles d'administration
     * sont désactivées et donc absentes de l'envoi : on conserve ceux déjà détenus.
     *
     * @param iterable<\App\Entity\Role> $submitted
     * @param list<\App\Entity\Role>     $current
     *
     * @return list<\App\Entity\Role>
     */
    private function privilegedKept(iterable $submitted, array $current): array
    {
        $roles = is_array($submitted) ? $submitted : iterator_to_array($submitted);
        if (!$this->administration->actorIsSuperAdmin()) {
            $roles = array_filter($roles, static fn ($role) => !RoleCatalog::isPrivileged((string) $role->getCode()));
            foreach ($current as $role) {
                if (RoleCatalog::isPrivileged((string) $role->getCode())) {
                    $roles[] = $role;
                }
            }
        }

        return array_values($roles);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
