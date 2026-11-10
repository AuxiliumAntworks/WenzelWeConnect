<?php
declare(strict_types=1);
// Nutzerauftrag 09.11.2026: optionale Spalte „Hinweis“ je Preiszeile (eigenes Feld hint_text,
// nicht „Info“): Import in allen Formaten mit „Zone N“-Kopf und im allgemeinen Parser,
// Angebotsstand (Snapshot), Angebots-PDF als letzte Spalte nur wenn Hinweise vorhanden.
require __DIR__.'/support/offer_freight_matrix_bootstrap.php';

use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixParser as Parser;
use App\Services\FreightMatrixRowHint as Hint;
use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightPdfDataService as PdfData;

function hintAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

// 1. Parser: every zone-header format and the generic parser read the hint column.
$cases = [
    'pallet tier' => ["\tZone 1\tHinweis\n\tÖsterreich\t\nbis 12 Pal.\t€ 721,00\t1/4 LKW\nbis 24 Pal.\t€ 1.081,50\t1/2 LKW\nbis 48 Pal.\t€ 1.802,50\tKomplett LKW", 'VP', ['1/4 LKW', '1/2 LKW', 'Komplett LKW']],
    'parcel' => ["\tZone 1\tZone 2\tHinweis\n\t80xx\t90xx\t\nbis 5 kg\t5,00 €\t6,00 €\tklein\nbis 10 kg\t7,00 €\t8,00 €\t", 'PP', ['klein', '']],
    'weight' => ["\tZone 1\tZone 2\tHinweis\n\t80-85\t90\nbis 100 kg\t50,00\t60,00\tStückgut\nbis 200 kg\t70,00\t80,00\t", 'GW', ['Stückgut', '']],
    'ewp' => ["PLZ\tZONE 1\tZONE 2\tHinweis\n\tGraz\tWien\t\nEWP - 100kg\t24,78 €\t33,10 €\tleicht", 'FP', ['leicht']],
    'single price' => ["\tZone 1\tZone 2\tHinweis\n\tPLZ 10-19\tPLZ 20-29\t\n1 HP\t€ 25,00\t€ 30,00\tje Halbpalette", null, ['je Halbpalette']],
    'generic' => ["AT\tZone 1\tZone 2\tHinweis\n1\t10,00\t20,00\teine\n2\t15,00\t25,00\tzwei", null, ['eine', 'zwei']],
    'europallet' => ["Paletten Tarif AT, max. 1000 kg\nPreise pro Europalette\t\tZone 1\tZone 2\tHinweis\n\t\tPLZ 10-19\tPLZ 20-29\n1\tPal.\t€ 41,06\t€ 50,00\teins\n2\tPal.\t€ 60,00\t€ 70,00\t", null, ['eins', '']],
    'selected LDM' => ["Titel\nLDM\tZone 1\tZone 2\tHinweis\n\tPLZ 10-19\tPLZ 20-29\t\n1\t10,00\t20,00\tLDM-Hinweis", 'VP', ['LDM-Hinweis']],
];
foreach ($cases as $name => [$input, $basis, $hints]) {
    $r = $basis === null ? Parser::validate($input) : Selection::validate($input, $basis);
    hintAssert($r['ok'], $name.': '.implode('; ', $r['errors']));
    hintAssert(array_column($r['rows'], 'hint') === $hints, $name.': hints differ '.json_encode(array_column($r['rows'], 'hint'), JSON_UNESCAPED_UNICODE));
    hintAssert(Hint::hasHints($r), $name.': hasHints.');
}
// Prices and pallet tier info stay unchanged by the hint column.
$tier = Selection::validate($cases['pallet tier'][0], 'VP');
hintAssert(array_column($tier['rows'], 'label') === ['bis 12 Pal.', 'bis 24 Pal.', 'bis 48 Pal.'] && $tier['rows'][2]['prices'] === [1=>1802.5] && $tier['rows'][0]['info'] === 'Pauschalpreis bis zur angegebenen Menge', 'Pallet tier rows changed.');
// Generic parser: „Info“/„Bemerkung“ stay „Info“, only „Hinweis“ becomes the hint.
$info = Parser::validate("Land\tAT\nPaletten\tZone 1\tInfo\n1\t10,00\tinterne Info");
hintAssert($info['ok'] && $info['rows'][0]['info'] === 'interne Info' && $info['rows'][0]['hint'] === '' && !Hint::hasHints($info), 'Info column became a hint.');
$both = Parser::validate("Land\tAT\nPaletten\tZone 1\tBemerkung\tHinweis\n1\t10,00\tintern\t1/4 LKW");
hintAssert($both['ok'] && $both['rows'][0]['info'] === 'intern' && $both['rows'][0]['hint'] === '1/4 LKW', 'Info and hint not separated.');
// Without a hint column nothing changes.
hintAssert(!Hint::hasHints(Selection::validate("\tZone 1\n\tÖsterreich\nbis 12 Pal.\t€ 721,00", 'VP')), 'Hint invented.');
foreach ([
    "\tZone 1\tZone 2\tHinweis\tZone 3\n\tA\tB\t\tC\nbis 12 Pal.\t1\t2\tx\t3",           // column after hint
    "\tZone 1\tHinweis\tZone 2\n\tA\t\tB\nbis 12 Pal.\t1\tx\t2",                         // hint between zones
    "\tZone 1\tHinweis\n\tÖsterreich\tzu früh\nbis 12 Pal.\t€ 721,00\t1/4 LKW",           // hint in zone label row
    "\tZone 1\tHinweis\n\tÖsterreich\t\nbis 12 Pal.\t€ 721,00\t<b>x</b>",                // markup
    "\tZone 1\tHinweis\n\tÖsterreich\t\nbis 12 Pal.\t€ 721,00\t".str_repeat('x', 501), // too long
    "\tZone 1\tHinweis\n\t80xx\t\nbis 5 kg\t5,00 €\tx\textra",                           // value right of hint
] as $invalid) {
    $r = str_contains($invalid, 'kg') ? Selection::validate($invalid, 'PP') : Selection::validate($invalid, 'VP');
    hintAssert(!$r['ok'], 'Invalid hint layout accepted: '.json_encode($invalid, JSON_UNESCAPED_UNICODE));
}

