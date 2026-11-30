<?php

namespace App\Controller\Doleance;

use App\DTO\IdentityLookupRequest;
use App\Form\Data\DoleanceIdentityData;
use App\Service\Http\ClientRateLimiter;
use App\Service\Person\ContactAlreadyUsedException;
use App\Service\Person\IdentityMismatchException;
use App\Service\Person\IdentityResponder;
use App\Service\Person\PersonLookup;
use App\Service\Person\PersonLookupStatus;
use App\Service\Person\PersonResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Vérification et création d'identité du parcours public.
 *
 * Ces endpoints ne renvoient jamais de données personnelles : uniquement un
 * statut et, le cas échéant, l'identifiant opaque de la personne.
 */
#[Route('/grievances/identity', name: 'app_doleance_identity_')]
final class IdentityController extends AbstractController
{
    #[Route('/verify', name: 'lookup', methods: ['POST'])]
    #[IsCsrfTokenValid('doleance_identity', tokenKey: '_token')]
    public function lookup(
        Request $request,
        #[MapRequestPayload] IdentityLookupRequest $payload,
        PersonLookup $lookup,
        IdentityResponder $responder,
        #[Target('doleance_identity')] RateLimiterFactoryInterface $limiter,
        ClientRateLimiter $rateLimiter,
    ): JsonResponse {
        if (!$rateLimiter->consume($limiter, $request)) {
            return $responder->throttled();
        }

        return $responder->fromLookup(
            $lookup->lookup($payload->lastName, $payload->identityDocumentNumber)
        );
    }

    #[Route('', name: 'register', methods: ['POST'])]
    #[IsCsrfTokenValid('doleance_identity', tokenKey: '_token')]
    public function register(
        Request $request,
        #[MapRequestPayload] DoleanceIdentityData $identity,
        PersonLookup $lookup,
        PersonResolver $resolver,
        IdentityResponder $responder,
        #[Target('doleance_identity')] RateLimiterFactoryInterface $limiter,
        ClientRateLimiter $rateLimiter,
    ): JsonResponse {
        if (!$rateLimiter->consume($limiter, $request)) {
            return $responder->throttled();
        }

        // Le numéro peut avoir été saisi entre-temps par quelqu'un d'autre : on
        // revérifie la concordance du nom avant toute écriture.
        $result = $lookup->lookup($identity->lastName, $identity->identityDocumentNumber);

        if ($result->status === PersonLookupStatus::MISMATCH) {
            return $responder->mismatch();
        }

        if ($result->status === PersonLookupStatus::INVALID) {
            return $responder->invalid();
        }

        try {
            $resolution = $resolver->resolve($identity->toIdentityData());
        } catch (ContactAlreadyUsedException $exception) {
            return $responder->conflict($exception->field, $exception->getMessage());
        } catch (IdentityMismatchException) {
            return $responder->mismatch();
        } catch (\InvalidArgumentException $exception) {
            return $responder->invalid($exception->getMessage());
        }

        return $responder->fromResolution($resolution);
    }
}
