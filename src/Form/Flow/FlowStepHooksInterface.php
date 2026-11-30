<?php

namespace App\Form\Flow;

use Symfony\Component\Form\FormInterface;

/**
 * Traitements d'une étape de FormFlow déclarée avec `inherit_data`.
 *
 * Une étape qui hérite des données du flow ne reçoit jamais PRE_SET_DATA ni
 * POST_SET_DATA, et son POST_SUBMIT est déclenché avec des données nulles,
 * avant que le formulaire racine n'y recopie les valeurs soumises. Les écouteurs
 * posés sur l'étape elle-même ne font donc rien. {@see FlowStepHooksSubscriber}
 * appelle ces méthodes depuis le formulaire racine, au bon moment.
 */
interface FlowStepHooksInterface
{
    /**
     * Après le chargement des données du flow dans les formulaires
     * (présélection de champs non mappés, ajout de champs dépendant des données).
     */
    public function onFlowDataSet(FormInterface $step, object $data): void;

    /**
     * Après la soumission et la validation : les valeurs soumises sont déjà
     * recopiées dans $data et les erreurs des contraintes sont connues.
     */
    public function onFlowSubmitted(FormInterface $step, object $data): void;
}
