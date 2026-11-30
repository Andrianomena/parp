<?php

namespace App\Command;

use App\Entity\Employee;
use App\Entity\Role;
use App\Entity\User;
use App\Entity\UserRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:user:role:add',
    description: 'Ajouter un rôle à un compte à partir de son e-mail ou de son CIN.'
)]
class AddUserRoleCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument(
                'identifier',
                InputArgument::REQUIRED,
                'Adresse e-mail ou numéro de CIN.'
            )
            ->addArgument(
                'role',
                InputArgument::REQUIRED,
                'Code du rôle à attribuer, par exemple ROLE_HR.'
            );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $identifier = trim((string) $input->getArgument('identifier'));
        $roleCode = strtoupper(trim((string) $input->getArgument('role')));

        if ($identifier === '') {
            $io->error('Veuillez fournir un e-mail ou un numéro de CIN.');

            return Command::INVALID;
        }

        if (!preg_match('/^ROLE_[A-Z0-9_]+$/', $roleCode)) {
            $io->error('Le code du rôle est invalide.');

            return Command::INVALID;
        }

        // 1. Recherche du compte par e-mail.
        $user = $this->entityManager
            ->getRepository(User::class)
            ->findOneBy(['email' => $identifier]);

        // 2. Si aucun compte n'est trouvé, recherche par CIN.
        if ($user === null) {
            $user = $this->entityManager
                ->getRepository(Employee::class)
                ->createQueryBuilder('e')
                ->innerJoin('e.person', 'p')
                ->andWhere('p.identityDocumentNumber = :cin')
                ->setParameter('cin', $identifier)
                ->getQuery()
                ->getOneOrNullResult();
        }

        if ($user === null) {
            $io->error('Aucun compte ne correspond à cet identifiant.');

            return Command::FAILURE;
        }

        // 3. Vérification de l'existence du rôle.
        $role = $this->entityManager
            ->getRepository(Role::class)
            ->findOneBy(['code' => $roleCode]);

        if ($role === null) {
            $io->error(sprintf(
                'Le rôle "%s" n’existe pas dans la base de données.',
                $roleCode
            ));

            return Command::FAILURE;
        }

        // 4. Éviter d'attribuer deux fois le même rôle.
        foreach ($user->getUserRoles() as $userRole) {
            if ($userRole->getRole()->getCode() === $roleCode) {
                $io->warning(sprintf(
                    'Le compte possède déjà le rôle %s.',
                    $roleCode
                ));

                return Command::SUCCESS;
            }
        }

        // 5. Création de l'association UserRole.
        $userRole = new UserRole();
        $userRole->setUser($user);
        $userRole->setRole($role);

        $user->addUserRole($userRole);

        $this->entityManager->persist($userRole);
        $this->entityManager->flush();

        $io->success(sprintf(
            'Le rôle %s a été attribué au compte %s.',
            $roleCode,
            $user->getEmail() ?: $identifier
        ));

        return Command::SUCCESS;
    }
}