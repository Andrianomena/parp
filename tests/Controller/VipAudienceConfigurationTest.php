<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Entity\Vip;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class VipAudienceConfigurationTest extends WebTestCase
{
    public function testGasManagesVipsAndReceptionOnlyReadsThem(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $gasUser = (new Employee())->setPerson((new Person())->setLastName('Gas'.$suffix))
            ->setCode('GS'.$suffix)->setEmail('gas'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $receptionUser = (new Employee())->setPerson((new Person())->setLastName('Accueil'.$suffix))
            ->setCode('RC'.$suffix)->setEmail('reception'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $eligible = (new Employee())->setPerson((new Person())->setLastName('Actif'.$suffix))
            ->setCode('AC'.$suffix)->setEmail('active'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $ineligible = (new Employee())->setPerson((new Person())->setLastName('Inactif'.$suffix))
            ->setCode('IN'.$suffix)->setEmail('inactive'.$suffix.'@example.test')->setPassword('test')
            // Explicite : les comptes sont actifs par défaut.
            ->setStatus(UserStatusEnum::INACTIVE);
        $gasRole = (new Role())->setCode('ROLE_GAS')->setName('GAS test '.$suffix);
        $receptionRole = (new Role())->setCode('ROLE_RECEPTION_SERVICE_VIEW')->setName('Accueil test '.$suffix);
        $gasAssignment = (new UserRole())->setUser($gasUser)->setRole($gasRole);
        $receptionAssignment = (new UserRole())->setUser($receptionUser)->setRole($receptionRole);
        $vip = new Vip();
        foreach ([$gasUser, $receptionUser, $eligible, $ineligible, $gasRole, $receptionRole, $gasAssignment, $receptionAssignment, $vip] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $gasId = $gasUser->getId();
        $receptionId = $receptionUser->getId();
        $eligibleId = $eligible->getId();
        $ineligibleId = $ineligible->getId();
        $vipId = $vip->getId();
        $gasRoleId = $gasRole->getId();
        $receptionRoleId = $receptionRole->getId();
        $gasAssignmentId = $gasAssignment->getId();
        $receptionAssignmentId = $receptionAssignment->getId();
        $em->clear();

        try {
            // Un compte inactif est déconnecté et renvoyé vers la connexion.
            $client->loginUser($em->find(Employee::class, $ineligibleId));
            $client->request('GET', '/gas/vips');
            self::assertResponseRedirects('/login');
            $client->loginUser($em->find(Employee::class, $ineligibleId));
            $client->request('GET', '/reception-service/vips');
            self::assertResponseRedirects('/login');

            $client->loginUser($em->find(Employee::class, $receptionId));
            $client->request('GET', '/reception-service/vips');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'À configurer');
            self::assertSelectorTextContains('body', 'L’enregistrement se fait dans Accès et sécurité.');
            self::assertSelectorNotExists('a[href="/gas/vips/new"]');
            self::assertSelectorNotExists('input[name="vip_audience_configuration[_token]"]');
            $client->request('GET', '/gas/vips');
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/gas/vips/'.$vipId.'/edit');
            self::assertResponseStatusCodeSame(403);
            $client->request('GET', '/reception-service/configuration-vip');
            self::assertResponseStatusCodeSame(404);

            $client->loginUser($em->find(Employee::class, $gasId));
            $client->request('GET', '/gas/vips');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'À configurer');
            $client->request('GET', '/reception-service/vips');
            self::assertResponseStatusCodeSame(403);
            $crawler = $client->request('GET', '/gas/vips/'.$vipId.'/edit');
            self::assertResponseIsSuccessful();
            $token = $crawler->filter('input[name="vip_audience_configuration[_token]"]')->attr('value');
            $client->request('POST', '/gas/vips/'.$vipId.'/edit', [
                'vip_audience_configuration' => ['name' => 'VIP '.$suffix, 'audienceDecisionMaker' => $ineligibleId, '_token' => $token],
            ]);
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', '/gas/vips/'.$vipId.'/edit', [
                'vip_audience_configuration' => ['name' => 'VIP '.$suffix, 'audienceDecisionMaker' => $eligibleId, '_token' => 'invalid'],
            ]);
            self::assertResponseStatusCodeSame(422);
            $client->request('POST', '/gas/vips/'.$vipId.'/edit', [
                'vip_audience_configuration' => ['name' => 'VIP '.$suffix, 'audienceDecisionMaker' => $eligibleId, '_token' => $token],
            ]);
            self::assertResponseRedirects('/gas/vips', 303);
            $em->clear();
            $saved = $em->find(Vip::class, $vipId);
            self::assertSame('VIP '.$suffix, $saved->getName());
            self::assertSame($eligibleId, $saved->getAudienceDecisionMaker()->getId());
        } finally {
            $em->clear();
            $em->createQuery('DELETE '.Vip::class.' v WHERE v.id = :id')->setParameter('id', $vipId)->execute();
            $em->createQuery('DELETE '.UserRole::class.' ur WHERE ur.id IN (:ids)')->setParameter('ids', [$gasAssignmentId, $receptionAssignmentId])->execute();
            foreach ([$gasRoleId, $receptionRoleId] as $id) {
                if ($entity = $em->find(Role::class, $id)) {
                    $em->remove($entity);
                }
            }
            foreach ([$gasId, $receptionId, $eligibleId, $ineligibleId] as $id) {
                if ($entity = $em->find(Employee::class, $id)) {
                    $em->remove($entity);
                }
            }
            $em->flush();
        }
    }
}
