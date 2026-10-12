<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_sector_bootstrap.php';
use App\Services\OfferBlockSectorService as S;
use App\Services\OfferServiceCatalogService as Services;

$pdo = new SectorTestPdo();
sectorSame(['basis','general','road','rail','sea','air','warehouse'], array_column(S::options($pdo),'code'), 'Missing catalog fallback.');
sectorSame('Flug', S::name($pdo, 'air'), 'Historical fallback name.');
sectorSame(['general'], S::codes($pdo, 0, ''), 'Empty fallback.');
sectorSame(['retired'], S::codes($pdo, 9, ' retired '), 'Unknown legacy code stays readable.');
sectorTestCatalog($pdo); sectorTestAssignments($pdo);
sectorSame(['general','road','rail','same'], array_column(S::options($pdo),'code'), 'Active options in order.');
sectorSame(['rail','road'], S::codes($pdo, 1, 'inactive'), 'Mapping wins, trims and deduplicates.');
sectorSame('Schiene, Straße & Süd', S::namesForBlock($pdo, ['id'=>1,'sector_code'=>'inactive']), 'Multi-assignment label.');
sectorSame('Schiene, inactive, Allgemein', S::namesForCodes($pdo, ['rail','same','inactive','']), 'Labels deduplicate; inactive and empty fallbacks.');
foreach ([['',''],[' Straße / ÄÖÜ ß ','strasse_aeoeue_ss'],['!!!','sector'],['中文','sector'],[str_repeat('A',90),str_repeat('a',80)]] as [$input,$expected]) {
    sectorSame($expected, S::codeFromName($input), 'Code normalization.');
}
foreach (['road;rail inactive road', '["road","rail","inactive","road"]', ['road','rail','inactive','road']] as $raw) {
    sectorSame(['road','rail'], Services::sectorCodesFromDb($pdo, $raw), 'Service sectors accept old encodings and filter active codes.');
}
sectorSame('Alle Sparten', Services::sectorLabel($pdo, 'inactive'), 'Empty service selection means all sectors.');
sectorSame('Straße & Süd, Schiene', Services::sectorLabel($pdo, 'road rail'), 'Service sector labels.');
$other = new SectorTestPdo(); sectorTestCatalog($other); sectorTestAssignments($other);
$other->exec("UPDATE offer_block_sectors SET name='Andere Straße' WHERE code='road'");
(new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $other);
sectorSame('Straße & Süd', S::name($pdo, 'road'), 'Explicit PDO wins over ambient connection.');
$untouched = $pdo->query('SELECT * FROM offer_block_sector_map WHERE block_id=2')->fetchAll();
sectorSame('road', S::saveCodes($pdo, 1, ['road',' road ','inactive','rail','bogus']), 'First valid code returned.');
sectorSame(['road','rail'], S::codes($pdo, 1), 'Clean selection saved.');
sectorSame('road', $pdo->query('SELECT sector_code FROM offer_blocks WHERE id=1')->fetchColumn(), 'Legacy first code synchronized.');
sectorSame([10,20], $pdo->query('SELECT sort_order FROM offer_block_sector_map WHERE block_id=1 ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN), 'Stable step-ten order.');
sectorSame($untouched, $pdo->query('SELECT * FROM offer_block_sector_map WHERE block_id=2')->fetchAll(), 'Other block untouched.');
sectorSame('inactive', $other->query('SELECT sector_code FROM offer_blocks WHERE id=1')->fetchColumn(), 'Other connection untouched.');
$pdo->beginTransaction(); S::saveCodes($pdo, 1, ['rail']); sectorSame(true, $pdo->inTransaction(), 'Caller owns transaction.'); $pdo->rollBack();
sectorSame(['road','rail'], S::codes($pdo, 1), 'Caller rollback restores both representations.');
sectorSame('road', S::saveCodes($pdo, 0, [], 'road'), 'Unsaved block normalization.');
$pdo->exec("UPDATE offer_block_sectors SET is_active=0 WHERE code='general'");
sectorSame('general', S::saveCodes($pdo, 0, ['inactive'], 'missing'), 'Final general fallback even when inactive.');
$pdo->exec("INSERT INTO offer_block_sectors VALUES ('zero','0','',60,1,'old','old'),('space','  Schiene  ','',70,1,'old','old')");
$labels = S::forBlocks($pdo, [['id'=>3,'sector_code'=>'zero','sector_name'=>'Rückfall'],['id'=>4,'sector_code'=>'space']]);
sectorSame('0', $labels[3]['label'], 'Catalog retains zero label.');
sectorSame('Rückfall', $labels[3]['picker_label'], 'Picker retains historical empty-name fallback.');
sectorSame('  Schiene  ', $labels[4]['label'], 'Catalog retains label spaces.');
sectorSame('Schiene', $labels[4]['picker_label'], 'Picker trims label.');
$pdo->failure = 'SELECT sector_code'; sectorSame(['inactive'], S::codes($pdo, 1, 'inactive'), 'Read errors use legacy value.');
$pdo->failure = 'SHOW TABLES'; sectorSame('Straße', S::name($pdo, 'road'), 'Metadata errors use catalog fallback.');
S::saveCodes($pdo, 1, ['rail']);
sectorSame('rail', $pdo->query('SELECT sector_code FROM offer_blocks WHERE id=1')->fetchColumn(), 'Failed map metadata must still allow the independent legacy-column write.');
$pdo->failure = 'SHOW COLUMNS';
S::saveCodes($pdo, 1, ['road']);
sectorSame(['road'], S::codes($pdo, 1), 'Failed legacy metadata must still allow mapping writes.');
sectorSame('rail', $pdo->query('SELECT sector_code FROM offer_blocks WHERE id=1')->fetchColumn(), 'Unavailable legacy metadata skips only that update.');
$pdo->failure = '';
// Preserve existing best-effort writes, including partial failure; do not claim atomicity.
$pdo->exec("CREATE TRIGGER reject_rail BEFORE INSERT ON offer_block_sector_map WHEN NEW.sector_code='rail' BEGIN SELECT RAISE(ABORT,'reject rail'); END");
sectorSame('road', S::saveCodes($pdo, 1, ['road','rail']), 'Write error retains historical return value.');
sectorSame(['road'], S::codes($pdo, 1), 'Existing partial-write behavior documented.');
foreach ([[false,false],[true,false],[false,true]] as [$legacy,$map]) {
    $partial = new SectorTestPdo(); sectorTestAssignments($partial,$legacy,$map);
    sectorSame('road', S::saveCodes($partial, 1, ['road','rail']), 'Partial schema accepts selection.');
    if ($legacy) { sectorSame('road', $partial->query('SELECT sector_code FROM offer_blocks WHERE id=1')->fetchColumn(), 'Legacy-only save.'); }
    if ($map) { sectorSame(['road','rail'], S::codes($partial,1), 'Mapping-only save.'); }
}
echo "offer block sector service test passed\n";
