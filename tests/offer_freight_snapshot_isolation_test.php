<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\OfferFreightPdfDataService as Data;
use App\Views\OfferFreightPdfRenderer as Renderer;

freightPdfSeed();
$pdo = $contactPdo;
$read = static function() use ($pdo): array {
    return Data::prepare(Data::rowsForBlock([],freightPdfBlock(),['freight_tariff_set_id'=>50],10),120,[],10);
};
$before = $read();
$stored = $pdo->query('SELECT * FROM offer_freight_matrix_cells ORDER BY id')->fetchAll();
$pdo->exec("UPDATE freight_tariff_price_rows SET price=88888,row_label='Neue Zeile Größe' WHERE id=701");
$pdo->exec("UPDATE freight_tariff_zones SET zone_name='Neue Zone Süd',description='aktuell' WHERE id=801");
$pdo->exec("UPDATE freight_tariff_sets SET max_weight_to_kg='88888',pallet_length_cm='888',pallet_width_cm='888'");
$pdo->exec("UPDATE freight_pallet_types SET length_cm='777',width_cm='777'");
$after = $read();
orderingAssertSame($before['groups']['set_50']['cells'],$after['groups']['set_50']['cells'],'Catalog price changes altered offer prices.');
orderingAssertSame($before['block_data'],$after['block_data'],'Catalog updates altered saved dimensions or basis data.');
orderingAssertSame('Neue Zeile Größe',$after['groups']['set_50']['rows'][701]['label'],'Current system row label was not used.');
orderingAssertSame('Neue Zone Süd',$after['groups']['set_50']['zones'][801]['label'],'Current system zone label was not used.');
orderingAssertSame($stored,$pdo->query('SELECT * FROM offer_freight_matrix_cells ORDER BY id')->fetchAll(),'PDF reads wrote to offer snapshots.');
$html = Renderer::html($after);
contactRoleAssert(str_contains($html,'100,25') && !str_contains($html,'88.888'),'PDF displayed current catalog prices.');

// A missing global matrix does not make saved offer cells disappear.
$pdo->exec('DELETE FROM freight_tariff_price_rows');$pdo->exec('DELETE FROM freight_tariff_zones');$pdo->exec('DELETE FROM freight_tariff_sets');
$withoutCatalog = $read();
orderingAssertSame($before['groups']['set_50']['cells'],$withoutCatalog['groups']['set_50']['cells'],'Missing legacy tariff tables lost saved offer prices.');
orderingAssertSame('Snapshot 1',$withoutCatalog['groups']['set_50']['rows'][701]['label'],'Snapshot label fallback disappeared with system rows.');

// Missing snapshots must not trigger a live tariff import or materialization.
$pdo->exec('DELETE FROM offer_freight_matrix_cells');
$pdo->exec("INSERT INTO freight_tariff_price_rows VALUES (701,50,'Live price',1,1,99999)");
orderingAssertSame([],Data::rowsForBlock([],freightPdfBlock(),['freight_tariff_set_id'=>50],10),'Missing snapshot was filled from live global tariffs.');
orderingAssertSame(0,(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells')->fetchColumn(),'PDF read materialized new offer cells.');

$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/239_offer_freight_snapshot_backfill.sql');
foreach (['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells','offer_freight_snapshot_migration_issues','missing_legacy_tariff_set','snapshot_without_cells'] as $required) {
    contactRoleAssert(str_contains($migration,$required),'Snapshot migration contract missing: '.$required);
}
echo "offer freight snapshot isolation test passed\n";
