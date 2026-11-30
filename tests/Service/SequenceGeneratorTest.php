<?php

namespace App\Tests\Service;

use App\Entity\Badge;
use App\Entity\Employee;
use App\Entity\Person;
use App\Entity\Sequence;
use App\Enum\BadgeColorEnum;
use App\Service\Grh\EmployeeManager;
use App\Service\Sequence\SequenceGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Séquences : seuls le numéro de série des employés et le numéro physique des
 * badges en dépendent ; jamais de numéro déjà pris ; code employé en UUID.
 */
final class SequenceGeneratorTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private SequenceGenerator $generator;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->generator = static::getContainer()->get(SequenceGenerator::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            $entity = $this->em->find($entity::class, $entity->getId());
            if ($entity !== null) {
                $this->em->remove($entity);
            }
        }
        $this->em->flush();
        parent::tearDown();
    }

    public function testOnlyTheTwoManagedSequencesExist(): void
    {
        $sequences = $this->generator->all();
        self::assertSame([SequenceGenerator::EMPLOYEE_SERIAL_NUMBER, SequenceGenerator::BADGE_PHYSICAL_NUMBER], array_keys($sequences));
        self::assertTrue(SequenceGenerator::isManaged(SequenceGenerator::BADGE_PHYSICAL_NUMBER));
        self::assertFalse(SequenceGenerator::isManaged('employee'));

        // Le compteur démarre après le plus grand numéro de série déjà utilisé.
        $highest = (int) $this->em->createQuery('SELECT MAX(e.serialNumber) FROM '.Employee::class.' e WHERE e.serialNumber NOT LIKE :test')
            ->setParameter('test', 'T%')->getSingleScalarResult();
        self::assertGreaterThanOrEqual($highest, $sequences[SequenceGenerator::EMPLOYEE_SERIAL_NUMBER]->getNumber());

        // Longueur minimale : 4 chiffres pour les employés, 3 pour les badges.
        self::assertSame('%04d', SequenceGenerator::DEFINITIONS[SequenceGenerator::EMPLOYEE_SERIAL_NUMBER]['format']);
        self::assertSame('%03d', SequenceGenerator::DEFINITIONS[SequenceGenerator::BADGE_PHYSICAL_NUMBER]['format']);
        self::assertSame(['0001', '0010', '0100', '1000', '12002'], array_map(static fn (int $n) => sprintf('%04d', $n), [1, 10, 100, 1000, 12002]));
        self::assertSame(['001', '010', '100', '1201'], array_map(static fn (int $n) => sprintf('%03d', $n), [1, 10, 100, 1201]));
    }

    public function testBadgePhysicalNumbersAreFormattedConsecutiveAndSkipTakenValues(): void
    {
        $sequence = $this->generator->all()[SequenceGenerator::BADGE_PHYSICAL_NUMBER];
        $format = $sequence->getFormat();
        $first = $this->generator->nextBadgePhysicalNumber();
        self::assertSame(sprintf($format, $sequence->getNumber()), $first);

        // Numéro suivant déjà pris (saisi à la main) : il est sauté.
        $taken = sprintf($format, $sequence->getNumber() + 1);
        $badge = (new Badge())->setCode('SEQ-'.bin2hex(random_bytes(6)))->setPhysicalNumber($taken)->setColor(BadgeColorEnum::GREEN)->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($badge);
        $this->em->flush();
        $this->created[] = $badge;

        $next = $this->generator->nextBadgePhysicalNumber();
        self::assertSame(sprintf($format, $sequence->getNumber()), $next);
        self::assertNotSame($taken, $next);
        self::assertSame(sprintf($format, (int) $this->em->find(Sequence::class, $sequence->getId())->getNumber()), $next);
    }

    public function testEmployeeCreationGetsUuidCodeAndSerialNumber(): void
    {
        $manager = static::getContainer()->get(EmployeeManager::class);
        $employees = [];
        foreach ([1, 2] as $i) {
            $employee = (new Employee())->setPerson((new Person())->setLastName('SEQUENCE'.$i)->setFirstName('Test'))
                ->setEmail('sequence'.$i.'.'.bin2hex(random_bytes(4)).'@example.test');
            $manager->create($employee);
            $this->em->flush();
            $this->created[] = $employee;
            $employees[] = $employee;
        }

        foreach ($employees as $employee) {
            self::assertTrue(Uuid::isValid($employee->getCode()), 'Code employé : UUID.');
        }
        self::assertNotSame($employees[0]->getCode(), $employees[1]->getCode());
        $sequence = $this->generator->all()[SequenceGenerator::EMPLOYEE_SERIAL_NUMBER];
        self::assertMatchesRegularExpression('/^\d{4,}$/', $employees[0]->getSerialNumber());
        self::assertSame((int) $employees[0]->getSerialNumber() + 1, (int) $employees[1]->getSerialNumber());
        self::assertSame(sprintf($sequence->getFormat(), $sequence->getNumber()), $employees[1]->getSerialNumber());
    }
}
