<?php

namespace App\Tests\Controller;

use App\Entity\AccessEvent;
use App\Entity\Badge;
use App\Entity\BadgeAssignment;
use App\Entity\Checkpoint;
use App\Entity\Employee;
use App\Entity\MobileSession;
use App\Entity\Person;
use App\Entity\Visit;
use App\Enum\BadgeAssignmentStatusEnum;
use App\Enum\BadgeColorEnum;
use App\Enum\BadgeStatusEnum;
use App\Enum\UserStatusEnum;
use App\Service\Access\BadgeScanner;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * API de l'application mobile de scan : connexion JWT avec zone, sessions
 * (rafraîchissement, déconnexion, révocation) et scan de badges.
 */
final class MobileApiTest extends WebTestCase
{
    private const PASSWORD = 'Agent-Scan!2026-Iavoloha';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $suffix;
    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->suffix = bin2hex(random_bytes(5));
        $s = $this->suffix;
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        $agent = (new Employee())->setPerson((new Person())->setLastName('SCANNEUR'.$s)->setFirstName('Rivo')->setIdentityDocumentNumber('AG'.strtoupper($s)))
            ->setCode('SC'.$s)->setEmail('scanneur'.$s.'@example.test')->setStatus(UserStatusEnum::ACTIVE);
        $agent->setPassword($hasher->hashPassword($agent, self::PASSWORD));
        $now = new \DateTimeImmutable();
        $zone = (new Checkpoint())->setName('Zone bleue '.$s)->setLocation('Iavoloha')->setColor(BadgeColorEnum::BLUE)->setStatus(true)->setCreatedAt($now);
        $closed = (new Checkpoint())->setName('Zone fermée '.$s)->setLocation('Iavoloha')->setColor(BadgeColorEnum::GREEN)->setStatus(false)->setCreatedAt($now);
        $holder = (new Person())->setLastName('VISITEUR'.$s)->setFirstName('Hery');
        $visit = (new Visit())->setReference('VSC'.$s)->setSubject('Visite scan')->setCreatedAt($now);

