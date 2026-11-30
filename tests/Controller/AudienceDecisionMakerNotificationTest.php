<?php

namespace App\Tests\Controller;

use App\Entity\AudienceDecision;
use App\Entity\AudienceNotification;
use App\Entity\AudienceRequest;
use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Person;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\UserStatusEnum;
use App\Form\Data\AudienceRequestFlowData;
use App\Service\Audience\AudienceNotifications;
use App\Service\AudienceRequestCreator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Chaque demande notifie ses décisionnaires (application + e-mail), qui
 * peuvent l'accepter ou la refuser depuis leur notification.
 */
final class AudienceDecisionMakerNotificationTest extends WebTestCase
{
    public function testReceptionRequestNotifiesAvailableManagerWhoRefusesIt(): void
    {
        $client = static::createClient();
        $container = static::getContainer();
        $em = $container->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));

        // Département avec un responsable joignable mais sans secrétaire.
        $manager = (new Employee())->setPerson((new Person())->setLastName('RESPONSABLE'.$suffix))
            ->setCode('RSP'.$suffix)->setEmail('responsable'.$suffix.'@example.test')->setPassword('test')
            ->setStatus(UserStatusEnum::ACTIVE);
        $department = (new Department())->setName('Décision '.$suffix)->setAbbreviation('DC'.$suffix)->setManager($manager);
        $requester = (new Person())->setLastName('DEMANDEUR'.$suffix)->setIdentityDocumentNumber('DEM'.$suffix);
        foreach ([$manager, $department, $requester] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $ids = ['manager' => $manager->getId(), 'department' => $department->getId(), 'requester' => $requester->getId()];
        $audienceId = null;

        try {
            // Saisie à l'accueil : un « Employé » n'est plus un destinataire valide.
            $creator = $container->get(AudienceRequestCreator::class);
            $data = new AudienceRequestFlowData();
            $data->requesterKind = 'individual';
            $data->requesterId = $ids['requester'];
            $data->subject = 'Demande saisie à l’accueil '.$suffix;
            $data->category = AudienceRequestCategoryEnum::PARTNERSHIP;
            $data->recipientType = AudienceRecipientTypeEnum::EMPLOYEE;
            $data->recipientEmployeeId = $ids['manager'];
            try {
                $creator->createFromFlow($data);
                self::fail('Une demande adressée à un employé doit être refusée.');
            } catch (\InvalidArgumentException) {
            }
            $em->clear();

            $data->recipientType = AudienceRecipientTypeEnum::DEPARTMENT;
            $data->recipientEmployeeId = null;
            $data->recipientDepartmentId = $ids['department'];
            $data->recipientLabel = 'Décision '.$suffix;
            $audience = $creator->createFromFlow($data);
            $audienceId = $audience->getId();

            // Le responsable disponible est notifié malgré l'absence de secrétaire.
            $notifications = $container->get(AudienceNotifications::class);
            self::assertSame('failed', $notifications->retry($audience), 'Transport null:// en test : notification interne créée, e-mail en échec.');
            $created = $em->getRepository(AudienceNotification::class)->findBy(['audienceRequest' => $audienceId]);
            self::assertCount(1, $created);
            self::assertSame($ids['manager'], $created[0]->getRecipient()->getId());
            self::assertFalse($created[0]->isRead());
            $notificationId = $created[0]->getId();

            // L'e-mail contient les informations utiles et le lien vers la décision.
            $message = (new \ReflectionMethod($notifications, 'message'))->invoke($notifications, $audience, $created[0]);
            self::assertStringContainsString($audience->getReference(), $message);
            self::assertStringContainsString('DEMANDEUR'.$suffix, $message);
            self::assertStringContainsString('Demande saisie à l’accueil '.$suffix, $message);
            self::assertStringContainsString('/my-audience-notifications/'.$notificationId, $message);

            // Cloche : une notification non lue ; la liste « À traiter » la présente comme nouvelle.
            $em->clear();
            $client->loginUser($em->find(Employee::class, $ids['manager']));
            $crawler = $client->request('GET', '/my-audience-notifications?filter=pending');
            self::assertResponseIsSuccessful();
            self::assertSame('1', trim($crawler->filter('.header-notification .badge')->text()));
            self::assertSelectorTextContains('tbody', $audience->getReference());
            self::assertSelectorTextContains('tbody', 'Nouvelle');
            self::assertSelectorTextContains('tbody', 'À traiter');

            // Ouvrir la notification la marque comme lue.
            $crawler = $client->request('GET', '/my-audience-notifications/'.$notificationId);
            self::assertResponseIsSuccessful();
            $em->clear();
            self::assertTrue($em->find(AudienceNotification::class, $notificationId)->isRead());

            // Refus motivé depuis la notification.
            $client->submit($crawler->selectButton('Enregistrer la décision')->form([
                'audience_decision[action]' => 'rejected',
                'audience_decision[reason]' => 'Agenda complet.',
            ]));
            self::assertResponseRedirects('/my-audience-notifications/'.$notificationId, 303);
            $em->clear();
            self::assertSame('rejected', $em->find(AudienceRequest::class, $audienceId)->getStatus());
            $crawler = $client->request('GET', '/my-audience-notifications/'.$notificationId);
            self::assertSelectorTextContains('body', 'Dernière décision : Refusée');
            self::assertCount(0, $crawler->filter('.header-notification .badge'), 'Plus aucune notification non lue.');

            // Décidée, la demande n'est plus « À traiter » mais reste dans « Toutes ».
            $client->request('GET', '/my-audience-notifications?filter=pending');
            self::assertSelectorTextContains('tbody', 'Aucune demande à traiter.');
            $client->request('GET', '/my-audience-notifications');
            self::assertSelectorTextContains('tbody', 'Refusée');
        } finally {
            $em->clear();
            if ($audienceId !== null) {
                $em->createQuery('DELETE '.AudienceDecision::class.' d WHERE d.audienceRequest = :id')->setParameter('id', $audienceId)->execute();
                $em->createQuery('DELETE '.AudienceNotification::class.' n WHERE n.audienceRequest = :id')->setParameter('id', $audienceId)->execute();
                $em->createQuery('DELETE '.AudienceRequest::class.' a WHERE a.id = :id')->setParameter('id', $audienceId)->execute();
            }
            foreach ([Department::class => $ids['department'], Employee::class => $ids['manager'], Person::class => $ids['requester']] as $class => $id) {
                if ($entity = $em->find($class, $id)) {
                    $em->remove($entity);
                    $em->flush();
                }
            }
        }
    }
}
