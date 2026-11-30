<?php

namespace App\EventListener;

use App\Entity\Document;
use App\Service\Ged\DocumentWorkflow;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Vérifie, pour toute page de la GED qui reçoit un document (fiche, fichier, versions,
 * annexes, IA, actions du circuit...), que l'utilisateur a le droit de le consulter.
 */
#[AsEventListener(event: KernelEvents::CONTROLLER_ARGUMENTS, priority: -10)]
final class GedDocumentAccessListener
{
    public function __construct(private readonly DocumentWorkflow $workflow)
    {
    }

    public function __invoke(ControllerArgumentsEvent $event): void
    {
        $route = (string) $event->getRequest()->attributes->get('_route', '');
        if (!str_starts_with($route, 'ged_')) {
            return;
        }

        foreach ($event->getArguments() as $argument) {
            if ($argument instanceof Document && !$this->workflow->canView($argument)) {
                throw new AccessDeniedException('Ce document ne concerne pas votre entité : vous n\'avez pas le droit de le consulter.');
            }
        }
    }
}
