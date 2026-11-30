<?php

namespace App\Tests\Controller;

use App\Entity\Badge;
use App\Entity\BadgeAssignment;
use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Entity\Visit;
use App\Entity\VisitParticipant;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Enum\BadgeStatusEnum;
use App\Enum\VisitStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReceptionPresenceTest extends WebTestCase
{
    public function testIndividualArrivalsReturnsAndLoss(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $actor = (new Employee())->setPerson((new Person())->setLastName('Agent'.$suffix))
            ->setCode('AG'.$suffix)->setEmail('a'.$suffix.'@example.test')->setPassword('test');
        $viewer = (new Employee())->setPerson((new Person())->setLastName('Lecteur'.$suffix))
            ->setCode('LE'.$suffix)->setEmail('v'.$suffix.'@example.test')->setPassword('test');
        $role = (new Role())->setCode('ROLE_RECEPTION_SERVICE')->setName('Accueil '.$suffix);
        $viewerRole = (new Role())->setCode('ROLE_RECEPTION_SERVICE_VIEW')->setName('Lecture '.$suffix);
        $gasRole = (new Role())->setCode('ROLE_GAS')->setName('Sécurité '.$suffix);
        $userRole = (new UserRole())->setUser($actor)->setRole($role);
        $viewerAssignment = (new UserRole())->setUser($viewer)->setRole($viewerRole);
        $gasAssignment = (new UserRole())->setUser($actor)->setRole($gasRole);
        $visit = (new Visit())->setReference('VIS'.$suffix)->setSubject('Groupe '.$suffix)->setCreatedAt(new \DateTimeImmutable());
        $people = [];
        $participants = [];
        for ($i = 0; $i < 3; ++$i) {
            $people[] = $person = (new Person())->setLastName('Visiteur'.$i.$suffix)->setIdentityDocumentNumber('P'.$i.$suffix);
            $participants[] = new VisitParticipant($visit, $person, 'Prénom', $actor);
        }
        $badge1 = (new Badge())->setCode('B1'.$suffix)->setCreatedAt(new \DateTimeImmutable());
        $badge2 = (new Badge())->setCode('B2'.$suffix)->setCreatedAt(new \DateTimeImmutable());
        foreach (array_merge([$actor, $viewer, $role, $viewerRole, $gasRole, $userRole, $viewerAssignment, $gasAssignment, $visit, $badge1, $badge2], $people, $participants) as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $ids = array_map(static fn (VisitParticipant $p) => $p->getId(), $participants);
        $personIds = array_map(static fn (Person $p) => $p->getId(), $people);
        $visitId = $visit->getId();
        $badgeIds = [$badge1->getId(), $badge2->getId()];
        $actorId = $actor->getId();
        $viewerId = $viewer->getId();
        $roleIds = [$role->getId(), $viewerRole->getId(), $gasRole->getId()];
        $userRoleIds = [$userRole->getId(), $viewerAssignment->getId(), $gasAssignment->getId()];
        $createdBadgeId = null;
        $em->clear();

        try {
            $arrival = '/reception-service/attendance/'.$ids[0].'/arrival';
            $client->loginUser($em->find(Employee::class, $viewerId));
            $client->request('GET', $arrival);
            self::assertResponseStatusCodeSame(403);
            $client->request('POST', '/gas/badges/'.$badgeIds[0].'/edit');
            self::assertResponseStatusCodeSame(403);
            $client->request('GET', '/gas/checkpoints/');
            self::assertResponseStatusCodeSame(403);
            $client->loginUser($em->find(Employee::class, $actorId));
            $crawler = $client->request('GET', '/gas/badges/new');
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('[name="badge[physicalNumber]"]'), 'Numéro physique attribué par la séquence.');
            $create = $crawler->selectButton('Créer le badge')->form([
                'badge[color]' => 'blue',
                'badge[status]' => 'available',
                'badge[notes]' => 'TEST'.$suffix,
            ]);
            $client->submit($create);
            self::assertResponseRedirects();
            $em->clear();
            $createdBadge = $em->getRepository(Badge::class)->findOneBy(['notes' => 'TEST'.$suffix]);
            self::assertNotNull($createdBadge);
            self::assertStringStartsWith('BAD-', $createdBadge->getCode());
            self::assertNotNull($createdBadge->getPhysicalNumber());
            $createdBadgeId = $createdBadge->getId();
            $crawler = $client->request('GET', $arrival);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('select[name="form[badge]"].form-select');
            $form = $crawler->selectButton('Confirmer')->form(['form[badge]' => (string) $badgeIds[0]]);
            $token = $form['form[_token]']->getValue();
            $client->submit($form, ['form[_token]' => 'invalid']);
            self::assertResponseIsUnprocessable();
            $client->submit($form, ['form[_token]' => $token]);
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $em->clear();
            $first = $em->find(VisitParticipant::class, $ids[0]);
            self::assertNotNull($first->getCheckedInAt());
            self::assertSame($actorId, $first->getBadgeAssignment()->getAssignedBy()->getId());
            self::assertSame(BadgeStatusEnum::ASSIGNED, $first->getBadgeAssignment()->getBadge()->getStatus());
            self::assertSame(VisitStatusEnum::CHECKED_IN, $first->getVisit()->getStatus());

            $crawler = $client->request('GET', $arrival);
            $client->submit($crawler->selectButton('Confirmer')->form(['form[badge]' => (string) $badgeIds[1]]));
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'déjà été enregistrée');
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame(BadgeStatusEnum::AVAILABLE, $em->find(Badge::class, $badgeIds[1])->getStatus());

            $client->request('GET', '/gas/badges/');
            self::assertResponseIsSuccessful();
            $client->request('GET', '/gas/badges/'.$badgeIds[0]);
            self::assertResponseIsSuccessful();
            $client->request('GET', '/gas/badges/'.$badgeIds[0].'/edit');
            self::assertResponseIsSuccessful();
            $client->request('GET', '/reception-service/visits/'.$visitId);
            $stack = static::getContainer()->get('request_stack');
            $stack->push($client->getRequest());
            try {
                $gasToken = static::getContainer()->get('security.csrf.token_manager')->getToken('badge')->getValue();
                $client->getRequest()->getSession()->save();
            } finally {
                $stack->pop();
            }
            $client->request('POST', '/gas/badges/'.$badgeIds[0].'/edit', ['badge' => [
                '_token' => $gasToken, 'status' => 'available', 'color' => 'blue',
                'notes' => '',
            ]]);
            self::assertResponseRedirects();
            $em->clear();
            self::assertSame(BadgeStatusEnum::ASSIGNED, $em->find(Badge::class, $badgeIds[0])->getStatus());

            $client->request('POST', '/reception-service/attendance/'.$ids[1].'/arrival', [
                'form' => ['badge' => $badgeIds[0], '_token' => $token],
            ]);
            self::assertResponseIsUnprocessable();
            $crawler = $client->request('GET', '/reception-service/attendance/'.$ids[1].'/arrival');
            $client->submit($crawler->selectButton('Confirmer')->form(['form[badge]' => (string) $badgeIds[1]]));
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $client->request('GET', '/reception-service/attendance/arrivals');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'Visiteur0'.$suffix);

            $departure = '/reception-service/attendance/'.$ids[0].'/departure';
            $crawler = $client->request('GET', $departure);
            self::assertSelectorExists('select[name="form[outcome]"].form-select');
            self::assertSelectorExists('textarea[name="form[reason]"].form-control');
            $client->submit($crawler->selectButton('Confirmer')->form(['form[outcome]' => 'returned']));
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $em->clear();
            self::assertSame(BadgeStatusEnum::AVAILABLE, $em->find(Badge::class, $badgeIds[0])->getStatus());
            self::assertSame(VisitStatusEnum::CHECKED_IN, $em->find(Visit::class, $visitId)->getStatus());
            $first = $em->find(VisitParticipant::class, $ids[0]);
            self::assertSame(BadgeAssignmentStatusEnum::RETURNED, $first->getBadgeAssignment()->getStatus());
            self::assertNotNull($first->getCheckedOutAt());

            $departure = '/reception-service/attendance/'.$ids[1].'/departure';
            $crawler = $client->request('GET', $departure);
            $client->submit($crawler->selectButton('Confirmer')->form(['form[outcome]' => 'lost', 'form[reason]' => '']));
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $em->clear();
            self::assertNull($em->find(VisitParticipant::class, $ids[1])->getCheckedOutAt());
            $crawler = $client->request('GET', $departure);
            $client->submit($crawler->selectButton('Confirmer')->form(['form[outcome]' => 'lost', 'form[reason]' => 'Badge égaré']));
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $em->clear();
            $second = $em->find(VisitParticipant::class, $ids[1]);
            self::assertSame(BadgeAssignmentStatusEnum::LOST, $second->getBadgeAssignment()->getStatus());
            self::assertSame('Badge égaré', $second->getBadgeAssignment()->getLossReason());
            self::assertSame(BadgeStatusEnum::LOST, $em->find(Badge::class, $badgeIds[1])->getStatus());
            self::assertSame(VisitStatusEnum::COMPLETED, $em->find(Visit::class, $visitId)->getStatus());
            self::assertNull($em->find(VisitParticipant::class, $ids[2])->getCheckedInAt());
            self::assertNotNull($em->find(Visit::class, $visitId)->getCheckedOutAt());
            $crawler = $client->request('GET', '/gas/badges/'.$badgeIds[1].'/edit');
            $restore = $crawler->selectButton('Enregistrer')->form(['badge[status]' => 'available']);
            $client->submit($restore);
            self::assertResponseRedirects('/gas/badges/'.$badgeIds[1]);
            $em->clear();
            self::assertSame(BadgeStatusEnum::AVAILABLE, $em->find(Badge::class, $badgeIds[1])->getStatus());

            $crawler = $client->request('GET', '/reception-service/attendance/'.$ids[2].'/arrival');
            $client->submit($crawler->selectButton('Confirmer')->form(['form[badge]' => (string) $badgeIds[0]]));
            self::assertResponseRedirects('/reception-service/visits/'.$visitId, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'ne permet plus');
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->find(VisitParticipant::class, $ids[2])->getCheckedInAt());
        } finally {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            $em->createQuery('DELETE '.VisitParticipant::class.' p WHERE p.visit = :id')->setParameter('id', $visitId)->execute();
            $em->createQuery('DELETE '.BadgeAssignment::class.' a WHERE a.visit = :id')->setParameter('id', $visitId)->execute();
            $em->createQuery('DELETE '.Visit::class.' v WHERE v.id = :id')->setParameter('id', $visitId)->execute();
            $em->createQuery('DELETE '.UserRole::class.' r WHERE r.id IN (:ids)')->setParameter('ids', $userRoleIds)->execute();
            if ($createdBadgeId !== null) {
                $badgeIds[] = $createdBadgeId;
            }
            foreach ([Badge::class => $badgeIds, Person::class => $personIds, Role::class => $roleIds, Employee::class => [$actorId, $viewerId]] as $class => $entityIds) {
                foreach ($entityIds as $id) {
                    if ($entity = $em->find($class, $id)) {
                        $em->remove($entity);
                    }
                }
            }
            $em->flush();
        }
    }
}
