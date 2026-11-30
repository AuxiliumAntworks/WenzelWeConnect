<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

final class TenderCategoryExportService
{
    /** @param array|null $tenantScope Mandantenumfang der Auswertung (GM-5, 28.11.2026); null = bisheriger Weg. */
    public static function create(PDO $pdo, array $input, bool $customers, ?array $tenantScope = null): string
    {
        $selection = CommercialStatusAnalysisService::selection('tenders', $input);
        $report = CommercialStatusAnalysisService::report($pdo, 'tenders', $selection, $tenantScope);
        $scope = 'Alle Kunden';
        foreach ($tenantScope['sales_options'] ?? CustomerListService::salesOptions($pdo) as $person) {
            if ((string)$person['id'] === $selection['sales_contact_id']) { $scope = 'Kunden von '.PersonNameService::admin($person); }
        }
        $notes = [
            'Zeitraum: '.$selection['from'].' – '.$selection['to'].' · '.CommercialStatusAnalysisService::configuration('tenders')['dates'][$selection['date_basis']],
            $scope.' · Kategorie: '.($selection['category_code'] === '' ? 'Alle Kategorien' : TenderCategoryService::label($selection['category_code'])),
            'Aktueller Status. Jede Ausschreibung zählt einmal. Erfolgsquote: gewonnen / (gewonnen + verloren).',
        ];
        if ($customers) {
            $rows = [];
            foreach ($report['customers'] as $row) {
                $rows[] = [$row['label'], $row['zip'], $row['city'], $row['total'], ...array_map(static fn(string $key): int => $row['categories'][$key] ?? 0, array_keys($report['categories']))];
            }
            return TabularXlsxExportService::create('Kunden nach Kategorie', 'Ausschreibungen nach Kunde und Kategorie', $notes,
                ['Kunde','PLZ','Ort','Gesamt',...array_column($report['categories'],'label')], [48,14,30,15,...array_fill(0,count($report['categories']),27)], $rows,
                ['Gesamt','','',$report['total'],...array_column($report['categories'],'total')]);
        }
        $rows = [];
        foreach ($report['categories'] as $row) {
            $won = $row['counts']['won'] ?? 0;
            $decided = $won + ($row['counts']['lost'] ?? 0);
            $rows[] = [$row['label'], $row['total'], ...array_map(static fn(string $key): int => $row['counts'][$key] ?? 0, array_keys($report['labels'])), $decided ? number_format(100*$won/$decided,1,',','.').' %' : '–'];
        }
        return TabularXlsxExportService::create('Ausschreibungskategorien', 'Ausschreibungen nach Kategorie', $notes,
            ['Kategorie','Gesamt',...array_values($report['labels']),'Erfolgsquote'], [30,15,...array_fill(0,count($report['labels']),24),20], $rows);
    }
}
