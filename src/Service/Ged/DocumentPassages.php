<?php

namespace App\Service\Ged;

/**
 * Choisit, dans un long document, les passages qui répondent le mieux à une question,
 * pour n'envoyer à l'IA que ceux-là (plus rapide sur un ordinateur sans carte graphique,
 * et la fin du document n'est plus ignorée).
 *
 * Méthode (sans IA, instantanée) :
 *  1. le texte est découpé en passages d'environ 500 caractères (paragraphes, puis phrases) ;
 *  2. chaque passage reçoit un score : mots de la question qu'il contient (les mots rares comptent plus),
 *     plus un bonus selon le type de question (montant -> chiffres et devises, date -> dates, qui -> noms et fonctions...) ;
 *  3. on garde le début du document (expéditeur, référence, objet) puis les meilleurs passages, dans l'ordre du texte,
 *     sans dépasser la taille autorisée.
 */
final class DocumentPassages
{
    private const CHUNK = 500;
    private const SEPARATOR = "\n[…]\n";

    private const STOPWORDS = [
        // français
        'les', 'des', 'une', 'est', 'sont', 'que', 'qui', 'quoi', 'quel', 'quelle', 'quels', 'quelles', 'dans', 'pour', 'par', 'sur',
        'avec', 'sans', 'aux', 'du', 'de', 'la', 'le', 'un', 'et', 'ou', 'en', 'au', 'ce', 'cet', 'cette', 'ces', 'son', 'sa', 'ses',
        'leur', 'leurs', 'il', 'elle', 'ils', 'elles', 'on', 'nous', 'vous', 'je', 'tu', 'ne', 'pas', 'plus', 'tres', 'fait', 'faire',
        'etait', 'ete', 'etre', 'avoir', 'avait', 'comment', 'pourquoi', 'combien', 'quand', 'ou', 'document', 'courrier', 'lettre',
        'donne', 'donner', 'dit', 'indique', 'mentionne', 'concerne', 'parle', 'selon', 'ainsi', 'dont', 'lequel', 'laquelle', 'peut',
        'doit', 'faut', 'quoi', 'ceci', 'cela', 'tout', 'tous', 'toute', 'toutes', 'entre', 'vers', 'chez', 'depuis', 'apres', 'avant',
        // malgache (courants)
        'ny', 'sy', 'ary', 'amin', 'ho', 'dia', 'izay', 've', 'no', 'ilay', 'anie', 'fa', 'nefa', 'izao', 'ireo', 'aho', 'isika',
    ];

    /** Mots de la question => motifs à chercher dans le texte (bonus). */
    private const INTENTS = [
        'amount' => [
            'question' => '/\b(montant|combien|cout|couts|prix|somme|budget|tarif|depense|depenses|ariary|vola|financement|cofinancement|credit|credits)\b/u',
            'text' => '/(\d[\d\s.,]{2,}\s*(ar\b|ariary|mga|fmg|eur|euros?|€|usd|dollars?|\$))|(\b\d{1,3}([\s.]\d{3}){1,}\b)|\b(ariary|montant|somme)\b/u',
        ],
        'date' => [
            'question' => '/\b(date|dates|quand|delai|delais|echeance|limite|jour|daty|avant|periode|duree|calendrier)\b/u',
            'text' => '/\b(\d{1,2}[\/.\-]\d{1,2}[\/.\-]\d{2,4}|\d{1,2}(er)?\s+(janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre)(\s+\d{4})?|(janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre)\s+\d{4}|delai|echeance|au plus tard)\b/u',
        ],
        'person' => [
            'question' => '/\b(qui|signe|signataire|signataires|auteur|expediteur|destinataire|destinataires|nom|responsable|ministre|directeur)\b/u',
            'text' => '/\b(m\.|mme|monsieur|madame|ministre|directeur|directrice|president|general|secretaire|chef|signe|le\s+(directeur|ministre|secretaire)|a\s+l.attention)\b/u',
        ],
        'reference' => [
            'question' => '/\b(reference|references|numero|ref|n°|nº|identifiant)\b/u',
            'text' => '/(\bn\s?[°º]\s?\d|\bref\b|\breference\b|\b\d+\s?\/\s?[a-z]{2,}(\/[a-z]+)*)/u',
        ],
    ];

    /**
     * @return array{text: string, partial: bool, used: int, total: int}
     */
    public static function select(string $text, string $question, int $budget): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if (mb_strlen($text) <= $budget) {
            return ['text' => $text, 'partial' => false, 'used' => 1, 'total' => 1];
        }

        $chunks = self::chunks($text);
        $total = \count($chunks);
        $normChunks = array_map([self::class, 'normalize'], $chunks);
        $scores = self::score($normChunks, self::normalize($question));

        // Toujours le début (expéditeur, référence, objet), puis les meilleurs passages
        $order = array_keys($scores);
        usort($order, static fn (int $a, int $b) => [$scores[$b], $a] <=> [$scores[$a], $b]);
        $chosen = [];
        $size = 0;
        $sepLen = mb_strlen(self::SEPARATOR);
        foreach (array_merge([0], $order) as $i) {
            if (isset($chosen[$i]) || ($i !== 0 && $scores[$i] <= 0)) {
                continue;
            }
            $len = mb_strlen($chunks[$i]) + $sepLen;
            if ($size + $len > $budget) {
                continue;
            }
            $chosen[$i] = true;
            $size += $len;
        }

