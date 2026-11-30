<?php

namespace App\Service\Doleance;

use App\Enum\StatutDoleance;
use App\Enum\TypeLitige;

/**
 * Filtres de la liste des doléances du back-office.
 *
 * Les valeurs brutes proviennent de la query string : elles sont normalisées
 * ici pour que la couche de requête ne reçoive que des valeurs valides.
 *
 * Le paramètre `status` accepte trois formes :
 * - une valeur de statut seule (`traitee`) ;
 * - une liste séparée par des virgules (`traitee,rejetee`) ;
 * - un regroupement nommé défini dans `STATUS_GROUPS` (`closed`, `in_progress`).
 */
final readonly class DoleanceFilter
{
    private const PERIODS = ['7d', '30d', 'month', '12m'];

    /**
     * Regroupements de statuts utilisés par les KPI du tableau de bord.
     *
     * @var array<string, list<string>>
     */
    private const STATUS_GROUPS = [
        'in_progress' => ['en_cours_etude', 'attente_pieces'],
        'closed' => ['traitee', 'rejetee'],
    ];

    public string $q;

    /**
     * Statut unique, renseigné seulement quand un seul statut est filtré.
     * Sert à sélectionner la bonne option dans le formulaire.
     */
    public ?StatutDoleance $status;

    /**
     * Nom du regroupement sélectionné (`closed`, `in_progress`), sinon null.
     */
    public ?string $statusGroup;

    /**
     * Statuts retenus par le filtre (un seul, plusieurs ou aucun).
     *
     * @var list<StatutDoleance>
     */
    public array $statuses;

    public ?TypeLitige $type;

    /**
     * Vrai quand le filtre « Non qualifié » est sélectionné.
     */
    public bool $unqualified;

    public string $period;

    public string $order;

    public function __construct(
        string $q = '',
        ?string $status = null,
        ?string $type = null,
        string $period = '',
        string $order = 'recent',
    ) {
        $this->q = trim($q);

        [$this->statuses, $this->statusGroup] = $this->parseStatuses($status);
        $this->status = \count($this->statuses) === 1 ? $this->statuses[0] : null;

        $this->unqualified = $type === 'none';
        $this->type = !$this->unqualified && $type !== null ? TypeLitige::tryFrom($type) : null;
        $this->period = 'all' === $period
            ? ''
            : (\in_array($period, self::PERIODS, true) ? $period : '');
        $this->order = $order === 'oldest' ? 'oldest' : 'recent';
    }

    /**
     * Indique si au moins un critère de filtrage (hors tri) est actif.
     */
    public function hasFilters(): bool
    {
        return $this->q !== ''
            || $this->statuses !== []
            || $this->type !== null
            || $this->unqualified
            || $this->period !== '';
    }

    /**
     * @return array{0: list<StatutDoleance>, 1: ?string}
     */
    private function parseStatuses(?string $status): array
    {
        $status = trim((string) $status);

        if ($status === '') {
            return [[], null];
        }

        if (isset(self::STATUS_GROUPS[$status])) {
            $statuses = array_map(static fn (string $value): StatutDoleance => StatutDoleance::from($value), self::STATUS_GROUPS[$status]);

            return [$statuses, $status];
        }

        $statuses = [];
        foreach (explode(',', $status) as $value) {
            $statut = StatutDoleance::tryFrom(trim($value));
            if ($statut !== null && !\in_array($statut, $statuses, true)) {
                $statuses[] = $statut;
            }
        }

        return [$statuses, null];
    }
}
