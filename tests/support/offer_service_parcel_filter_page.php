<?php
declare(strict_types=1);
$renderParcelPreview = !defined('SERVICE_SEARCH_TEST_NO_RENDER');
if ($renderParcelPreview) define('SERVICE_SEARCH_TEST_NO_RENDER', true);
require __DIR__.'/offer_service_search_page.php';
foreach ([
 [20,'Paketabholung mit sehr langer Leistungsbezeichnung für empfindliche Sendungen','additional_service','piece_goods','parcel','["road"]',1],
 [21,'Paket-Zuschlag','surcharge','piece_goods','parcel','[]',1],
 [22,'Gemeinsame Abholung','additional_service','piece_goods','both','["road"]',1],
 [23,'Stückgut-Abholung','additional_service','piece_goods','standard','["road"]',1],
 [24,'Paket im Titel ohne Zuordnung','additional_service','piece_goods','standard','[]',1],
 [25,'Fremde Frachtart','additional_service','ltl','parcel','[]',1],
 [26,'Laufzeit mit Altzuordnung','transit_time','piece_goods','parcel','[]',1],
 [27,'Archivierte Paketabholung','additional_service','piece_goods','parcel','["sea"]',0],
] as [$id,$title,$type,$freight,$scope,$sectors,$active]) {
 $insert->execute([$id,$title,$type,$freight,'[]','4.47',$active]);
 $serviceOptionsPdo->prepare('UPDATE offer_service_options SET category_codes_json=?,piece_goods_scope=?,sector_codes_json=? WHERE id=?')->execute([json_encode([$freight]),$scope,$sectors,$id]);
}
if ($renderParcelPreview) (new \App\Services\OfferServicesSettingsService())->handle('/system/settings/services');