        // Aucun passage ne ressemble à la question : on garde le début du document (comportement d'avant)
        if (\count($chosen) <= 1 && max($scores) <= 0) {
            foreach (array_keys($chunks) as $i) {
                if (isset($chosen[$i])) {
                    continue;
                }
                $len = mb_strlen($chunks[$i]) + $sepLen;
                if ($size + $len > $budget) {
                    break;
                }
                $chosen[$i] = true;
                $size += $len;
            }
        }

        ksort($chosen);
        $parts = [];
        $previous = null;
        foreach (array_keys($chosen) as $i) {
            if ($previous !== null && $i !== $previous + 1) {
                $parts[] = '[…]';
            }
            $parts[] = $chunks[$i];
            $previous = $i;
        }
        if ($previous !== $total - 1) {
            $parts[] = '[…]';
        }

        return ['text' => implode("\n", $parts), 'partial' => true, 'used' => \count($chosen), 'total' => $total];
    }

    /**
     * Découpe en passages d'environ 500 caractères, sans couper les phrases quand c'est possible.
     *
     * @return list<string>
     */
    public static function chunks(string $text): array
    {
        $pieces = [];
        foreach (preg_split('/\n\s*\n/u', $text) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                continue;
            }
            if (mb_strlen($paragraph) <= self::CHUNK) {
                $pieces[] = $paragraph;
                continue;
            }
            foreach (preg_split('/(?<=[.!?;:])\s+/u', $paragraph) ?: [] as $sentence) {
                while (mb_strlen($sentence) > self::CHUNK) {
                    $cut = mb_strrpos(mb_substr($sentence, 0, self::CHUNK), ' ') ?: self::CHUNK;
                    $pieces[] = trim(mb_substr($sentence, 0, $cut));
                    $sentence = trim(mb_substr($sentence, $cut));
                }
                if (trim($sentence) !== '') {
                    $pieces[] = trim($sentence);
                }
            }
        }

        // Regroupe les petits morceaux jusqu'à ~500 caractères
        $chunks = [];
        $current = '';
        foreach ($pieces as $piece) {
            if ($current !== '' && mb_strlen($current) + 1 + mb_strlen($piece) > self::CHUNK) {
                $chunks[] = $current;
                $current = '';
            }
            $current = $current === '' ? $piece : $current."\n".$piece;
        }
        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * @param list<string> $normChunks
     *
     * @return array<int, float>
     */
    private static function score(array $normChunks, string $normQuestion): array
    {
        $terms = self::terms($normQuestion);
        $tokens = array_map(static fn (string $c) => array_unique(preg_split('/[^\p{L}\p{N}]+/u', $c, -1, \PREG_SPLIT_NO_EMPTY) ?: []), $normChunks);
        $n = \count($normChunks);

        // Poids des mots : un mot présent dans peu de passages est plus discriminant
        $weights = [];
        foreach ($terms as $term) {
            $df = 0;
            foreach ($tokens as $chunkTokens) {
                if (self::hit($term, $chunkTokens) > 0) {
                    ++$df;
                }
            }
            $weights[$term] = $df === 0 ? 0.0 : log(1 + $n / $df);
        }

        $intents = [];
        foreach (self::INTENTS as $name => $intent) {
            if (preg_match($intent['question'], $normQuestion)) {
                $intents[] = $intent['text'];
            }
        }

        $scores = [];
        foreach ($normChunks as $i => $chunk) {
            $score = 0.0;
            foreach ($terms as $term) {
                $score += self::hit($term, $tokens[$i]) * $weights[$term];
            }
            foreach ($intents as $pattern) {
                if (preg_match($pattern, $chunk)) {
                    $score += 2.5;
                }
            }
            $scores[$i] = $score;
        }

        // Les voisins d'un bon passage gagnent un peu de score : la phrase qui précède ou suit
        // donne souvent le contexte (à quoi correspond le montant, qui signe...).
        $smoothed = $scores;
        foreach ($scores as $i => $score) {
            foreach ([$i - 1, $i + 1] as $j) {
                if (isset($scores[$j]) && $score > 0) {
                    $smoothed[$j] += 0.3 * $score;
                }
            }
        }

        return $smoothed;
    }

    /**
     * 1 = mot identique, 0.7 = même racine (6 premières lettres), 0 = absent.
     *
     * @param string[] $chunkTokens
     */
    private static function hit(string $term, array $chunkTokens): float
    {
        if (\in_array($term, $chunkTokens, true)) {
            return 1.0;
        }
        if (mb_strlen($term) >= 5) {
            $stem = mb_substr($term, 0, min(6, mb_strlen($term) - 1));
            foreach ($chunkTokens as $token) {
                if (str_starts_with($token, $stem)) {
                    return 0.7;
                }
            }
        }

        return 0.0;
    }

    /**
     * @return list<string>
     */
    private static function terms(string $normQuestion): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $normQuestion, -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $words,
            static fn (string $w) => (mb_strlen($w) >= 3 || ctype_digit($w)) && !\in_array($w, self::STOPWORDS, true)
        )));
    }

    /** Minuscules sans accents (pour comparer « échéance » et « echeance »). */
    public static function normalize(string $text): string
    {
        return strtr(mb_strtolower($text), [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o', 'õ' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae', '’' => "'",
        ]);
    }
}
