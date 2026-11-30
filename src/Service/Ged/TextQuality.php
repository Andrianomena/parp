<?php

namespace App\Service\Ged;

/**
 * Nettoyage et contrôle de qualité du texte extrait des documents.
 *
 * Les PDF scannés contiennent souvent une « couche texte » produite par le scanner, de très
 * mauvaise qualité (« t6lticonrnunic&lirls » au lieu de « télécommunications »). Cette classe :
 *  - nettoie le texte (ligatures, césures, lettres espacées « D é c r e t », lignes de symboles) ;
 *  - mesure sa qualité (0 à 1) : proportion de mots bien formés et de mots français courants.
 * L'extracteur s'en sert pour choisir entre la couche texte du PDF et l'OCR, et la recherche
 * pour ne montrer que des extraits lisibles.
 */
final class TextQuality
{
    /** Au-dessous de ce score, le texte est jugé illisible. */
    public const READABLE = 0.55;

    /** Au-dessus de ce score, le texte est propre (pas besoin de correction). */
    public const GOOD = 0.8;

    /** Mots très fréquents (français, malagasy, anglais) et vocabulaire administratif courant. */
    private const COMMON = [
        // français
        'le', 'la', 'les', 'de', 'des', 'du', 'un', 'une', 'et', 'en', 'au', 'aux', 'a', 'à', 'est', 'sont', 'par', 'pour', 'dans', 'sur',
        'avec', 'sans', 'sous', 'qui', 'que', 'quoi', 'dont', 'où', 'ce', 'cet', 'cette', 'ces', 'son', 'sa', 'ses', 'leur', 'leurs',
        'il', 'elle', 'ils', 'elles', 'on', 'nous', 'vous', 'je', 'ne', 'pas', 'plus', 'moins', 'ou', 'mais', 'donc', 'car', 'si',
        'tout', 'tous', 'toute', 'toutes', 'autre', 'autres', 'même', 'entre', 'après', 'avant', 'lors', 'selon', 'vers', 'chez',
        'être', 'été', 'avoir', 'fait', 'faire', 'peut', 'doit', 'sera', 'seront', 'ont', 'était', 'il', 'y', 'se', 'sont', 'été',
        'présent', 'présente', 'ainsi', 'notamment', 'conformément', 'relatif', 'relative', 'relatifs', 'relatives', 'portant',
        'fixant', 'modifiant', 'complétant', 'certaines', 'certains', 'dispositions', 'disposition', 'article', 'articles',
        'premier', 'première', 'titre', 'chapitre', 'section', 'alinéa', 'vu', 'loi', 'lois', 'décret', 'décrets', 'arrêté',
        'arrêtés', 'arrête', 'décrète', 'décide', 'décision', 'ordonnance', 'circulaire', 'note', 'service', 'ministre',
        'ministère', 'ministères', 'gouvernement', 'président', 'présidence', 'république', 'madagascar', 'malagasy', 'état',
        'national', 'nationale', 'direction', 'directeur', 'générale', 'général', 'secrétaire', 'secrétariat', 'conseil',
        'conseils', 'cabinet', 'chef', 'agence', 'office', 'commission', 'comité', 'membres', 'membre', 'nomination',
        'application', 'modalités', 'mise', 'œuvre', 'oeuvre', 'charge', 'chargé', 'chargée', 'budget', 'finances', 'financement',
        'courrier', 'objet', 'référence', 'date', 'jour', 'mois', 'année', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin',
        'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre', 'antananarivo', 'région', 'district', 'commune',
        'public', 'publique', 'publics', 'publiques', 'politique', 'sécurité', 'développement', 'réglementation', 'régulation',
        'télécommunications', 'communication', 'communications', 'réseaux', 'services', 'secteur', 'demande', 'rapport',
        'réunion', 'projet', 'programme', 'fin', 'effet', 'cadre', 'suite', 'objet', 'monsieur', 'madame', 'considérant',
        // malagasy
        'ny', 'sy', 'ary', 'amin', 'ho', 'izay', 'dia', 'fa', 'tsy', 'na', 'ireo', 'ity', 'io', 'mba', 'ao', 'any', 'eto',
        'repoblikan', 'repoblika', 'filoham', 'pirenena', 'minisitera', 'didim', 'panjakana', 'lalàna', 'andininy',
        // anglais
        'the', 'of', 'and', 'to', 'in', 'for', 'on', 'with', 'by', 'is', 'are', 'this', 'that', 'from', 'be', 'as', 'at',
    ];

    private const VOWELS = '/[aeiouyàâäéèêëîïôöùûüœæ]/u';

    /** @var array<string, true>|null */
    private static ?array $common = null;

    // ================================================================ Nettoyage

