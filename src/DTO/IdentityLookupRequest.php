<?php

namespace App\DTO;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Charge utile de la vérification d'identité publique.
 *
 * Seuls le nom et le numéro de pièce sont demandés : le type de pièce ne
 * participe pas à la recherche (le numéro est unique dans le référentiel).
 */
final class IdentityLookupRequest
{
    #[Assert\NotBlank(message: 'Le nom est requis.')]
    #[Assert\Length(max: 60, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Le numéro de pièce d’identité est requis.')]
    #[Assert\Length(max: 100, maxMessage: 'Le numéro de pièce ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $identityDocumentNumber = null;
}
