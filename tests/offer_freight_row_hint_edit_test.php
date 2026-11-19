<?php
declare(strict_types=1);
// Nutzerentscheidungen 12.11.2026: Spalte „Hinweis“ einer Angebotsmatrix nachträglich ergänzen.
// Angebotseigener Hinweis (offer_freight_tariff_lines.hint_text, Migration 502) vor Stammzeilen-Hinweis;
// keine Wirkung auf andere Angebote derselben Stammmatrix; Neuimport behält Hinweise je Zeilenbezeichnung,
// außer der Import bringt eine Spalte „Hinweis“ mit; PDF liest nur den Angebotsstand.
require __DIR__.'/support/offer_freight_matrix_bootstrap.php';

use App\Services\FreightMatrixRowHint as Hint;
use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightPdfDataService as PdfData;
use App\Services\OfferFreightRowHint as OfferHint;

function editAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

matrixStorageSeed();
$pdo = $contactPdo;
$GLOBALS['pdfGenerationActor'] = 999;
// Offer 10 / block 120 and offer 11 / block 320 use the same master matrix 50.
orderingAssertSame(4, Matrix::materialize($pdo, 10, 50, 120, 77), 'Materialization offer 10 failed.');
orderingAssertSame(4, Matrix::materialize($pdo, 11, 50, 320, 77), 'Materialization offer 11 failed.');
$snapshotHint = static function(int $offer, int $block, int $row) use ($pdo) {
    $stmt = $pdo->prepare('SELECT r.hint_text FROM offer_freight_matrix_rows r JOIN offer_freight_matrices m ON m.id=r.offer_matrix_id WHERE m.offer_id=:o AND m.block_instance_id=:b AND r.source_price_row_id=:r');
    $stmt->execute([':o'=>$offer, ':b'=>$block, ':r'=>$row]);
    return $stmt->fetchColumn();
};
$groupFor = static function(int $offer, int $block) use ($pdo): array {
    $lines = $pdo->query('SELECT l.*, z.zone_number, z.zone_name FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id WHERE l.offer_id='.$offer.' AND l.block_instance_id='.$block.' ORDER BY l.sort_order')->fetchAll();
    return array_values(PdfData::matrixGroups(PdfData::applyOfferMatrixRowLabels($pdo, $offer, $block, 50, $lines), $block, $pdo))[0];
};

// 1. Without migrations 491/502 the feature is off and saving hints is a no-op.
editAssert(!OfferHint::ready($pdo) && OfferHint::masterSelect($pdo) === '', 'Feature active without migrations.');
orderingAssertSame(0, OfferHint::save($pdo, 10, 120, 50, [701=>'1/4 LKW'], 5), 'Hints written without migration.');
editAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 77) > 0, 'Snapshot without migrations failed.');

// 2. Only migration 491 (current production): unchanged master fallback, still not editable.
$pdo->prepare('ALTER TABLE freight_tariff_price_rows ADD COLUMN hint_text VARCHAR(500) NULL')->execute();
$pdo->prepare('ALTER TABLE offer_freight_matrix_rows ADD COLUMN hint_text VARCHAR(500) NULL')->execute();
App\Core\DatabaseSchema::forget($pdo);
editAssert(Hint::ready($pdo) && !OfferHint::ready($pdo), 'Migration 502 state wrongly detected.');
$pdo->exec("UPDATE freight_tariff_price_rows SET hint_text='Stamm' WHERE id=702");
editAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 77) > 0 && $snapshotHint(10, 120, 702) === 'Stamm', 'Master hint fallback broken before migration 502.');

