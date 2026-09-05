<?php
declare(strict_types=1);
require_once __DIR__.'/offer_logistics_context_bootstrap.php';
logisticsTestBlock(100, 'logistics.services', [], 0, 1, 1);
logisticsTestBlock(101, 'route.destinations', ['destinations'=>['delivery'=>['country'=>'AT']]], 100, 1, 2);
logisticsTestBlock(102, 'freight.table', ['freight_type'=>'ltl'], 100, 1, 3);
logisticsTestBlock(11, 'surcharge.transit_time', ['selected_service_id'=>1], 100, 1, 4);
logisticsTestBlock(10, 'surcharge.additional_services', [], 100, 1, 5);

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
