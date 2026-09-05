<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_data_bootstrap.php';

use App\Services\OfferBlockDataService as Data;
use App\Services\OfferBlockEditorRegistry as Registry;

$assert = static function(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } };
$block = static fn(string $kind, array $data=[], array $defaults=[]) => [
    'config_json'=>json_encode(['editor'=>$kind]), 'data_json'=>json_encode($data),
    'library_default_data_json'=>json_encode($defaults),
];
$defaults = Data::defaultData(['default_data_json'=>'{"amount":"0","custom":"kept"}']);
$assert($defaults['amount'] === '0' && $defaults['custom'] === 'kept' && count($defaults['destinations']) === 2, 'Library defaults or additional keys were lost.');
$assert(Data::defaultData(['default_data_json'=>'bad']) === Data::defaultData([]), 'Malformed library JSON did not use defaults.');
$assert(Data::libraryDefaultDataFromJoin(['library_default_data_json'=>'','default_data_json'=>'{"amount":"7"}']) === ['amount'=>'7'], 'Joined library fallback changed.');
$assert(Data::libraryDefaultDataFromJoin(['library_default_data_json'=>'bad','default_data_json'=>'{"amount":"7"}']) === [], 'Malformed joined JSON unexpectedly used a different data source.');

$saved = [
    'amount'=>'0','percent'=>'0','freight_type'=>'ltl','free_fields'=>['field_1'=>'Notiz'],
    'scale_rows'=>[], 'scale_rows_touched'=>true, 'logistics_child_ids'=>[7,7,0,8],
    'logistics_child_ids_touched'=>true,'contact_child_ids'=>[], 'contact_child_ids_touched'=>true,
    'service_options_source'=>'offer_snapshot', 'additional_services_offer_specific'=>true,
    'selected_service_id'=>23, 'spot_dispatcher_user_id'=>-2, 'spot_price_request_id'=>45,
    'text_align'=>'justify', 'keep_together'=>false, 'page_break_mode'=>'after', 'post_content'=>'Nachtext',
];
$instance = Data::instanceData($block('scale',$saved));
$assert($instance['amount'] === '0' && $instance['freight_type'] === 'ltl' && $instance['free_fields']['field_1'] === 'Notiz', 'Saved zero, freight type or custom fields changed.');
$assert($instance['logistics_child_ids'] === [7,8] && $instance['logistics_child_ids_touched'] && $instance['contact_child_ids'] === [] && $instance['contact_child_ids_touched'], 'Saved group assignment or intentional-empty markers changed.');
$assert($instance['additional_services_offer_specific'] && $instance['service_options_source'] === 'offer_snapshot' && $instance['selected_service_id'] === 23, 'Service snapshot or selection markers were lost.');
$assert($instance['spot_dispatcher_user_id'] === 0 && $instance['spot_price_request_id'] === 45 && $instance['text_align'] === 'justify' && !$instance['keep_together'] && $instance['post_content'] === 'Nachtext', 'Saved formatting or source references changed.');
$assert(Data::instanceData(['data_json'=>'invalid']) === Data::instanceData([]), 'Malformed instance JSON did not use defaults.');

$scale = $block('scale', $saved, ['amount'=>'99','scale_rows'=>[['Vorlage','12','']],'scale_headers'=>['A','B','C']]);
$scale['library_default_content'] = 'Auch Vorlage | 99 | Hinweis';
$effective = Data::effectiveInstanceData($scale);
$assert($effective['scale_rows'] === [] && $effective['amount'] === '0', 'Touched empty scale or explicit zero was replaced with template data.');
$untouched = Data::effectiveInstanceData($block('scale', [], ['scale_rows'=>[['Vorlage','12','']]]));
$assert($untouched['scale_rows'] === [['Vorlage','12','']], 'Untouched scale lost its library fallback.');
$fromText = $block('scale'); $fromText['content'] = 'Stufe A | 15 | Hinweis';
$assert(Data::effectiveInstanceData($fromText)['scale_rows'] === [['Stufe A','15','Hinweis']], 'Historical scale text fallback changed.');
$table = Data::effectiveInstanceData($block('table', ['table_rows'=>[['Gespeichert']]], ['table_rows'=>[['Neu']],'table_headers'=>['Spalte']]));
$assert($table['table_rows'] === [['Gespeichert']] && $table['table_headers'] === ['Spalte'], 'Table fallback overwrote saved rows or omitted missing headers.');
$destination = Data::effectiveInstanceData($block('destination', ['destinations'=>['delivery'=>['name'=>'Altes Ziel','country'=>'DE']]], ['destinations'=>['delivery'=>['name'=>'Neues Ziel','country'=>'CH']]]));
$assert($destination['destinations']['delivery']['name'] === 'Altes Ziel' && $destination['destinations']['delivery']['country'] === 'DE', 'Library update replaced saved delivery address.');
$service = Data::effectiveInstanceData($block('service_options', ['service_options_source'=>'offer_snapshot','service_options'=>[['title'=>'Vertrag','price_value'=>'8.50']]], ['service_options'=>[['title'=>'Neu','price_value'=>'99']]]));
$assert($service['service_options'][0]['title'] === 'Vertrag' && $service['service_options'][0]['price_value'] === '8.50' && $service['service_options_source'] === 'offer_snapshot', 'Saved service conditions were replaced by library data.');

// Type changes retain existing default data and receive the request explicitly.
$_POST = ['warehouse_location'=>'Ambient warehouse', 'warehouse_notes'=>'Ambient note'];
$ambient = $_POST;
$warehouse = Data::defaultDataWithEditor([], 'warehouse_logistics', ['warehouse_location'=>'Gewähltes Lager', 'warehouse_notes'=>'Explizite Notiz']);
$assert($warehouse['warehouse_location'] === 'Gewähltes Lager' && $warehouse['warehouse_notes'] === 'Explizite Notiz' && $_POST === $ambient, 'Warehouse defaults read or mutated ambient form data.');
$assert(Data::defaultDataWithEditor([], 'warehouse_logistics', [])['warehouse_location'] === '', 'Empty explicit request inherited ambient warehouse.');
$retained = Data::defaultDataWithEditor(['default_data_json'=>'{"warehouse_location":"Gespeichertes Lager"}'], 'warehouse_logistics', ['warehouse_location'=>'Neuer Request']);
$assert($retained['warehouse_location'] === 'Gespeichertes Lager', 'Existing library field lost its original precedence over posted defaults.');
foreach (array_keys(Registry::labels()) as $kind) {
    $typed = Data::defaultDataWithEditor(['default_data_json'=>'{"custom":"keep"}'], $kind, []);
    $assert($typed['custom'] === 'keep' && $typed['loaded_from_block'], 'Type defaults discarded custom data: '.$kind);
    $effective = Data::effectiveInstanceData($block($kind));
    $assert(is_array($effective) && isset($effective['text_align']), 'Empty legacy data could not be loaded: '.$kind);
}
echo "offer block data service test passed\n";
