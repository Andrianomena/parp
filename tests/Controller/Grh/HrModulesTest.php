<?php

namespace App\Tests\Controller\Grh;

use App\Entity\CareerEvent;
use App\Entity\Employee;
use App\Entity\EmployeeSkill;
use App\Entity\Person;
use App\Entity\Role;
use App\Entity\Skill;
use App\Entity\TimeOff;
use App\Entity\User;
use App\Entity\UserRole;
use App\Enum\TimeOffStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class HrModulesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $hrId;
    private int $targetId;
    private int $supervisorId;
    private string $suffix;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->suffix = bin2hex(random_bytes(4));

        $hr = $this->makeEmployee('HR');
        $supervisor = $this->makeEmployee('SUPERVISOR');
        $target = $this->makeEmployee('TARGET');
        $target->setPosition('Chargé d’études')->setSupervisor($supervisor);

        $role = (new Role())->setCode('ROLE_HR')->setName('TESTROLE-'.$this->suffix);
        $this->em->persist($role);
        $this->em->persist((new UserRole())->setUser($hr)->setRole($role));
        $this->em->flush();

        $this->hrId = $hr->getId();
        $this->supervisorId = $supervisor->getId();
        $this->targetId = $target->getId();

        $this->login($this->hrId);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $ids = [$this->hrId, $this->supervisorId, $this->targetId];
        foreach ([TimeOff::class, CareerEvent::class, EmployeeSkill::class] as $class) {
            $this->em->createQuery("DELETE $class x WHERE x.employee IN (:ids)")->setParameter('ids', $ids)->execute();
        }
        $this->em->createQuery('UPDATE '.Employee::class.' e SET e.supervisor = NULL WHERE e.id IN (:ids)')->setParameter('ids', $ids)->execute();
        $this->em->createQuery('DELETE '.Skill::class.' s WHERE s.name LIKE :n')->setParameter('n', 'TESTSKILL-'.$this->suffix.'%')->execute();
        $this->em->createQuery('DELETE '.UserRole::class.' ur WHERE ur.user IN (:ids)')->setParameter('ids', $ids)->execute();
        $this->em->createQuery('DELETE '.Role::class.' r WHERE r.name = :n')->setParameter('n', 'TESTROLE-'.$this->suffix)->execute();
        foreach ($ids as $id) {
            if ($employee = $this->em->getRepository(Employee::class)->find($id)) {
                $this->em->remove($employee);
            }
        }
        $this->em->flush();
        parent::tearDown();
    }

    private function makeEmployee(string $label): Employee
    {
        $employee = (new Employee())->setPerson((new Person())->setLastName($label.$this->suffix)->setFirstName('Test'));
        $employee->setCode($label[0].'-'.$this->suffix.substr($label, 1, 2));
        $employee->setEmail(strtolower($label).'-'.$this->suffix.'@example.test');
        $employee->setPassword('x');
        $this->em->persist($employee);

        return $employee;
    }

    private function login(int $employeeId): void
    {
        $this->em->clear();
        $this->client->loginUser($this->em->getRepository(User::class)->find($employeeId));
    }

    /** Soumet une demande de congé annuel pour l'employé cible. */
    private function submitLeave(string $start, string $end, ?int $employeeId = null): void
    {
        $crawler = $this->client->request('GET', '/grh/time-off/leave/new');
        $this->client->request('POST', '/grh/time-off/leave/new', ['time_off' => [
            'employee' => $employeeId ?? $this->targetId,
            'type' => 'annual',
            'startDate' => $start,
            'endDate' => $end,
            'reason' => 'Repos',
            '_token' => $crawler->filter('input[name="time_off[_token]"]')->attr('value'),
        ]]);
    }

    private function decisionToken(string $action, int $timeOffId): string
    {
        $crawler = $this->client->request('GET', '/grh/time-off/leave?mine=1');

        return $crawler->filter('form[action$="/'.$timeOffId.'/'.$action.'"] input[name="_token"]')->attr('value');
    }

    private function leave(int $id): TimeOff
    {
        $this->em->clear();

        return $this->em->getRepository(TimeOff::class)->find($id);
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return [
            'congés' => ['/grh/time-off/leave'],
            'congés à traiter' => ['/grh/time-off/leave?mine=1'],
            'permissions' => ['/grh/time-off/permission'],
            'absences' => ['/grh/time-off/absence'],
            'nouveau congé' => ['/grh/time-off/leave/new'],
            'nouvelle permission' => ['/grh/time-off/permission/new'],
            'nouvelle absence' => ['/grh/time-off/absence/new'],
            'calendrier' => ['/grh/calendar?month=2026-11'],
            'calendrier invalide' => ['/grh/calendar?month=abc&department=999999'],
            'compétences' => ['/grh/skills/'],
            'nouvelle compétence' => ['/grh/skills/new'],
            'carrières' => ['/grh/careers/'],
            'nouvel événement' => ['/grh/careers/new'],
        ];
    }

    #[DataProvider('pages')]
    public function testPagesRender(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }

    public function testUnknownCategoryIs404(): void
    {
        $this->client->request('GET', '/grh/time-off/unknown');
        self::assertResponseStatusCodeSame(404);
    }

    public function testValidationCircuitSupervisorThenHr(): void
    {
        $this->submitLeave('2027-03-01', '2027-03-05');
        self::assertResponseRedirects('/grh/time-off/leave');

        $this->em->clear();
        $leaveId = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->targetId])->getId();
        self::assertSame(TimeOffStatusEnum::PENDING, $this->leave($leaveId)->getStatus());
        self::assertSame(5, $this->leave($leaveId)->getDays());

        // Le demandeur ne peut pas valider sa propre demande.
        $this->login($this->targetId);
        $this->client->request('POST', '/grh/time-off/'.$leaveId.'/approve', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        // Étape 1 : le supérieur valide et transmet à la GRH.
        $this->login($this->supervisorId);
        $this->client->request('POST', '/grh/time-off/'.$leaveId.'/approve', [
            '_token' => $this->decisionToken('approve', $leaveId),
            'comment' => 'Accord',
        ]);
        self::assertResponseRedirects();
        $leave = $this->leave($leaveId);
        self::assertSame(TimeOffStatusEnum::PENDING_HR, $leave->getStatus());
        self::assertSame($this->supervisorId, $leave->getSupervisorDecidedBy()?->getId());
        self::assertSame('Accord', $leave->getSupervisorComment());

        // Le supérieur n'a pas la main sur l'étape GRH.
        $this->client->request('POST', '/grh/time-off/'.$leaveId.'/approve', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        // Étape 2 : la GRH clôt la demande.
        $this->login($this->hrId);
        $this->client->request('POST', '/grh/time-off/'.$leaveId.'/approve', ['_token' => $this->decisionToken('approve', $leaveId)]);
        self::assertResponseRedirects();
        $leave = $this->leave($leaveId);
        self::assertSame(TimeOffStatusEnum::APPROVED, $leave->getStatus());
        self::assertSame($this->hrId, $leave->getDecidedBy()?->getId());

        $this->client->request('GET', '/grh/calendar?month=2027-03');
        self::assertSelectorTextContains('.hr-calendar__event', 'TARGET'.$this->suffix);
    }

    public function testSupervisorCanRejectAndHrCanOverride(): void
    {
        $this->submitLeave('2027-05-03', '2027-05-04');
        $this->em->clear();
        $leaveId = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->targetId])->getId();

        $this->login($this->supervisorId);
        $this->client->request('POST', '/grh/time-off/'.$leaveId.'/reject', [
            '_token' => $this->decisionToken('reject', $leaveId),
            'comment' => 'Période chargée',
        ]);
        self::assertSame(TimeOffStatusEnum::REJECTED, $this->leave($leaveId)->getStatus());

        // La GRH peut aussi statuer directement quand la demande attend encore le supérieur.
        $this->login($this->hrId);
        $this->submitLeave('2027-05-10', '2027-05-11');
        $this->em->clear();
        $second = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->targetId, 'status' => TimeOffStatusEnum::PENDING]);
        $this->client->request('POST', '/grh/time-off/'.$second->getId().'/approve', ['_token' => $this->decisionToken('approve', $second->getId())]);
        self::assertSame(TimeOffStatusEnum::APPROVED, $this->leave($second->getId())->getStatus());
    }

    public function testRequestWithoutSupervisorGoesStraightToHr(): void
    {
        $this->submitLeave('2027-02-01', '2027-02-02', $this->supervisorId);
        $this->em->clear();
        $leave = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->supervisorId]);
        self::assertSame(TimeOffStatusEnum::PENDING_HR, $leave->getStatus());
    }

    public function testOverlapAndAnnualBalance(): void
    {
        $this->submitLeave('2027-06-01', '2027-06-28');
        self::assertResponseRedirects();
        $this->em->clear();
        $first = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->targetId]);
        self::assertSame(20, $first->getDays());

        $this->submitLeave('2027-06-10', '2027-06-12');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'a déjà une demande');

        // 20 jours déjà réservés sur 30 : 11 jours dépassent le solde, 10 passent.
        $this->submitLeave('2027-07-01', '2027-07-15');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Solde de congé annuel insuffisant');

        $this->submitLeave('2027-07-01', '2027-07-14');
        self::assertResponseRedirects();

        $this->client->request('GET', '/grh/employees/'.$this->targetId.'/show');
        self::assertSelectorTextContains('#pane-career', 'Solde de congé annuel');
    }

    public function testPermissionAndAbsence(): void
    {
        $crawler = $this->client->request('GET', '/grh/time-off/permission/new');
        $this->client->request('POST', '/grh/time-off/permission/new', ['time_off' => [
            'employee' => $this->targetId,
            'type' => 'permission_personal',
            'startDate' => '2027-04-02',
            'startTime' => '08:00',
            'endTime' => '10:30',
            '_token' => $crawler->filter('input[name="time_off[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects('/grh/time-off/permission');

        $crawler = $this->client->request('GET', '/grh/time-off/absence/new');
        $this->client->request('POST', '/grh/time-off/absence/new', ['time_off' => [
            'employee' => $this->targetId,
            'type' => 'absence_unjustified',
            'startDate' => '2027-04-05',
            'endDate' => '2027-04-06',
            '_token' => $crawler->filter('input[name="time_off[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects('/grh/time-off/absence');

        $this->em->clear();
        $absence = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->targetId, 'type' => 'absence_unjustified']);
        self::assertSame(TimeOffStatusEnum::APPROVED, $absence->getStatus());
        self::assertCount(2, $this->em->getRepository(TimeOff::class)->findBy(['employee' => $this->targetId]));
    }

    public function testSkillAssignmentIsUpserted(): void
    {
        $crawler = $this->client->request('GET', '/grh/skills/new');
        $this->client->request('POST', '/grh/skills/new', ['skill' => [
            'name' => 'TESTSKILL-'.$this->suffix,
            'category' => 'Test',
            '_token' => $crawler->filter('input[name="skill[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects();
        $showUrl = $this->client->getResponse()->headers->get('Location');

        foreach ([2, 4] as $level) {
            $crawler = $this->client->request('GET', $showUrl);
            $this->client->request('POST', $showUrl, ['employee_skill' => [
                'employee' => $this->targetId,
                'level' => $level,
                '_token' => $crawler->filter('input[name="employee_skill[_token]"]')->attr('value'),
            ]]);
            self::assertResponseRedirects($showUrl);
        }

        $this->em->clear();
        $assignments = $this->em->getRepository(EmployeeSkill::class)->findBy(['employee' => $this->targetId]);
        self::assertCount(1, $assignments);
        self::assertSame(4, $assignments[0]->getLevel());
    }

    public function testCareerEventUpdatesEmployeeFile(): void
    {
        $crawler = $this->client->request('GET', '/grh/careers/new?employee='.$this->targetId);
        $this->client->request('POST', '/grh/careers/new', ['career_event' => [
            'employee' => $this->targetId,
            'type' => 'promotion',
            'effectiveDate' => '2026-11-01',
            'toPosition' => 'Chef de service',
            'apply' => '1',
            '_token' => $crawler->filter('input[name="career_event[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects('/grh/employees/'.$this->targetId.'/show');

        $this->em->clear();
        $employee = $this->em->getRepository(Employee::class)->find($this->targetId);
        self::assertSame('Chef de service', $employee->getPosition());

        $event = $this->em->getRepository(CareerEvent::class)->findOneBy(['employee' => $this->targetId]);
        self::assertSame('Chargé d’études', $event->getFromPosition());

        $this->client->request('GET', '/grh/employees/'.$this->targetId.'/show');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#pane-career', 'Promotion');
        self::assertSelectorTextContains('#pane-career', 'Chef de service');
    }
}
