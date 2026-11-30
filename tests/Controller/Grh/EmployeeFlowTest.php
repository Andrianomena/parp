<?php

namespace App\Tests\Controller\Grh;

use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class EmployeeFlowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private int $employeeId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $employee = (new Employee())->setPerson((new Person())->setLastName('TESTFLOW')->setFirstName('Alice'));
        $suffix = bin2hex(random_bytes(4));
        $employee->setCode('T-'.$suffix);
        $employee->setEmail('testflow-'.$suffix.'@example.test');
        $employee->setPassword('x');
        $this->em->persist($employee);
        $this->em->flush();
        $this->employeeId = $employee->getId();

        $this->client->loginUser($this->em->getRepository(User::class)->find($this->employeeId));
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $e = $this->em->getRepository(Employee::class)->find($this->employeeId);
        if ($e) {
            $this->em->remove($e);
            $this->em->flush();
        }
        parent::tearDown();
    }

    public function testShowRendersTabs(): void
    {
        $this->client->request('GET', '/grh/employees/'.$this->employeeId.'/show');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#familyModal');
        self::assertSelectorExists('#childModal');
        self::assertSelectorExists('#familyModal .modal-dialog-scrollable > form.modal-content > .modal-body');
        self::assertSelectorExists('#childModal .modal-dialog-scrollable > form.modal-content > .modal-body');
    }

    public function testIndexAndDashboard(): void
    {
        $this->client->request('GET', '/grh/employees/?q=TESTFLOW');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/grh/');
        self::assertResponseIsSuccessful();
    }

    public function testDeleteRequiresCsrf(): void
    {
        $this->client->request('POST', '/grh/employees/'.$this->employeeId.'/delete', ['_token' => 'bad']);
        self::assertResponseRedirects();
        $this->em->clear();
        self::assertNotNull($this->em->getRepository(Employee::class)->find($this->employeeId));
    }
}
