<?php

namespace App\Security\Mobile;

use App\Entity\MobileSession;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrôle, à chaque appel de l'API, que la session mobile du jeton (`sid`)
 * est toujours valable : un jeton d'accès devient inutilisable dès la
 * déconnexion, la désactivation du compte ou de la zone, sans attendre son
 * expiration. La session est mise à disposition des contrôleurs.
 */
final class MobileTokenListener
{
    public const SESSION_ATTRIBUTE = '_mobile_session';

    private ?string $rejection = null;

    public function __construct(
        private readonly MobileSessionManager $sessions,
        private readonly RequestStack $requests,
    ) {
    }

    #[AsEventListener(event: Events::JWT_DECODED)]
    public function onDecoded(JWTDecodedEvent $event): void
    {
        $payload = $event->getPayload();
        $sessionId = filter_var($payload[MobileSessionManager::CLAIM_SESSION] ?? null, FILTER_VALIDATE_INT);
        $identifier = $payload['username'] ?? null;
        if ($sessionId === false || !is_string($identifier)) {
            $this->reject($event, 'Jeton invalide : reconnectez-vous.');

            return;
        }
        try {
            $session = $this->sessions->activeSession($sessionId, $identifier);
        } catch (MobileSessionException $exception) {
            $this->reject($event, $exception->getMessageKey());

            return;
        }
        $this->requests->getCurrentRequest()?->attributes->set(self::SESSION_ATTRIBUTE, $session);
    }

    /** Remplace le message générique de lexik par la raison du refus. */
    #[AsEventListener(event: Events::JWT_INVALID)]
    public function onInvalid(JWTInvalidEvent $event): void
    {
        if ($this->rejection !== null) {
            $event->setResponse(new JsonResponse(['code' => Response::HTTP_UNAUTHORIZED, 'message' => $this->rejection], Response::HTTP_UNAUTHORIZED));
            $this->rejection = null;
        }
    }

    public static function session(?\Symfony\Component\HttpFoundation\Request $request): ?MobileSession
    {
        $session = $request?->attributes->get(self::SESSION_ATTRIBUTE);

        return $session instanceof MobileSession ? $session : null;
    }

    private function reject(JWTDecodedEvent $event, string $message): void
    {
        $this->rejection = $message;
        $event->markAsInvalid();
    }
}
