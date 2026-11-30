<?php

namespace App\Command;

use App\Entity\Employee;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(
    name: 'app:user:password:set',
    description: 'Définir ou réinitialiser le mot de passe d’un compte.'
)]
class SetUserPasswordCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'identifier',
            InputArgument::REQUIRED,
            'Adresse e-mail ou numéro de CIN du compte.'
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);

        $identifier = trim((string) $input->getArgument('identifier'));

        if ($identifier === '') {
            $io->error('Veuillez fournir une adresse e-mail ou un numéro de CIN.');

            return Command::INVALID;
        }

        // 1. Recherche du compte par e-mail.
        $user = $this->entityManager
            ->getRepository(User::class)
            ->findOneBy(['email' => $identifier]);

        $foundByCin = false;

        // 2. Sinon, recherche par numéro de CIN.
        if ($user === null) {
            $user = $this->entityManager
                ->getRepository(Employee::class)
                ->createQueryBuilder('e')
                ->innerJoin('e.person', 'p')
                ->andWhere('p.identityDocumentNumber = :identifier')
                ->setParameter('identifier', $identifier)
                ->getQuery()
                ->getOneOrNullResult();

            $foundByCin = $user !== null;
        }

        if ($user === null) {
            $io->error('Aucun compte trouvé pour cet e-mail ou ce numéro de CIN.');

            return Command::FAILURE;
        }

        $io->section('Modification du compte');

        $io->writeln(sprintf(
            'Compte trouvé : %s',
            $user->getEmail() ?: 'Sans adresse e-mail'
        ));

        // 3. Si le compte a été trouvé par CIN et n'a pas d'e-mail,
        // demander une adresse e-mail.
        $newEmail = null;

        if ($foundByCin && empty($user->getEmail())) {
            $io->note(
                'Ce compte ne possède pas encore d’adresse e-mail.'
            );

            $newEmail = $io->ask(
                'Adresse e-mail à associer au compte',
                null,
                function (?string $value): string {
                    $value = trim((string) $value);

                    $violations = $this->validator->validate(
                        $value,
                        [
                            new Assert\NotBlank(
                                message: 'L’adresse e-mail est obligatoire.'
                            ),
                            new Assert\Email(
                                message: 'Veuillez saisir une adresse e-mail valide.'
                            ),
                            new Assert\Length(
                                max: 180,
                                maxMessage: 'L’adresse e-mail ne doit pas dépasser {{ limit }} caractères.'
                            ),
                        ]
                    );

                    if (count($violations) > 0) {
                        throw new \RuntimeException(
                            $violations[0]->getMessage()
                        );
                    }

                    $existingUser = $this->entityManager
                        ->getRepository(User::class)
                        ->findOneBy(['email' => $value]);

                    if ($existingUser !== null) {
                        throw new \RuntimeException(
                            'Cette adresse e-mail est déjà utilisée par un autre compte.'
                        );
                    }

                    return $value;
                }
            );

            $newEmail = trim($newEmail);

            $io->writeln('Adresse e-mail validée.');
        }

        // 4. Demander le nouveau mot de passe.
        $password = $io->askHidden(
            'Nouveau mot de passe (12 caractères minimum)',
            function (?string $value): string {
                if ($value === null || strlen($value) < 12) {
                    throw new \RuntimeException(
                        'Le mot de passe doit contenir au moins 12 caractères.'
                    );
                }

                return $value;
            }
        );

        // 5. Confirmer le mot de passe.
        $confirmation = $io->askHidden(
            'Confirmez le nouveau mot de passe'
        );

        if (!is_string($confirmation) || $password !== $confirmation) {
            $io->error('Les mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }

        // 6. Appliquer les modifications après les vérifications.
        if ($newEmail !== null) {
            $user->setEmail($newEmail);
        }

        $user->setPassword(
            $this->passwordHasher->hashPassword($user, $password)
        );

        // 7. Enregistrer l'e-mail et le mot de passe ensemble.
        $this->entityManager->flush();

        $io->success(sprintf(
            'Le mot de passe a été modifié avec succès pour le compte %s.',
            $user->getEmail() ?: $identifier
        ));

        return Command::SUCCESS;
    }
}
