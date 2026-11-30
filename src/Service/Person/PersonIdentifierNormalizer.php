<?php

namespace App\Service\Person;

/**
 * Canonicalise les identifiants servant à rapprocher deux personnes.
 *
 * La déduplication du référentiel `person` repose uniquement sur le numéro de
 * pièce d'identité : deux saisies du même numéro avec des espaces, tirets ou
 * une casse différente doivent produire exactement la même valeur.
 */
final class PersonIdentifierNormalizer
{
    /**
     * Normalise un numéro de pièce : suppression de tout séparateur
     * (espaces, tirets, points, barres obliques) et passage en majuscules.
     */
    public function normalizeIdentityDocumentNumber(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = preg_replace('/[^A-Za-z0-9]/', '', $value);

        if ($normalized === null || $normalized === '') {
            return null;
        }

        return strtoupper($normalized);
    }

    /**
     * Normalise un nom pour comparaison : translittération en ASCII,
     * remplacement de la ponctuation par des espaces, espaces compactés et
     * majuscules.
     *
     * Utilisé uniquement pour rapprocher deux saisies ; la valeur stockée dans
     * `Person` reste celle fournie par l'utilisateur.
     */
    public function normalizeName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim($value);

        if ($normalized === '') {
            return null;
        }

        if (\function_exists('transliterator_transliterate')) {
            $transliterated = transliterator_transliterate('Any-Latin; Latin-ASCII', $normalized);

            if ($transliterated !== false) {
                $normalized = $transliterated;
            }
        }

        $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);

        return $normalized === '' ? null : mb_strtoupper($normalized);
    }

    /**
     * Deux noms correspondent si leur forme normalisée est identique.
     *
     * Un nom stocké vide est considéré comme « à compléter » : il ne provoque
     * pas de discordance, le resolver le renseignera.
     */
    public function sameName(?string $stored, ?string $provided): bool
    {
        $storedName = $this->normalizeName($stored);

        if ($storedName === null) {
            return true;
        }

        return $storedName === $this->normalizeName($provided);
    }

    /**
     * Normalise un email : suppression des espaces et passage en minuscules.
     */
    public function normalizeEmail(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Normalise un numéro saisi librement (espaces, tirets, points, parenthèses,
     * préfixe +261/00261) vers le format de stockage « 0XX XX XXX XX ».
     *
     * Une valeur non reconnue est conservée telle quelle : la validation de
     * l'entité la rejette ensuite avec un message lisible.
     */
    public function normalizePhone(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $digits = preg_replace('/[\s.\-()\/]+/', '', $value);

        if ($digits === null) {
            return $value;
        }

        // Préfixes internationaux malgaches : +261, 00261, 261.
        if (str_starts_with($digits, '+261')) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '00261')) {
            $digits = '0' . substr($digits, 5);
        } elseif (str_starts_with($digits, '261') && \strlen($digits) === 12) {
            $digits = '0' . substr($digits, 3);
        }

        if (preg_match('/^0\d{9}$/', $digits) !== 1) {
            return $value;
        }

        return sprintf(
            '%s %s %s %s',
            substr($digits, 0, 3),
            substr($digits, 3, 2),
            substr($digits, 5, 3),
            substr($digits, 8, 2),
        );
    }
}