// 3. Migration 502 (same column as _database/migrations/502_offer_freight_line_row_hints.sql).
$pdo->prepare('ALTER TABLE offer_freight_tariff_lines ADD COLUMN hint_text VARCHAR(500) NULL')->execute();
App\Core\DatabaseSchema::forget($pdo);
editAssert(OfferHint::ready($pdo), 'Migration 502 not detected.');
// Empty rows without any hint stay NULL; a shown master hint becomes the offer's own value on the first save.
orderingAssertSame(1, OfferHint::save($pdo, 10, 120, 50, [701=>'', 702=>'Stamm'], 5), 'Shown master hint not taken over.');
editAssert($pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=10 AND price_row_id=701 AND hint_text IS NOT NULL')->fetchColumn() == 0, 'Empty row got a value.');
$before = matrixStorageState($pdo);
orderingAssertSame(0, OfferHint::save($pdo, 10, 120, 50, [701=>'', 702=>'Stamm'], 5), 'Unchanged hints were written.');
editAssert(matrixStorageState($pdo) === $before, 'Unchanged save modified data.');

// 4. Add a hint in offer 10: own lines only, snapshot and PDF follow; offer 11 and the master stay unchanged.
orderingAssertSame(1, OfferHint::save($pdo, 10, 120, 50, [701=>"  1/4   LKW ", 702=>'Stamm'], 5), 'Hint not saved.');
orderingAssertSame(2, (int)$pdo->query("SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=10 AND block_instance_id=120 AND price_row_id=701 AND hint_text='1/4 LKW' AND updated_by=5")->fetchColumn(), 'Hint not stored on every zone line of the row.');
orderingAssertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=11 AND hint_text IS NOT NULL')->fetchColumn(), 'Hint leaked into another offer.');
editAssert($pdo->query('SELECT hint_text FROM freight_tariff_price_rows WHERE id=701')->fetchColumn() === null, 'Master row was changed.');
editAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 77) > 0 && Matrix::syncSnapshot($pdo, 11, 50, 320, 77) > 0, 'Snapshot sync failed.');
editAssert($snapshotHint(10, 120, 701) === '1/4 LKW' && $snapshotHint(10, 120, 702) === 'Stamm', 'Offer snapshot hints wrong.');
editAssert($snapshotHint(11, 320, 701) === null && $snapshotHint(11, 320, 702) === 'Stamm', 'Other offer snapshot changed.');
$group = $groupFor(10, 120);
editAssert(!empty($group['has_hints']) && $group['rows'][701]['hint'] === '1/4 LKW' && $group['rows'][702]['hint'] === 'Stamm', 'PDF groups miss the offer hint.');
$html = App\Views\OfferFreightPdfRenderer::html(['groups'=>[$group + ['first_column_label'=>'Paletten']], 'block_data'=>[]]);
editAssert(substr_count($html, '>Hinweis</th>') === 1 && str_contains($html, '>1/4 LKW</td>'), 'PDF hint column missing.');
// Main PDF path (rowsForBlock → customerMatrixRows, reads the offer snapshot directly): the hint column is rendered.
$snapshotRows = PdfData::customerMatrixRows($pdo, 10, 120, 50);
editAssert(count($snapshotRows) === 4, 'Snapshot rows for the PDF missing.');
$snapshotGroup = array_values(PdfData::matrixGroups($snapshotRows, 120, $pdo))[0];
editAssert(!empty($snapshotGroup['has_hints']) && $snapshotGroup['rows'][701]['hint'] === '1/4 LKW' && $snapshotGroup['rows'][702]['hint'] === 'Stamm', 'Snapshot PDF path lost the hint: '.json_encode(array_column($snapshotGroup['rows'], 'hint', 'id'), JSON_UNESCAPED_UNICODE));
$snapshotHtml = App\Views\OfferFreightPdfRenderer::html(['groups'=>[$snapshotGroup + ['first_column_label'=>'Paletten']], 'block_data'=>[]]);
editAssert(substr_count($snapshotHtml, '>Hinweis</th>') === 1 && str_contains($snapshotHtml, '>1/4 LKW</td>') && str_contains($snapshotHtml, '>Stamm</td>'), 'Snapshot PDF hint column missing.');
// Row moves/deletes re-sync the snapshot from the lines: the offer hint survives.
Matrix::rebuildLineSort($pdo, 10, 50, 120);
editAssert(Matrix::syncSnapshot($pdo, 10, 50, 120, 78) > 0 && $snapshotHint(10, 120, 701) === '1/4 LKW', 'Re-sync lost the offer hint.');

