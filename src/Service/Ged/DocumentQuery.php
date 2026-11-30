<?php

namespace App\Service\Ged;

use App\Entity\Department;
use App\Entity\Document;
use App\Entity\DocumentShare;
use App\Entity\DocumentStep;
use App\Entity\Employee;
use App\Entity\User;
use App\Entity\ValidationLog;
use App\Enum\DocumentStatusEnum;
use App\Enum\DocumentTypeEnum;
use App\Enum\MailActionEnum;
use App\Enum\StepStatusEnum;
use App\Enum\ValidationActionEnum;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\HttpFoundation\Request;

/**
 * Toutes les requêtes de lecture de la GED (listes, filtres, compteurs).
 */
final class DocumentQuery
{
    public const PER_PAGE = 20;
    public const FILTER_KEYS = ['q', 'status', 'type', 'department', 'mailAction', 'from', 'to', 'archived'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DocumentWorkflow $workflow,
    ) {
    }

    /**
     * Limite une requête aux documents que l'utilisateur courant a le droit de voir.
     * $alias est l'alias du document dans la requête (d, doc...).
     */
    public function restrictToVisible(QueryBuilder $qb, string $alias = 'd'): QueryBuilder
    {
        if (!$this->workflow->mustFilterLists()) {
            return $qb;
        }

        $user = $this->workflow->user();
        if ($user === null) {
            return $qb->andWhere('1 = 0');
        }

        $department = $this->workflow->userDepartment();
        if ($department === null) {
            return $qb->andWhere($alias.'.author = :visUser')->setParameter('visUser', $user);
        }

        return $qb
            ->andWhere(sprintf(
                '%1$s.author = :visUser OR %1$s.department = :visDep'
                .' OR EXISTS (SELECT visStep.id FROM %2$s visStep WHERE visStep.document = %1$s AND visStep.department = :visDep)'
                .' OR EXISTS (SELECT visShare.id FROM %3$s visShare WHERE visShare.document = %1$s AND visShare.department = :visDep)',
                $alias,
                DocumentStep::class,
                DocumentShare::class
            ))
            ->setParameter('visUser', $user)
            ->setParameter('visDep', $department);
    }

    /**
     * Lit les filtres de la query string (valeurs vides ignorées).
     *
     * @return array<string, string>
     */
    public function filtersFromRequest(Request $request): array
    {
        $filters = [];
        foreach (self::FILTER_KEYS as $key) {
            $value = $request->query->get($key);
            if (\is_scalar($value) && trim((string) $value) !== '') {
                $filters[$key] = trim((string) $value);
            }
        }

        return $filters;
    }

    public function base(): QueryBuilder
    {
        return $this->restrictToVisible($this->em->createQueryBuilder()
            ->select('d', 'dep', 'a')
            ->from(Document::class, 'd')
            ->leftJoin('d.department', 'dep')
            ->leftJoin('d.author', 'a')
            ->orderBy('d.createdAt', 'DESC')
            ->addOrderBy('d.id', 'DESC'));
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function applyFilters(QueryBuilder $qb, array $filters): QueryBuilder
    {
        if (!empty($filters['q'])) {
            $qb->andWhere('d.title LIKE :q OR d.number LIKE :q OR d.reference LIKE :q OR d.subject LIKE :q OR d.keywords LIKE :q OR d.description LIKE :q OR d.typeOther LIKE :q OR d.ocrContent LIKE :q')
                ->setParameter('q', '%'.$filters['q'].'%');
        }

        if (!empty($filters['status']) && ($status = DocumentStatusEnum::tryFrom((string) $filters['status']))) {
            $qb->andWhere('d.status = :status')->setParameter('status', $status->value);
        }

        if (!empty($filters['type'])) {
            $qb->andWhere('d.type = :type')->setParameter('type', (string) $filters['type']);
        }

        if (!empty($filters['department'])) {
            $qb->andWhere('d.department = :department')->setParameter('department', (int) $filters['department']);
        }

        if (!empty($filters['mailAction']) && ($action = MailActionEnum::tryFrom((string) $filters['mailAction']))) {
            $qb->andWhere('d.mailAction = :mailAction')->setParameter('mailAction', $action->value);
        }

        if (!empty($filters['from']) && ($from = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $filters['from']))) {
            $qb->andWhere('d.createdAt >= :from')->setParameter('from', $from);
        }

        if (!empty($filters['to']) && ($to = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $filters['to']))) {
            $qb->andWhere('d.createdAt < :to')->setParameter('to', $to->modify('+1 day'));
        }

