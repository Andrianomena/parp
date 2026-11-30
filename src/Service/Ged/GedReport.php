<?php

namespace App\Service\Ged;

use App\Entity\Document;
use App\Entity\DocumentAttachment;
use App\Entity\DocumentStep;
use App\Entity\DocumentVersion;
use App\Entity\ValidationLog;
use App\Enum\DocumentStatusEnum;
use App\Enum\ValidationActionEnum;
use App\Enum\DocumentTypeEnum;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

/**
 * Tableaux de bord décisionnels par période (cahier des charges 5.12) :
 * semaine, mois ou année. Toutes les statistiques ne portent que sur les documents
 * que l'utilisateur a le droit de voir.
 */
final class GedReport
{
    public const TYPES = ['week' => 'Semaine', 'month' => 'Mois', 'year' => 'Année'];
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    private const MONTHS_SHORT = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    private const DAYS_SHORT = ['lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentQuery $query,
    ) {
    }

    // ================================================================ Période

    /**
     * Date de référence à partir des listes déroulantes de la page (mois / année),
     * ou de la date saisie (semaine).
     */
    public static function anchorDate(?string $date, mixed $month, mixed $year): ?string
    {
        $y = is_numeric($year) ? (int) $year : 0;
        if ($y >= 1900 && $y <= 2100) {
            $m = is_numeric($month) ? max(1, min(12, (int) $month)) : 1;

            return sprintf('%04d-%02d-01', $y, $m);
        }

        return $date ?: null;
    }

    /** @return list<string> noms des mois, pour la liste déroulante */
    public function monthNames(): array
    {
        return array_map('ucfirst', self::MONTHS);
    }

    /** @return list<int> années proposées : de la plus ancienne date de document à l'année en cours */
    public function years(): array
    {
        $first = $this->em->createQueryBuilder()
            ->select('MIN(d.createdAt)')->from(Document::class, 'd')
            ->getQuery()->getSingleScalarResult();
        $current = (int) date('Y');
        $from = $first ? (int) substr((string) $first, 0, 4) : $current;

        return range($current, min($from, $current));
    }

