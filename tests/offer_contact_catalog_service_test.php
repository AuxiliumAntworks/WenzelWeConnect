<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_initialization_bootstrap.php';

use App\Services\OfferContactCatalogService as Catalog;

$ambient = contactInitTestState($contactPdo);
foreach ([true,false] as $optional) {
    foreach (["(1,'other'),(2,'terms'),(3,'contact')"=>3,"(1,'other'),(2,'terms')"=>2,"(1,'other')"=>1] as $categories=>$expectedCategory) {
        $pdo = contactInitTestPdo($optional);
        $pdo->exec('INSERT INTO offer_block_categories VALUES '.$categories);
        Catalog::ensureContactGroup($pdo);
        Catalog::ensureBookingPlaceholder($pdo);
        $group = contactInitTestTemplate($pdo,'wenzel.contact_group');
        $booking = contactInitTestTemplate($pdo,'wenzel.booking_contact_placeholder');
        orderingAssertSame('contact_group',json_decode($group['default_data_json'],true)['editor'],'Contact group defaults missing.');
        orderingAssertSame(true,json_decode($booking['default_data_json'],true)['is_locked'],'Booking placeholder was not locked.');
        orderingAssertSame('Auftragsabwicklung',json_decode($booking['default_data_json'],true)['booking_headline'],'Booking defaults changed.');
        orderingAssertSame(true,str_contains($booking['default_data_json'],'Für Abrufe'),'Catalog JSON lost Unicode.');
        if ($optional) {
            orderingAssertSame($expectedCategory,$group['category_id'],'Contact category fallback changed.');
            orderingAssertSame($expectedCategory,$booking['category_id'],'Booking category fallback changed.');
            // Historical group updates retain the original created_at and sort order;
            // booking catalog updates restore their complete managed defaults.
            $pdo->exec("UPDATE offer_block_groups SET sort_order=999,created_at='2000-01-01',default_number_prefix='X',is_required_pdf=1");
            $pdo->exec("UPDATE offer_blocks SET created_at='2000-01-01',name='Customized',is_active=0,default_data_json='{}',sector_code='rail'");
        }
        Catalog::ensureContactGroup($pdo);
        Catalog::ensureBookingPlaceholder($pdo);
        orderingAssertSame(2,(int)$pdo->query('SELECT COUNT(*) FROM offer_blocks')->fetchColumn(),'Repeated catalog setup duplicated blocks.');
        orderingAssertSame(2,(int)$pdo->query('SELECT COUNT(*) FROM offer_block_groups')->fetchColumn(),'Repeated setup duplicated groups.');
        orderingAssertSame($group['id'],contactInitTestTemplate($pdo,'wenzel.contact_group')['id'],'Contact catalog ID changed.');
        orderingAssertSame($booking['id'],contactInitTestTemplate($pdo,'wenzel.booking_contact_placeholder')['id'],'Booking catalog ID changed.');
        if ($optional) {
            $groups = $pdo->query('SELECT * FROM offer_block_groups ORDER BY id')->fetchAll();
            orderingAssertSame([999,263],array_column($groups,'sort_order'),'Historical group sorting update rules changed.');
            orderingAssertSame(['X',''],array_column($groups,'default_number_prefix'),'Historical group numbering update rules changed.');
            orderingAssertSame([1,0],array_column($groups,'is_required_pdf'),'Historical required-group defaults changed.');
            $updatedGroup = contactInitTestTemplate($pdo,'wenzel.contact_group');
            orderingAssertSame('2000-01-01',$updatedGroup['created_at'],'Contact group creation time was overwritten.');
            orderingAssertSame('rail',$updatedGroup['sector_code'],'Unmanaged catalog fields were overwritten.');
            orderingAssertSame('Kontakt',$updatedGroup['name'],'Managed catalog name was not restored.');
            orderingAssertSame(1,$updatedGroup['is_active'],'Managed catalog was not reactivated.');
        }
    }
}
orderingAssertSame($ambient,contactInitTestState($contactPdo),'Catalog setup used the ambient connection.');

$pdo = contactInitTestPdo();
Catalog::ensureContactGroup($pdo);
Catalog::ensureBookingPlaceholder($pdo);
orderingAssertSame(0,(int)$pdo->query('SELECT COUNT(*) FROM offer_blocks')->fetchColumn(),'Catalog blocks were created without a category.');
$pdo->exec("INSERT INTO offer_block_categories VALUES (1,'contact')");
$pdo->exec('DROP TABLE offer_block_groups');
Catalog::ensureContactGroup($pdo);
Catalog::ensureBookingPlaceholder($pdo);
orderingAssertSame(2,(int)$pdo->query('SELECT COUNT(*) FROM offer_blocks')->fetchColumn(),'Missing optional group table prevented catalog setup.');

$pdo = contactInitTestPdo();
$pdo->exec("INSERT INTO offer_block_categories VALUES (1,'contact')");
$before = contactInitTestState($pdo);
$pdo->beginTransaction();
Catalog::ensureContactGroup($pdo);
Catalog::ensureBookingPlaceholder($pdo);
orderingAssertSame(true,$pdo->inTransaction(),'Catalog setup committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($before,contactInitTestState($pdo),'Catalog setup escaped caller rollback.');
$pdo->exec("CREATE TRIGGER reject_catalog_insert BEFORE INSERT ON offer_blocks BEGIN SELECT RAISE(ABORT,'catalog unavailable'); END");
Catalog::ensureContactGroup($pdo);
Catalog::ensureBookingPlaceholder($pdo);
orderingAssertSame(0,(int)$pdo->query('SELECT COUNT(*) FROM offer_blocks')->fetchColumn(),'Catalog write failures were not contained.');
$pdo->exec('DROP TABLE offer_block_categories');
Catalog::ensureContactGroup($pdo);
Catalog::ensureBookingPlaceholder($pdo);
$pdo->exec('DROP TABLE offer_blocks');
Catalog::ensureContactGroup($pdo);
Catalog::ensureBookingPlaceholder($pdo);
echo "offer contact catalog service test passed\n";
