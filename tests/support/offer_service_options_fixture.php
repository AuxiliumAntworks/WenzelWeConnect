<?php
declare(strict_types=1);
require_once __DIR__.'/offer_service_options_bootstrap.php';
$GLOBALS['serviceCountry'] = 'AT';
$GLOBALS['serviceFreightType'] = 'ltl';
function offer_destination_recipient_country_for_logistics_child(int $offerId, int $blockId): string { return $GLOBALS['serviceCountry']; }
function offer_logistics_freight_type_for_child(int $offerId, int $blockId): string { return $GLOBALS['serviceFreightType']; }
function offer_logistics_freight_type_label(string $type): string { return strtoupper($type); }
function offer_selected_transit_service_id_for_logistics_child(int $offerId, int $blockId): int { return 1; }
function offer_blocks_for_context(int $offerId): array { return []; }

$serviceRows = [
    [1, 'Standard AT', 'transit_time', 'ltl', '["AT"]', '0', 1],
    [2, 'Standard DE', 'transit_time', 'ltl', '["DE"]', '0', 1],
    [3, 'Ladehilfe', 'additional_service', 'ltl', '["AT"]', '8.50', 1],
    [4, 'FTL Extra', 'additional_service', 'ftl', '["AT"]', '90', 1],
    [5, 'DE Extra', 'additional_service', 'ltl', '["DE"]', '50', 1],
    [6, 'Archiviert', 'additional_service', 'ltl', '[]', '10', 0],
];
$insert = $serviceOptionsPdo->prepare('INSERT INTO offer_service_options (id,title,service_type,category_code,countries_json,price_value,is_active,description,transit_time,price_mode,minimum_value,linked_service_option_id,price_note,scale_json,sort_order) VALUES (?,?,?,?,?,?,?,\'Beschreibung <Test>\',\'24/48h\',\'absolute\',\'\',0,\'\',\'[]\',100)');
foreach ($serviceRows as $row) { $insert->execute($row); }

$serviceOptionsPdo->exec('UPDATE offer_service_options SET category_codes_json=json_array(category_code)');
