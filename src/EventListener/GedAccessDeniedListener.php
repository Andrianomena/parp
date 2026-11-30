<?php

namespace App\EventListener;

use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * Remplace la page d'erreur technique « 403 » par un message clair dans la GED :
 *  - consultation (GET) : page « Accès refusé » dans la mise en page de la GED ;
 *  - action (POST) : retour à la page précédente avec un message d'erreur.
 * Les visiteurs non connectés continuent d'être redirigés vers la page de connexion.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 10)]
final class GedAccessDeniedListener
{
    public function __construct(
        private readonly Environment $twig,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof AccessDeniedException && !$exception instanceof AccessDeniedHttpException) {
            return;
        }

        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route', '');
        if (!str_starts_with($route, 'ged_') || $this->security->getUser() === null) {
            return;
        }

        $message = $exception->getMessage() !== '' && !str_starts_with($exception->getMessage(), 'Access Denied')
            ? $exception->getMessage()
            : 'Vous n\'avez pas le droit d\'accéder à cette page.';

        if ($request->isMethod('POST')) {
            $session = $request->hasSession() ? $request->getSession() : null;
            if ($session instanceof FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add('error', $message);
            }

            $referer = (string) $request->headers->get('referer', '');
            $target = ($referer !== '' && str_starts_with($referer, $request->getSchemeAndHttpHost()))
                ? $referer
                : $this->urls->generate('ged_index');

            $event->setResponse(new RedirectResponse($target, Response::HTTP_SEE_OTHER));

            return;
        }

        $event->setResponse(new Response(
            $this->twig->render('ged/access_denied.html.twig', ['message' => $message]),
            Response::HTTP_FORBIDDEN
        ));
    }
}
