<?php

namespace App\Service\Sequence;

use App\Entity\Badge;
use App\Entity\Employee;
use App\Entity\Sequence;
use App\Repository\SequenceRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Les deux seules numérotations gérées par séquence :
 * - numéro de série des employés (Employee::serialNumber), 4 chiffres minimum : 0001, 0010, 12002 ;
 * - numéro physique des badges (Badge::physicalNumber), 3 chiffres minimum : 001, 010, 1201.
 * Le format (%04d, %03d) donne la longueur minimale ; au-delà, le nombre s'allonge.
 *
 * Le compteur de la séquence contient le dernier numéro attribué. Une séquence
 * absente est créée à partir du plus grand numéro déjà utilisé, et un numéro
 * déjà pris (saisi à la main, import) est sauté : jamais de doublon.
 *
 * Les tables étant en MyISAM (sans transaction ni verrou de ligne), un verrou
 * applicatif (symfony/lock) sérialise les attributions ; le verrou de ligne
 * reste utile si les tables passent en InnoDB.
 */
final class SequenceGenerator
{
    public const EMPLOYEE_SERIAL_NUMBER = 'employee_serial_number';
    public const BADGE_PHYSICAL_NUMBER = 'badge_physical_number';

    /** @var array<string, array{label: string, format: string, help: string}> */
    public const DEFINITIONS = [
        self::EMPLOYEE_SERIAL_NUMBER => [
            'label' => 'Numéro de série des employés',
            'format' => '%04d',
            'help' => '%04d : 4 chiffres minimum (0001, 0010, 0100, 1000, 12002).',
        ],
        self::BADGE_PHYSICAL_NUMBER => [
            'label' => 'Numéro physique des badges',
            'format' => '%03d',
            'help' => '%03d : 3 chiffres minimum (001, 010, 100, 1201).',
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SequenceRepository $sequences,
        private readonly LockFactory $locks,
    ) {
    }

    public function nextEmployeeSerialNumber(): string
    {
        // Requête directe sur la table employee : une ligne orpheline (compte
        // supprimé, tables MyISAM sans cascade) occupe encore l'index unique.
        $table = $this->em->getClassMetadata(Employee::class)->getTableName();

        return $this->next(self::EMPLOYEE_SERIAL_NUMBER, fn (string $value): bool => $this->em->getConnection()
            ->fetchOne('SELECT 1 FROM '.$table.' WHERE serial_number = ?', [$value]) !== false);
    }

    public function nextBadgePhysicalNumber(): string
    {
        return $this->next(self::BADGE_PHYSICAL_NUMBER, fn (string $value): bool => $this->em->getRepository(Badge::class)->count(['physicalNumber' => $value]) > 0);
    }

    /**
     * Les séquences gérées, créées au besoin.
     *
     * @return array<string, Sequence>
     */
    public function all(): array
    {
        $all = [];
        foreach (array_keys(self::DEFINITIONS) as $name) {
            $all[$name] = $this->sequence($name);
        }

        return $all;
    }

    public static function isManaged(?string $name): bool
    {
        return isset(self::DEFINITIONS[(string) $name]);
    }

    /** @param callable(string): bool $taken */
    private function next(string $name, callable $taken): string
    {
        $lock = $this->locks->createLock('sequence_'.$name, 30);
        $lock->acquire(true);
        try {
            $sequence = $this->sequence($name);
            $this->em->refresh($sequence, $this->em->getConnection()->isTransactionActive() ? LockMode::PESSIMISTIC_WRITE : LockMode::NONE);
            $number = (int) $sequence->getNumber();
            do {
                ++$number;
                $value = sprintf($sequence->getFormat() ?: self::DEFINITIONS[$name]['format'], $number);
            } while ($taken($value));
            $sequence->setNumber($number);
            $this->em->flush();

            return $value;
        } finally {
            $lock->release();
        }
    }

    private function sequence(string $name): Sequence
    {
        $sequence = $this->sequences->findOneBy(['name' => $name, 'year' => null]);
        if ($sequence instanceof Sequence) {
            return $sequence;
        }

        $sequence = (new Sequence())->setName($name)->setFormat(self::DEFINITIONS[$name]['format'])->setNumber($this->highestUsed($name));
        $this->em->persist($sequence);
        $this->em->flush();

        return $sequence;
    }

    /** Plus grand numéro déjà attribué, pour démarrer une nouvelle séquence après lui. */
    private function highestUsed(string $name): int
    {
        // Valeurs texte (0101, BDG-042…) : on compare la dernière suite de chiffres.
        $dql = $name === self::EMPLOYEE_SERIAL_NUMBER
            ? 'SELECT e.serialNumber FROM '.Employee::class.' e WHERE e.serialNumber IS NOT NULL'
            : 'SELECT b.physicalNumber FROM '.Badge::class.' b WHERE b.physicalNumber IS NOT NULL';
        $highest = 0;
        foreach ($this->em->createQuery($dql)->getSingleColumnResult() as $number) {
            if (preg_match('/(\d+)\D*$/', (string) $number, $match) === 1) {
                $highest = max($highest, (int) $match[1]);
            }
        }

        return $highest;
    }
}