// 2. Chain: master row → offer snapshot → PDF groups → rendered PDF table.
matrixStorageSeed();
$pdo = $contactPdo;
$GLOBALS['pdfGenerationActor'] = 999;
orderingAssertSame(4, Matrix::materialize($pdo, 10, 50, 120, 77), 'Materialization failed.');
$groupsFor = static function() use ($pdo): array {
    $lines = $pdo->query('SELECT l.*, z.zone_number, z.zone_name FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id=10 AND l.block_instance_id=120 ORDER BY l.sort_order')->fetchAll();
    return PdfData::matrixGroups(PdfData::applyOfferMatrixRowLabels($pdo, 10, 120, 50, $lines), 120, $pdo);
};
$render = static function(array $group): string {
    $group['first_column_label'] = 'Paletten';
    return App\Views\OfferFreightPdfRenderer::html(['groups'=>[$group], 'block_data'=>[]]);
};
// Before migration 491: snapshot and PDF work unchanged, no hint column.
hintAssert(!Hint::ready($pdo) && !Hint::snapshotReady($pdo), 'Test schema unexpectedly has hint columns.');
hintAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 77) > 0, 'Snapshot without migration failed.');
$group = array_values($groupsFor())[0];
$withoutMigration = $render($group);
hintAssert(empty($group['has_hints']) && !str_contains($withoutMigration, '>Hinweis<') && !str_contains($withoutMigration, 'Hinweis Größe'), 'PDF changed without hints or showed Info.');
// Migration 491 (same columns as _database/migrations/491_freight_matrix_row_hints.sql).
// The SQLite test connection ignores ALTER via exec(); prepare() passes the DDL through.
$pdo->prepare('ALTER TABLE freight_tariff_price_rows ADD COLUMN hint_text VARCHAR(500) NULL')->execute();
$pdo->prepare('ALTER TABLE offer_freight_matrix_rows ADD COLUMN hint_text VARCHAR(500) NULL')->execute();
App\Core\DatabaseSchema::forget($pdo);
hintAssert(Hint::ready($pdo) && Hint::snapshotReady($pdo), 'Hint columns not detected.');
hintAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 77) > 0, 'Snapshot after migration without hints failed.');
hintAssert($render(array_values($groupsFor())[0]) === $withoutMigration, 'PDF changed after migration without hints.');
$pdo->exec("UPDATE freight_tariff_price_rows SET hint_text='1/4 LKW' WHERE id=701");
// Not yet in the offer snapshot: the PDF must not read hints live from the master matrix.
hintAssert(empty(array_values($groupsFor())[0]['has_hints']), 'PDF read a live master hint.');
hintAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 78) > 0, 'Snapshot with hints failed.');
orderingAssertSame('1/4 LKW', $pdo->query('SELECT hint_text FROM offer_freight_matrix_rows WHERE source_price_row_id=701 AND offer_matrix_id=(SELECT id FROM offer_freight_matrices WHERE offer_id=10 AND block_instance_id=120)')->fetchColumn(), 'Hint not copied into the offer snapshot.');
$group = array_values($groupsFor())[0];
hintAssert(!empty($group['has_hints']) && $group['rows'][701]['hint'] === '1/4 LKW' && $group['rows'][702]['hint'] === '', 'PDF groups lost the hint.');
$html = $render($group);
hintAssert(substr_count($html, '>Hinweis</th>') === 1 && str_contains($html, '>1/4 LKW</td>') && !str_contains($html, 'Hinweis Größe'), 'PDF hint column missing or Info shown.');
// Hint column is the last column: after both zone headers.
hintAssert(strpos($html, '>Hinweis</th>') > strpos($html, 'Zone Süd') && strpos($html, '>Hinweis</th>') > strpos($html, 'Zone Nord'), 'Hint column is not right of the prices.');
// A later master change does not alter the saved offer until it is synchronized again.
$pdo->exec("UPDATE freight_tariff_price_rows SET hint_text='geändert' WHERE id=701");
hintAssert(array_values($groupsFor())[0]['rows'][701]['hint'] === '1/4 LKW', 'Saved offer hint changed live.');
// Other offers/blocks without hints stay unchanged.
$other = $pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_rows WHERE hint_text IS NOT NULL')->fetchColumn();
orderingAssertSame(1, (int)$other, 'Hints leaked into other snapshots.');
echo "Row hint: 8 import formats, invalid layouts, snapshot copy, PDF last column only with hints, no live master read, Info stays internal passed\n";
