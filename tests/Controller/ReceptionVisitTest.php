<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Entity\Visit;
use App\Entity\VisitParticipant;
use App\Enum\UserStatusEnum;
use App\Enum\VisitStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReceptionVisitTest extends WebTestCase
{
    public function testSpontaneousVisitAndIndividualParticipants(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $actor = (new Employee())->setPerson((new Person())->setLastName('Agent'.$suffix))
            ->setCode('AG'.$suffix)->setStatus(UserStatusEnum::ACTIVE)->setEmail('agent'.$suffix.'@example.test')->setPassword('test');
        $viewer = (new Employee())->setPerson((new Person())->setLastName('Lecteur'.$suffix))
            ->setCode('LE'.$suffix)->setEmail('viewer'.$suffix.'@example.test')->setPassword('test');
        $role = (new Role())->setCode('ROLE_RECEPTION_SERVICE')->setName('Accueil '.$suffix);
        $viewerRole = (new Role())->setCode('ROLE_RECEPTION_SERVICE_VIEW')->setName('Lecture '.$suffix);
        $assignment = (new UserRole())->setUser($actor)->setRole($role);
        $viewerAssignment = (new UserRole())->setUser($viewer)->setRole($viewerRole);
        $existing = (new Person())->setLastName('Existant'.$suffix)->setFirstName('Ancien')->setIdentityDocumentNumber('P'.$suffix);
        foreach ([$actor, $viewer, $role, $viewerRole, $assignment, $viewerAssignment, $existing] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $actorId = $actor->getId();
        $viewerId = $viewer->getId();
        $existingId = $existing->getId();
        $roleIds = [$role->getId(), $viewerRole->getId()];
        $assignmentIds = [$assignment->getId(), $viewerAssignment->getId()];
        $visitId = null;
        $em->clear();

        try {
            $client->loginUser($em->find(Employee::class, $viewerId));
            $client->request('GET', '/reception-service/visits');
            self::assertResponseIsSuccessful();
            $client->request('GET', '/reception-service/visits/new');
            self::assertResponseStatusCodeSame(403);
            $client->loginUser($em->find(Employee::class, $actorId));
            $crawler = $client->request('GET', '/reception-service/visits/new');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('input[name="spontaneous_visit[subject]"].form-control');
            self::assertSelectorExists('select[name="spontaneous_visit[host]"].form-select');
            self::assertSelectorExists('input[name="spontaneous_visit[visitor][lastName]"].form-control');
            self::assertSelectorExists('select[name="spontaneous_visit[visitor][documentType]"].form-select');
            $form = $crawler->selectButton('Enregistrer la visite')->form([
                'spontaneous_visit[subject]' => 'Visite '.$suffix,
                'spontaneous_visit[host]' => (string) $actorId,
                'spontaneous_visit[visitor][lastName]' => 'Existant'.$suffix,
                'spontaneous_visit[visitor][firstName]' => 'Déclaré',
                'spontaneous_visit[visitor][documentType]' => 'national_id',
                'spontaneous_visit[visitor][documentNumber]' => 'P-'.$suffix,
            ]);
            $token = $form['spontaneous_visit[_token]']->getValue();
            $client->submit($form, ['spontaneous_visit[_token]' => 'invalid']);
            self::assertResponseIsUnprocessable();
            self::assertSame(0, $em->getRepository(Visit::class)->count(['subject' => 'Visite '.$suffix]));

            $client->submit($form, [
                'spontaneous_visit[_token]' => $token,
                'spontaneous_visit[visitor][firstName]' => '',
                'spontaneous_visit[visitor][documentNumber]' => '---',
            ]);
            self::assertResponseIsUnprocessable();
            self::assertSelectorExists('input[name="spontaneous_visit[visitor][firstName]"].is-invalid');
            self::assertSame(0, $em->getRepository(Visit::class)->count(['subject' => 'Visite '.$suffix]));
            $form['spontaneous_visit[visitor][firstName]'] = 'Déclaré';
            $form['spontaneous_visit[visitor][documentNumber]'] = 'P-'.$suffix;

            $client->submit($form, ['spontaneous_visit[_token]' => $token]);
            self::assertResponseRedirects(null, 303);
            $visit = $em->getRepository(Visit::class)->findOneBy(['subject' => 'Visite '.$suffix]);
            self::assertNotNull($visit);
            $visitId = $visit->getId();
            self::assertSame($actorId, $visit->getHost()->getId());
            self::assertSame(VisitStatusEnum::SCHEDULED, $visit->getStatus());
            self::assertNull($visit->getCheckedInAt());
            self::assertNull($visit->getAudienceRequest());
            $participants = $em->getRepository(VisitParticipant::class)->findBy(['visit' => $visit]);
            self::assertCount(1, $participants);
            self::assertSame($existingId, $participants[0]->getPerson()->getId());
            self::assertSame('Déclaré', $participants[0]->getFirstName());
            self::assertSame('Ancien', $em->find(Person::class, $existingId)->getFirstName());
            $url = '/reception-service/visits/'.$visitId;
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'ne constitue pas une autorisation');

            $client->loginUser($em->find(Employee::class, $viewerId));
            $client->request('GET', $url.'/participant');
            self::assertResponseStatusCodeSame(403);
            $client->loginUser($em->find(Employee::class, $actorId));
            $crawler = $client->request('GET', $url.'/participant');
            self::assertSelectorExists('input[name="reception_visitor[lastName]"].form-control');
            self::assertSelectorExists('select[name="reception_visitor[documentType]"].form-select');
            $participantForm = $crawler->selectButton('Enregistrer le participant')->form([
                'reception_visitor[lastName]' => 'Deuxieme'.$suffix,
                'reception_visitor[firstName]' => 'Participant',
                'reception_visitor[documentType]' => 'passport',
                'reception_visitor[documentNumber]' => 'D'.$suffix,
            ]);
            $client->submit($participantForm);
            self::assertResponseRedirects($url, 303);
            $em->clear();
            $visit = $em->find(Visit::class, $visitId);
            self::assertCount(2, $em->getRepository(VisitParticipant::class)->findBy(['visit' => $visit]));

            $crawler = $client->request('GET', $url.'/participant');
            $duplicate = $crawler->selectButton('Enregistrer le participant')->form([
                'reception_visitor[lastName]' => 'Deuxieme'.$suffix,
                'reception_visitor[firstName]' => 'Participant',
                'reception_visitor[documentType]' => 'passport',
                'reception_visitor[documentNumber]' => 'D'.$suffix,
            ]);
            $client->submit($duplicate);
            self::assertResponseRedirects($url, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'déjà enregistrée');
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame(2, $em->getRepository(VisitParticipant::class)->count(['visit' => $visitId]));

            $crawler = $client->request('GET', $url.'/participant');
            $mismatch = $crawler->selectButton('Enregistrer le participant')->form([
                'reception_visitor[lastName]' => 'Autre'.$suffix,
                'reception_visitor[firstName]' => 'Participant',
                'reception_visitor[documentType]' => 'national_id',
                'reception_visitor[documentNumber]' => 'P'.$suffix,
            ]);
            $client->submit($mismatch);
            self::assertResponseRedirects($url, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'ne permettent pas de retrouver la personne');
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame(2, $em->getRepository(VisitParticipant::class)->count(['visit' => $visitId]));

            $crawler = $client->request('GET', $url.'/participant');
            $wrongType = $crawler->selectButton('Enregistrer le participant')->form([
                'reception_visitor[lastName]' => 'Existant'.$suffix,
                'reception_visitor[firstName]' => 'Participant',
                'reception_visitor[documentType]' => 'passport',
                'reception_visitor[documentNumber]' => 'P'.$suffix,
            ]);
            $client->submit($wrongType);
            self::assertResponseRedirects($url, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'type de pièce ne correspond pas');
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertSame(2, $em->getRepository(VisitParticipant::class)->count(['visit' => $visitId]));

            $visit = $em->find(Visit::class, $visitId);
            $visit->setStatus(VisitStatusEnum::CANCELLED);
            $em->flush();
            $crawler = $client->request('GET', $url.'/participant');
            $form = $crawler->selectButton('Enregistrer le participant')->form([
                'reception_visitor[lastName]' => 'Tardif'.$suffix,
                'reception_visitor[firstName]' => 'Participant',
                'reception_visitor[documentType]' => 'national_id',
                'reception_visitor[documentNumber]' => 'T'.$suffix,
            ]);
            $client->submit($form);
            self::assertResponseRedirects($url, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'ne permet plus');
            $em = static::getContainer()->get(EntityManagerInterface::class);
            self::assertNull($em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => 'T'.$suffix]));
        } finally {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            if ($visitId !== null) {
                $em->createQuery('DELETE '.VisitParticipant::class.' p WHERE p.visit = :id')->setParameter('id', $visitId)->execute();
                $em->createQuery('DELETE '.Visit::class.' v WHERE v.id = :id')->setParameter('id', $visitId)->execute();
            }
            $em->createQuery('DELETE '.UserRole::class.' r WHERE r.id IN (:ids)')->setParameter('ids', $assignmentIds)->execute();
            $second = $em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => 'D'.$suffix]);
            if ($second) {
                $em->remove($second);
            }
            foreach ([Person::class => [$existingId], Role::class => $roleIds, Employee::class => [$actorId, $viewerId]] as $class => $ids) {
                foreach ($ids as $id) {
                    if ($entity = $em->find($class, $id)) {
                        $em->remove($entity);
                    }
                }
            }
            $em->flush();
        }
    }
}
