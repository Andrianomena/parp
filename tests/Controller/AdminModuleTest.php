<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\Sequence;
use App\Entity\UserRole;
use App\Enum\UserStatusEnum;
use App\Service\Admin\AdminRuleException;
use App\Service\Admin\UserAdministration;
use App\Service\Sequence\SequenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Module Administration : rôles, comptes utilisateurs, attributions et séquences.
 */
final class AdminModuleTest extends WebTestCase
{
    private const STRONG_PASSWORD = 'Tsara-Be!2026-Antsiva';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $suffix;
    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->suffix = bin2hex(random_bytes(5));
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $s = $this->suffix;

        $roles = [
            'admin' => (new Role())->setCode('ROLE_ADMIN')->setName('Administrateur '.$s),
            'super' => (new Role())->setCode('ROLE_SUPER_ADMIN')->setName('Super administrateur '.$s),
            'hr' => (new Role())->setCode('ROLE_HR')->setName('Ressources humaines '.$s),
            'custom' => (new Role())->setCode('ROLE_ZZTEST_'.strtoupper($s))->setName('Rôle de test '.$s),
        ];
        $employee = fn (string $name, ?string $email): Employee => (new Employee())
            ->setPerson((new Person())->setLastName($name.$s)->setFirstName('Test'))
            ->setCode($name.$s)->setEmail($email)->setStatus(UserStatusEnum::ACTIVE);
        $users = [
            'admin' => $employee('ADMIN', 'admin'.$s.'@example.test'),
            'super' => $employee('SUPER', 'super'.$s.'@example.test'),
            'otherAdmin' => $employee('AUTREADMIN', 'autreadmin'.$s.'@example.test'),
            'staff' => $employee('AGENT', 'agent'.$s.'@example.test'),
            'newcomer' => $employee('NOUVEAU', null),
        ];
        foreach (['admin', 'super', 'otherAdmin', 'staff'] as $key) {
            $users[$key]->setPassword($hasher->hashPassword($users[$key], self::STRONG_PASSWORD));
        }
        $links = [
            (new UserRole())->setUser($users['admin'])->setRole($roles['admin']),
            (new UserRole())->setUser($users['super'])->setRole($roles['super']),
            (new UserRole())->setUser($users['otherAdmin'])->setRole($roles['admin']),
        ];
        foreach ([...array_values($roles), ...array_values($users), ...$links] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        foreach ($roles as $key => $role) {
            $this->ids['role_'.$key] = $role->getId();
        }
        foreach ($users as $key => $user) {
            $this->ids[$key] = $user->getId();
        }
        $this->em->clear();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $userIds = array_intersect_key($this->ids, array_flip(['admin', 'super', 'otherAdmin', 'staff', 'newcomer']));
        $this->em->createQuery('DELETE '.UserRole::class.' ur WHERE ur.user IN (:ids)')->setParameter('ids', array_values($userIds))->execute();
        foreach ($userIds as $id) {
            if ($user = $this->em->find(Employee::class, $id)) {
                $this->em->remove($user);
            }
        }
        foreach (['role_admin', 'role_super', 'role_hr', 'role_custom'] as $key) {
            if ($role = $this->em->find(Role::class, $this->ids[$key])) {
                $this->em->remove($role);
            }
        }
        $this->em->flush();
        // Le test change le format de la séquence des badges : on le rétablit.
        $this->em->createQuery('UPDATE '.Sequence::class.' s SET s.format = :format WHERE s.name = :name')
            ->setParameters(['format' => SequenceGenerator::DEFINITIONS[SequenceGenerator::BADGE_PHYSICAL_NUMBER]['format'], 'name' => SequenceGenerator::BADGE_PHYSICAL_NUMBER])->execute();
        parent::tearDown();
    }

    public function testAccessIsReservedToAdministrators(): void
    {
        $this->login('staff');
        foreach (['/admin', '/admin/users', '/admin/roles', '/admin/sequences'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }

        $this->login('admin');
        foreach (['/admin' => 'Administration', '/admin/users' => 'Utilisateurs', '/admin/roles' => 'Rôles', '/admin/sequences' => 'Séquences'] as $url => $title) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorTextContains('.title h1', $title);
        }
        self::assertSelectorExists('a[href$="/admin"]', 'Lien « Administration » dans le menu.');
    }