    /**
     * @return array{type: string, start: \DateTimeImmutable, end: \DateTimeImmutable, label: string,
     *               previous: string, next: ?string, buckets: list<array{start: \DateTimeImmutable, end: \DateTimeImmutable, label: string}>}
     */
    public function period(string $type, ?string $date): array
    {
        $type = isset(self::TYPES[$type]) ? $type : 'month';
        $anchor = ($date && ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date))) ? $d : new \DateTimeImmutable('today');

        [$start, $end, $label] = match ($type) {
            'week' => (function () use ($anchor) {
                $start = $anchor->modify('-'.((int) $anchor->format('N') - 1).' days');
                $end = $start->modify('+7 days');

                return [$start, $end, sprintf('Semaine du %s au %s', $start->format('d/m/Y'), $end->modify('-1 day')->format('d/m/Y'))];
            })(),
            'year' => (function () use ($anchor) {
                $start = $anchor->setDate((int) $anchor->format('Y'), 1, 1);

                return [$start, $start->modify('+1 year'), 'Année '.$start->format('Y')];
            })(),
            default => (function () use ($anchor) {
                $start = $anchor->setDate((int) $anchor->format('Y'), (int) $anchor->format('n'), 1);

                return [$start, $start->modify('+1 month'), ucfirst(self::MONTHS[(int) $start->format('n') - 1]).' '.$start->format('Y')];
            })(),
        };

        $step = match ($type) { 'week' => '+1 day', 'year' => '+1 month', default => '+1 day' };
        $buckets = [];
        for ($b = $start; $b < $end; $b = $b->modify($step)) {
            $buckets[] = [
                'start' => $b,
                'end' => $b->modify($step),
                'label' => match ($type) {
                    'week' => self::DAYS_SHORT[(int) $b->format('N') - 1].' '.$b->format('d/m'),
                    'year' => self::MONTHS_SHORT[(int) $b->format('n') - 1],
                    default => $b->format('j'),
                },
            ];
        }

        $previous = match ($type) { 'week' => $start->modify('-7 days'), 'year' => $start->modify('-1 year'), default => $start->modify('-1 month') };
        $next = $end <= new \DateTimeImmutable('today') ? $end : null;

        return [
            'type' => $type,
            'start' => $start,
            'end' => $end,
            'label' => $label,
            'previous' => $previous->format('Y-m-d'),
            'next' => $next?->format('Y-m-d'),
            'buckets' => $buckets,
        ];
    }

    // ================================================================ Statistiques

    /**
     * @param array{start: \DateTimeImmutable, end: \DateTimeImmutable, buckets: list<array{start: \DateTimeImmutable, end: \DateTimeImmutable, label: string}>, type: string} $period
     *
     * @return array<string, mixed>
     */
    public function build(array $period): array
    {
        $start = $period['start'];
        $end = $period['end'];
        $length = $end->getTimestamp() - $start->getTimestamp();
        $prevStart = $start->modify(sprintf('-%d seconds', $length));
        if ($period['type'] === 'month') {
            $prevStart = $start->modify('-1 month');
        } elseif ($period['type'] === 'year') {
            $prevStart = $start->modify('-1 year');
        }

        $createdDates = $this->createdDates($start, $end);
        $finalValidations = $this->finalValidationDates($start, $end);
        $rejections = $this->actionDates(ValidationActionEnum::REJECT, $start, $end);
        $stepValidations = $this->actionDates([ValidationActionEnum::VALIDATE, ValidationActionEnum::DISPATCH, ValidationActionEnum::OPINION, ValidationActionEnum::SIGN, ValidationActionEnum::EXECUTE], $start, $end);

        $added = \count($createdDates);
        $addedBefore = \count($this->createdDates($prevStart, $start));

        // Évolution par sous-période
        $evolution = [];
        foreach ($period['buckets'] as $bucket) {
            $evolution[] = [
                'label' => $bucket['label'],
                'added' => $this->countBetween($createdDates, $bucket['start'], $bucket['end']),
                'processed' => $this->countBetween($finalValidations, $bucket['start'], $bucket['end'])
                    + $this->countBetween($rejections, $bucket['start'], $bucket['end']),
            ];
        }

        return [
            'added' => $added,
            'addedBefore' => $addedBefore,
            'addedChange' => $addedBefore > 0 ? (int) round(($added - $addedBefore) / $addedBefore * 100) : null,
            'validated' => \count($finalValidations),
            'rejected' => \count($rejections),
            'stepsValidated' => \count($stepValidations),
            'archived' => $this->count($this->visibleDocuments()->andWhere('d.archivedAt >= :s AND d.archivedAt < :e'), $start, $end),
            'pendingNow' => $this->count($this->visibleDocuments()->andWhere('d.status = :st AND d.archived = false')->setParameter('st', DocumentStatusEnum::IN_CIRCUIT->value)),
            'byType' => $this->byType($start, $end),
            'byDepartment' => $this->byDepartment($start, $end),
            'flows' => $this->flows($start, $end),
            'keywords' => $this->topKeywords($start, $end),
            'evolution' => $evolution,
            'evolutionMax' => max(1, ...array_map(static fn (array $e) => max($e['added'], $e['processed']), $evolution ?: [['added' => 0, 'processed' => 0]])),
            'storageAdded' => $this->storageAdded($start, $end),
            'storageTotal' => $this->query->storageStats()['total'],
            'highlights' => $this->highlights($start, $end),
        ];
    }

    /**
     * Données condensées envoyées à l'IA pour la synthèse textuelle.
     * $maxChars limite la taille : au-delà du contexte du modèle (GED_AI_NUM_CTX), Ollama coupe le début
     * du texte (les consignes !) et un petit modèle peut écrire sans fin jusqu'au délai maximal.
     *
     * @param array<string, mixed> $stats
     */
    public function summaryForAi(string $periodLabel, array $stats, int $maxChars = 6000): string
    {
        $lines = [
            'Période : '.$periodLabel,
            sprintf('Documents enregistrés : %d (période précédente : %d)', $stats['added'], $stats['addedBefore']),
            sprintf('Documents entièrement validés : %d ; rejetés : %d ; étapes validées : %d ; archivés : %d', $stats['validated'], $stats['rejected'], $stats['stepsValidated'], $stats['archived']),
            sprintf('Documents actuellement en attente dans un circuit : %d', $stats['pendingNow']),
            'Types : '.implode(', ', array_map(static fn (array $r) => $r['label'].' ('.$r['nb'].')', \array_slice($stats['byType'], 0, 8))),
            'Entités émettrices : '.implode(', ', array_map(static fn (array $r) => $r['name'].' ('.$r['nb'].')', \array_slice($stats['byDepartment'], 0, 6))),
            'Flux principaux : '.implode(', ', array_map(static fn (array $r) => $r['from'].' → '.$r['to'].' ('.$r['nb'].')', \array_slice($stats['flows'], 0, 6))),
            'Mots-clés fréquents : '.implode(', ', array_map(static fn (array $r) => $r['word'].' ('.$r['nb'].')', \array_slice($stats['keywords'], 0, 10))),
            '',
            'Principaux documents de la période :',
        ];
        $text = implode("\n", $lines);

        // Les documents s'ajoutent tant qu'il reste de la place (résumé court pour chacun)
        $highlights = $stats['highlights'];
        $added = 0;
        foreach ($highlights as $h) {
            $summary = trim(preg_replace('/\s+/u', ' ', (string) $h['summary']) ?? '');
            $line = sprintf('- %s « %s » (%s, %s)%s', $h['number'], mb_substr($h['title'], 0, 120), $h['type'], $h['status'], $summary !== '' ? ' : '.mb_substr($summary, 0, 160) : '');
            if (mb_strlen($text) + mb_strlen($line) + 1 > $maxChars) {
                break;
            }
            $text .= "\n".$line;
            ++$added;
        }
        if ($added < \count($highlights)) {
            $text .= sprintf("\n(… et %d autre(s) document(s) non détaillé(s))", \count($highlights) - $added);
        }

        return mb_substr($text, 0, $maxChars);
    }

    // ================================================================ Requêtes

    private function visibleDocuments(): QueryBuilder
    {
        return $this->query->restrictToVisible($this->em->createQueryBuilder()->select('COUNT(d.id)')->from(Document::class, 'd'));
    }

    private function count(QueryBuilder $qb, ?\DateTimeImmutable $start = null, ?\DateTimeImmutable $end = null): int
    {
        if ($start !== null) {
            $qb->setParameter('s', $start)->setParameter('e', $end);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return \DateTimeImmutable[]
     */
    private function createdDates(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('d.createdAt')
            ->from(Document::class, 'd')
            ->where('d.createdAt >= :s AND d.createdAt < :e')
            ->setParameter('s', $start)
            ->setParameter('e', $end))
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => $r['createdAt'], $rows);
    }

    /**
     * @return \DateTimeImmutable[]
     */
    /**
     * @param ValidationActionEnum|ValidationActionEnum[] $actions
     */
    private function actionDates(ValidationActionEnum|array $actions, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $values = array_map(static fn (ValidationActionEnum $a) => $a->value, \is_array($actions) ? $actions : [$actions]);
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('l.createdAt')
            ->from(ValidationLog::class, 'l')
            ->innerJoin('l.document', 'd')
            ->where('l.action IN (:actions) AND l.createdAt >= :s AND l.createdAt < :e')
            ->setParameter('actions', $values)
            ->setParameter('s', $start)
            ->setParameter('e', $end))
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => $r['createdAt'], $rows);
    }

    /**
     * Validations de la DERNIÈRE étape (document entièrement validé).
     *
     * @return \DateTimeImmutable[]
     */
    private function finalValidationDates(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('l.createdAt')
            ->from(ValidationLog::class, 'l')
            ->innerJoin('l.document', 'd')
            ->innerJoin('l.step', 'st')
            ->where('l.action IN (:actions) AND l.createdAt >= :s AND l.createdAt < :e')
            ->andWhere(sprintf('st.stepOrder = (SELECT MAX(lastStep.stepOrder) FROM %s lastStep WHERE lastStep.document = d)', DocumentStep::class))
            ->setParameter('actions', [ValidationActionEnum::VALIDATE->value, ValidationActionEnum::SIGN->value, ValidationActionEnum::EXECUTE->value])
            ->setParameter('s', $start)
            ->setParameter('e', $end))
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => $r['createdAt'], $rows);
    }

    /**
     * @param \DateTimeInterface[] $dates
     */
    private function countBetween(array $dates, \DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $n = 0;
        foreach ($dates as $date) {
            $n += ($date >= $start && $date < $end) ? 1 : 0;
        }

        return $n;
    }

    /**
     * @return list<array{type: string, label: string, nb: int}>
     */
    private function byType(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('d.type AS type', 'd.typeOther AS other', 'COUNT(d.id) AS nb')
            ->from(Document::class, 'd')
            ->where('d.createdAt >= :s AND d.createdAt < :e')
            ->setParameter('s', $start)->setParameter('e', $end)
            ->groupBy('d.type')->addGroupBy('d.typeOther')
            ->orderBy('nb', 'DESC'))
            ->getQuery()->getArrayResult();

        // « Autre » est détaillé par type précisé (« Autre — Note verbale »)
        return array_map(static fn (array $r) => ['type' => (string) $r['type'], 'label' => DocumentTypeEnum::fullLabel($r['type'], $r['other']), 'nb' => (int) $r['nb']], $rows);
    }

    /**
     * @return list<array{id: int, name: string, nb: int}>
     */
    private function byDepartment(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('dep.id AS id', 'dep.name AS name', 'COUNT(d.id) AS nb')
            ->from(Document::class, 'd')
            ->innerJoin('d.department', 'dep')
            ->where('d.createdAt >= :s AND d.createdAt < :e')
            ->setParameter('s', $start)->setParameter('e', $end)
            ->groupBy('dep.id')->addGroupBy('dep.name')
            ->orderBy('nb', 'DESC'))
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'nb' => (int) $r['nb']], $rows);
    }

    /**
     * Flux : entité émettrice du document → entité d'une étape du circuit, pour les documents soumis sur la période.
     *
     * @return list<array{from: string, to: string, nb: int}>
     */
    private function flows(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('src.name AS fromName', 'dst.name AS toName', 'COUNT(s.id) AS nb')
            ->from(DocumentStep::class, 's')
            ->innerJoin('s.document', 'd')
            ->innerJoin('s.department', 'dst')
            ->leftJoin('d.department', 'src')
            ->where('d.createdAt >= :s AND d.createdAt < :e')
            ->andWhere('d.status <> :draft')
            ->setParameter('s', $start)->setParameter('e', $end)
            ->setParameter('draft', DocumentStatusEnum::DRAFT->value)
            ->groupBy('src.name')->addGroupBy('dst.name')
            ->orderBy('nb', 'DESC')
            ->setMaxResults(12))
            ->getQuery()->getArrayResult();

        return array_map(static fn (array $r) => ['from' => (string) ($r['fromName'] ?? 'Sans entité'), 'to' => (string) $r['toName'], 'nb' => (int) $r['nb']], $rows);
    }

    /**
     * @return list<array{word: string, nb: int}>
     */
    private function topKeywords(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $rows = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('d.keywords')
            ->from(Document::class, 'd')
            ->where('d.createdAt >= :s AND d.createdAt < :e AND d.keywords IS NOT NULL')
            ->setParameter('s', $start)->setParameter('e', $end))
            ->getQuery()->getArrayResult();

        $counts = [];
        $labels = [];
        foreach ($rows as $row) {
            foreach (preg_split('/[,;]+/u', (string) $row['keywords']) ?: [] as $word) {
                $word = trim($word);
                if ($word === '') {
                    continue;
                }
                $key = mb_strtolower($word);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                $labels[$key] ??= $word;
            }
        }
        arsort($counts);

        $out = [];
        foreach (\array_slice($counts, 0, 12, true) as $key => $nb) {
            $out[] = ['word' => $labels[$key], 'nb' => $nb];
        }

        return $out;
    }

    private function storageAdded(\DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $total = 0;
        foreach ([[Document::class, null], [DocumentVersion::class, 'document'], [DocumentAttachment::class, 'document']] as [$entity, $join]) {
            $qb = $this->em->createQueryBuilder()->select('COALESCE(SUM(x.fileSize), 0)')->from($entity, 'x')
                ->where('x.createdAt >= :s AND x.createdAt < :e')
                ->setParameter('s', $start)->setParameter('e', $end);
            if ($join === null) {
                $qb = $this->query->restrictToVisible($qb, 'x');
            } else {
                $qb->innerJoin('x.'.$join, 'd');
                $qb = $this->query->restrictToVisible($qb, 'd');
            }
            $total += (int) $qb->getQuery()->getSingleScalarResult();
        }

        return $total;
    }

    /**
     * @return list<array{number: string, title: string, type: string, status: string, summary: string}>
     */
    private function highlights(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        /** @var Document[] $documents */
        $documents = $this->query->restrictToVisible($this->em->createQueryBuilder()
            ->select('d')
            ->from(Document::class, 'd')
            ->where('d.createdAt >= :s AND d.createdAt < :e')
            ->setParameter('s', $start)->setParameter('e', $end)
            ->orderBy('d.createdAt', 'DESC')
            ->setMaxResults(25))
            ->getQuery()->getResult();

        return array_map(static fn (Document $d) => [
            'number' => (string) $d->getNumber(),
            'title' => (string) $d->getTitle(),
            'type' => $d->getTypeLabel(),
            'status' => $d->getStatus()->label(),
            'summary' => (string) ($d->getAiSummary() ?: $d->getSubject() ?: ''),
        ], $documents);
    }
}
