<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

final class GasMenuTest extends WebTestCase
{
    public function testGasMenusAreReadableByGasAndForbiddenOtherwise(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $router = static::getContainer()->get(RouterInterface::class);
        $suffix = bin2hex(random_bytes(4));
        $gasUser = (new Employee())->setPerson((new Person())->setLastName('Gas'.$suffix))
            ->setCode('GS'.$suffix)->setEmail('gas-menu'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $visitor = (new Employee())->setPerson((new Person())->setLastName('Visiteur'.$suffix))
            ->setCode('VS'.$suffix)->setEmail('visitor-menu'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $role = (new Role())->setCode('ROLE_GAS')->setName('GAS menu '.$suffix);
        $assignment = (new UserRole())->setUser($gasUser)->setRole($role);
        foreach ([$gasUser, $visitor, $role, $assignment] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $gasId = $gasUser->getId();
        $visitorId = $visitor->getId();
        $roleId = $role->getId();
        $assignmentId = $assignment->getId();
        $em->clear();

        $pages = [
            'gas_assignments_index' => 'Habilitations',
            'gas_badges_suspended' => 'Badges suspendus',
            'gas_access_points_index' => 'Points d\'accès',
            'gas_access_today' => 'Entrées et sorties',
            'gas_access_journal' => 'Journal des accès',
            'gas_access_search' => 'Recherche d’événements',
            'gas_access_incidents' => 'Incidents de sécurité',
            'gas_access_incident_history' => 'Historique des incidents',
            'gas_access_report' => 'Rapports de sécurité',
        ];

        try {
            $client->loginUser($em->find(Employee::class, $visitorId));
            $client->request('GET', '/gas/');
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('a[href="'.$router->generate('gas_access_journal').'"]');
            foreach ($pages as $route => $title) {
                $client->request('GET', $router->generate($route));
                self::assertResponseStatusCodeSame(403, $route);
            }

            $client->loginUser($em->find(Employee::class, $gasId));
            $client->request('GET', '/gas/');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('a[href="'.$router->generate('gas_access_journal').'"]');
            self::assertSelectorExists('a[href="'.$router->generate('gas_access_incidents').'"]');
            self::assertSelectorExists('.fa-shield-halved');
            self::assertSelectorExists('.fa-id-card');
            foreach ($pages as $route => $title) {
                $client->request('GET', $router->generate($route));
                self::assertResponseIsSuccessful($route);
                self::assertSelectorTextContains('.title h1', $title);
                self::assertSelectorNotExists('#sidebar-nav a.sidebar-link[href=""]');
                if ($route === 'gas_access_report') {
                    self::assertSelectorExists('.fa-shield-halved');
                    self::assertSelectorExists('.fa-fire');
                    self::assertSelectorExists('.fa-triangle-exclamation');
                    self::assertSelectorTextContains('body', "Accès autorisés aujourd'hui");
                    self::assertSelectorTextContains('body', 'Incidents à traiter');
                }
            }
            $client->request('GET', $router->generate('gas_access_journal', ['result' => 'access_denied', 'from' => '2026-01-01', 'to' => '2026-01-31']));
            self::assertResponseIsSuccessful();
            $client->request('GET', $router->generate('gas_assignments_index', ['status' => 'assigned']));
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('option[value="assigned"][selected]');
        } finally {
            $em->clear();
            $em->createQuery('DELETE '.UserRole::class.' ur WHERE ur.id = :id')->setParameter('id', $assignmentId)->execute();
            if ($entity = $em->find(Role::class, $roleId)) {
                $em->remove($entity);
            }
            foreach ([$gasId, $visitorId] as $id) {
                if ($entity = $em->find(Employee::class, $id)) {
                    $em->remove($entity);
                }
            }
            $em->flush();
        }
    }
}
