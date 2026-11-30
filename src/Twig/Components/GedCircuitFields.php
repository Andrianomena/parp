<?php

namespace App\Twig\Components;

use App\Enum\CircuitTypeEnum;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Champs « Circuit et destination » du formulaire document (Symfony UX Live Component).
 *
 * Quand l'utilisateur change le type de circuit, le composant se ré-affiche côté serveur :
 *  - rapide   : « Département émetteur / concerné » masqué (c'est le département qui traite le document) ;
 *  - courrier : « Département », « Destination » et « Première étape » masqués (le SGP décide) ;
 *  - standard : tous les champs visibles.
 *
 * Les champs gardent leurs attributs name="..." : ils sont envoyés avec le formulaire, comme avant.
 */
#[AsLiveComponent('GedCircuitFields', template: 'components/ged/circuit_fields.html.twig')]
final class GedCircuitFields
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public string $circuitType = '';

    #[LiveProp(writable: true)]
    public string $department = '';

    #[LiveProp(writable: true)]
    public string $mailAction = '';

    #[LiveProp(writable: true)]
    public string $firstStep = '';

    #[LiveProp]
    public bool $isEdit = false;

    /** @var array<string, string> erreurs de validation du formulaire (circuit_type, department...) */
    #[LiveProp]
    public array $errors = [];

    public function getCircuit(): ?CircuitTypeEnum
    {
        return CircuitTypeEnum::tryFrom($this->circuitType);
    }

    public function isMail(): bool
    {
        return $this->getCircuit() === CircuitTypeEnum::MAIL;
    }

    public function isFast(): bool
    {
        return $this->getCircuit() === CircuitTypeEnum::FAST;
    }

    /** « Département émetteur / concerné » : seulement pour le circuit standard (ou non précisé). */
    public function showDepartment(): bool
    {
        return !$this->isMail() && !$this->isFast();
    }

    /** « Destination » : masquée en circuit courrier (décidée par le SGP). */
    public function showMailAction(): bool
    {
        return !$this->isMail();
    }

    public function getHelp(): string
    {
        return ($this->getCircuit() ?? CircuitTypeEnum::STANDARD)->help();
    }
}