        // Par défaut, les documents archivés sont masqués.
        $archived = (string) ($filters['archived'] ?? '0');
        if ($archived === '0') {
            $qb->andWhere('d.archived = false');
        } elseif ($archived === '1') {
            $qb->andWhere('d.archived = true');
        }

        if (!empty($filters['author'])) {
            $qb->andWhere('d.author = :author')->setParameter('author', $filters['author']);
        }

        return $qb;
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array{items: iterable<Document>, total: int, page: int, pages: int}
     */
    public function search(array $filters, int $page = 1): array
    {
        return $this->paginate($this->applyFilters($this->base(), $filters), $page);
    }

    /**
     * @return array{items: iterable<Document>, total: int, page: int, pages: int}
     */
    public function paginate(QueryBuilder $qb, int $page = 1): array
    {
        $page = max(1, $page);
        $qb->setFirstResult(($page - 1) * self::PER_PAGE)->setMaxResults(self::PER_PAGE);

        $paginator = new Paginator($qb->getQuery(), true);
        $total = \count($paginator);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        return ['items' => $paginator, 'total' => $total, 'page' => min($page, $pages), 'pages' => $pages];
    }

    /**
     * Documents en circuit dont l'étape en cours est attribuée au département donné
     * (ou à n'importe quel département si $all = true, pour les administrateurs).
     */
    public function pendingQb(?Department $department, bool $all, ?MailActionEnum $mailAction = null): QueryBuilder
    {
        $qb = $this->base()
            ->innerJoin('d.steps', 's', 'WITH', 's.stepOrder = d.stepIndex + 1 AND s.status = :pending')
            ->setParameter('pending', StepStatusEnum::PENDING->value)
            ->andWhere('d.status = :inCircuit')
            ->setParameter('inCircuit', DocumentStatusEnum::IN_CIRCUIT->value)
            ->andWhere('d.archived = false');

        if (!$all) {
            if ($department === null) {
                $qb->andWhere('1 = 0');
            } else {
                $qb->andWhere('s.department = :userDepartment')->setParameter('userDepartment', $department);
            }
        }

        if ($mailAction !== null) {
            $qb->andWhere('d.mailAction = :mailAction')->setParameter('mailAction', $mailAction->value);
        }

        return $qb;
    }

    /**
     * Interface « Partages » : une ligne par document, avec ses partages.
     *
     *  - 'by'   : documents que J'AI partagés (j'en suis l'auteur ou c'est moi qui ai partagé) ;
     *  - 'with' : documents partagés AVEC MON DÉPARTEMENT.
     *
     * @return array{items: list<array{document: Document, shares: DocumentShare[], lastAt: \DateTimeImmutable}>, total: int, page: int, pages: int}
     */
    public function shareRows(string $mode, ?User $user, ?Department $department, ?string $q, int $page = 1): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('s', 'd', 'dep', 'a', 'sharer')
            ->from(DocumentShare::class, 's')
            ->innerJoin('s.document', 'd')
            ->innerJoin('s.department', 'dep')
            ->leftJoin('d.author', 'a')
            ->leftJoin('s.sharedBy', 'sharer')
            ->orderBy('s.createdAt', 'DESC')
            ->addOrderBy('s.id', 'DESC');