    public function testRoleLabelCanBeRenamedButNotItsCode(): void
    {
        $this->login('admin');
        $crawler = $this->client->request('GET', '/admin/roles');
        self::assertSelectorTextContains('body', 'ROLE_ZZTEST_'.strtoupper($this->suffix));
        $crawler = $this->client->request('GET', '/admin/roles/'.$this->ids['role_custom'].'/edit');
        self::assertCount(0, $crawler->filter('input[name$="[code]"]'));
        $this->client->submit($crawler->selectButton('Enregistrer')->form(['role_label[name]' => '  Libellé renommé '.$this->suffix.' ']));
        self::assertResponseRedirects('/admin/roles', 303);
        $this->em->clear();
        $role = $this->em->find(Role::class, $this->ids['role_custom']);
        self::assertSame('Libellé renommé '.$this->suffix, $role->getName());
        self::assertSame('ROLE_ZZTEST_'.strtoupper($this->suffix), $role->getCode());
    }

    public function testAccountOpeningRolesAndPassword(): void
    {
        $this->login('admin');
        $url = '/admin/users/'.$this->ids['newcomer'];

        // Recherche puis fiche d'un employé sans compte.
        $this->client->request('GET', '/admin/users?account=without&q=NOUVEAU'.$this->suffix);
        self::assertSelectorTextContains('tbody', 'NOUVEAU'.$this->suffix);
        $crawler = $this->client->request('GET', $url);
        self::assertSelectorTextContains('body', 'Ouvrir un compte');

        // Mot de passe trop faible, puis e-mail déjà pris : refusés.
        $form = $crawler->selectButton('Ouvrir le compte')->form();
        $this->client->submit($form, ['account[email]' => 'nouveau'.$this->suffix.'@example.test', 'account[password][first]' => 'court', 'account[password][second]' => 'court']);
        self::assertResponseStatusCodeSame(422);
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Ouvrir le compte')->form();
        $this->client->submit($form, ['account[email]' => 'agent'.$this->suffix.'@example.test', 'account[password][first]' => self::STRONG_PASSWORD, 'account[password][second]' => self::STRONG_PASSWORD]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'déjà utilisée');

        // Ouverture avec un rôle de module ; un rôle d'administration forgé est ignoré.
        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Ouvrir le compte')->form()->disableValidation();
        $values = $form->getPhpValues();
        $values['account']['email'] = 'Nouveau'.$this->suffix.'@Example.test';
        $values['account']['password'] = ['first' => self::STRONG_PASSWORD, 'second' => self::STRONG_PASSWORD];
        $values['account']['access']['roles'] = [(string) $this->ids['role_hr'], (string) $this->ids['role_admin']];
        $this->client->request('POST', $url, $values);
        self::assertResponseRedirects($url, 303);
        $this->em->clear();
        $newcomer = $this->em->find(Employee::class, $this->ids['newcomer']);
        self::assertSame('nouveau'.$this->suffix.'@example.test', $newcomer->getEmail());
        self::assertSame(UserStatusEnum::ACTIVE, $newcomer->getStatus());
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($newcomer, self::STRONG_PASSWORD));
        self::assertContains('ROLE_HR', $newcomer->getRoles());
        self::assertNotContains('ROLE_ADMIN', $newcomer->getRoles(), 'Un administrateur ne peut pas attribuer ROLE_ADMIN.');

        // Modification des rôles : retrait du rôle RH, ajout du rôle de test.
        $this->submitRoles($url, [$this->ids['role_custom']]);
        self::assertResponseRedirects($url, 303);
        $this->em->clear();
        $roles = $this->em->find(Employee::class, $this->ids['newcomer'])->getRoles();
        self::assertContains('ROLE_ZZTEST_'.strtoupper($this->suffix), $roles);
        self::assertNotContains('ROLE_HR', $roles);

