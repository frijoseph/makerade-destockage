<?php

namespace App\Support\Spreadsheet;

use App\Support\SalesReport;
use Illuminate\Support\Collection;

/**
 * Excel workbook comparing two periods (A against B): key figures and the main breakdowns.
 * Amounts are written as numbers so they can be summed and charted in Excel.
 */
class ComparisonSpreadsheet
{
    /**
     * @param  list<array{label: string, money: bool, a: float, b: float, change: float|null}>  $metrics
     * @param  array<string, Collection<int, array{name: string, a: float, b: float, change: float|null}>>  $sections  sheet name => merged rows
     * @param  array{0: int, 1: int}  $newCustomers
     * @return string path of a temporary .xlsx file (the caller deletes it)
     */
    public static function build(SalesReport $a, SalesReport $b, array $metrics, array $sections, array $newCustomers): string
    {
        $describe = fn (SalesReport $report): string => $report->label().' ('.$report->from->format('d/m/Y').' → '.$report->to->format('d/m/Y').')';

        $rows = [
            ['Période A', $describe($a), null, null],
            ['Période B', $describe($b), null, null],
        ];

        foreach ($metrics as $metric) {
            $rows[] = [$metric['label'], round($metric['a'], 2), round($metric['b'], 2), $metric['change']];
        }

        $rows[] = ['Nouveaux clients', $newCustomers[0], $newCustomers[1], null];

        $sheets = [
            'Résumé' => [
                'headers' => ['Indicateur', 'Période A', 'Période B', 'Écart A vs B (%)'],
                'widths' => [30, 40, 40, 18],
                'rows' => $rows,
            ],
        ];

        foreach ($sections as $name => $merged) {
            $sheets[$name] = [
                'headers' => ['Élément', 'Période A', 'Période B', 'Écart A vs B (%)'],
                'widths' => [36, 18, 18, 18],
                'rows' => $merged->map(fn (array $row): array => [$row['name'], round($row['a'], 2), round($row['b'], 2), $row['change']])->all(),
            ];
        }

        return XlsxWriter::build($sheets, ProductSpreadsheet::headerColor());
    }
}
