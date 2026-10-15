<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) { return; }
    $path = dirname(__DIR__, 2).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    if (is_file($path)) { require $path; }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function selected(mixed $actual, mixed $expected): string { return (string)$actual === (string)$expected ? ' selected' : ''; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="fixture">'; }
function alert_saved(): void {}
function page_back_action(string $url, string $label, array $attributes = []): void { $GLOBALS['back'] = [$url,$label]; }
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container"><header class="wc-page-header"><div class="wc-page-header__intro"><div class="wc-page-header__kicker">ANGEBOTE</div><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></div><div class="wc-page-header__actions"><a class="uk-button uk-button-default" href="'.e($GLOBALS['back'][0]).'">'.e($GLOBALS['back'][1]).'</a></div></header>';
}
function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }

$active = isset($_GET['active']);
$lvs = ($_GET['kind'] ?? '') === 'lvs';
$code = 'surcharge.fuel';
$name = 'Treibstoffzuschläge';
$block = [
    'id'=>9054, 'offer_id'=>659, 'block_id'=>1, 'block_code'=>$code,
    'library_name'=>$name, 'library_code'=>$code,
    'title'=>'', 'group_name'=>'Zuschläge', 'group_code'=>'surcharges',
    'content'=>'Einleittext für die '.$name, 'data_json'=>'',
    'edit_status'=>'open', 'page_hint'=>'', 'required_hint'=>'',
];
$data = ['scale_headers'=>['Warenwert', 'Tarif'], 'scale_rows'=>[['bis € 2.500', '€ 2,30']], 'scale_rows_touched'=>true, 'post_content'=>'Werte über € 5.000 auf Anfrage.'];
if ($active) {
    $service = $lvs ? App\Services\OfferLvsProhibitedCustomerService::class : App\Services\OfferSvsProhibitedCustomerService::class;
    $field = $lvs ? 'lvs_prohibited_customer' : 'svs_prohibited_customer';
    [$block['content'], $data] = $service::forSave($block, [], $data, [$field.'_present'=>'1', $field=>'1', 'content'=>$block['content']]);
}
$data = ['scale_headers'=>['Dieselpreise von','bis','Aufschlag'], 'scale_rows'=>isset($_GET['empty']) ? [] : [['1,460 €','1,495 €','0%']], 'scale_rows_touched'=>true, 'source_url'=>'https://example.invalid/diesel', 'adjustment_timing'=>'wöchentlich', 'post_content'=>'Bestehender Ausleittext'];
$block['data_json'] = json_encode($data, JSON_UNESCAPED_UNICODE);
$blockData = App\Services\OfferBlockDataService::instanceData($block);
[$block, $blockData] = App\Services\OfferSvsProhibitedCustomerService::editorValues($block, $blockData);
[$block, $blockData] = App\Services\OfferLvsProhibitedCustomerService::editorValues($block, $blockData);
$offerId=659; $blockInstanceId=9054; $editorKind='scale'; $isFreightBlock=false;
$offerCustomerIdForBlock=1; $sentEditOverride=false; $prevId=0; $nextId=0;
$positionParts=['Teil- und Komplettladung', 'Zuschläge']; $svsReady=false;
$svsRows=[['goods_value_from'=>0, 'goods_value_to'=>2500, 'price_per_shipment'=>2.3, 'requires_request'=>0, 'note'=>'']];
$automaticIntroTemplateApplied=0; $isCoverCustomerBlock=false;
require dirname(__DIR__, 2).'/app/Views/offers/block-edit.php';
