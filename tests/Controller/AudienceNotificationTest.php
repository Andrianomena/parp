<?php

namespace App\Tests\Controller;

use App\Entity\AudienceNotification;
use App\Entity\AudienceRequest;
use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Vip;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\UserStatusEnum;
use App\Service\Audience\AudienceNotifications;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

final class AudienceNotificationTest extends WebTestCase
{
    use InteractsWithLiveComponents;

    public function testVipMustHaveUsableDecisionMaker(): void
    {
        static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = strtoupper(bin2hex(random_bytes(5)));
        $decisionMaker = (new Employee())->setPerson((new Person())->setLastName('VIPAGENT'.$suffix))
            ->setCode('VA'.$suffix)->setEmail('vip'.$suffix.'@example.test')->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        $vip = (new Vip())->setName('VIP '.$suffix);
        $person = (new Person())->setLastName('VISITEUR'.$suffix)->setIdentityDocumentNumber('V'.$suffix);
        $audience = (new AudienceRequest())->setReference('AUD'.$suffix)->setSubject('Test VIP')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)->setRequester($person)
            ->setRecipientType(AudienceRecipientTypeEnum::VIP)->setRecipientVip($vip);
        foreach ([$decisionMaker, $vip, $person, $audience] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $vipId = $vip->getId();
        $personId = $person->getId();
        $employeeId = $decisionMaker->getId();
        $audienceId = $audience->getId();
        try {
            $transport = $this->createStub(TransportInterface::class);
            $service = new AudienceNotifications($em, $transport, new NullLogger(), static::getContainer()->get('router'), 'null://null', 'noreply@example.test');
            $service->prepare($audience);
            $em->flush();
            self::assertSame('configuration_error', $audience->getNotificationState());
            self::assertCount(0, $em->getRepository(AudienceNotification::class)->findBy(['audienceRequest' => $audience]));
            $vip->setAudienceDecisionMaker($decisionMaker);
            $em->flush();
            self::assertSame('failed', $service->retry($audience));
            $notifications = $em->getRepository(AudienceNotification::class)->findBy(['audienceRequest' => $audience]);
            self::assertCount(1, $notifications);
            self::assertSame($employeeId, $notifications[0]->getRecipient()->getId());
        } finally {
            $em->clear();
            $em->createQuery('DELETE '.AudienceNotification::class.' n WHERE n.audienceRequest = :id')->setParameter('id', $audienceId)->execute();
            $em->createQuery('DELETE '.AudienceRequest::class.' a WHERE a.id = :id')->setParameter('id', $audienceId)->execute();
            foreach ([Vip::class => $vipId, Person::class => $personId, Employee::class => $employeeId] as $class => $id) {
                if ($entity = $em->find($class, $id)) {
                    $em->remove($entity);
                    $em->flush();
                }
            }
        }
    }

