<?php

namespace App\Service\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Applique un rate limiter à l'adresse IP du client.
 *
 * Évite de répéter la création de la clé et la consommation du quota dans
 * chaque action publique.
 */
final class ClientRateLimiter
{
    public function consume(RateLimiterFactoryInterface $limiter, Request $request): bool
    {
        return $limiter
            ->create($request->getClientIp() ?? 'unknown')
            ->consume()
            ->isAccepted();
    }
}
