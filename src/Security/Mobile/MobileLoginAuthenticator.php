<?php

namespace App\Security\Mobile;

use App\Entity\Checkpoint;
use App\Entity\User;
use App\Repository\CheckpointRepository;
use App\Security\UserIdentifierResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;

/**
 * Connexion de l'application mobile de scan : POST /api/login
 * {"identifier": "e-mail ou numéro de pièce", "password": "...", "zone": 12, "device": "facultatif"}
 * (« email » est accepté à la place de « identifier »).
 *
 * La zone (point de contrôle actif) est vérifiée avant le mot de passe ; le
 * statut du compte l'est par App\Security\UserChecker. En cas de succès, une
 * session mobile est ouverte et la réponse contient les jetons.
 */
final class MobileLoginAuthenticator extends AbstractAuthenticator
{
    private const ZONE_ATTRIBUTE = '_mobile_zone';
    private const DEVICE_ATTRIBUTE = '_mobile_device';

    public function __construct(
        private readonly UserIdentifierResolver $identifiers,
        private readonly CheckpointRepository $checkpoints,
        private readonly MobileSessionManager $sessions,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->isMethod('POST') && $request->getPathInfo() === '/api/login';
    }

    public function authenticate(Request $request): Passport
    {
        try {
            $payload = $request->toArray();
        } catch (\Throwable) {
            throw new CustomUserMessageAuthenticationException('Requête invalide : un corps JSON est attendu.');
        }
        // « identifier » : e-mail ou numéro de pièce ; « email » reste accepté.
        $identifier = $payload['identifier'] ?? $payload['email'] ?? null;
        $identifier = is_string($identifier) ? trim($identifier) : '';
        $password = is_string($payload['password'] ?? null) ? $payload['password'] : '';
        $zoneId = filter_var($payload['zone'] ?? null, FILTER_VALIDATE_INT);
        if ($identifier === '' || $password === '' || $zoneId === false) {
            throw new CustomUserMessageAuthenticationException('L’identifiant (e-mail ou numéro de pièce), le mot de passe et la zone sont requis.');
        }

        $zone = $this->checkpoints->find($zoneId);
        if (!$zone instanceof Checkpoint || $zone->isStatus() !== true) {
            throw new CustomUserMessageAuthenticationException('Zone inconnue ou inactive.');
        }
        $request->attributes->set(self::ZONE_ATTRIBUTE, $zone);
        $request->attributes->set(self::DEVICE_ATTRIBUTE, is_string($payload['device'] ?? null) ? $payload['device'] : null);

        return new Passport(
            new UserBadge($identifier, fn (string $identifier): User => $this->identifiers->find($identifier)
                ?? throw new UserNotFoundException()),
            new PasswordCredentials($password),
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $user = $token->getUser();
        $zone = $request->attributes->get(self::ZONE_ATTRIBUTE);
        if (!$user instanceof User || !$zone instanceof Checkpoint) {
            return new JsonResponse(['error' => 'Connexion impossible.'], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse($this->sessions->open($user, $zone, $request->attributes->get(self::DEVICE_ATTRIBUTE)));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // Identifiants erronés : message générique, sans indiquer lequel est faux.
        $message = $exception instanceof CustomUserMessageAuthenticationException || $exception instanceof \Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException
            ? strtr($exception->getMessageKey(), $exception->getMessageData())
            : 'Identifiant ou mot de passe incorrect.';

        return new JsonResponse(['error' => $message], Response::HTTP_UNAUTHORIZED);
    }
}
