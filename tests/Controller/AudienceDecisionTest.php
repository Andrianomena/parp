<?php

namespace App\Tests\Controller;

use App\Entity\AudienceDecision;
use App\Entity\AudienceNotification;
use App\Entity\AudienceRequest;
use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Organization;
use App\Entity\Person;
use App\Entity\Visit;
use App\Entity\VisitParticipant;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Enum\OrganizationTypeEnum;
use App\Enum\UserStatusEnum;
use App\Enum\VisitStatusEnum;
use App\Service\Audience\AudienceDecisionMailer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

final class AudienceDecisionTest extends WebTestCase
{
    public function testAuthorizedDecisionUpdatesVisitAndRejectsStaleSubmission(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $makeEmployee = static fn (string $prefix) => (new Employee())
            ->setPerson((new Person())->setLastName($prefix.$suffix))
            ->setCode($prefix.$suffix)->setEmail($prefix.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $manager = $makeEmployee('ma');
        $secretary = $makeEmployee('se');
        $other = $makeEmployee('ot');
        $person = (new Person())->setLastName('VIS'.$suffix)->setIdentityDocumentNumber('VIS'.$suffix);
        $department = (new Department())->setName('Decision'.$suffix)->setAbbreviation('D'.$suffix)->setManager($manager)->setSecretary($secretary);
        $audience = (new AudienceRequest())->setReference('AUD'.$suffix)->setSubject('Test décision')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)->setRequester($person)
            ->setRecipientType(AudienceRecipientTypeEnum::DEPARTMENT)->setRecipientDepartment($department)
            ->setRequesterEmail('requester@example.test');
        $notification = new AudienceNotification($audience, $manager);
        $secretaryNotification = new AudienceNotification($audience, $secretary);
        foreach ([$manager, $secretary, $other, $person, $department, $audience, $notification, $secretaryNotification] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $audienceId = $audience->getId();
        $notificationId = $notification->getId();
        $secretaryNotificationId = $secretaryNotification->getId();
        $departmentId = $department->getId();
        $personId = $person->getId();
        $ids = [$manager->getId(), $secretary->getId(), $other->getId()];
        $em->clear();

        try {
            $url = '/my-audience-notifications/'.$notificationId;
            $client->loginUser($em->find(Employee::class, $ids[2]));
            $client->request('GET', $url);
            self::assertResponseStatusCodeSame(404);
            $client->loginUser($em->find(Employee::class, $ids[0]));
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $token = $crawler->filter('input[name="audience_decision[_token]"]')->attr('value');
            $date = (new \DateTimeImmutable('+10 days'))->format('Y-m-d\TH:i');
            $data = ['action' => 'accepted', 'scheduledAt' => $date, 'reason' => '', '_token' => 'bad'];
            $client->request('POST', $url, ['audience_decision' => $data, 'expected_status' => 'submitted', 'expected_decision' => '0']);
            self::assertResponseStatusCodeSame(422);
            $data['_token'] = $token;
            $data['scheduledAt'] = '';
            $client->request('POST', $url, ['audience_decision' => $data, 'expected_status' => 'submitted', 'expected_decision' => '0']);
            self::assertResponseStatusCodeSame(422);
            $data['scheduledAt'] = $date;
            $client->request('POST', $url, ['audience_decision' => $data, 'expected_status' => 'submitted', 'expected_decision' => '0']);
            self::assertResponseRedirects($url, 303);
            $em->clear();
            $audience = $em->find(AudienceRequest::class, $audienceId);
            self::assertSame('accepted', $audience->getStatus());
            $visit = $em->getRepository(Visit::class)->findOneBy(['audienceRequest' => $audience]);
            self::assertNotNull($visit);
            self::assertSame(VisitStatusEnum::SCHEDULED, $visit->getStatus());
            self::assertNotNull($em->getRepository(VisitParticipant::class)->findOneBy(['visit' => $visit, 'person' => $personId]));
            $first = $em->getRepository(AudienceDecision::class)->findOneBy(['audienceRequest' => $audience]);
            self::assertSame('failed', $first->getEmailStatus());

            $client->loginUser($em->find(Employee::class, $ids[1]));
            $secretaryUrl = '/my-audience-notifications/'.$secretaryNotificationId;
            $crawler = $client->request('GET', $secretaryUrl);
            $token = $crawler->filter('input[name="audience_decision[_token]"]')->attr('value');
            $newDate = (new \DateTimeImmutable('+20 days'))->format('Y-m-d\TH:i');
            $client->request('POST', $secretaryUrl, ['audience_decision' => ['action' => 'postponed', 'scheduledAt' => $newDate, 'reason' => 'Report', '_token' => $token], 'expected_status' => 'accepted', 'expected_decision' => $first->getId()]);
            self::assertResponseRedirects($secretaryUrl, 303);
            $em->clear();
            $audience = $em->find(AudienceRequest::class, $audienceId);
            self::assertSame('postponed', $audience->getStatus());
            $visits = $em->getRepository(Visit::class)->findBy(['audienceRequest' => $audience]);
            self::assertCount(1, $visits);
            self::assertSame(VisitStatusEnum::POSTPONED, $visits[0]->getStatus());
            self::assertSame($newDate, $visits[0]->getScheduledAt()->format('Y-m-d\TH:i'));
            self::assertSame('superseded', $em->find(AudienceDecision::class, $first->getId())->getEmailStatus());
            $latest = $em->getRepository(AudienceDecision::class)->findOneBy(['audienceRequest' => $audience], ['id' => 'DESC']);
            $crawler = $client->request('GET', $secretaryUrl);
            $token = $crawler->filter('input[name="audience_decision[_token]"]')->attr('value');
            $cancel = ['action' => 'cancelled', 'scheduledAt' => '', 'reason' => 'Annulation', '_token' => $token];
            $client->request('POST', $secretaryUrl, ['audience_decision' => $cancel, 'expected_status' => 'accepted', 'expected_decision' => $first->getId()]);
            self::assertResponseRedirects($secretaryUrl, 303);
            $em = static::getContainer()->get('doctrine')->resetManager();
            self::assertSame('postponed', $em->find(AudienceRequest::class, $audienceId)->getStatus());
            $client->request('POST', $secretaryUrl, ['audience_decision' => $cancel, 'expected_status' => 'postponed', 'expected_decision' => $latest->getId()]);
            self::assertResponseRedirects($secretaryUrl, 303);
            $em->clear();
            $audience = $em->find(AudienceRequest::class, $audienceId);
            self::assertSame('cancelled', $audience->getStatus());
            self::assertSame(VisitStatusEnum::CANCELLED, $em->getRepository(Visit::class)->findOneBy(['audienceRequest' => $audience])->getStatus());
            $last = $em->getRepository(AudienceDecision::class)->findOneBy(['audienceRequest' => $audience], ['id' => 'DESC']);
            self::assertSame('failed', $last->getEmailStatus());
            $sent = null;
            $transport = $this->createMock(TransportInterface::class);
            $transport->expects(self::once())->method('send')->willReturnCallback(static function (Email $email) use (&$sent) {
                $sent = $email;
                return null;
            });
            $mailer = new AudienceDecisionMailer($em, $transport, new NullLogger(), 'smtp://example.test', 'noreply@example.test');
            self::assertSame('sent', $mailer->send($last));
            self::assertSame('sent', $mailer->send($last));
            self::assertSame('requester@example.test', $sent->getTo()[0]->getAddress());
            self::assertStringContainsString('annulée', $sent->getTextBody());
            $client->request('GET', $secretaryUrl);
            self::assertResponseIsSuccessful();
            self::assertSelectorNotExists('form[name="audience_decision"]');
        } finally {
            $em = static::getContainer()->get('doctrine')->resetManager();
            $visitIds = $em->createQuery('SELECT v.id FROM '.Visit::class.' v WHERE v.audienceRequest = :id')
                ->setParameter('id', $audienceId)->getSingleColumnResult();
            if ($visitIds !== []) {
                $em->createQuery('DELETE '.VisitParticipant::class.' p WHERE IDENTITY(p.visit) IN (:ids)')
                    ->setParameter('ids', $visitIds)->execute();
            }
            foreach ([AudienceDecision::class, AudienceNotification::class, Visit::class] as $class) {
                $em->createQuery("DELETE $class e WHERE e.audienceRequest = :id")->setParameter('id', $audienceId)->execute();
            }
            $em->createQuery('DELETE '.AudienceRequest::class.' e WHERE e.id = :id')->setParameter('id', $audienceId)->execute();
            foreach ([Department::class => $departmentId, Person::class => $personId] as $class => $id) {
                if ($entity = $em->find($class, $id)) { $em->remove($entity); $em->flush(); }
            }
            foreach ($ids as $id) {
                if ($entity = $em->find(Employee::class, $id)) { $em->remove($entity); }
            }
            $em->flush();
        }
    }

    public function testDraftAcceptanceRegistersDirectoryAndSchedulesTheVisitor(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $manager = (new Employee())
            ->setPerson((new Person())->setLastName('MA'.$suffix))
            ->setCode('MA'.$suffix)->setEmail('ma'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $department = (new Department())->setName('Draft'.$suffix)->setAbbreviation('B'.$suffix)->setManager($manager);
        $existing = (new Organization())->setName('Association '.$suffix)->setType(OrganizationTypeEnum::ASSOCIATION);
        $audience = (new AudienceRequest())
            ->setReference('AUD'.$suffix)->setSubject('Brouillon '.$suffix)->setStatus('draft')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)
            ->setRequesterKind('organization')->setRequesterOrganizationName('association '.$suffix)
            ->setRequesterLastName('RAKOTO'.$suffix)->setRequesterFirstName('Jean')
            ->setRequesterIdentityDocumentType(IdentityDocumentTypeEnum::NATIONAL_ID)
            ->setRequesterIdentityDocumentNumber('CIN'.$suffix)
            ->setRequesterEmail('taken'.$suffix.'@example.test')->setRequesterPhone('0340000000')
            ->setRecipientType(AudienceRecipientTypeEnum::DEPARTMENT)->setRecipientDepartment($department);
        $occupied = (new Person())->setLastName('OCCUPE'.$suffix)->setEmail('taken'.$suffix.'@example.test')->setCreatedAt(new \DateTimeImmutable());
        $notification = new AudienceNotification($audience, $manager);
        foreach ([$manager, $department, $existing, $occupied, $audience, $notification] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $audienceId = $audience->getId();
        $notificationId = $notification->getId();
        $departmentId = $department->getId();
        $organizationId = $existing->getId();
        $occupiedId = $occupied->getId();
        $managerId = $manager->getId();
        $em->clear();

        try {
            $client->loginUser($em->find(Employee::class, $managerId));
            $url = '/my-audience-notifications/'.$notificationId;
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'non encore inscrit');
            $token = $crawler->filter('input[name="audience_decision[_token]"]')->attr('value');
            $date = (new \DateTimeImmutable('+12 days'))->format('Y-m-d\TH:i');
            $client->request('POST', $url, ['audience_decision' => ['action' => 'accepted', 'scheduledAt' => $date, 'reason' => '', '_token' => $token], 'expected_status' => 'draft', 'expected_decision' => '0']);
            self::assertResponseRedirects($url, 303);
            $em->clear();
            $audience = $em->find(AudienceRequest::class, $audienceId);
            self::assertSame('accepted', $audience->getStatus());
            self::assertSame($organizationId, $audience->getOrganization()->getId());
            $person = $audience->getRequester();
            self::assertNotNull($person);
            self::assertSame('CIN'.$suffix, $person->getIdentityDocumentNumber());
            self::assertSame('Jean', $person->getFirstName());
            self::assertNull($person->getEmail());
            $visit = $em->getRepository(Visit::class)->findOneBy(['audienceRequest' => $audience]);
            self::assertSame(VisitStatusEnum::SCHEDULED, $visit->getStatus());
            $participant = $em->getRepository(VisitParticipant::class)->findOneBy(['visit' => $visit, 'person' => $person]);
            self::assertNotNull($participant);
            self::assertNull($participant->getCheckedInAt());
            self::assertNull($participant->getBadgeAssignment());
        } finally {
            $em = static::getContainer()->get('doctrine')->resetManager();
            $audience = $em->find(AudienceRequest::class, $audienceId);
            $createdPersonId = $audience?->getRequester()?->getId();
            $visitIds = $em->createQuery('SELECT v.id FROM '.Visit::class.' v WHERE v.audienceRequest = :id')
                ->setParameter('id', $audienceId)->getSingleColumnResult();
            if ($visitIds !== []) {
                $em->createQuery('DELETE '.VisitParticipant::class.' p WHERE IDENTITY(p.visit) IN (:ids)')
                    ->setParameter('ids', $visitIds)->execute();
            }
            foreach ([AudienceDecision::class, AudienceNotification::class, Visit::class] as $class) {
                $em->createQuery("DELETE $class e WHERE e.audienceRequest = :id")->setParameter('id', $audienceId)->execute();
            }
            if ($audience) {
                $em->remove($audience);
                $em->flush();
            }
            foreach ([[Organization::class, $organizationId], [Department::class, $departmentId], [Person::class, $occupiedId], [Person::class, $createdPersonId]] as [$class, $id]) {
                if ($id && ($entity = $em->find($class, $id))) {
                    $em->remove($entity);
                    $em->flush();
                }
            }
            if ($entity = $em->find(Employee::class, $managerId)) {
                $person = $entity->getPerson();
                $em->remove($entity);
                if ($person) {
                    $em->remove($person);
                }
                $em->flush();
            }
        }
    }
}
