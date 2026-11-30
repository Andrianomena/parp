<?php

namespace App\Security;

use App\Entity\User;
use App\Enum\UserStatusEnum;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Déconnecte un utilisateur dont le compte a été désactivé pendant sa session.
 *
 * {@see UserChecker} ne s'applique qu'à la connexion : sans ce contrôle, une
 * session ouverte resterait valide jusqu'à son expiration. Exécuté après le
 * pare-feu (priorité 8), qui recharge l'utilisateur depuis la base.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 4)]
final class InactiveAccountLogoutListener
{
    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        // Pare-feu sans session (API mobile) : le jeton est refusé par UserChecker.
        if (!$event->isMainRequest() || $this->security->getFirewallConfig($event->getRequest())?->isStateless()) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->getStatus() === UserStatusEnum::ACTIVE) {
            return;
        }

        $this->security->logout(false);
        $request = $event->getRequest();
        if ($request->hasSession()) {
            $request->getSession()->getFlashBag()->add('warning', 'Votre compte a été désactivé : vous avez été déconnecté.');
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('security_login')));
    }
}