        if ($mode === 'by') {
            if ($user === null) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
            }
            $qb->andWhere('s.sharedBy = :me OR d.author = :me')->setParameter('me', $user);
        } else {
            if ($department === null) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
            }
            $qb->andWhere('s.department = :myDep')->setParameter('myDep', $department);
        }

        $q = trim((string) $q);
        if ($q !== '') {
            // Le filtre porte sur le document : tous ses partages restent affichés (pas seulement le département cherché)
            $qb->andWhere(sprintf(
                'd.title LIKE :q OR d.number LIKE :q OR d.reference LIKE :q OR d.subject LIKE :q OR d.keywords LIKE :q'
                .' OR EXISTS (SELECT qs.id FROM %s qs INNER JOIN qs.department qdep WHERE qs.document = d AND (qdep.name LIKE :q OR qdep.abbreviation LIKE :q))',
                DocumentShare::class
            ))
                ->setParameter('q', '%'.addcslashes($q, '%_').'%');
        }

        /** @var DocumentShare[] $shares */
        $shares = $qb->getQuery()->getResult();

        // Regroupement par document (le plus récemment partagé en premier)
        $rows = [];
        foreach ($shares as $share) {
            $id = (int) $share->getDocument()?->getId();
            $rows[$id] ??= ['document' => $share->getDocument(), 'shares' => [], 'lastAt' => $share->getCreatedAt()];
            $rows[$id]['shares'][] = $share;
        }
        $rows = array_values($rows);

        $total = \count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);

        $items = \array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        return ['items' => $this->withSharedComments($items), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Ajoute à chaque ligne les commentaires laissés sur le document par les agents
     * des départements avec qui il est partagé (du plus récent au plus ancien).
     *
     * @param list<array{document: Document, shares: DocumentShare[], lastAt: \DateTimeImmutable}> $rows
     *
     * @return list<array{document: Document, shares: DocumentShare[], lastAt: \DateTimeImmutable, comments: ValidationLog[]}>
     */
    private function withSharedComments(array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        /** @var ValidationLog[] $logs */
        $logs = $this->em->createQueryBuilder()
            ->select('l', 'v')
            ->from(ValidationLog::class, 'l')
            ->leftJoin('l.validator', 'v')
            ->where('l.action = :comment')
            ->andWhere('l.document IN (:docs)')
            ->setParameter('comment', ValidationActionEnum::COMMENT->value)
            ->setParameter('docs', array_map(static fn (array $r) => $r['document'], $rows))
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult();

        foreach ($rows as $i => $row) {
            $sharedDepartments = [];
            foreach ($row['shares'] as $share) {
                $sharedDepartments[(int) $share->getDepartment()?->getId()] = true;
            }

            $rows[$i]['comments'] = array_values(array_filter($logs, static function (ValidationLog $log) use ($row, $sharedDepartments): bool {
                $author = $log->getValidator();

                return $log->getDocument()?->getId() === $row['document']->getId()
                    && $author instanceof Employee
                    && isset($sharedDepartments[(int) $author->getDepartment()?->getId()]);
            }));
        }

        return $rows;
    }

    public function countPending(?Department $department, bool $all, ?MailActionEnum $mailAction = null): int
    {
        return $this->paginate($this->pendingQb($department, $all, $mailAction), 1)['total'];
    }

    /**
     * @return array<string, int> statut => nombre (hors archives)
     */
    public function statusCounts(): array
    {
        $counts = [];
        foreach (DocumentStatusEnum::cases() as $status) {
            $counts[$status->value] = (int) $this->restrictToVisible($this->em->createQueryBuilder()
                ->select('COUNT(d.id)')
                ->from(Document::class, 'd')
                ->where('d.status = :status')
                ->andWhere('d.archived = false')
                ->setParameter('status', $status->value))
                ->getQuery()
                ->getSingleScalarResult();
        }

        return $counts;
    }

    /**
     * Espace utilisé par les fichiers visibles (fichier actuel, anciennes versions, annexes).
     *
     * @return array{documents: int, versions: int, attachments: int, total: int}
     */
    public function storageStats(): array
    {
        $sum = function (string $entity, string $field, ?string $join): int {
            $qb = $this->em->createQueryBuilder()->select(sprintf('COALESCE(SUM(x.%s), 0)', $field))->from($entity, 'x');
            if ($join === null) {
                $qb = $this->restrictToVisible($qb, 'x');
            } else {
                $qb->innerJoin('x.'.$join, 'd');
                $qb = $this->restrictToVisible($qb, 'd');
            }

            return (int) $qb->getQuery()->getSingleScalarResult();
        };

        $documents = $sum(Document::class, 'fileSize', null);
        $versions = $sum(\App\Entity\DocumentVersion::class, 'fileSize', 'document');
        $attachments = $sum(\App\Entity\DocumentAttachment::class, 'fileSize', 'document');

        return ['documents' => $documents, 'versions' => $versions, 'attachments' => $attachments, 'total' => $documents + $versions + $attachments];
    }

    public function archivedCount(): int
    {
        return (int) $this->restrictToVisible($this->em->createQueryBuilder()
            ->select('COUNT(d.id)')
            ->from(Document::class, 'd')
            ->where('d.archived = true'))
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function totalCount(): int
    {
        return (int) $this->restrictToVisible($this->em->createQueryBuilder()
            ->select('COUNT(d.id)')
            ->from(Document::class, 'd'))
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Types déjà précisés sous « Autre », du plus utilisé au moins utilisé (tous les documents :
     * seul le nom du type est montré, jamais le document d'où il vient).
     *
     * @return list<string>
     */
    public function typeOtherSuggestions(int $limit = 15): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('d.typeOther AS label', 'COUNT(d.id) AS nb')
            ->from(Document::class, 'd')
            ->where('d.type = :other')
            ->andWhere('d.typeOther IS NOT NULL')
            ->setParameter('other', DocumentTypeEnum::OTHER->value)
            ->groupBy('d.typeOther')
            ->orderBy('nb', 'DESC')
            ->addOrderBy('d.typeOther', 'ASC')
            ->setMaxResults($limit * 3)
            ->getQuery()
            ->getArrayResult();

        // Regroupe les variantes de casse (« note verbale » / « Note verbale »)
        $seen = [];
        $labels = [];
        foreach ($rows as $row) {
            $label = trim((string) $row['label']);
            $key = mb_strtolower($label);
            if ($label === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $labels[] = $label;
        }

        return \array_slice($labels, 0, $limit);
    }

    /**
     * Reprend l'orthographe d'un type « Autre » déjà utilisé (« note verbale » → « Note verbale »),
     * sinon le texte saisi, espaces nettoyés et première lettre en majuscule.
     */
    public function canonicalTypeOther(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        $existing = $this->em->createQueryBuilder()
            ->select('d.typeOther')
            ->from(Document::class, 'd')
            ->where('LOWER(d.typeOther) = :v')
            ->setParameter('v', mb_strtolower($value))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (\is_array($existing) && !empty($existing['typeOther'])) {
            return (string) $existing['typeOther'];
        }

        return mb_strtoupper(mb_substr($value, 0, 1)).mb_substr($value, 1);
    }

    /**
     * @return array<int, array{type: string, nb: int}>
     */
    public function countByType(): array
    {
        $rows = $this->restrictToVisible($this->em->createQueryBuilder()
            ->select('d.type AS type', 'COUNT(d.id) AS nb')
            ->from(Document::class, 'd')
            ->groupBy('d.type')
            ->orderBy('nb', 'DESC'))
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => ['type' => (string) $r['type'], 'nb' => (int) $r['nb']], $rows);
    }

    /**
     * @return array<int, array{id: int, name: string, nb: int}>
     */
    public function countByDepartment(): array
    {
        $rows = $this->restrictToVisible($this->em->createQueryBuilder()
            ->select('dep.id AS id', 'dep.name AS name', 'COUNT(d.id) AS nb')
            ->from(Document::class, 'd')
            ->innerJoin('d.department', 'dep')
            ->groupBy('dep.id')
            ->addGroupBy('dep.name')
            ->orderBy('dep.name', 'ASC'))
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'nb' => (int) $r['nb']], $rows);
    }

    /**
     * @return Document[]
     */
    public function recent(int $limit = 8): array
    {
        return $this->base()->setMaxResults($limit)->getQuery()->getResult();
    }

    /**
     * @return ValidationLog[]
     */
    public function logsFor(Document $document): array
    {
        return $this->em->createQueryBuilder()
            ->select('l', 'v', 's', 'sd')
            ->from(ValidationLog::class, 'l')
            ->leftJoin('l.validator', 'v')
            ->leftJoin('l.step', 's')
            ->leftJoin('s.department', 'sd')
            ->where('l.document = :document')
            ->setParameter('document', $document)
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return ValidationLog[]
     */
    public function recentLogs(int $limit = 100): array
    {
        return $this->restrictToVisible($this->em->createQueryBuilder()
            ->select('l', 'v', 'doc')
            ->from(ValidationLog::class, 'l')
            ->leftJoin('l.validator', 'v')
            ->innerJoin('l.document', 'doc')
            ->orderBy('l.createdAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit), 'doc')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Department[]
     */
    public function departments(): array
    {
        return $this->em->getRepository(Department::class)->findBy([], ['name' => 'ASC']);
    }
}