        $badge = fn (string $key, BadgeColorEnum $color, BadgeStatusEnum $status = BadgeStatusEnum::ASSIGNED): Badge => (new Badge())
            ->setCode(strtoupper($key).$s)->setColor($color)->setStatus($status)->setCreatedAt($now);
        $badges = [
            'red' => $badge('red', BadgeColorEnum::RED)->setPhysicalNumber('N'.$s),
            'green' => $badge('green', BadgeColorEnum::GREEN),
            'lost' => $badge('lost', BadgeColorEnum::RED, BadgeStatusEnum::LOST),
            'free' => $badge('free', BadgeColorEnum::RED, BadgeStatusEnum::AVAILABLE),
            'repair' => $badge('repair', BadgeColorEnum::RED, BadgeStatusEnum::MAINTENANCE),
            // Même code qu'un employé, badge perdu : le code de l'employé est prioritaire.
            'empred' => $badge('empred', BadgeColorEnum::GREEN, BadgeStatusEnum::LOST),
        ];
        // Employés scannés : code, statut du compte, couleur et statut du badge.
        $employee = fn (string $key, BadgeColorEnum $color, UserStatusEnum $status = UserStatusEnum::ACTIVE, BadgeStatusEnum $badgeStatus = BadgeStatusEnum::ASSIGNED): Employee => (new Employee())
            ->setPerson((new Person())->setLastName(strtoupper($key).$s)->setFirstName('Employé'))
            ->setCode(strtoupper($key).$s)->setEmail($key.$s.'@example.test')->setStatus($status)
            ->setBadgeColor($color)->setBadgeStatus($badgeStatus);
        $department = (new \App\Entity\Department())->setName('Direction scan '.$s)->setAbbreviation('DS'.substr($s, 0, 8))->setCreatedAt($now);
        $employees = [
            'empred' => $employee('empred', BadgeColorEnum::RED)->setPosition('Chef de service')->setDepartment($department)
                ->setSerialNumber('T'.strtoupper($s)),
            'empgreen' => $employee('empgreen', BadgeColorEnum::GREEN),
            'empold' => $employee('empold', BadgeColorEnum::RED, UserStatusEnum::INACTIVE),
            'emplost' => $employee('emplost', BadgeColorEnum::RED, badgeStatus: BadgeStatusEnum::LOST),
        ];
        $assignments = [];
        foreach (['red', 'green', 'repair'] as $key) {
            $assignments[] = (new BadgeAssignment())->setBadge($badges[$key])->setPerson($holder)->setVisit($visit)
                ->setStatus(BadgeAssignmentStatusEnum::ASSIGNED)->setAssignedAt($now)->setCreatedAt($now);
        }
        $employees['empred']->getPerson()->setGender(\App\Enum\GenderEnum::FEMALE)
            ->setBirthDate(new \DateTimeImmutable('1985-04-12'))->setBirthPlace('Antsirabe')
            ->setIdentityDocumentType(\App\Enum\IdentityDocumentTypeEnum::NATIONAL_ID)->setIdentityDocumentNumber('ER'.strtoupper($s))
            ->setIdentityDocumentDate(new \DateTimeImmutable('2010-06-01'))->setIdentityDocumentPlace('Antananarivo');
        foreach ([$agent, $zone, $closed, $holder, $visit, $department, ...array_values($badges), ...$assignments, ...array_values($employees)] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        $this->ids = ['agent' => $agent->getId(), 'zone' => $zone->getId(), 'closed' => $closed->getId(), 'holder' => $holder->getId(), 'visit' => $visit->getId()];
        foreach ($badges as $key => $entity) {
            $this->ids['badge_'.$key] = $entity->getId();
        }
        foreach ($employees as $key => $entity) {
            $this->ids['employee_'.$key] = $entity->getId();
        }
        $this->ids['department'] = $department->getId();
        $this->em->clear();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $badgeIds = array_values(array_filter($this->ids, static fn (string $key) => str_starts_with($key, 'badge_'), ARRAY_FILTER_USE_KEY));
        foreach ([
            'DELETE '.AccessEvent::class.' e WHERE e.scannedBy = :agent' => ['agent' => $this->ids['agent']],
            'DELETE '.MobileSession::class.' s WHERE s.user = :agent' => ['agent' => $this->ids['agent']],
            'DELETE '.BadgeAssignment::class.' a WHERE a.badge IN (:badges)' => ['badges' => $badgeIds],
            'DELETE '.Badge::class.' b WHERE b.id IN (:badges)' => ['badges' => $badgeIds],
            'DELETE '.Visit::class.' v WHERE v.id = :visit' => ['visit' => $this->ids['visit']],
            'DELETE '.Checkpoint::class.' c WHERE c.id IN (:zones)' => ['zones' => [$this->ids['zone'], $this->ids['closed']]],
        ] as $dql => $parameters) {
            $this->em->createQuery($dql)->setParameters($parameters)->execute();
        }
        $employeeIds = array_filter($this->ids, static fn (string $key) => str_starts_with($key, 'employee_'), ARRAY_FILTER_USE_KEY);
        foreach ([[Person::class, $this->ids['holder']], [Employee::class, $this->ids['agent']], ...array_map(static fn (int $id) => [Employee::class, $id], array_values($employeeIds))] as [$class, $id]) {
            if ($entity = $this->em->find($class, $id)) {
                $this->em->remove($entity);
                $this->em->flush();
            }
        }
        $this->em->createQuery('DELETE '.\App\Entity\Department::class.' d WHERE d.id = :id')->setParameter('id', $this->ids['department'])->execute();
        parent::tearDown();
    }

