<?php

namespace App\Service\Ged;

use App\Entity\Department;
use App\Entity\Document;
use App\Enum\DocumentTypeEnum;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Moteur de recherche de la GED (cahier des charges 5.9 à 5.11) :
 *  - recherche par mots (titre, numéro, référence, mots-clés, objet, description, texte OCR),
 *    tolérante aux mots partiels et aux accents ;
 *  - recherche par le sens (embeddings) quand l'IA est disponible ;
 *  - classement combiné, extrait du texte avec les mots surlignés ;
 *  - corrections des fautes de frappe (« Vouliez-vous dire… »).
 * Seuls les documents que l'utilisateur a le droit de voir sont retournés.
 */
final class SmartSearch
{
    private const MAX_TOKENS = 8;
    private const MAX_CANDIDATES = 300;
    private const SNIPPET_LENGTH = 260;
    private const STOP_WORDS = [
        'les', 'des', 'une', 'pour', 'dans', 'par', 'sur', 'avec', 'aux', 'du', 'de', 'la', 'le', 'et', 'en', 'au', 'un',
        'ny', 'sy', 'ary', 'amin', 'ho', 'the', 'and', 'for', 'of', 'to', 'in', 'on', 'qui', 'que', 'est', 'sont',
    ];
    private const ACCENTS = [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a', 'å' => 'a', 'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'œ' => 'œ', 'æ' => 'æ',
        '’' => "'", '‘' => "'",
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentQuery $query,
        private readonly DocumentWorkflow $workflow,
        private readonly DocumentAi $ai,
        private readonly GedConfig $config,
    ) {
    }

    /**
     * @return array{
     *   results: list<array{document: Document, score: float, keywordScore: float, semanticScore: ?float, snippet: string, snippetSource: string, matchedTerms: string[]}>,
     *   tokens: string[], semanticUsed: bool, semanticError: ?string, correction: ?string, exact: bool
     * }
     */
    public function search(string $query, int $limit = 30): array
    {
        $query = trim(mb_substr($query, 0, 500));
        $tokens = $this->tokens($query);

        // 1. Recherche par mots
        $keywordScores = [];
        $documents = [];
        if ($tokens) {
            foreach ($this->keywordCandidates($tokens) as $document) {
                $score = $this->keywordScore($document, $tokens, $query);
                if ($score > 0) {
                    $keywordScores[$document->getId()] = $score;
                    $documents[$document->getId()] = $document;
                }
            }
        }

        // 2. Recherche par le sens (si l'IA répond)
        $semanticScores = [];
        $semanticError = null;
        $semanticUsed = false;
        if ($this->config->aiEnabled() && $query !== '') {
            try {
                foreach ($this->ai->semanticSearch($query, 60, 0.30) as $row) {
                    $document = $row['document'];
                    if ($this->workflow->canView($document)) {
                        $semanticScores[$document->getId()] = $row['score'];
                        $documents[$document->getId()] ??= $document;
                    }
                }
                $semanticUsed = true;
            } catch (\RuntimeException $e) {
                $semanticError = $e->getMessage();
            }
        }

        // 3. Classement combiné
        $results = [];
        foreach ($documents as $id => $document) {
            $kw = $keywordScores[$id] ?? 0.0;
            $sem = $semanticScores[$id] ?? null;
            $semNormalized = $sem === null ? 0.0 : max(0.0, min(1.0, ($sem - 0.30) / 0.55));
            $score = $semanticUsed ? 0.5 * $kw + 0.5 * $semNormalized + ($kw > 0 && $sem !== null ? 0.1 : 0.0) : $kw;
            if ($score < 0.12) {
                continue;
            }

            [$snippet, $matched, $snippetSource] = $this->snippet($document, $tokens);
            $results[] = [
                'document' => $document,
                'score' => round(min(1.0, $score), 3),
                'keywordScore' => round($kw, 3),
                'semanticScore' => $sem,
                'snippet' => $snippet,
                'snippetSource' => $snippetSource,
                'matchedTerms' => $matched,
            ];
        }

        usort($results, static fn (array $a, array $b) => $b['score'] <=> $a['score']);
        $results = \array_slice($results, 0, $limit);

        $exact = false;
        foreach ($results as $result) {
            $exact = $exact || $result['keywordScore'] >= 0.35;
        }

        return [
            'results' => $results,
            'tokens' => $tokens,
            'semanticUsed' => $semanticUsed,
            'semanticError' => $semanticError,
            'correction' => $this->correction($query, $tokens),
            'exact' => $exact,
        ];
    }

