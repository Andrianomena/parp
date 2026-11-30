<?php

namespace App\Tests\Controller;

use App\Entity\AudienceRequest;
use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Entity\Vip;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\UserStatusEnum;
use App\Form\Data\PublicAudienceFlowData;
use App\Repository\VipRepository;
use App\Service\Audience\PublicAudienceCreator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Activation des VIP et CRUD d'administration (Accès et sécurité).
 */
final class VipActivationTest extends WebTestCase
{
    public function testOnlyActiveVipsAreOfferedAndCrudIsGuarded(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));

        $admin = (new Employee())->setPerson((new Person())->setLastName('ADMIN'.$suffix))
            ->setCode('VA'.$suffix)->setEmail('admin'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $editor = (new Employee())->setPerson((new Person())->setLastName('EDITEUR'.$suffix))
            ->setCode('VE'.$suffix)->setEmail('editeur'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $decisionMaker = (new Employee())->setPerson((new Person())->setLastName('DECIDEUR'.$suffix))
            ->setCode('VD'.$suffix)->setEmail('decideur'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $roles = [
            'gas' => (new Role())->setCode('ROLE_GAS')->setName('GAS complet '.$suffix),
            'view' => (new Role())->setCode('ROLE_GAS_VIEW')->setName('GAS lecture '.$suffix),
            'edit' => (new Role())->setCode('ROLE_GAS_EDIT')->setName('GAS édition '.$suffix),
        ];
        $links = [
            (new UserRole())->setUser($admin)->setRole($roles['gas']),
            (new UserRole())->setUser($editor)->setRole($roles['view']),
            (new UserRole())->setUser($editor)->setRole($roles['edit']),
        ];
        $free = (new Vip())->setName('VIP libre '.$suffix)->setAudienceDecisionMaker($decisionMaker);
        $linked = (new Vip())->setName('VIP sollicité '.$suffix)->setAudienceDecisionMaker($decisionMaker);
        $audience = (new AudienceRequest())->setReference('AUD'.$suffix)->setSubject('Demande au VIP')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)
            ->setRecipientType(AudienceRecipientTypeEnum::VIP)->setRecipientVip($linked);
        foreach ([$admin, $editor, $decisionMaker, ...array_values($roles), ...$links, $free, $linked, $audience] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $ids = [
            'admin' => $admin->getId(), 'editor' => $editor->getId(), 'decisionMaker' => $decisionMaker->getId(),
            'free' => $free->getId(), 'linked' => $linked->getId(), 'audience' => $audience->getId(),
        ];
        $em->clear();
        $created = null;

        try {
            $client->loginUser($em->find(Employee::class, $ids['admin']));

            // Création : actif par défaut ; un nom déjà pris est refusé.
            $crawler = $client->request('GET', '/gas/vips/new');
            self::assertResponseIsSuccessful();
            self::assertSame('checked', $crawler->filter('#vip_audience_configuration_active')->attr('checked'));
            // Le décisionnaire est un champ autocomplete : ses options arrivent en
            // AJAX, le HTML n'en contient aucune. Le serveur valide la valeur.
            $form = $crawler->selectButton('Enregistrer')->form()->disableValidation();
            $form->setValues([
                'vip_audience_configuration[name]' => '  VIP libre '.$suffix.' ',
                'vip_audience_configuration[audienceDecisionMaker]' => (string) $ids['decisionMaker'],
            ]);
            $client->submit($form);
            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('body', 'Un VIP porte déjà ce nom.');
            $client->submit($form, ['vip_audience_configuration[name]' => 'VIP nouveau '.$suffix]);
            self::assertResponseRedirects('/gas/vips', 303);
            $em->clear();
            $created = $em->getRepository(Vip::class)->findOneBy(['name' => 'VIP nouveau '.$suffix]);
            self::assertNotNull($created);
            self::assertTrue($created->isActive());

            // Désactivation depuis la liste, puis filtres.
            $crawler = $client->request('GET', '/gas/vips');
            self::assertSelectorTextContains('tbody', 'Actif');
            $client->submit($crawler->filter('form[action="/gas/vips/'.$ids['free'].'/toggle"]')->form());
            self::assertResponseRedirects('/gas/vips', 303);
            $em->clear();
            self::assertFalse($em->find(Vip::class, $ids['free'])->isActive());
            $client->request('GET', '/gas/vips?status=inactive');
            self::assertSelectorTextContains('tbody', 'VIP libre '.$suffix);
            self::assertSelectorTextContains('tbody', 'Désactivé');
            $crawler = $client->request('GET', '/gas/vips?status=active');
            self::assertStringNotContainsString('VIP libre '.$suffix, $crawler->filter('tbody')->text());

            // Seuls les VIP actifs sont proposés dans les demandes d'audience…
            $selectable = array_map(static fn (Vip $vip): string => (string) $vip->getName(),
                $container->get(VipRepository::class)->selectableForAudience()->getQuery()->getResult());
            self::assertContains('VIP sollicité '.$suffix, $selectable);
            self::assertNotContains('VIP libre '.$suffix, $selectable);

            // … et un VIP désactivé après avoir été choisi est refusé au dépôt.
            $data = new PublicAudienceFlowData();
            $data->subject = 'Test';
            $data->category = AudienceRequestCategoryEnum::PARTNERSHIP;
            $data->requesterKind = 'individual';
            $data->recipientType = AudienceRecipientTypeEnum::VIP;
            $data->recipientVipId = $ids['free'];
            $data->identity->lastName = 'TEST';
            $data->identity->identityDocumentNumber = 'T'.$suffix;
            try {
                $container->get(PublicAudienceCreator::class)->createFromFlow($data);
                self::fail('Un VIP désactivé ne doit pas recevoir de demande.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('n’est plus disponible', $exception->getMessage());
            }

            // Réactivation.
            $crawler = $client->request('GET', '/gas/vips?status=inactive');
            $client->submit($crawler->filter('form[action="/gas/vips/'.$ids['free'].'/toggle"]')->form());
            self::assertResponseRedirects('/gas/vips?status=inactive', 303);
            $em->clear();
            self::assertTrue($em->find(Vip::class, $ids['free'])->isActive());

            // Jeton invalide : refusé.
            $client->request('POST', '/gas/vips/'.$ids['free'].'/toggle', ['_token' => 'invalide']);
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/gas/vips/'.$ids['free'].'/delete', ['_token' => 'invalide']);
            self::assertResponseStatusCodeSame(403);

            // Suppression : impossible pour un VIP ayant reçu des demandes, possible sinon.
            $crawler = $client->request('GET', '/gas/vips');
            $client->submit($crawler->filter('form[action="/gas/vips/'.$ids['linked'].'/delete"]')->form());
            self::assertResponseRedirects('/gas/vips', 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'ne peut pas être supprimé');
            $em->clear();
            self::assertNotNull($em->find(Vip::class, $ids['linked']));
            $crawler = $client->request('GET', '/gas/vips');
            $client->submit($crawler->filter('form[action="/gas/vips/'.$ids['free'].'/delete"]')->form());
            self::assertResponseRedirects('/gas/vips', 303);
            $em->clear();
            self::assertNull($em->find(Vip::class, $ids['free']));

            // Sans le droit de suppression : bouton absent, envoi refusé.
            $client->loginUser($em->find(Employee::class, $ids['editor']));
            $crawler = $client->request('GET', '/gas/vips');
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('form[action$="/delete"]'));
            self::assertGreaterThan(0, $crawler->filter('form[action$="/toggle"]')->count());
            $client->request('POST', '/gas/vips/'.$ids['linked'].'/delete', ['_token' => 'invalide']);
            self::assertResponseStatusCodeSame(403);
        } finally {
            $em->clear();
            $em->createQuery('DELETE '.AudienceRequest::class.' a WHERE a.id = :id')->setParameter('id', $ids['audience'])->execute();
            $vipIds = array_filter([$ids['free'], $ids['linked'], $created?->getId()]);
            $em->createQuery('DELETE '.Vip::class.' v WHERE v.id IN (:ids)')->setParameter('ids', $vipIds)->execute();
            foreach ($em->getRepository(UserRole::class)->findBy(['user' => [$ids['admin'], $ids['editor']]]) as $link) {
                $em->remove($link);
            }
            $em->flush();
            foreach ($em->getRepository(Role::class)->findBy(['name' => ['GAS complet '.$suffix, 'GAS lecture '.$suffix, 'GAS édition '.$suffix]]) as $role) {
                $em->remove($role);
            }
            foreach ([$ids['admin'], $ids['editor'], $ids['decisionMaker']] as $id) {
                if ($entity = $em->find(Employee::class, $id)) {
                    $em->remove($entity);
                }
            }
            $em->flush();
        }
    }
}
