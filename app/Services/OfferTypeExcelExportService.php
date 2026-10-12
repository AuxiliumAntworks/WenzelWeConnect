<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class OfferTypeExcelExportService
{
    public static function customers(PDO $pdo, array $selection, array $options): string
    {
        $selection = OfferTypeStatisticsService::selection($selection);
        $report = OfferTypeStatisticsService::report($pdo, $selection);
        $rows = (static function() use ($report): iterable {
            foreach ($report['customers'] as $customer) {
                yield [$customer['label'], $customer['zip'], $customer['city'], $customer['total'], ...array_values($customer['categories'])];
            }
        })();
        return TabularXlsxExportService::create('Kunden nach Kategorie', 'Angebote nach Kunde und Kategorie',
            self::notes($selection, $options, 'Jedes Angebot zählt einmal in Gesamt und höchstens einmal je Kategorie. Mehrere Kategorien je Angebot sind möglich.'),
            ['Kunde','PLZ','Ort','Gesamt',...array_values(OfferTypeStatisticsService::CATEGORIES)],
            [48,14,30,15,22,18,18,20,25], $rows,
            ['Gesamt','','',$report['total'],...array_column($report['categories'],'total')]);
    }

    public static function offers(PDO $pdo, array $selection, array $detail, array $options): string
    {
        $selection = OfferTypeStatisticsService::selection($selection);
        $detail = OfferTypeStatisticsService::detailSelection(array_replace($detail, ['page'=>1]));
        $category = OfferTypeStatisticsService::CATEGORIES[$detail['category']];
        $metric = (['total'=>'Alle Status','sent'=>'Versendet'] + OfferTypeStatisticsService::STATUSES)[$detail['metric']];
        $rows = (static function() use ($pdo, $selection, $detail): iterable {
            foreach (OfferTypeStatisticsService::matchingOffers($pdo, $selection + $detail) as $offer) {
                yield [trim((string)$offer['offer_number']) ?: 'Angebot ohne Angebotsnummer',
                    (string)$offer['offer_title'],
                    trim((string)$offer['customer_name']) ?: ((int)$offer['customer_id'] ? 'Kunde #'.(int)$offer['customer_id'] : 'Ohne Kunde'),
                    (string)($offer['customer_zip'] ?? ''), (string)($offer['customer_city'] ?? ''),
                    new DateTimeImmutable(substr((string)$offer['offer_date'], 0, 10), new DateTimeZone('UTC')),
                    $offer['valid_until'] !== null ? new DateTimeImmutable($offer['valid_until'], new DateTimeZone('UTC')) : '',
                    $offer['status_label'],
                    $offer['status_label'] === OfferTypeStatisticsService::STATUSES['rejected'] ? (string)$offer['reason'] : '',
                    trim((string)$offer['creator_name']) ?: '–', implode(', ', $offer['category_labels'])];
            }
        })();
        return TabularXlsxExportService::create('Angebote', $category.' – '.$metric,
            self::notes($selection, $options, 'Alle Treffer der gefilterten Angebotsliste, unabhängig von der angezeigten Seite. Aktueller Angebotsstatus.'),
            ['Angebot','Titel','Kunde','PLZ','Ort','Datum','Gültig bis','Status','Ablehnungsgrund','Sachbearbeiter','Kategorien'],
            [25,45,48,14,30,15,15,24,40,30,35], $rows);
    }

    private static function notes(array $selection, array $options, string $note): array
    {
        $names = [];
        foreach ($options['created_by'] as $person) {
            if (in_array((string)$person['id'], $selection['created_by'], true)) { $names[] = (string)$person['name']; }
        }
        $customer = 'Alle';
        foreach ($options['customer_id'] as $option) {
            if ((string)$option['id'] === $selection['customer_id']) { $customer = (string)$option['name']; break; }
        }
        return [
            'Zeitraum: '.OfferTypeStatisticsService::periodLabel($selection).' · Stand: '.(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('d.m.Y H:i').' (Europe/Vienna)',
            'Sachbearbeiter: '.($names ? implode(', ', $names) : 'Alle').' · Kunde: '.$customer,
            $note,
        ];
    }
}