    public function testZonesAndLogin(): void
    {
        $zones = $this->json('GET', '/api/zones');
        self::assertResponseIsSuccessful();
        $names = array_column($zones['zones'], 'name');
        self::assertContains('Zone bleue '.$this->suffix, $names);
        self::assertNotContains('Zone fermée '.$this->suffix, $names, 'Une zone inactive n’est pas proposée.');

        // Refus : champs manquants, zone inactive, mauvais mot de passe (message générique).
        self::assertSame('L’identifiant (e-mail ou numéro de pièce), le mot de passe et la zone sont requis.', $this->json('POST', '/api/login', ['email' => $this->email()])['error']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('Zone inconnue ou inactive.', $this->login($this->ids['closed'])['error']);
        self::assertSame('Identifiant ou mot de passe incorrect.', $this->login($this->ids['zone'], 'mauvais')['error']);
        self::assertResponseStatusCodeSame(401);

        // Succès : jeton JWT portant la zone et la session, jeton de rafraîchissement, agent et zone.
        $login = $this->login($this->ids['zone']);
        self::assertResponseIsSuccessful();
        self::assertSame('Bearer', $login['token_type']);
        self::assertSame(3600, $login['expires_in']);
        self::assertSame(64, strlen($login['refresh_token']));
        self::assertSame('SCANNEUR'.$this->suffix, $login['agent']['last_name']);
        self::assertSame('blue', $login['zone']['color']);
        $claims = static::getContainer()->get(JWTEncoderInterface::class)->decode($login['token']);
        self::assertSame($this->ids['zone'], $claims['zone']);
        self::assertSame($this->email(), $claims['username']);
        $session = $this->em->getRepository(MobileSession::class)->find($claims['sid']);
        self::assertNotSame($login['refresh_token'], $session->getRefreshTokenHash(), 'Seule l’empreinte du jeton est stockée.');

        $me = $this->json('GET', '/api/me', token: $login['token']);
        self::assertResponseIsSuccessful();
        self::assertSame('Zone bleue '.$this->suffix, $me['zone']['name']);
        $this->json('GET', '/api/me', token: 'jeton-invalide');
        self::assertResponseStatusCodeSame(401);
    }

    public function testScanRulesAndRecordedEvents(): void
    {
        $token = $this->login($this->ids['zone'])['token'];
        $s = $this->suffix;
        $expected = [
            // Badges visiteurs.
            'RED'.$s => ['access_granted', true, 'visitor'],       // rouge > bleu : autorisé
            'GREEN'.$s => ['access_denied', false, 'visitor'],     // vert < bleu : refusé
            'LOST'.$s => ['lost_badge', false, 'visitor'],
            'FREE'.$s => ['badge_not_assigned', false, 'visitor'],
            'REPAIR'.$s => ['access_denied', false, 'visitor'],    // en maintenance
            'INCONNU'.$s => ['unknown_badge', false, null],
        ];
        foreach ($expected as $code => [$result, $granted, $holder]) {
            $scan = $this->json('POST', '/api/scans', ['badge_code' => ' '.$code.' '], $token);
            self::assertResponseStatusCodeSame(201, $code);
            self::assertSame($result, $scan['result'], $code);
            self::assertSame($granted, $scan['granted'], $code);
            self::assertSame($holder, $scan['holder_type'], $code);
            self::assertSame('Zone bleue '.$s, $scan['zone']['name']);
        }
        $scan = $this->json('POST', '/api/scans', ['badge_code' => 'RED'.$s, 'fire_detected' => true, 'fire_details' => 'Fumée'], $token);
        self::assertSame('VISITEUR'.$s, $scan['person']['last_name']);
        // Badge visiteur : code, numéro physique, couleur et statut.
        self::assertSame(['RED'.$s, 'N'.$s, 'red', 'rouge', 'assigned'], [$scan['badge']['code'], $scan['badge']['number'], $scan['badge']['color'], $scan['badge']['color_label'], $scan['badge']['status']]);

        // Chaque scan est enregistré : agent, zone, badge, personne, incendie.
        $events = $this->em->getRepository(AccessEvent::class)->findBy(['scannedBy' => $this->ids['agent']], ['id' => 'ASC']);
        self::assertCount(7, $events);
        self::assertSame($this->ids['zone'], $events[0]->getLocation()->getId());
        self::assertSame($this->ids['badge_red'], $events[0]->getBadge()->getId());
        self::assertSame($this->ids['holder'], $events[0]->getPerson()->getId());
        self::assertNull($events[5]->getBadge());
        self::assertTrue($events[6]->isFireDetected());
        self::assertTrue($events[6]->isReportRequired());

        // Codes d'employés, cherchés avant les badges.
        foreach ([
            'EMPRED'.$s => ['access_granted', true, 'red'],    // prioritaire sur le badge perdu de même code
            'EMPGREEN'.$s => ['access_denied', false, 'green'], // vert < bleu
            'EMPOLD'.$s => ['former_employee', false, 'red'],
            'EMPLOST'.$s => ['lost_badge', false, 'red'],
        ] as $code => [$result, $granted, $color]) {
            $scan = $this->json('POST', '/api/scans', ['badge_code' => $code], $token);
            self::assertResponseStatusCodeSame(201, $code);
            self::assertSame($result, $scan['result'], $code);
            self::assertSame($granted, $scan['granted'], $code);
            self::assertSame('employee', $scan['holder_type'], $code);
            self::assertSame(['code' => $code, 'color' => $color], array_intersect_key($scan['badge'], ['code' => 0, 'color' => 0]), $code);
            self::assertSame($code, $scan['person']['last_name'], $code);
            self::assertSame($code, $scan['employee']['code'], $code);
            if ($code === 'EMPRED'.$s) {
                // Identité et situation complètes de l'employé.
                self::assertSame(['female', '1985-04-12', 'Antsirabe'], [$scan['person']['gender'], $scan['person']['birth_date'], $scan['person']['birth_place']]);
                self::assertSame(['national_id', 'ER'.strtoupper($s), '2010-06-01', 'Antananarivo'], [
                    $scan['person']['identity_document']['type'], $scan['person']['identity_document']['number'],
                    $scan['person']['identity_document']['issue_date'], $scan['person']['identity_document']['issue_place'],
                ]);
                self::assertNull($scan['person']['photo']);
                self::assertSame('Chef de service', $scan['employee']['position']);
                self::assertSame('T'.strtoupper($s), $scan['badge']['number'], 'Numéro de série du badge de l’employé.');
                self::assertSame('T'.strtoupper($s), $scan['employee']['serial_number']);
                self::assertNotSame('', $scan['badge']['number']);
                self::assertSame('Direction scan '.$s, $scan['employee']['department']['name']);
                self::assertSame('active', $scan['employee']['status']);
            }
        }
        self::assertSame('inactive', $this->json('POST', '/api/scans', ['badge_code' => 'EMPOLD'.$s], $token)['employee']['status']);
        self::assertNull($this->json('POST', '/api/scans', ['badge_code' => 'RED'.$s], $token)['employee'], 'Visiteur : pas de fiche employé.');
        $employeeEvent = $this->em->getRepository(AccessEvent::class)->find($scan['id']);
        self::assertNull($employeeEvent->getBadge());
        self::assertSame('Ne travaille plus à la Présidence', \App\Enum\AccessScanResultEnum::FORMER_EMPLOYEE->label());

        // Validation et authentification.
        $this->json('POST', '/api/scans', ['badge_code' => '  '], $token);
        self::assertResponseStatusCodeSame(422);
        $this->json('POST', '/api/scans', ['badge_code' => 'RED'.$s]);
        self::assertResponseStatusCodeSame(401);

        // Hiérarchie des couleurs.
        self::assertTrue(BadgeScanner::colorAllows(BadgeColorEnum::RED, BadgeColorEnum::GREEN));
        self::assertTrue(BadgeScanner::colorAllows(BadgeColorEnum::BLUE, BadgeColorEnum::BLUE));
        self::assertFalse(BadgeScanner::colorAllows(BadgeColorEnum::BLUE, BadgeColorEnum::RED));
        self::assertFalse(BadgeScanner::colorAllows(BadgeColorEnum::GREEN, BadgeColorEnum::BLUE));
    }

    public function testRefreshRotationLogoutAndRevocation(): void
    {
        $login = $this->login($this->ids['zone']);

        // Rafraîchissement : nouveaux jetons, l'ancien jeton de rafraîchissement ne sert plus.
        $refreshed = $this->json('POST', '/api/token/refresh', ['refresh_token' => $login['refresh_token']]);
        self::assertResponseIsSuccessful();
        self::assertNotSame($login['refresh_token'], $refreshed['refresh_token']);
        self::assertSame($this->ids['zone'], $refreshed['zone']['id'], 'La zone est conservée.');
        $this->json('POST', '/api/token/refresh', ['refresh_token' => $login['refresh_token']]);
        self::assertResponseStatusCodeSame(401);
        $this->json('POST', '/api/token/refresh', []);
        self::assertResponseStatusCodeSame(422);
        $this->json('GET', '/api/me', token: $refreshed['token']);
        self::assertResponseIsSuccessful();

        // Déconnexion : jeton d'accès et de rafraîchissement refusés aussitôt.
        $this->json('POST', '/api/logout', token: $refreshed['token']);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('reconnectez-vous', $this->json('GET', '/api/me', token: $refreshed['token'])['message']);
        self::assertResponseStatusCodeSame(401);
        $this->json('POST', '/api/token/refresh', ['refresh_token' => $refreshed['refresh_token']]);
        self::assertResponseStatusCodeSame(401);

        // Zone désactivée en cours de session : jeton refusé.
        $login = $this->login($this->ids['zone']);
        $this->em->clear();
        $this->em->find(Checkpoint::class, $this->ids['zone'])->setStatus(false);
        $this->em->flush();
        self::assertStringContainsString('zone n’est plus active', $this->json('GET', '/api/me', token: $login['token'])['message']);
        $this->em->clear();
        $this->em->find(Checkpoint::class, $this->ids['zone'])->setStatus(true);
        $this->em->flush();

        // Compte désactivé : jeton, rafraîchissement et connexion refusés.
        $login = $this->login($this->ids['zone']);
        $this->em->clear();
        $this->em->find(Employee::class, $this->ids['agent'])->setStatus(UserStatusEnum::SUSPENDED);
        $this->em->flush();
        $this->json('GET', '/api/me', token: $login['token']);
        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('désactivé', $this->json('POST', '/api/token/refresh', ['refresh_token' => $login['refresh_token']])['message']);
        self::assertStringContainsString('désactivé', $this->login($this->ids['zone'])['error']);
    }

    public function testLoginWithIdentityDocumentNumber(): void
    {
        // Numéro saisi avec espaces, tiret et minuscules : normalisé avant la recherche.
        $typed = ' ag-'.implode(' ', str_split($this->suffix, 5)).' ';

        $login = $this->json('POST', '/api/login', ['identifier' => $typed, 'password' => self::PASSWORD, 'zone' => $this->ids['zone']]);
        self::assertResponseIsSuccessful();
        self::assertSame('SCANNEUR'.$this->suffix, $login['agent']['last_name']);
        // Le jeton porte l'e-mail, identifiant interne du compte.
        self::assertSame($this->email(), static::getContainer()->get(JWTEncoderInterface::class)->decode($login['token'])['username']);
        $this->json('GET', '/api/me', token: $login['token']);
        self::assertResponseIsSuccessful();

        self::assertSame('Identifiant ou mot de passe incorrect.', $this->json('POST', '/api/login', ['identifier' => 'INCONNU'.$this->suffix, 'password' => self::PASSWORD, 'zone' => $this->ids['zone']])['error']);

        // Même règle sur le formulaire de connexion web.
        $crawler = $this->client->request('GET', '/login');
        $this->client->submit($crawler->selectButton('Se connecter')->form(['_username' => $typed, '_password' => self::PASSWORD]));
        self::assertResponseRedirects();
        self::assertStringNotContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
        $this->client->request('GET', '/my-audience-notifications');
        self::assertResponseIsSuccessful();
    }

    private function email(): string
    {
        return 'scanneur'.$this->suffix.'@example.test';
    }

    /** @return array<string, mixed> */
    private function login(int $zone, string $password = self::PASSWORD): array
    {
        return $this->json('POST', '/api/login', ['email' => strtoupper($this->email()), 'password' => $password, 'zone' => $zone, 'device' => 'Test PHPUnit']);
    }

    /**
     * Appel JSON de l'API, avec le jeton d'accès si fourni.
     *
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function json(string $method, string $url, ?array $body = null, ?string $token = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($token !== null) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, $url, server: $server, content: $body === null ? null : json_encode($body));

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }
}
