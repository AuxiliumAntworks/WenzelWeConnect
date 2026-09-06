<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_category_bootstrap.php';

use App\Services\OfferBlockCategoryService as Category;

foreach ([
    'freight'=>['freight_costs','freight_spot','freight','frachtkosten'],
    'surcharge'=>['costs_additional','services_additioal','services_additional','surcharges'],
    'terms'=>['terms','bedingungen','conditions'],
    'content'=>['cover','intro','destinationen','destinations','timetable','customs','booking_contact','contact_persons','company_contact','contact_corporate'],
] as $expected=>$groups) {
    foreach ($groups as $group) {
        categorySame($expected, Category::deriveType(' '.strtoupper($group).' '), 'Historical category fallback changed: '.$group);
        categorySame('content', Category::deriveType($group,'free_text'), 'Configured editor lost precedence over category: '.$group);
    }
}
foreach ([
    ['terms','free_text',' FREIGHT.TABLE ','freight'],
    ['freight','scale','surcharge.additional_services','surcharge'],
    ['freight','free_text','terms.payment','terms'],
    ['terms','freight_spot','surcharge.fuel','freight'],
    ['freight','contact_group','','custom'],
    ['freight','warehouse_logistics','','custom'],
    ['freight','sea_freight','','custom'],
    ['freight','destination','','content'],
    ['freight','unknown','cover.customer','content'],
    ['freight','unknown','custom.text.legacy','content'],
    ['freight','intermodal_route','','freight'],
    ['general','free_text','freight_costs.spot','content'],
    ['general','','freight_costs.spot','custom'],
    ['unknown','unknown','unknown','custom'],
] as [$group,$editor,$code,$expected]) {
    categorySame($expected, Category::deriveType($group,$editor,$code), 'Type precedence or historical prefix changed.');
}
foreach ([
    ['logistics_group','other','logistics_services'],
    ['','logistics.services','logistics_services'],
    ['contact_group','other','contact_group'],
    ['','wenzel.contact_group','contact_group'],
    ['freight_spot','other','freight_spot'],
    ['','freight.spot','freight_spot'],
    ['sea_freight','other','logistics_services'],
    ['','sea.freight','logistics_services'],
    ['destination','other','destinationen'],
    ['','route.destinations','destinationen'],
    ['','wenzel.contact_placeholder','company_contact'],
    ['','wenzel.contact_persons_placeholder','contact_persons'],
    ['','wenzel.booking_contact_placeholder','booking_contact'],
    ['logistics_group','wenzel.contact_group','logistics_services'],
    ['freight_spot','logistics.services','logistics_services'],
    ['free_text','freight_costs.spot',''],
    ['contact_placeholder','unknown',''],
    ['','logistics.bundle',''],
] as [$editor,$code,$expected]) {
    categorySame($expected, Category::requiredGroupCode(' '.strtoupper($editor).' ',' '.strtoupper($code).' '), 'Required category or precedence changed.');
}
foreach (['content'=>'Inhalt','freight'=>'Fracht','surcharge'=>'Kosten/Zuschlag','terms'=>'Bedingungen','custom'=>'Sonderbaustein','FREIGHT'=>'Sonderbaustein',''=>'Sonderbaustein'] as $type=>$label) {
    categorySame($label, Category::typeLabel($type), 'Type label or exact-match fallback changed.');
}
$pdo = new CategoryTestPdo(); categoryTestSchema($pdo);
$pdo->exec("INSERT INTO offer_block_groups VALUES (1,'active','Aktiv','',1,1),(2,'disabled','Inaktiv','',2,0),(3,'null-active','Altwert','',3,NULL)");
foreach ([' active '=>'active',' ACTIVE '=>'ACTIVE','disabled'=>'terms','null-active'=>'terms','missing'=>'terms',''=>'terms',"active' OR 1=1 --"=>'terms'] as $requested=>$expected) {
    categorySame($expected, Category::normalizeGroupCode($pdo,$requested), 'Active-category validation changed.');
}
$empty = new CategoryTestPdo();
categorySame('destinationen', Category::normalizeGroupCode($empty,'disabled','destination'), 'Required category must bypass database availability.');
categorySame('terms', Category::normalizeGroupCode($empty,''), 'Empty selection must keep its fallback without a query.');
categorySame([], $empty->queries, 'Required/empty selection queried category storage.');
$failed = false;
try { Category::normalizeGroupCode($empty,'missing'); } catch (PDOException) { $failed = true; }
categorySame(true,$failed,'Category-query failures were swallowed.');
echo "offer block category service test passed\n";
