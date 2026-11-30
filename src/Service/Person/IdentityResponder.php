<?php

namespace App\Service\Person;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Construit les réponses JSON du parcours public d'identité.
 *
 * Centralise les statuts, les messages et les codes HTTP afin que les actions
 * `lookup` et `register` de {@see \App\Controller\Doleance\IdentityController}
 * ne dupliquent plus les mêmes littéraux.
 *
 * Les réponses ne contiennent jamais de données personnelles en cas de
 * discordance ou d'erreur de saisie : uniquement un statut et un message
 * générique.
 */
final readonly class IdentityResponder
{
    private const THROTTLED_MESSAGE = 'Trop de tentatives. Merci de patienter quelques minutes avant de réessayer.';
    private const MISMATCH_MESSAGE = 'Le nom et le numéro de pièce ne correspondent pas à nos dossiers. Vérifiez votre saisie.';
    private const INVALID_MESSAGE = 'Vérifiez votre nom et votre numéro de pièce d’identité.';
    private const PHONE_WARNING_MESSAGE = 'Ce numéro de téléphone est déjà utilisé par une autre personne : il n’a pas été enregistré.';

    /**
     * Réponse d'une vérification d'identité : la personne n'est exposée que
     * lorsque le statut vaut `FOUND`.
     */
    public function fromLookup(PersonLookupResult $result): JsonResponse
    {
        return match ($result->status) {
            PersonLookupStatus::FOUND => $this->json([
                'status' => 'found',
                'personId' => $result->person?->getId(),
            ]),
            PersonLookupStatus::MISSING => $this->json(['status' => 'missing']),
            PersonLookupStatus::MISMATCH => $this->mismatch(),
            PersonLookupStatus::INVALID => $this->invalid(),
        };
    }

    /**
     * Réponse d'une identité enregistrée, avec les éventuels avertissements
     * non bloquants (par exemple un téléphone déjà utilisé).
     */
    public function fromResolution(IdentityResolution $resolution): JsonResponse
    {
        $payload = [
            'status' => 'saved',
            'personId' => $resolution->person->getId(),
        ];

        if ($resolution->warnings !== []) {
            $payload['warnings'] = array_map(
                fn (IdentityWarning $warning): array => $this->warning($warning),
                $resolution->warnings,
            );
        }

        return $this->json($payload);
    }

    /**
     * Le contact fourni appartient déjà à une autre personne : l'utilisateur
     * doit le corriger pour continuer.
     */
    public function conflict(string $field, string $message): JsonResponse
    {
        return $this->json([
            'status' => 'conflict',
            'field' => $field,
            'message' => $message,
        ], 409);
    }

    public function throttled(): JsonResponse
    {
        return $this->json(['status' => 'throttled', 'message' => self::THROTTLED_MESSAGE], 429);
    }

    public function mismatch(): JsonResponse
    {
        return $this->json(['status' => 'mismatch', 'message' => self::MISMATCH_MESSAGE]);
    }

    /**
     * @param string|null $message Message technique déjà rédigé pour le public ;
     *                             le message générique est utilisé par défaut.
     */
    public function invalid(?string $message = null): JsonResponse
    {
        return $this->json(['status' => 'invalid', 'message' => $message ?? self::INVALID_MESSAGE]);
    }

    /**
     * @return array{code: string, field: string, message: string}
     */
    private function warning(IdentityWarning $warning): array
    {
        return match ($warning) {
            IdentityWarning::PHONE_ALREADY_USED => [
                'code' => $warning->value,
                'field' => 'phone',
                'message' => self::PHONE_WARNING_MESSAGE,
            ],
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }
}
