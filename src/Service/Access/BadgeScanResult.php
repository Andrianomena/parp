<?php

namespace App\Service\Access;

use App\Entity\AccessEvent;
use App\Entity\Employee;

/**
 * Résultat d'un scan : l'événement d'accès enregistré et, si le code est celui
 * d'un employé, cet employé (sinon le code est celui d'un badge visiteur).
 */
final readonly class BadgeScanResult
{
    public function __construct(
        public AccessEvent $event,
        public ?Employee $employee = null,
    ) {
    }
}
