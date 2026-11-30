<?php

namespace App\Form\Flow;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;

/**
 * À enregistrer sur le formulaire racine d'un flow : relaie les événements
 * vers les étapes qui implémentent {@see FlowStepHooksInterface}.
 */
final class FlowStepHooksSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            FormEvents::POST_SET_DATA => 'onPostSetData',
            // Après le ValidationListener (priorité 0) : les erreurs des
            // contraintes sont connues et celles ajoutées ici sont conservées.
            FormEvents::POST_SUBMIT => ['onPostSubmit', -10],
        ];
    }

    public function onPostSetData(FormEvent $event): void
    {
        $data = $event->getData();
        if (!\is_object($data)) {
            return;
        }
        foreach ($this->steps($event->getForm()) as [$step, $hooks]) {
            $hooks->onFlowDataSet($step, $data);
        }
    }

    public function onPostSubmit(FormEvent $event): void
    {
        $data = $event->getForm()->getData();
        if (!\is_object($data)) {
            return;
        }
        foreach ($this->steps($event->getForm()) as [$step, $hooks]) {
            $hooks->onFlowSubmitted($step, $data);
        }
    }

    /** @return iterable<array{FormInterface, FlowStepHooksInterface}> */
    private function steps(FormInterface $root): iterable
    {
        foreach ($root as $child) {
            $type = $child->getConfig()->getType()->getInnerType();
            if ($child->getConfig()->getInheritData() && $type instanceof FlowStepHooksInterface) {
                yield [$child, $type];
            }
        }
    }
}
