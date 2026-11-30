<?php

namespace App\Service\Doleance;

/**
 * Code de suivi d'une doléance, au format `DOL-YYYYMMDD-XXXXXX`.
 *
 * Centralise la normalisation et la validation utilisées par le formulaire de
 * suivi, le parcours public et le back-office.
 */
final readonly class TrackingCode
{
    /**
     * Motif volontairement insensible à la casse : la saisie est normalisée en
     * majuscules avant validation dans les contrôleurs.
     */
    public const PATTERN = '/^DOL-\d{8}-[A-F0-9]{6}$/i';

    public const INVALID_MESSAGE = 'Ce code n\'a pas le bon format. Il ressemble à : DOL-20261029-A1B2C3.';

    private function __construct(public string $value)
    {
    }

    /**
     * @throws \InvalidArgumentException si le code ne respecte pas le format attendu
     */
    public static function fromString(string $code): self
    {
        $normalized = self::normalize($code);

        if (!self::isValid($normalized)) {
            throw new \InvalidArgumentException(self::INVALID_MESSAGE);
        }

        return new self($normalized);
    }

    /**
     * Supprime les espaces et passe le code en majuscules.
     */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/', '', $code));
    }

    public static function isValid(string $code): bool
    {
        return preg_match(self::PATTERN, $code) === 1;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
