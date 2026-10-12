<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_catalog_category_bootstrap.php';
require __DIR__.'/support/offer_block_sector_bootstrap.php';
use App\Services\OfferBlockCatalogDataService;
use App\Services\OfferBlockSectorService as S;
use App\Views\ViewRenderer;

$_SESSION['_csrf'] = 'sector-test-token';
foreach (['both','legacy','mapping','neither'] as $schema) {
    $pdo = categoryCatalogPdo(); sectorTestCatalog($pdo);
    $pdo->exec("UPDATE offer_blocks SET sector_code='rail' WHERE id=10");
    if (in_array($schema,['both','mapping'],true)) {
        $pdo->exec('CREATE TABLE offer_block_sector_map (block_id INTEGER,sector_code TEXT,sort_order INTEGER,created_at TEXT,updated_at TEXT)');
        $pdo->exec("INSERT INTO offer_block_sector_map VALUES (10,'road',10,'old','old'),(10,'rail',20,'old','old')");
    }
    if (in_array($schema,['mapping','neither'],true)) { $pdo->exec('ALTER TABLE offer_blocks DROP COLUMN sector_code'); }
    $_GET = ['edit'=>10];
    $data = (new OfferBlockCatalogDataService())->load($pdo);
    $data += ['blocksSupportDeletion'=>true,'freightMatrixEditorReady'=>false];
    $expected = match ($schema) { 'both','mapping'=>['road','rail'], 'legacy'=>['rail'], default=>['general'] };
    sectorSame($expected, $data['editSectorCodes'], 'Edit selection respects available schema: '.$schema);
    sectorSame(S::namesForCodes($pdo,$expected), $data['blockSectors'][10]['label'], 'Prepared list label.');
    // Sector rendering must no longer issue queries, even while rendering the full real view.
    $before = $pdo->queries;
    $html = (new ViewRenderer())->render('settings/blocks',$data);
    $newQueries = array_slice($pdo->queries,count($before));
    sectorSame([], array_values(array_filter($newQueries,static fn(string $sql): bool => str_contains($sql,'offer_block_sector'))), 'View consumes prepared sector values.');
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html); $xpath = new DOMXPath($dom);
    $checked = [];
    foreach ($xpath->query('//input[@name="sector_codes[]" and @checked]') as $node) { $checked[] = $node->getAttribute('value'); }
    sectorSame($expected, $checked, 'Rendered edit checkboxes: '.$schema);
    sectorSame(true, str_contains($html,'Straße &amp; Süd'), 'Sector names are UTF-8 and HTML escaped.');
    $_GET = ['sector_code'=>'road']; $filtered = (new OfferBlockCatalogDataService())->load($pdo);
    $ids = array_column($filtered['blocks'],'id');
    sectorSame($schema==='neither' ? [10,11,12] : (in_array($schema,['both','mapping'],true) ? [10] : []), $ids, 'Filtering with partial schema: '.$schema);
    $_GET = ['q'=>'custom.text.legacy'];
    sectorSame([10], array_column((new OfferBlockCatalogDataService())->load($pdo)['blocks'],'id'), 'Search must not reference a missing sector join.');
}
// Legacy OR mapping filter behavior remains intact when the two representations differ.
$pdo = categoryCatalogPdo(); sectorTestCatalog($pdo);
$pdo->exec("UPDATE offer_blocks SET sector_code='rail' WHERE id=10");
$pdo->exec('CREATE TABLE offer_block_sector_map (block_id INTEGER,sector_code TEXT,sort_order INTEGER)');
$pdo->exec("INSERT INTO offer_block_sector_map VALUES (10,'road',10)");
$_GET = ['sector_code'=>'rail','edit'=>10]; $data = (new OfferBlockCatalogDataService())->load($pdo);
sectorSame([10], array_column($data['blocks'],'id'), 'Legacy code still matches filter even when a mapping exists.');
sectorSame(['road'], $data['editSectorCodes'], 'Edit display prefers mapping over legacy filter.');
echo "offer block sector catalog test passed\n";