    public function testSubmissionNotificationsAndSecureRetry(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = strtoupper(bin2hex(random_bytes(5)));
        $makeEmployee = static function (string $prefix) use ($suffix): Employee {
            return (new Employee())->setPerson((new Person())->setLastName($prefix.$suffix))
                ->setCode($prefix.$suffix)->setEmail(strtolower($prefix.$suffix).'@example.test')
                ->setPassword('test')->setStatus(UserStatusEnum::ACTIVE);
        };
        $manager = $makeEmployee('MA');
        $secretary = $makeEmployee('SE');
        $other = $makeEmployee('OT');
        $department = (new Department())->setName('NOTIF'.$suffix)->setAbbreviation('NF'.$suffix)
            ->setManager($manager)->setSecretary($secretary);
        foreach ([$manager, $secretary, $other, $department] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $managerId = $manager->getId();
        $secretaryId = $secretary->getId();
        $otherId = $other->getId();
        $departmentId = $department->getId();
        $number = 'NOTIF'.$suffix;
        $audienceId = null;
        try {
            $component = $this->createLiveComponent('AudienceRequestFormComponent', client: $client);
            $component->submitForm(['public_audience_request' => ['requester' => [
                'identity' => ['lastName' => 'VISITEUR'.$suffix, 'identityDocumentType' => 'national_id', 'identityDocumentNumber' => $number],
                'requesterKind' => 'individual',
            ]]]);
            $component->call('navigate', ['button' => 'next']);
            $component->submitForm(['public_audience_request' => ['request' => [
                'subject' => 'Demande de notification',
                'category' => 'partnership',
            ]]]);
            $component->call('navigate', ['button' => 'next']);
            $component->submitForm(['public_audience_request' => ['recipient' => [
                'recipientType' => 'department',
                'recipientDepartment' => (string) $departmentId,
            ]]]);
            $component->call('navigate', ['button' => 'next']);
            $component->call('navigate', ['button' => 'next']);
            $component->call('navigate', ['button' => 'finish']);
            self::assertResponseRedirects('/demande-d-audience/confirmation');
            $em->clear();
            $person = $em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $number]);
            $audience = $em->getRepository(AudienceRequest::class)->findOneBy(['requester' => $person]);
            self::assertNotNull($audience);
            $audienceId = $audience->getId();
            self::assertSame('failed', $audience->getNotificationState());
            $notifications = $em->getRepository(AudienceNotification::class)->findBy(['audienceRequest' => $audience], ['id' => 'ASC']);
            self::assertCount(2, $notifications);
            self::assertSame('failed', $notifications[0]->getEmailStatus());

            $client->loginUser($em->find(Employee::class, $managerId));
            $client->request('GET', '/my-audience-notifications');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', $audience->getReference());
            $own = array_values(array_filter($notifications, static fn (AudienceNotification $n) => $n->getRecipient()->getId() === $managerId))[0];
            $client->request('GET', '/my-audience-notifications/'.$own->getId());
            self::assertResponseIsSuccessful();
            $client->loginUser($em->find(Employee::class, $otherId));
            $client->request('GET', '/my-audience-notifications/'.$own->getId());
            self::assertResponseStatusCodeSame(404);

            $sent = [];
            $attempts = 0;
            $transport = $this->createMock(TransportInterface::class);
            $transport->expects(self::exactly(3))->method('send')->willReturnCallback(static function (Email $email) use (&$sent, &$attempts) {
                if (++$attempts === 1) {
                    throw new TransportException('SMTP unavailable');
                }
                $sent[] = $email->getTo()[0]->getAddress();
                return null;
            });
            $service = new AudienceNotifications($em, $transport, new NullLogger(), static::getContainer()->get('router'), 'smtp://example.test', 'noreply@example.test');
            self::assertSame('failed', $service->retry($audience));
            self::assertSame('sent', $service->retry($audience));
            self::assertSame('sent', $service->retry($audience));
            self::assertCount(2, array_unique($sent));

            $em->find(Department::class, $departmentId)->setManager(null);
            $em->flush();
            self::assertSame('configuration_error', $service->retry($audience));
            $client->loginUser($em->find(Employee::class, $managerId));
            $client->request('GET', '/my-audience-notifications/'.$own->getId());
            self::assertResponseStatusCodeSame(404);
        } finally {
            $em->clear();
            if ($audienceId !== null) {
                $em->createQuery('DELETE '.AudienceNotification::class.' n WHERE n.audienceRequest = :id')->setParameter('id', $audienceId)->execute();
                $em->createQuery('DELETE '.AudienceRequest::class.' a WHERE a.id = :id')->setParameter('id', $audienceId)->execute();
            }
            if ($person = $em->getRepository(Person::class)->findOneBy(['identityDocumentNumber' => $number])) {
                $em->remove($person);
            }
            if ($department = $em->find(Department::class, $departmentId)) {
                $em->remove($department);
            }
            $em->flush();
            foreach ([$managerId, $secretaryId, $otherId] as $id) {
                if ($employee = $em->find(Employee::class, $id)) {
                    $em->remove($employee);
                }
            }
            $em->flush();
        }
    }
}