    public static function clean(string $text): string
    {
        // Ligatures, espaces spéciales, traits d'union conditionnels, caractères de contrôle
        $text = strtr($text, ['ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl', 'ﬅ' => 'st', 'ﬆ' => 'st',
            "\u{00A0}" => ' ', "\u{202F}" => ' ', "\u{2009}" => ' ', "\u{00AD}" => '', "\u{200B}" => '', "\u{FEFF}" => '']);
        $text = preg_replace('/[^\P{C}\n\t]/u', '', $text) ?? $text;
        $text = str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n\n"], $text);

        // Mots coupés en fin de ligne : « régle-\nmentation » → « réglementation »
        $text = preg_replace('/(\p{Ll})-[ \t]*\n[ \t]*(\p{Ll})/u', '$1$2', $text) ?? $text;

        // Lettres espacées : « D é c r e t » → « Décret » (au moins 4 lettres isolées à la suite)
        $text = preg_replace_callback('/(?<![\p{L}\p{N}])\p{L}(?: \p{L}){3,}(?![\p{L}\p{N}°])/u', static fn (array $m) => str_replace(' ', '', $m[0]), $text) ?? $text;

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line);
            if ($line === '') {
                $lines[] = '';
                continue;
            }
            // Lignes faites surtout de symboles (traits, bruit de scan) : supprimées
            $chars = mb_strlen(str_replace(' ', '', $line));
            $useful = preg_match_all('/[\p{L}\p{N}]/u', $line);
            if ($chars > 0 && $useful / $chars < 0.6) {
                continue;
            }
            // Lignes de bruit OCR : plusieurs « mots » et presque aucun lisible
            if (\count(preg_split('/\s+/u', $line, -1, \PREG_SPLIT_NO_EMPTY) ?: []) >= 4 && self::score($line) < 0.2) {
                continue;
            }
            $lines[] = $line;
        }

        $text = implode("\n", $lines);

        return trim(preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text);
    }

    // ================================================================ Qualité

    /**
     * Score de lisibilité de 0 (bruit) à 1 (texte propre).
     *  - forme des mots : lettres seules, casse normale (« Décret », « décret », « DÉCRET »), avec voyelle ;
     *  - présence de mots courants : un vrai texte en contient environ un tiers.
     */
    public static function score(string $text): float
    {
        $tokens = preg_split('/\s+/u', mb_substr($text, 0, 20000), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        $common = self::common();

        $total = 0;
        $good = 0;
        $frequent = 0;
        foreach ($tokens as $token) {
            $word = trim($token, ".,;:!?()[]«»\"'’‘“”-–—/");
            if ($word === '') {
                continue;
            }
            ++$total;
            $lower = mb_strtolower($word);

            if (isset($common[$lower]) || isset($common[preg_replace("/^[ldjnmstcq]['’]/u", '', $lower) ?? $lower])) {
                ++$frequent;
                ++$good;
                continue;
            }
            if (self::wellFormed($word)) {
                ++$good;
            }
        }

        if ($total === 0) {
            return 0.0;
        }

        $shape = $good / $total;
        $frequency = min(1.0, ($frequent / $total) / 0.25);

        return round($shape * (0.6 + 0.4 * $frequency), 3);
    }

    public static function isReadable(string $text): bool
    {
        return self::score($text) >= self::READABLE;
    }

    private static function wellFormed(string $word): bool
    {
        // Nombres, dates, références : 2014-1651, 12/09/2014, n°, 1er
        if (preg_match('/^(n°|\d[\d.,\/°\-]*(er|ère|e|ème)?)$/iu', $word)) {
            return true;
        }
        // Élision : l'État, d'application
        $word = preg_replace("/^[ldjnmstcq]['’]/iu", '', $word) ?? $word;
        if (mb_strlen($word) === 1) {
            return (bool) preg_match('/^[aàyô]$/iu', $word);
        }
        // Lettres et traits d'union seulement, casse cohérente
        if (!preg_match('/^(\p{Lu}?\p{Ll}+|\p{Lu}+)(-(\p{Lu}?\p{Ll}+|\p{Lu}+))*$/u', $word)) {
            return false;
        }
        $lower = mb_strtolower($word);
        if (mb_strlen($lower) >= 3 && !preg_match(self::VOWELS, $lower)) {
            return false;
        }
        // Suites improbables : 5 consonnes d'affilée, 3 lettres identiques, mot commençant par une consonne doublée
        if (preg_match('/[bcdfghjklmnpqrstvwxz]{5,}/u', $lower) || preg_match('/(\p{L})\1\1/u', $lower)
            || preg_match('/^([bcdfghjklmnpqrstvwxz])\1/u', $lower)) {
            return false;
        }

        return true;
    }

    /** @return array<string, true> */
    private static function common(): array
    {
        return self::$common ??= array_fill_keys(self::COMMON, true);
    }
}
