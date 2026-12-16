<?php

namespace App\Support\Spreadsheet;

use App\Support\SalesInsights;
use App\Support\SalesReport;
use Illuminate\Support\Collection;

/**
 * Excel workbook of a sales report: summary, sales over time, breakdowns, top products, analysis.
 * Amounts are written as numbers so they can be summed and charted in Excel.
 */
class ReportSpreadsheet
{
    /**
     * @return string path of a temporary .xlsx file (the caller deletes it)
     */
    public static function build(SalesReport $report, string $group): string
    {
        $totals = $report->totals();
        $operations = $report->operations();
        $timeline = $report->timeline($group);

        $sheets = [
            'Résumé' => [
                'headers' => ['Indicateur', 'Valeur', 'Évolution vs période précédente (%)'],
                'widths' => [38, 20, 36],
                'rows' => [
                    ['Période', $report->label().' ('.$report->from->format('d/m/Y').' → '.$report->to->format('d/m/Y').')', null],
                    ['Chiffre d’affaires', round($totals['revenue'], 2), $totals['revenue_change']],
                    ['Commandes confirmées', $totals['orders'], $totals['orders_change']],
                    ['Panier moyen', round($totals['average_basket'], 2), $totals['average_basket_change']],
                    ['Articles vendus', $totals['units'], null],
                    ['Nouveaux clients', $report->newCustomers(), null],
                    ['Commandes reçues', $operations['received'], null],
                    ['Commandes en attente', $operations['pending'], null],
                    ['Montant en attente', round($operations['pending_amount'], 2), null],
                    ['Commandes annulées', $operations['cancelled'], null],
                    ['Taux d’annulation (%)', $operations['cancel_rate'], null],
                    ['Montant encaissé (payées)', round($operations['collected'], 2), null],
                    ['Livrées mais non payées', $operations['unpaid_delivered'], null],
                ],
            ],
            self::title($group) => [
                'headers' => ['Période', 'Commandes', 'Articles', 'Panier moyen', 'Chiffre d’affaires'],
                'widths' => [24, 14, 12, 18, 20],
                'rows' => $timeline->map(fn (array $row): array => [$row['label'], $row['orders'], $row['units'], round($row['average'], 2), round($row['revenue'], 2)])->all(),
            ],
            'Catégories' => self::shares('Catégorie', $report->revenueByCategory()),
            'Marques' => self::shares('Marque', $report->revenueByBrand(50)),
            'Paiements' => self::shares('Moyen de paiement', $report->breakdown('payment_method', 50)),
            'Canaux' => self::shares('Canal', $report->breakdown('channel', 50)),
            'Villes' => self::shares('Ville', $report->breakdown('shipping_city', 50)),
            'Produits' => [
                'headers' => ['Rang', 'Produit', 'Format', 'Quantité vendue', 'Chiffre d’affaires'],
                'widths' => [8, 40, 18, 18, 20],
                'rows' => $report->topProducts(50)->map(fn (array $row, int $i): array => [$i + 1, $row['name'], $row['variant'], $row['units'], round($row['revenue'], 2)])->all(),
            ],
            'Analyse' => [
                'headers' => ['Constat', 'Détail'],
                'widths' => [46, 90],
                'rows' => (new SalesInsights($report))->all()->map(fn (array $insight): array => [$insight['title'], $insight['text']])->all(),
            ],
        ];

        return XlsxWriter::build($sheets, ProductSpreadsheet::headerColor());
    }

    private static function title(string $group): string
    {
        return ['day' => 'Ventes par jour', 'week' => 'Ventes par semaine', 'month' => 'Ventes par mois'][$group] ?? 'Ventes';
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{headers: list<string>, rows: list<list<scalar|null>>, widths: list<int>}
     */
    private static function shares(string $label, Collection $rows): array
    {
        return [
            'headers' => [$label, 'Chiffre d’affaires', 'Part (%)'],
            'widths' => [34, 20, 12],
            'rows' => $rows->map(fn (array $row): array => [$row['name'], round($row['value'], 2), $row['share']])->all(),
        ];
    }
}
