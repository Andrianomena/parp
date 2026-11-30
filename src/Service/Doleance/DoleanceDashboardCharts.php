<?php

namespace App\Service\Doleance;

use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

/**
 * Construit les graphiques Chart.js du tableau de bord doléance.
 *
 * Les données proviennent de DoleanceStatistics : ce service ne fait que les
 * mettre en forme pour Chart.js, afin de garder le contrôleur mince.
 */
final readonly class DoleanceDashboardCharts
{
    private const BRAND_RED = '#dd042b';
    private const BRAND_GREEN = '#067443';

    public function __construct(private ChartBuilderInterface $builder)
    {
    }

    /**
     * @param array<string, mixed> $stats
     *
     * @return array{status: Chart, type: Chart, evolution: Chart}
     */
    public function build(array $stats): array
    {
        return [
            'status' => $this->statusChart($stats['byStatus']), // Affichage en forme de donut
            'type' => $this->typeChart($stats['byType']), // Affichage en forme de bar plot
            'evolution' => $this->evolutionChart($stats['evolution']), // Affichage en forme de courbe
        ];
    }

    /**
     * @param list<array{label: string, value: int, color: string}> $rows
     */
    private function statusChart(array $rows): Chart
    {
        $chart = $this->builder->createChart(Chart::TYPE_DOUGHNUT);
        $chart->setData([
            'labels' => array_column($rows, 'label'),
            'datasets' => [[
                'label' => 'Dossiers',
                'data' => array_column($rows, 'value'),
                'backgroundColor' => array_column($rows, 'color'),
                'borderColor' => '#ffffff',
                'borderWidth' => 2,
            ]],
        ]);
        $chart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'cutout' => '62%',
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                    'labels' => ['usePointStyle' => true, 'boxWidth' => 8],
                ],
            ],
        ]);

        return $chart;
    }

    /**
     * @param list<array{label: string, value: int}> $rows
     */
    private function typeChart(array $rows): Chart
    {
        $chart = $this->builder->createChart(Chart::TYPE_BAR);
        $chart->setData([
            'labels' => array_column($rows, 'label'),
            'datasets' => [[
                'label' => 'Dossiers',
                'data' => array_column($rows, 'value'),
                'backgroundColor' => self::BRAND_GREEN,
                'borderRadius' => 4,
                'maxBarThickness' => 38,
            ]],
        ]);
        $chart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                ],
                'x' => [
                    'ticks' => ['autoSkip' => false],
                ],
            ],
        ]);

        return $chart;
    }

    /**
     * @param list<array{label: string, value: int}> $rows
     */
    private function evolutionChart(array $rows): Chart
    {
        $chart = $this->builder->createChart(Chart::TYPE_LINE);
        $chart->setData([
            'labels' => array_column($rows, 'label'),
            'datasets' => [[
                'label' => 'Dossiers déposés',
                'data' => array_column($rows, 'value'),
                'borderColor' => self::BRAND_RED,
                'backgroundColor' => 'rgba(221, 4, 43, 0.12)',
                'fill' => true,
                'tension' => 0.3,
                'pointRadius' => 3,
                'pointBackgroundColor' => self::BRAND_RED,
            ]],
        ]);
        $chart->setOptions([
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => ['precision' => 0],
                ],
                'x' => [
                    'ticks' => ['autoSkip' => true, 'maxTicksLimit' => 12],
                ],
            ],
        ]);

        return $chart;
    }
}
