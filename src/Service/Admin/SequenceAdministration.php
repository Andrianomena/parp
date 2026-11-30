<?php

namespace App\Service\Admin;

use App\Entity\Sequence;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Séquences de numérotation : numéro de série des employés et numéro physique
 * des badges (voir SequenceGenerator, qui les crée et attribue les numéros).
 *
 * Le compteur contient le dernier numéro attribué ; le suivant vaut
 * compteur + 1. L'administration peut changer le format et avancer le
 * compteur, jamais le faire reculer : un numéro déjà attribué ne doit pas
 * être réutilisé.
 */
final class SequenceAdministration
{
    /** Un seul nombre entier dans le format : %d, %5d, %05d… (%% pour un « % » littéral). */
    private const PLACEHOLDER = '/%0?\d*d/';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LockFactory $locks,
    ) {
    }

    /** Message d'erreur si le format est invalide, null sinon. */
    public static function formatError(?string $format): ?string
    {
        $format = (string) $format;
        if (trim($format) === '') {
            return 'Le format est requis.';
        }
        $withoutLiterals = str_replace('%%', '', $format);
        if (preg_match_all(self::PLACEHOLDER, $withoutLiterals) !== 1) {
            return 'Le format doit contenir exactement un emplacement pour le numéro, par exemple %05d.';
        }
        if (str_contains((string) preg_replace(self::PLACEHOLDER, '', $withoutLiterals), '%')) {
            return 'Le format contient un « % » non reconnu. Utilisez %% pour un pourcentage littéral.';
        }

        return null;
    }

    public static function preview(?string $format, int $number): string
    {
        return self::formatError($format) === null ? sprintf((string) $format, $number) : (string) $number;
    }

    /**
     * Change le format et, éventuellement, avance le compteur. Le verrou
     * empêche une attribution concurrente de numéro pendant la mise à jour.
     */
    public function update(Sequence $sequence, string $format, int $lastNumber): void
    {
        $this->assertFormat($format);
        // Même verrou que SequenceGenerator : pas d'attribution pendant la mise à jour.
        $lock = $this->locks->createLock('sequence_'.$sequence->getName(), 30);
        $lock->acquire(true);
        try {
            $this->em->wrapInTransaction(function () use ($sequence, $format, $lastNumber): void {
                $this->em->refresh($sequence, LockMode::PESSIMISTIC_WRITE);
                if ($lastNumber < (int) $sequence->getNumber()) {
                    throw new AdminRuleException(sprintf('Le compteur ne peut pas reculer : le dernier numéro attribué est %d.', $sequence->getNumber()));
                }
                $sequence->setFormat($format)->setNumber($lastNumber);
            });
        } finally {
            $lock->release();
        }
    }

    private function assertFormat(string $format): void
    {
        if (($error = self::formatError($format)) !== null) {
            throw new AdminRuleException($error);
        }
    }
}
