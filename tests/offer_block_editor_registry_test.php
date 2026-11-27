<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferBlockEditorRegistry as Registry;
use App\Services\OfferBlockDataService as Data;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
foreach ([null, '', '  ', '{broken', 'null', '17', new stdClass()] as $raw) {
    $assert(Data::config(['config_json'=>$raw]) === [], 'Malformed configuration must fall back to an empty array.');
}
$assert(Data::config(['config_json'=>['editor'=>'table','custom'=>1]]) === ['editor'=>'table','custom'=>1], 'Already decoded configuration was lost.');
$assert(Data::config(['config_json'=>'{"editor":"table"}']) === ['editor'=>'table'], 'JSON configuration was not decoded.');
$assert(Data::configWithEditor(['config_json'=>['custom'=>1,'editor'=>'scale']], 'table') === ['custom'=>1,'editor'=>'table'], 'Type change discarded unrelated configuration.');

foreach ([
    'freitext'=>'free_text','text'=>'free_text','tabelle'=>'table','staffel'=>'scale',
    'destinationen'=>'destination','destinations'=>'destination','laufzeiten'=>'service_options',
    'leistungen'=>'service_options','spot'=>'freight_spot','warehouse'=>'warehouse_logistics',
    'lagerlogistik'=>'warehouse_logistics','intermodal'=>'intermodal_route','seefracht'=>'sea_freight',
    'ueberbaustein_logistik'=>'logistics_group','kontakt_gesamt'=>'contact_group',
    'locked_contact'=>'contact_placeholder',
] as $alias=>$kind) {
    $assert(Registry::kind(['config_json'=>['editor'=>$alias]]) === $kind, 'Legacy editor alias changed: '.$alias);
}
foreach ([
    'warehouse.logistics'=>'warehouse_logistics','logistics.intermodal'=>'intermodal_route',
    'sea.freight'=>'sea_freight','special.transport'=>'special_transport','freight.spot'=>'freight_spot','logistics.services'=>'logistics_group',
    'wenzel.contact_group'=>'contact_group','surcharge.svs'=>'scale','surcharge.fuel'=>'scale',
] as $code=>$kind) {
    $assert(Registry::kind(['block_code'=>$code,'config_json'=>'{"editor":"free_text"}']) === $kind, 'Canonical block code lost precedence over stale editor: '.$code);
}
foreach (['route.destinations'=>'destination','surcharge.transit_time'=>'service_options','surcharge.additional_services'=>'service_options','custom.staffel'=>'scale','custom.tabelle'=>'table','unrecognized'=>'free_text'] as $code=>$kind) {
    $assert(Registry::kind(['library_code'=>$code]) === $kind, 'Code fallback without configuration changed: '.$code);
}
$group = ['block_code'=>'wenzel.contact_group','block_type'=>'contact'];
$assert(Registry::kind($group) === 'contact_group' && !Registry::isContactPlaceholder($group), 'Contact group was mistaken for a contact placeholder.');
$assert(!Registry::isContactPlaceholder(['block_code'=>'customer.contact']), 'Customer contact code was mistaken for company placeholder.');
$assert(Registry::isContactPlaceholder(['group_code'=>'ansprechpartner']), 'Legacy contact group classification changed.');
foreach (['wenzel.booking_contact_placeholder'=>'booking_contact','wenzel.contact_persons_placeholder'=>'contact_persons','wenzel.contact_placeholder'=>'company_contact'] as $code=>$source) {
    $assert(Registry::kind(['code'=>$code]) === 'contact_placeholder' && Registry::contactPlaceholderDefaultSource(['code'=>$code]) === $source, 'Contact source classification changed.');
}
// 16 Editortypen seit „Projekt- u. Sondertransporte“ (Nutzerauftrag 26.11.2026).
$assert(count(Registry::options()) === 16 && Registry::label('special_transport') === 'Projekt- u. Sondertransporte' && Registry::label('interleaf') === 'Zwischenblatt' && Registry::kind(['config_json'=>['editor'=>'interleaf']]) === 'interleaf' && Registry::label('destination') === 'Destinationen' && Registry::label('custom') === 'custom', 'Editor choices or label fallback changed.');
echo "offer block editor registry test passed\n";