        // Réinitialisation du mot de passe.
        $crawler = $this->client->request('GET', $url);
        $this->client->submit($crawler->selectButton('Réinitialiser le mot de passe')->form([
            'password_reset[password][first]' => 'Nouveau-Mot-De-Passe!2027',
            'password_reset[password][second]' => 'Nouveau-Mot-De-Passe!2027',
        ]));
        self::assertResponseRedirects($url, 303);
        $this->em->clear();
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->em->find(Employee::class, $this->ids['newcomer']), 'Nouveau-Mot-De-Passe!2027'));
    }

    public function testPrivilegeEscalationAndSelfLockoutAreBlocked(): void
    {
        // Un administrateur ne gère pas le compte d'un autre administrateur.
        $this->login('admin');
        $crawler = $this->client->request('GET', '/admin/users/'.$this->ids['otherAdmin']);
        self::assertSelectorTextContains('.alert-warning', 'seul un super administrateur');
        self::assertCount(0, $crawler->filter('form[name="roles"], form[name="password_reset"], form[action$="/status"]'));
        // La page ne propose aucune action ; le service, qui protège réellement, refuse aussi.
        $this->em->clear();
        $administration = static::getContainer()->get(UserAdministration::class);
        try {
            $administration->setStatus($this->em->find(Employee::class, $this->ids['otherAdmin']), UserStatusEnum::INACTIVE, $this->em->find(Employee::class, $this->ids['admin']));
            self::fail('Un administrateur ne doit pas désactiver un autre administrateur.');
        } catch (AdminRuleException $exception) {
            self::assertStringContainsString('super administrateur', $exception->getMessage());
        }
        $this->em->clear();
        self::assertSame(UserStatusEnum::ACTIVE, $this->em->find(Employee::class, $this->ids['otherAdmin'])->getStatus());

        // Un administrateur détient ROLE_ADMIN : son propre compte n'est géré que par un super administrateur.
        $crawler = $this->client->request('GET', '/admin/users/'.$this->ids['admin']);
        self::assertCount(0, $crawler->filter('form[action$="/status"]'));

        // Le super administrateur ne peut pas se désactiver lui-même : aucun bouton, et le service refuse.
        $this->login('super');
        $crawler = $this->client->request('GET', '/admin/users/'.$this->ids['super']);
        self::assertCount(0, $crawler->filter('form[action$="/status"]'));
        self::assertSelectorTextContains('body', 'Vous ne pouvez pas désactiver votre propre compte.');
        $this->em->clear();
        $super = $this->em->find(Employee::class, $this->ids['super']);
        // Le client redémarre le noyau entre les requêtes : services relus après le jeton.
        static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($super, 'main', $super->getRoles()));
        try {
            static::getContainer()->get(UserAdministration::class)->setStatus($super, UserStatusEnum::INACTIVE, $super);
            self::fail('Un super administrateur ne doit pas désactiver son propre compte.');
        } catch (AdminRuleException $exception) {
            self::assertStringContainsString('votre propre compte', $exception->getMessage());
        } finally {
            static::getContainer()->get('security.token_storage')->setToken(null);
        }
        $this->em->clear();
        self::assertSame(UserStatusEnum::ACTIVE, $this->em->find(Employee::class, $this->ids['super'])->getStatus());
        $this->login('admin');

        // Jeton invalide : refusé.
        $this->client->request('POST', '/admin/users/'.$this->ids['staff'].'/status', ['_token' => 'invalide', 'status' => 'inactive']);
        self::assertResponseStatusCodeSame(403);

        // Le super administrateur attribue ROLE_ADMIN, mais ne retire pas ses propres droits.
        $this->login('super');
        $url = '/admin/users/'.$this->ids['staff'];
        $this->submitRoles($url, [$this->ids['role_admin']]);
        self::assertResponseRedirects($url, 303);
        $this->em->clear();
        self::assertContains('ROLE_ADMIN', $this->em->find(Employee::class, $this->ids['staff'])->getRoles());

        $this->submitRoles('/admin/users/'.$this->ids['super'], []);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'vos propres droits');
    }

    public function testDeactivatedAccountCannotLogInAndIsLoggedOut(): void
    {
        // Session ouverte de l'agent, puis désactivation par l'administrateur.
        $this->login('admin');
        $this->client->request('POST', '/admin/users/'.$this->ids['staff'].'/status', ['_token' => $this->statusToken('staff'), 'status' => 'suspended']);
        self::assertResponseRedirects('/admin/users/'.$this->ids['staff'], 303);
        $this->em->clear();
        self::assertSame(UserStatusEnum::SUSPENDED, $this->em->find(Employee::class, $this->ids['staff'])->getStatus());

        // Une session existante est fermée à la requête suivante.
        $this->login('staff');
        $this->client->request('GET', '/my-audience-notifications');
        self::assertResponseRedirects('/login');

        // La connexion est refusée avec un message explicite.
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Se connecter')->form([
            '_username' => 'agent'.$this->suffix.'@example.test',
            '_password' => self::STRONG_PASSWORD,
        ]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Votre compte est désactivé');
    }

    public function testSequencesFormatAndCounterRules(): void
    {
        $this->login('admin');

        // Seules les deux séquences utilisées sont listées ; pas de création.
        $crawler = $this->client->request('GET', '/admin/sequences');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('tbody', 'Numéro de série des employés');
        self::assertSelectorTextContains('tbody', 'Numéro physique des badges');
        self::assertCount(2, $crawler->filter('tbody tr'));
        $this->client->request('GET', '/admin/sequences/new');
        self::assertResponseStatusCodeSame(404);

        $repository = $this->em->getRepository(Sequence::class);
        $badges = $repository->findOneBy(['name' => SequenceGenerator::BADGE_PHYSICAL_NUMBER]);
        $employees = $repository->findOneBy(['name' => SequenceGenerator::EMPLOYEE_SERIAL_NUMBER]);
        $last = (int) $badges->getNumber();

        // Format invalide.
        $crawler = $this->client->request('GET', '/admin/sequences/'.$badges->getId().'/edit');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(), ['sequence[format]' => 'T-%d-%d', 'sequence[number]' => (string) $last]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'exactement un emplacement');
        self::assertNotNull($employees);

        // Le compteur ne recule pas ; il peut avancer, et le format changer.
        $crawler = $this->client->request('GET', '/admin/sequences/'.$badges->getId().'/edit');
        $form = $crawler->selectButton('Enregistrer')->form()->disableValidation();
        $this->client->submit($form, ['sequence[format]' => '%05d', 'sequence[number]' => (string) ($last - 1)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ne peut pas reculer');
        $crawler = $this->client->request('GET', '/admin/sequences/'.$badges->getId().'/edit');
        $this->client->submit($crawler->selectButton('Enregistrer')->form(), ['sequence[format]' => 'TST-%07d', 'sequence[number]' => (string) ($last + 10)]);
        self::assertResponseRedirects('/admin/sequences', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('tbody', sprintf('TST-%07d', $last + 11));

        // Séquence inconnue de l'application : introuvable.
        $legacy = (new Sequence())->setName('zztest_'.$this->suffix)->setNumber(0)->setFormat('%d');
        $this->em->persist($legacy);
        $this->em->flush();
        $this->client->request('GET', '/admin/sequences/'.$legacy->getId().'/edit');
        self::assertResponseStatusCodeSame(404);
        $this->em->remove($legacy);
        $this->em->flush();
    }

    /**
     * Envoie le formulaire des rôles avec exactement ces rôles cochés.
     *
     * @param list<int> $roleIds
     */
    private function submitRoles(string $url, array $roleIds): void
    {
        $form = $this->client->request('GET', $url)->selectButton('Enregistrer les rôles')->form();
        $values = $form->getPhpValues();
        $values['roles']['roles'] = array_map('strval', $roleIds);
        $this->client->request('POST', $url, $values);
    }

    private function login(string $key): void
    {
        $this->em->clear();
        $this->client->loginUser($this->em->find(Employee::class, $this->ids[$key]));
    }

    /** Jeton CSRF du formulaire de statut, lu sur la fiche de l'utilisateur. */
    private function statusToken(string $key): string
    {
        $crawler = $this->client->request('GET', '/admin/users/'.$this->ids[$key]);

        return (string) $crawler->filter('form[action$="/status"] input[name="_token"]')->first()->attr('value');
    }
}