// 5. byRow (editor display): offer value wins, then master; explicit empty removes the master hint.
$lines = $pdo->query('SELECT l.*, r.hint_text AS master_hint_text FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=10 AND l.block_instance_id=120')->fetchAll();
$byRow = OfferHint::byRow($lines);
ksort($byRow);
editAssert($byRow === [701=>'1/4 LKW', 702=>'Stamm'] && OfferHint::hasAny($byRow), 'byRow wrong.');
orderingAssertSame(1, OfferHint::save($pdo, 10, 120, 50, [701=>'1/4 LKW', 702=>''], 5), 'Clearing the master hint not saved.');
Matrix::syncSnapshot($pdo, 10, 50, 120, 77);
editAssert($snapshotHint(10, 120, 702) === null, 'Cleared hint still in the snapshot.');
orderingAssertSame(1, OfferHint::save($pdo, 10, 120, 50, [701=>''], 5), 'Clearing the offer hint not saved.');
Matrix::syncSnapshot($pdo, 10, 50, 120, 77);
editAssert(empty($groupFor(10, 120)['has_hints']) && empty(array_values(PdfData::matrixGroups(PdfData::customerMatrixRows($pdo, 10, 120, 50), 120, $pdo))[0]['has_hints']), 'PDF column stays without hints.');
// Other offers' or unknown rows in the post are ignored.
orderingAssertSame(0, OfferHint::save($pdo, 10, 120, 50, [711=>'fremd', 999=>'x', 'a'=>'y'], 5), 'Foreign rows written.');

// 6. Server-side validation (markup, length); nothing is written on error.
$before = matrixStorageState($pdo);
foreach (['<b>x</b>', str_repeat('x', 501)] as $invalid) {
    try { OfferHint::save($pdo, 10, 120, 50, [701=>'ok', 702=>$invalid], 5); $thrown = false; }
    catch (DomainException $e) { $thrown = str_starts_with($e->getMessage(), 'Spalte „Hinweis“: '); }
    editAssert($thrown && matrixStorageState($pdo) === $before, 'Invalid hint accepted: '.substr($invalid, 0, 20));
}

// 7. Excel re-import: hints carried over by row label; an import with its own „Hinweis“ column wins.
OfferHint::save($pdo, 10, 120, 50, [701=>'1/4 LKW', 702=>'halber LKW'], 5);
$remembered = OfferHint::rememberForImport($pdo, 10, 120);
editAssert($remembered === ['2 eup'=>'halber LKW', '1 eup'=>'1/4 LKW'], 'Remembered hints wrong: '.json_encode($remembered, JSON_UNESCAPED_UNICODE));
// New tariff set 52 as created by an offer import (same labels, new row ids; one label changed).
freightPdfInsert('freight_tariff_sets', ['id'=>52, 'name'=>'Neuimport', 'country_code'=>'AT', 'is_active'=>1, 'tariff_basis'=>'PAL']);
foreach ([[721, '1 EUP', 10], [722, '3 EUP', 20]] as [$id, $label, $sort]) {
    freightPdfInsert('freight_tariff_price_rows', ['id'=>$id, 'tariff_set_id'=>52, 'pallet_count'=>1, 'row_label'=>$label, 'sort_order'=>$sort]);
}
freightPdfInsert('freight_tariff_zones', ['id'=>821, 'tariff_set_id'=>52, 'zone_number'=>1, 'zone_name'=>'Nord', 'sort_order'=>1]);
foreach ([[921, 721], [922, 722]] as [$id, $row]) {
    freightPdfInsert('freight_tariff_prices', ['id'=>$id, 'tariff_set_id'=>52, 'price_row_id'=>$row, 'zone_id'=>821, 'net_price'=>10, 'currency'=>'EUR']);
}
$pdo->exec('DELETE FROM offer_freight_tariff_lines WHERE offer_id=10 AND block_instance_id=120');
orderingAssertSame(2, Matrix::materialize($pdo, 10, 52, 120, 77, true), 'Re-import materialization failed.');
orderingAssertSame(0, OfferHint::applyAfterImport($pdo, 10, 120, 52, $remembered, ['rows'=>[['hint'=>'aus Import']]]), 'Import with hint column did not win.');
orderingAssertSame(1, OfferHint::applyAfterImport($pdo, 10, 120, 52, $remembered, ['rows'=>[['hint'=>'']]]), 'Hint not carried over.');
editAssert($pdo->query("SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=10 AND price_row_id=721 AND hint_text='1/4 LKW'")->fetchColumn() == 1
    && $pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=10 AND price_row_id=722 AND hint_text IS NOT NULL')->fetchColumn() == 0, 'Carry-over by label wrong.');
orderingAssertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=11 AND hint_text IS NOT NULL')->fetchColumn(), 'Re-import touched another offer.');
echo "Offer row hint edit: off without migration 502, own lines only, master untouched, snapshot/PDF follow, clear, validation, re-import carry-over passed\n";