    // ================================================================ Mots

    /**
     * @return string[] mots significatifs (minuscules, au moins 2 caractères, sans mots vides)
     */
    public function tokens(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{N}\/\-]+/u', mb_strtolower($query), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_filter($words, fn (string $w) => mb_strlen($w) >= 2 && !\in_array($this->fold($w), self::STOP_WORDS, true));

        return \array_slice(array_values(array_unique($words)), 0, self::MAX_TOKENS);
    }

    /**
     * @param string[] $tokens
     *
     * @return Document[]
     */
    private function keywordCandidates(array $tokens): array
    {
        $qb = $this->query->base()->setMaxResults(self::MAX_CANDIDATES);
        $or = [];
        foreach ($tokens as $i => $token) {
            $param = 'kw'.$i;
            $or[] = sprintf('d.title LIKE :%1$s OR d.number LIKE :%1$s OR d.reference LIKE :%1$s OR d.keywords LIKE :%1$s OR d.subject LIKE :%1$s OR d.description LIKE :%1$s OR d.ocrContent LIKE :%1$s OR d.aiSummary LIKE :%1$s', $param);
            $qb->setParameter($param, '%'.addcslashes($token, '%_').'%');
        }

        return $qb->andWhere(implode(' OR ', $or))->getQuery()->getResult();
    }

    /**
     * Score 0..1 : présence dans le titre, la référence, les mots-clés, l'objet, puis fréquence dans le contenu.
     *
     * @param string[] $tokens
     */
    private function keywordScore(Document $document, array $tokens, string $query): float
    {
        $title = $this->fold((string) $document->getTitle());
        $ids = $this->fold($document->getNumber().' '.$document->getReference());
        $keywords = $this->fold((string) $document->getKeywords());
        $subject = $this->fold($document->getSubject().' '.$document->getDescription().' '.$document->getAiSummary().' '.$document->getTypeLabel());
        // Texte corrigé par l'IA (s'il existe) et texte OCR brut : un mot présent dans l'un ou l'autre compte
        $content = $this->fold(mb_substr(trim($document->getCorrectedContent()."\n".$document->getOcrContent()), 0, 200000));

        $score = 0.0;
        $found = 0;
        foreach ($tokens as $token) {
            $t = $this->fold($token);
            $hit = false;
            if ($this->has($title, $t)) { $score += 0.30; $hit = true; }
            if ($this->has($ids, $t)) { $score += 0.30; $hit = true; }
            if ($this->has($keywords, $t)) { $score += 0.20; $hit = true; }
            if ($this->has($subject, $t)) { $score += 0.15; $hit = true; }
            $count = $content !== '' ? \count($this->positions($content, $t, 50)) : 0;
            if ($count > 0) {
                $score += min(0.20, 0.05 + 0.03 * log($count + 1));
                $hit = true;
            }
            $found += $hit ? 1 : 0;
        }

        if ($found === 0) {
            return 0.0;
        }

        $score /= \count($tokens);                 // moyenne par mot
        $score *= 0.6 + 0.4 * ($found / \count($tokens)); // bonus si tous les mots sont présents

        // Expression exacte présente dans le titre ou le texte
        $phrase = $this->fold($query);
        if (\count($tokens) > 1 && (str_contains($title, $phrase) || str_contains($content, $phrase))) {
            $score += 0.2;
        }

        return min(1.0, $score * 1.6);
    }

    // ================================================================ Extrait surligné

    /**
     * Extrait lisible autour des mots recherchés, avec les mots entourés de <mark>.
     *  - dans le texte du fichier, on garde le passage le plus lisible (le texte OCR d'un mauvais
     *    scan peut être du bruit : il n'est jamais affiché s'il est illisible) ;
     *  - sinon l'objet / la description, puis le résumé de l'IA.
     * Le HTML retourné est échappé : seules les balises <mark> sont ajoutées.
     *
     * @param string[] $tokens
     *
     * @return array{0: string, 1: string[], 2: string} extrait HTML, mots trouvés, source (texte|objet|résumé|'')
     */
    public function snippet(Document $document, array $tokens): array
    {
        $folded = array_map(fn (string $t) => $this->fold($t), $tokens);
        $sources = [
            'texte' => (string) $document->getReadableContent(),
            'objet' => trim($document->getSubject().' '.$document->getDescription()),
            'résumé' => (string) $document->getAiSummary(),
        ];

        foreach ($sources as $name => $source) {
            $source = trim(preg_replace('/\s+/u', ' ', $source) ?? $source);
            if ($source === '') {
                continue;
            }
            $foldedSource = $this->fold($source);

            // Positions des mots recherchés (30 au maximum)
            $positions = [];
            foreach ($folded as $t) {
                foreach ($this->positions($foldedSource, $t, 10) as $p) {
                    $positions[] = $p;
                }
            }
            sort($positions);

            $best = null;
            $bestQuality = -1.0;
            foreach (\array_slice($positions, 0, 30) as $p) {
                $start = max(0, $p - 80);
                $excerpt = mb_substr($source, $start, self::SNIPPET_LENGTH);
                $quality = $name === 'texte' ? TextQuality::score($excerpt) : 1.0;
                if ($quality > $bestQuality) {
                    [$best, $bestQuality] = [[$start, $excerpt], $quality];
                }
                if ($quality >= 0.9) {
                    break;
                }
            }

            if ($best !== null && $bestQuality >= TextQuality::READABLE) {
                [$start, $excerpt] = $best;
                [$html, $matched] = $this->highlight($excerpt, $folded);
                $prefix = $start > 0 ? '… ' : '';
                $suffix = mb_strlen($source) > $start + self::SNIPPET_LENGTH ? ' …' : '';

                return [$prefix.$html.$suffix, $matched, $name];
            }
        }

        // Aucun passage lisible contenant les mots : résumé de l'IA, objet, ou début du texte s'il est lisible
        foreach (['résumé' => $document->getAiSummary(), 'objet' => $document->getSubject() ?: $document->getDescription(), 'texte' => $document->getReadableContent()] as $name => $fallback) {
            $text = trim(preg_replace('/\s+/u', ' ', (string) $fallback) ?? '');
            $excerpt = mb_substr($text, 0, self::SNIPPET_LENGTH);
            if ($excerpt !== '' && ($name !== 'texte' || TextQuality::isReadable($excerpt))) {
                [$html] = $this->highlight($excerpt, $folded);

                return [$html.(mb_strlen($text) > self::SNIPPET_LENGTH ? ' …' : ''), [], $name];
            }
        }

        return ['', [], ''];
    }

    /**
     * @param string[] $foldedTokens
     *
     * @return array{0: string, 1: string[]}
     */
    public function highlight(string $text, array $foldedTokens): array
    {
        $foldedText = $this->fold($text);
        $length = mb_strlen($text);
        $marks = array_fill(0, $length, false);
        $matched = [];

        foreach ($foldedTokens as $token) {
            $tokenLength = mb_strlen($token);
            if ($tokenLength === 0) {
                continue;
            }
            foreach ($this->positions($foldedText, $token, 200) as $p) {
                for ($i = $p; $i < $p + $tokenLength && $i < $length; ++$i) {
                    $marks[$i] = true;
                }
                $matched[$token] = true;
            }
        }

        $html = '';
        $open = false;
        for ($i = 0; $i < $length; ++$i) {
            if ($marks[$i] && !$open) {
                $html .= '<mark>';
                $open = true;
            } elseif (!$marks[$i] && $open) {
                $html .= '</mark>';
                $open = false;
            }
            $html .= htmlspecialchars(mb_substr($text, $i, 1), \ENT_QUOTES, 'UTF-8');
        }

        return [$html.($open ? '</mark>' : ''), array_keys($matched)];
    }

    // ================================================================ Corrections

    /**
     * Propose une requête corrigée si des mots semblent mal orthographiés.
     *
     * @param string[] $tokens
     */
    public function correction(string $query, array $tokens): ?string
    {
        $vocabulary = $this->vocabulary();
        if (!$vocabulary) {
            return null;
        }

        $corrected = $query;
        $changed = false;
        foreach ($tokens as $token) {
            $t = $this->fold($token);
            if (mb_strlen($t) < 4 || isset($vocabulary[$t]) || preg_match('/\d/', $t)) {
                continue;
            }

            $best = null;
            $bestDistance = PHP_INT_MAX;
            $maxDistance = mb_strlen($t) >= 8 ? 2 : 1;
            foreach ($vocabulary as $word => $original) {
                if (abs(\strlen($word) - \strlen($t)) > $maxDistance) {
                    continue;
                }
                $distance = levenshtein($t, $word);
                if ($distance <= $maxDistance && $distance < $bestDistance) {
                    $best = $original;
                    $bestDistance = $distance;
                }
            }

            if ($best !== null) {
                $corrected = preg_replace('/'.preg_quote($token, '/').'/iu', $best, $corrected, 1) ?? $corrected;
                $changed = true;
            }
        }

        return $changed && mb_strtolower($corrected) !== mb_strtolower($query) ? $corrected : null;
    }

    /**
     * Mots connus : titres, mots-clés, objets, références des documents visibles, types et entités.
     *
     * @return array<string, string> mot normalisé => mot d'origine
     */
    public function vocabulary(): array
    {
        $texts = [];
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('d.title', 'd.keywords', 'd.subject', 'd.reference')
            ->from(Document::class, 'd')
            ->setMaxResults(3000))
            ->getQuery()
            ->getArrayResult();
        foreach ($rows as $row) {
            $texts[] = implode(' ', array_filter($row));
        }
        foreach (DocumentTypeEnum::choices() as $label) {
            $texts[] = $label;
        }
        foreach ($this->em->createQueryBuilder()->select('dep.name')->from(Department::class, 'dep')->getQuery()->getArrayResult() as $row) {
            $texts[] = (string) $row['name'];
        }

        $vocabulary = [];
        foreach ($texts as $text) {
            foreach (preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, \PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                if (mb_strlen($word) >= 4) {
                    $vocabulary[$this->fold($word)] ??= $word;
                }
            }
        }

        return $vocabulary;
    }

    /**
     * Suggestions de l'IA (sur demande, car plus lent).
     *
     * @return array{message: string, suggestions: string[]}
     */
    public function aiSuggestions(string $query): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('d.title', 'd.keywords')
            ->from(Document::class, 'd')
            ->orderBy('d.createdAt', 'DESC')
            ->setMaxResults(80))
            ->getQuery()
            ->getArrayResult();

        $topics = [];
        foreach ($rows as $row) {
            $topics[] = trim($row['title'].($row['keywords'] ? ' ('.$row['keywords'].')' : ''));
        }

        return $this->ai->suggestSearch(trim(mb_substr($query, 0, 300)), $topics);
    }

    // ================================================================ Outils

    /**
     * Mots de 3 lettres ou moins (TIC, DRH, loi) : seulement le mot entier, sinon « tic » serait trouvé
     * dans « politique » ou dans du bruit d'OCR. Mots plus longs : aussi à l'intérieur d'un mot (mots partiels).
     */
    private function isShort(string $token): bool
    {
        return mb_strlen($token) <= 3;
    }

    private function has(string $foldedText, string $token): bool
    {
        return $this->positions($foldedText, $token, 1) !== [];
    }

    /**
     * Positions (en caractères) du mot dans le texte déjà normalisé.
     *
     * @return list<int>
     */
    private function positions(string $foldedText, string $token, int $max): array
    {
        if ($token === '' || $foldedText === '') {
            return [];
        }

        $positions = [];
        if ($this->isShort($token)) {
            if (preg_match_all('/(?<![\p{L}\p{N}])'.preg_quote($token, '/').'(?![\p{L}\p{N}])/u', $foldedText, $m, \PREG_OFFSET_CAPTURE)) {
                foreach (\array_slice($m[0], 0, $max) as [, $byteOffset]) {
                    $positions[] = mb_strlen(substr($foldedText, 0, $byteOffset));
                }
            }

            return $positions;
        }

        $offset = 0;
        while (\count($positions) < $max && ($p = mb_strpos($foldedText, $token, $offset)) !== false) {
            $positions[] = $p;
            $offset = $p + mb_strlen($token);
        }

        return $positions;
    }

    /**
     * Minuscules sans accents, en gardant exactement le même nombre de caractères
     * (indispensable pour surligner au bon endroit).
     */
    public function fold(string $text): string
    {
        return strtr(mb_strtolower($text), self::ACCENTS);
    }
}
