<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Crée un compte employé rattaché à une entité, pour tester les droits de la GED.
 *
 *   php bin/console ged:create-user daf@presidence.mg MotDePasse DAF --last-name=RAKOTO --first-name=Jean
 *   php bin/console ged:create-user admin2@presidence.mg MotDePasse DSI --admin
 */
#[AsCommand(name: 'ged:create-user', description: 'Crée un employé (compte de connexion) rattaché à une entité de la Présidence.')]
final class GedCreateUserCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse email (identifiant de connexion)')
            ->addArgument('password', InputArgument::REQUIRED, 'Mot de passe')
            ->addArgument('department', InputArgument::REQUIRED, 'Sigle (ex. DAF), id ou nom exact de l\'entité')
            ->addOption('last-name', null, InputOption::VALUE_REQUIRED, 'Nom', null)
            ->addOption('first-name', null, InputOption::VALUE_REQUIRED, 'Prénom', null)
            ->addOption('admin', null, InputOption::VALUE_NONE, 'Donner le rôle administrateur (ROLE_ADMIN)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = mb_strtolower(trim((string) $input->getArgument('email')));
        $password = (string) $input->getArgument('password');
        $departmentKey = trim((string) $input->getArgument('department'));

        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse email invalide.');

            return Command::FAILURE;
        }

        $department = $this->connection->fetchAssociative(
            'SELECT id, name, abbreviation FROM department WHERE abbreviation = ? OR name = ? OR id = ? LIMIT 1',
            [$departmentKey, $departmentKey, ctype_digit($departmentKey) ? (int) $departmentKey : 0]
        );
        if (!$department) {
            $io->error(sprintf('Entité « %s » introuvable. Entités disponibles :', $departmentKey));
            $io->table(['Id', 'Sigle', 'Nom'], $this->connection->fetchAllNumeric('SELECT id, abbreviation, name FROM department ORDER BY name'));

            return Command::FAILURE;
        }

        if ($this->connection->fetchOne('SELECT id FROM user WHERE email = ?', [$email])) {
            $io->error(sprintf('Un compte existe déjà avec l\'email %s.', $email));

            return Command::FAILURE;
        }

        $lastName = $input->getOption('last-name') ?: mb_strtoupper(explode('@', $email)[0]);
        $firstName = $input->getOption('first-name');
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $this->connection->beginTransaction();
        try {
            $this->connection->insert('person', ['last_name' => mb_substr($lastName, 0, 60), 'first_name' => $firstName ? mb_substr($firstName, 0, 60) : null, 'created_at' => $now]);
            $personId = (int) $this->connection->lastInsertId();

            $this->connection->insert('user', [
                'email' => $email,
                'password' => password_hash($password, \PASSWORD_BCRYPT, ['cost' => 13]),
                'status' => 'active',
                'discriminator' => 'employee',
            ]);
            $userId = (int) $this->connection->lastInsertId();

            $code = 'EMP'.str_pad((string) $userId, 4, '0', \STR_PAD_LEFT);
            while ($this->connection->fetchOne('SELECT id FROM employee WHERE code = ?', [$code])) {
                $code .= 'X';
            }

            // Colonnes réellement présentes dans employee (le schéma évolue avec le module GRH)
            $columns = array_map(static fn (array $c) => $c['Field'], $this->connection->fetchAllAssociative('SHOW COLUMNS FROM employee'));
            $employee = [
                'id' => $userId,
                'code' => $code,
                'created_at' => $now,
                'person_id' => $personId,
                'department_id' => (int) $department['id'],
            ];
            foreach (['badge_color' => 'green', 'badge_status' => 'assigned', 'spouse_employee' => 0] as $column => $value) {
                if (\in_array($column, $columns, true)) {
                    $employee[$column] = $value;
                }
            }
            $this->connection->insert('employee', $employee);

            if ($input->getOption('admin')) {
                $roleId = $this->connection->fetchOne("SELECT id FROM role WHERE code = 'ROLE_ADMIN' LIMIT 1");
                if (!$roleId) {
                    $this->connection->insert('role', ['code' => 'ROLE_ADMIN', 'name' => 'Administrateur']);
                    $roleId = $this->connection->lastInsertId();
                }
                $this->connection->insert('user_role', ['user_id' => $userId, 'role_id' => (int) $roleId]);
            }

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            $io->error('Création impossible : '.$e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf('Compte créé : %s — %s (%s)%s. Connexion sur /login.', $email, $department['name'], $department['abbreviation'], $input->getOption('admin') ? ' — administrateur' : ''));

        return Command::SUCCESS;
    }
}
