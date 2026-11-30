<?php

namespace App\Tests\Controller;

use App\Entity\AudienceRequest;
use App\Entity\AccessEvent;
use App\Entity\Badge;
use App\Entity\Checkpoint;
use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Entity\Visit;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\BadgeColorEnum;
use App\Enum\VisitStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReceptionAudienceTest extends WebTestCase
{
    public function testReceptionAccessAndReadOnlyAudiencePages(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));
        $person = (new Person())->setLastName('ACCUEIL'.$suffix)->setIdentityDocumentNumber('ACC'.$suffix);
        $employee = (new Employee())->setPerson((new Person())->setLastName('AGENT'.$suffix))
            ->setCode('ACC'.$suffix)->setEmail($suffix.'@example.test')->setPassword('test');
        $role = (new Role())->setCode('ROLE_RECEPTION_SERVICE_VIEW')->setName('Accueil '.$suffix);
        $userRole = (new UserRole())->setUser($employee)->setRole($role);
        $department = (new Department())->setName('Accueil '.$suffix)->setAbbreviation('AC'.$suffix);
        $audience = (new AudienceRequest())->setReference('AUD'.$suffix)->setSubject('Demande de test')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)->setRequester($person)
            ->setRecipientType(AudienceRecipientTypeEnum::DEPARTMENT)->setRecipientDepartment($department)
            ->setIdentityVerification('manual');
        $visit = (new Visit())->setReference('VIS'.$suffix)->setSubject('Visite de test')
            ->setAudienceRequest($audience)->setScheduledAt(new \DateTimeImmutable())->setCreatedAt(new \DateTimeImmutable());
        $completedVisit = (new Visit())->setReference('OLD'.$suffix)->setSubject('Visite terminée '.$suffix)
            ->setStatus(VisitStatusEnum::COMPLETED)->setCreatedAt(new \DateTimeImmutable());
        $badge = (new Badge())->setCode('BAD'.$suffix)->setCreatedAt(new \DateTimeImmutable());
        $checkpoint = (new Checkpoint())->setName('Point '.$suffix)->setColor(BadgeColorEnum::BLUE)->setStatus(true);
        $event = (new AccessEvent())->setScannedBadgeCode('SCAN'.$suffix)->setScannedBy($employee)->setLocation($checkpoint);
        foreach ([$person, $employee, $role, $userRole, $department, $audience, $visit, $completedVisit, $badge, $checkpoint, $event] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $id = $audience->getId();
        $employeeId = $employee->getId();
        $userRoleId = $userRole->getId();
        $visitId = $visit->getId();
        $completedVisitId = $completedVisit->getId();
        $badgeId = $badge->getId();
        $checkpointId = $checkpoint->getId();
        $eventId = $event->getId();
        $em->clear();
        $employee = $em->find(Employee::class, $employeeId);

        try {
            $client->loginUser($employee);
            $client->request('GET', '/reception-service/demandes-audience');
            self::assertResponseStatusCodeSame(404);
            $client->request('GET', '/reception-service/');
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'Visite de test');
            $pages = [
                '/reception-service/scheduled-audiences' => 'Visite de test',
                '/reception-service/audience-schedule' => 'Visite de test',
                '/reception-service/visit-history' => 'Visite terminée '.$suffix,
                '/reception-service/badges' => 'BAD'.$suffix,
                '/reception-service/access-points' => 'Point '.$suffix,
                '/reception-service/access-checks' => 'SCAN'.$suffix,
            ];
            foreach ($pages as $path => $expected) {
                $client->request('GET', $path);
                self::assertResponseIsSuccessful();
                self::assertSelectorTextContains('body', $expected);
                $client->request('POST', $path);
                self::assertResponseStatusCodeSame(405);
            }
            $client->request('GET', '/reception-service/audience-schedule?date=2026-02-30');
            self::assertResponseStatusCodeSame(404);

            $em->createQuery('DELETE '.UserRole::class.' ur WHERE ur.id = :id')->setParameter('id', $userRoleId)->execute();
            $em->clear();
            $employee = $em->find(Employee::class, $employeeId);
            $client->loginUser($employee);
            $client->request('GET', '/reception-service/');
            self::assertResponseStatusCodeSame(403);
            foreach (array_keys($pages) as $path) {
                $client->request('GET', $path);
                self::assertResponseStatusCodeSame(403);
            }
        } finally {
            $em->clear();
            $em->createQuery('DELETE '.AccessEvent::class.' e WHERE e.id = :id')->setParameter('id', $eventId)->execute();
            $em->createQuery('DELETE '.UserRole::class.' ur WHERE ur.id = :id')->setParameter('id', $userRoleId)->execute();
            $em->createQuery('DELETE '.Visit::class.' v WHERE v.id = :id')->setParameter('id', $visitId)->execute();
            $em->createQuery('DELETE '.Visit::class.' v WHERE v.id = :id')->setParameter('id', $completedVisitId)->execute();
            $em->createQuery('DELETE '.AudienceRequest::class.' a WHERE a.id = :id')->setParameter('id', $id)->execute();
            foreach ([Badge::class => $badgeId, Checkpoint::class => $checkpointId, Department::class => $department->getId(), Role::class => $role->getId(), Employee::class => $employee->getId(), Person::class => $person->getId()] as $class => $entityId) {
                if ($entity = $em->find($class, $entityId)) {
                    $em->remove($entity);
                    $em->flush();
                }
            }
        }
    }
}
