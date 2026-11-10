<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_bootstrap.php';

use App\Services\OfferContactDataService as Data;

// Regression 09.11.2026 (Angebot 917, Mandant WeCombi): every saved block carries an empty
// "warehouse" structure. The strict tenant path must only require the captured warehouse
// catalog for real Lagerlogistik blocks, like TenantOfferPdfWarehouseCatalog::capture().
$pdo = App\Core\Database::pdo();
$emptyWarehouse = ['warehouse' => ['warehouse_modules' => [['type' => 'inbound', 'title' => '', 'unit' => '', 'price_value' => '']]], 'spot_rows' => []];
$throws = static function (callable $call): string {
    try { $call(); } catch (DomainException $error) { return $error->getMessage(); }
    return '';
};

// 1) Intermodal offer without Lagerlogistik block: no catalog needed, no rows, no error.
logisticsTestBlock(9101, 'intermodal.delivery', $emptyWarehouse + ['intermodal' => ['relations' => []]], 0, 91);
logisticsTestBlock(9102, 'surcharge.catalog', $emptyWarehouse, 0, 91);
orderingAssertSame('', $throws(static fn() => Data::warehouseBookingContacts(91, $pdo, true, [])), 'Non-warehouse block with default warehouse data demanded a catalog.');
orderingAssertSame([], Data::warehouseBookingContacts(91, $pdo, true, []), 'Non-warehouse block produced warehouse booking rows.');
orderingAssertSame([], Data::warehouseBookingContacts(91, $pdo, true, null), 'Null catalog changed the non-warehouse result.');

// 2) Real Lagerlogistik block without captured catalog keeps the existing safeguard.
logisticsTestBlock(9201, 'warehouse.logistics', ['warehouse_order_email' => 'lager@example.test'], 0, 92);
orderingAssertSame('Erfasster Lagerkatalog für Auftragskontakte fehlt.', $throws(static fn() => Data::warehouseBookingContacts(92, $pdo, true, [])), 'Missing catalog safeguard for warehouse block was lost.');

// 3) Kind from the library code when the instance has no own block_code.
$pdo->exec("INSERT INTO offer_blocks (id,code,name,config_json) VALUES (9300,'warehouse.logistics','Lagerlogistik',NULL),(9301,'custom.storage','Eigenes Lager','{\"editor\":\"warehouse\"}'),(9302,'surcharge.catalog','Zuschläge',NULL)");
logisticsTestBlock(9310, '', ['warehouse_order_email' => 'lib@example.test'], 0, 93);
$pdo->exec('UPDATE offer_block_instances SET block_id=9300 WHERE id=9310');
orderingAssertSame('Erfasster Lagerkatalog für Auftragskontakte fehlt.', $throws(static fn() => Data::warehouseBookingContacts(93, $pdo, true, [])), 'Library warehouse code was not recognized.');

// 4) Kind from the library editor configuration.
logisticsTestBlock(9410, 'custom.storage', ['warehouse_order_email' => 'cfg@example.test'], 0, 94);
$pdo->exec('UPDATE offer_block_instances SET block_id=9301 WHERE id=9410');
orderingAssertSame('Erfasster Lagerkatalog für Auftragskontakte fehlt.', $throws(static fn() => Data::warehouseBookingContacts(94, $pdo, true, [])), 'Library warehouse editor was not recognized.');

// 5) Library non-warehouse block without own code stays ignored in the strict path.
logisticsTestBlock(9510, '', $emptyWarehouse, 0, 95);
$pdo->exec('UPDATE offer_block_instances SET block_id=9302 WHERE id=9510');
orderingAssertSame([], Data::warehouseBookingContacts(95, $pdo, true, []), 'Library non-warehouse block demanded a catalog.');

// 6) Mixed offer with a catalog: only the Lagerlogistik block supplies the booking mail.
$catalog = ['tenant_id' => 3, 'revision' => 1, 'locations' => [], 'services' => [], 'definitions' => [], 'storage_types' => []];
logisticsTestBlock(9601, 'intermodal.delivery', $emptyWarehouse, 0, 96);
logisticsTestBlock(9602, 'warehouse.logistics', ['warehouse_order_email' => 'mixed@example.test'], 0, 96);
logisticsTestBlock(9603, 'warehouse.logistics', ['warehouse_order_email' => 'disabled@example.test'], 0, 96, null, 0);
orderingAssertSame(['mixed@example.test'], array_column(Data::warehouseBookingContacts(96, $pdo, true, $catalog), 'email'), 'Strict warehouse booking rows changed.');

// 7) Non-strict (Wenzel) path unchanged.
orderingAssertSame([], Data::warehouseBookingContacts(91, $pdo), 'Non-strict default warehouse data changed.');
orderingAssertSame(['lager@example.test'], array_column(Data::warehouseBookingContacts(92, $pdo), 'email'), 'Non-strict warehouse booking rows changed.');
orderingAssertSame(['mixed@example.test'], array_column(Data::warehouseBookingContacts(96, $pdo), 'email'), 'Non-strict mixed offer changed.');

echo "offer warehouse booking strict source test passed\n";
