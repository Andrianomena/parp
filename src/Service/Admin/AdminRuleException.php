<?php

namespace App\Service\Admin;

/**
 * Action d'administration refusée par une règle métier (élévation de
 * privilèges, verrouillage de son propre compte…). Le message est destiné à
 * l'administrateur.
 */
final class AdminRuleException extends \DomainException
{
}
