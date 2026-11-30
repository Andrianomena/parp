<?php

namespace App\Tests\Controller;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\TimeOff;
use App\Entity\User;
use App\Enum\TimeOffStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class WorkspaceTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private string $suffix;
    private int $bossId;
    private int $memberId;
    private int $otherId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->suffix = bin2hex(random_bytes(4));

        $boss = $this->makeEmployee('BOSS');
        $member = $this->makeEmployee('MEMBER');
        $other = $this->makeEmployee('OTHER');
        $member->setSupervisor($boss);
        $this->em->flush();

        $this->bossId = $boss->getId();
        $this->memberId = $member->getId();
        $this->otherId = $other->getId();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $ids = [$this->bossId, $this->memberId, $this->otherId];
        $this->em->createQuery('DELETE '.TimeOff::class.' t WHERE t.employee IN (:ids)')->setParameter('ids', $ids)->execute();
        $this->em->createQuery('UPDATE '.Employee::class.' e SET e.supervisor = NULL WHERE e.id IN (:ids)')->setParameter('ids', $ids)->execute();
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

    private function login(int $id): void
    {
        $this->em->clear();
        $this->client->loginUser($this->em->getRepository(User::class)->find($id));
    }

    public function testPagesRender(): void
    {
        $this->login($this->bossId);

        foreach (['/my-tasks', '/my-calendar', '/my-calendar?scope=team&month=2026-11', '/my-calendar?scope=department', '/my-requests', '/my-leaves', '/my-team', '/my-requests/new/leave', '/my-requests/new/permission'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
        }
    }

    public function testTeamPageIsHiddenWithoutTeam(): void
    {
        $this->login($this->otherId);

        $this->client->request('GET', '/my-team');
        self::assertResponseStatusCodeSame(404);
    }

    public function testSubmitRequestAndSupervisorDecision(): void
    {
        $this->login($this->memberId);

        $crawler = $this->client->request('GET', '/my-requests/new/leave');
        $this->client->request('POST', '/my-requests/new/leave', ['time_off' => [
            'type' => 'annual',
            'startDate' => '2031-03-03',
            'endDate' => '2031-03-05',
            'reason' => 'Repos',
            '_token' => $crawler->filter('input[name="time_off[_token]"]')->attr('value'),
        ]]);
        self::assertResponseRedirects('/my-requests');

        $this->em->clear();
        $timeOff = $this->em->getRepository(TimeOff::class)->findOneBy(['employee' => $this->memberId]);
        self::assertNotNull($timeOff);
        self::assertSame(TimeOffStatusEnum::PENDING, $timeOff->getStatus());
        self::assertSame($this->memberId, $timeOff->getEmployee()->getId());

        // Le supérieur voit la demande dans ses tâches et la valide depuis son espace.
        $this->login($this->bossId);
        $crawler = $this->client->request('GET', '/my-tasks');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[action$="/'.$timeOff->getId().'/approve"]');
        self::assertCount(1, $form);
        $this->client->request('POST', '/grh/time-off/'.$timeOff->getId().'/approve', [
            '_token' => $form->filter('input[name="_token"]')->attr('value'),
            'back' => 'my_tasks',
        ]);
        self::assertResponseRedirects('/my-tasks');

        $this->em->clear();
        self::assertSame(TimeOffStatusEnum::PENDING_HR, $this->em->getRepository(TimeOff::class)->find($timeOff->getId())->getStatus());
    }

    public function testOnlyOwnerCanCancel(): void
    {
        $timeOff = (new TimeOff())
            ->setCategory(\App\Enum\TimeOffCategoryEnum::LEAVE)
            ->setType(\App\Enum\TimeOffTypeEnum::ANNUAL)
            ->setEmployee($this->em->getRepository(Employee::class)->find($this->memberId))
            ->setStartDate(new \DateTimeImmutable('2031-05-05'))
            ->setEndDate(new \DateTimeImmutable('2031-05-06'))
            ->setStatus(TimeOffStatusEnum::PENDING);
        $this->em->persist($timeOff);
        $this->em->flush();
        $id = $timeOff->getId();

        $this->login($this->otherId);
        $this->client->request('POST', '/my-requests/'.$id.'/cancel', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);

        $this->login($this->memberId);
        $crawler = $this->client->request('GET', '/my-requests');
        $token = $crawler->filter('form[action$="/'.$id.'/cancel"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/my-requests/'.$id.'/cancel', ['_token' => $token, 'back' => 'my_requests']);
        self::assertResponseRedirects('/my-requests');

        $this->em->clear();
        self::assertSame(TimeOffStatusEnum::CANCELLED, $this->em->getRepository(TimeOff::class)->find($id)->getStatus());
    }
}
