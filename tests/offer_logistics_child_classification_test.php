<?php
declare(strict_types=1);
require __DIR__.'/support/offer_logistics_context_bootstrap.php';

use App\Services\OfferLogisticsContextService as Context;
use App\Services\OfferStructureService as Structure;

$assert = static function(bool $ok, string $message): void {
    if (!$ok) { throw new RuntimeException($message); }
};
foreach ([
    [['block_code'=>'route.destinations'], 'Destination'],
    [['block_code'=>'freight.table'], 'Frachtkosten'],
    // The structure area takes precedence over the spot-specific label.
    [['block_code'=>'freight.spot'], 'Frachtkosten'],
    [['block_code'=>'surcharge.transit_time'], 'Laufzeiten'],
    [['group_code'=>'services_additioal'], 'Zusatzleistungen'],
    [['block_code'=>'warehouse.logistics'], 'Lagerlogistik'],
    [['block_code'=>'intermodal.delivery'], 'Intermodale Zustellung'],
    [['structure_area'=>'logistics_payment_terms'], 'Zahlungsbedingungen'],
    [['structure_area'=>'rail'], 'Schiene'],
    [['structure_area'=>'custom_area','library_name'=>' Größe & Süd '], 'Größe & Süd'],
    [['structure_area'=>'custom_area','title'=>' Eigener Titel '], 'Eigener Titel'],
    [['structure_area'=>'custom_area','library_name'=>'','title'=>'Ignoriert'], 'Logistik-Baustein'],
    [['structure_area'=>'custom_area'], 'Logistik-Baustein'],
    [[], 'Allgemein / Sonstige Bausteine'],
    // An active library override can expose the historical spot label fallback.
    [['block_code'=>'freight.spot','library_structure_area_key'=>'general'], 'Frachtkosten Spot'],
] as [$block,$expected]) {
    $assert(Context::childTypeLabel($block) === $expected, 'Child label or precedence changed: '.json_encode($block));
}
Structure::rules();
$serviceOptionsPdo->exec("INSERT INTO offer_structure_rules (area_key,label,parent_key,sort_order,numbering_enabled,is_superblock,is_active) VALUES ('custom_child','Eigene Leistung','logistics_container',145,1,0,1)");
// Reload the configured rules through the service's supported refresh boundary.
Structure::rules(true);
$blocks = [
    ['id'=>100,'block_code'=>'logistics.services'],
    ['id'=>10,'block_code'=>'route.destinations','structure_parent_id'=>100],
    ['id'=>'11','block_code'=>'freight.table','structure_parent_id'=>999],
    ['id'=>12,'group_code'=>'services_additioal'],
    ['id'=>13,'library_structure_area_key'=>'custom_child'],
    ['id'=>14,'block_code'=>'wenzel.contact_placeholder'],
    ['id'=>15,'block_code'=>'additional_costs'],
    ['id'=>0,'block_code'=>'freight.table'],
    ['id'=>-1,'block_code'=>'freight.table'],
    ['block_code'=>'freight.table'],
    ['id'=>10,'block_code'=>'route.destinations'],
];
$assert(Context::childTypeLabel($blocks[4]) === 'Eigene Leistung', 'Configured child label lost.');
$assert(Context::childIds($blocks) === [10=>true,11=>true,12=>true], 'Eligible child set must use canonical hierarchy, positive IDs and deduplication, independently of assigned parents or a custom rule parent.');
$assert(Context::childIds([]) === [], 'Empty offer acquired child IDs.');
echo "offer logistics child classification test passed\n";
