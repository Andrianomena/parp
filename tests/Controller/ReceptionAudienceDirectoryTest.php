<?php

namespace App\Tests\Controller;

use App\Entity\AudienceRequest;
use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Organization;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\UserRole;
use App\Enum\AudienceRecipientTypeEnum;
use App\Enum\AudienceRequestCategoryEnum;
use App\Enum\GenderEnum;
use App\Enum\IdentityDocumentTypeEnum;
use App\Enum\OrganizationTypeEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Vérification et complétion par l'accueil des fiches Person / Organization
 * inscrites à l'acceptation d'une demande d'audience.
 */
final class ReceptionAudienceDirectoryTest extends WebTestCase
{
    public function testReceptionCompletesEmptyFieldsAndOrganizationDetails(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(5));

        // Fiche créée à l'acceptation : lieu de naissance déjà renseigné, le reste vide.
        $person = (new Person())->setLastName('ANNUAIRE'.$suffix)->setFirstName('Hery')
            ->setIdentityDocumentType(IdentityDocumentTypeEnum::NATIONAL_ID)
            ->setIdentityDocumentNumber('ANN'.$suffix)->setBirthPlace('Fianarantsoa');
        $organization = (new Organization())->setName('Association '.$suffix)->setType(OrganizationTypeEnum::OTHER);
        $department = (new Department())->setName('Annuaire '.$suffix)->setAbbreviation('AN'.$suffix);
        $audience = (new AudienceRequest())->setReference('AUD'.$suffix)->setSubject('Demande annuaire')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)
            ->setRecipientType(AudienceRecipientTypeEnum::DEPARTMENT)->setRecipientDepartment($department)
            ->setRequesterKind('organization')->setRequester($person)->setRepresentative($person)
            ->setOrganization($organization)->setRequesterOrganizationName($organization->getName())
            ->setStatus('accepted')
            // Déclaré au dépôt public.
            ->setRequesterGender(GenderEnum::FEMALE)
            ->setRequesterBirthDate(new \DateTimeImmutable('1990-05-04'))
            ->setRequesterBirthPlace('Toamasina')
            ->setRequesterIdentityDocumentPlace('Antananarivo');
        $draft = (new AudienceRequest())->setReference('DRF'.$suffix)->setSubject('Brouillon')
            ->setCategory(AudienceRequestCategoryEnum::PARTNERSHIP)
            ->setRecipientType(AudienceRecipientTypeEnum::DEPARTMENT)->setRecipientDepartment($department)
            ->setRequester($person)->setStatus('draft');

        $agent = (new Employee())->setPerson((new Person())->setLastName('AGENT'.$suffix))
            ->setCode('AGT'.$suffix)->setEmail('agent'.$suffix.'@example.test')->setPassword('test');
        $viewer = (new Employee())->setPerson((new Person())->setLastName('LECTEUR'.$suffix))
            ->setCode('LEC'.$suffix)->setEmail('lecteur'.$suffix.'@example.test')->setPassword('test');
        $viewRole = (new Role())->setCode('ROLE_RECEPTION_SERVICE_VIEW')->setName('Accueil lecture '.$suffix);
        $editRole = (new Role())->setCode('ROLE_RECEPTION_SERVICE_EDIT')->setName('Accueil édition '.$suffix);
        $links = [
            (new UserRole())->setUser($agent)->setRole($viewRole),
            (new UserRole())->setUser($agent)->setRole($editRole),
            (new UserRole())->setUser($viewer)->setRole($viewRole),
        ];
        foreach ([$person, $organization, $department, $audience, $draft, $agent, $viewer, $viewRole, $editRole, ...$links] as $entity) {
            $em->persist($entity);
        }
        $em->flush();
        $ids = [
            'audience' => $audience->getId(), 'draft' => $draft->getId(), 'person' => $person->getId(),
            'organization' => $organization->getId(), 'agent' => $agent->getId(), 'viewer' => $viewer->getId(),
        ];
        $url = '/reception-service/audiences/'.$ids['audience'].'/directory';
        $em->clear();

        try {
            $client->loginUser($em->find(Employee::class, $ids['agent']));

            // Affichage : comparaison fiche / déclaré, champs vides préremplis.
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.title h1', 'AUD'.$suffix);
            self::assertSame('1990-05-04', $crawler->filter('#person_completion_birthDate')->attr('value'));
            self::assertSame('Antananarivo', $crawler->filter('#person_completion_identityDocumentPlace')->attr('value'));
            self::assertCount(0, $crawler->filter('#person_completion_birthPlace'), 'Un champ déjà renseigné n’est pas proposé.');

            // Un champ déjà renseigné ne peut pas être forcé par une saisie forgée.
            $form = $crawler->selectButton('Compléter la fiche')->form();
            $values = $form->getPhpValues();
            $values['person_completion']['birthPlace'] = 'Forgé';
            $client->request('POST', $url, $values);
            self::assertResponseStatusCodeSame(422);
            $em->clear();
            self::assertSame('Fianarantsoa', $em->find(Person::class, $ids['person'])->getBirthPlace());

            // E-mail invalide : refusé.
            $crawler = $client->request('GET', $url);
            $client->submit($crawler->selectButton('Compléter la fiche')->form(['person_completion[email]' => 'pas-un-email']));
            self::assertResponseStatusCodeSame(422);

            // Complétion : seuls les champs vides sont écrits.
            $crawler = $client->request('GET', $url);
            $client->submit($crawler->selectButton('Compléter la fiche')->form([
                'person_completion[gender]' => 'female',
                'person_completion[identityDocumentDate]' => '2015-03-10',
                'person_completion[email]' => 'hery'.$suffix.'@example.test',
            ]));
            self::assertResponseRedirects($url, 303);
            $em->clear();
            $completed = $em->find(Person::class, $ids['person']);
            self::assertSame(GenderEnum::FEMALE, $completed->getGender());
            self::assertSame('1990-05-04', $completed->getBirthDate()?->format('Y-m-d'));
            self::assertSame('2015-03-10', $completed->getIdentityDocumentDate()?->format('Y-m-d'));
            self::assertSame('Antananarivo', $completed->getIdentityDocumentPlace());
            self::assertSame('hery'.$suffix.'@example.test', $completed->getEmail());
            self::assertSame('Fianarantsoa', $completed->getBirthPlace(), 'Le lieu de naissance existant n’est pas écrasé.');
            self::assertSame('Hery', $completed->getFirstName());

            // Organisation : type et coordonnées.
            $crawler = $client->request('GET', $url);
            $client->submit($crawler->selectButton('Enregistrer l’organisation')->form(['organization_details[email]' => 'invalide']));
            self::assertResponseStatusCodeSame(422);
            $crawler = $client->request('GET', $url);
            $client->submit($crawler->selectButton('Enregistrer l’organisation')->form([
                'organization_details[type]' => 'association',
                'organization_details[registrationNumber]' => 'RCS-'.$suffix,
                'organization_details[email]' => 'contact'.$suffix.'@example.test',
                'organization_details[city]' => 'Antananarivo',
            ]));
            self::assertResponseRedirects($url, 303);
            $em->clear();
            $saved = $em->find(Organization::class, $ids['organization']);
            self::assertSame(OrganizationTypeEnum::ASSOCIATION, $saved->getType());
            self::assertSame('RCS-'.$suffix, $saved->getRegistrationNumber());
            self::assertSame('Association '.$suffix, $saved->getName(), 'Le nom n’est pas modifiable ici.');
            self::assertNotNull($saved->getUpdatedAt());

            // Demande non acceptée : pas de fiche à vérifier.
            $client->request('GET', '/reception-service/audiences/'.$ids['draft'].'/directory');
            self::assertResponseStatusCodeSame(404);

            // Lecture seule : consultation sans formulaire, envoi interdit.
            $client->loginUser($em->find(Employee::class, $ids['viewer']));
            $crawler = $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(0, $crawler->filter('form[name="person_completion"], form[name="organization_details"]'));
            $client->request('POST', $url, ['organization_details' => ['type' => 'company']]);
            self::assertResponseStatusCodeSame(403);
        } finally {
            $em->clear();
            foreach ($em->getRepository(UserRole::class)->findBy(['user' => [$ids['agent'], $ids['viewer']]]) as $link) {
                $em->remove($link);
            }
            $em->flush();
            foreach ([
                AudienceRequest::class => [$ids['audience'], $ids['draft']],
                Employee::class => [$ids['agent'], $ids['viewer']],
                Organization::class => [$ids['organization']],
                Person::class => [$ids['person']],
            ] as $class => $entityIds) {
                foreach ($entityIds as $entityId) {
                    if ($entity = $em->find($class, $entityId)) {
                        $em->remove($entity);
                        $em->flush();
                    }
                }
            }
            foreach ([[Role::class, 'name', ['Accueil lecture '.$suffix, 'Accueil édition '.$suffix]], [Department::class, 'name', ['Annuaire '.$suffix]]] as [$class, $field, $values]) {
                foreach ($em->getRepository($class)->findBy([$field => $values]) as $entity) {
                    $em->remove($entity);
                }
            }
            $em->flush();
        }
    }
}
