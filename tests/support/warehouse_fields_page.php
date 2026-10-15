<?php
declare(strict_types=1);

function selected(mixed $actual, mixed $expected): string { return (string)$actual === (string)$expected ? ' selected' : ''; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="fixture">'; }
function alert_saved(): void {}
function page_back_action(string $url, string $label, array $attributes = []): void { $GLOBALS['back'] = [$url,$label]; }
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container"><header class="wc-page-header"><div class="wc-page-header__intro"><div class="wc-page-header__kicker">ANGEBOTE</div><h1>'.e($title).'</h1><p>'.e($subtitle).'</p></div><div class="wc-page-header__actions"><a class="uk-button uk-button-default" href="'.e($GLOBALS['back'][0]).'">'.e($GLOBALS['back'][1]).'</a></div></header>';
}
function page_end(): void { echo '<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editor-variables.js"></script><script src="/assets/admin/editorjs-init.js"></script></main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }


$offerId=1; $offerNumberForBlock='TEST-LAGER'; $blockInstanceId=202; $editorKind='warehouse_logistics'; $isFreightBlock=false;
$offerCustomerIdForBlock=0; $sentEditOverride=false; $prevId=0; $nextId=0; $positionParts=['Logistik-Leistungen','Lagerlogistik']; $svsReady=false;
$automaticIntroTemplateApplied=0; $isCoverCustomerBlock=false;$textTemplates=[];$globalVariables=[];
$block=['id'=>202,'offer_id'=>1,'block_code'=>'warehouse.logistics','config_json'=>'{"editor":"warehouse_logistics"}','library_name'=>'Lagerlogistik','title'=>'Lagerlogistik','group_name'=>'Logistik','content'=>'','data_json'=>'','edit_status'=>'complete','page_hint'=>'','required_hint'=>''];
$block['data_json']=json_encode($fixtureData);
$blockData=App\Services\OfferBlockDataService::instanceData($block);
require dirname(__DIR__,2).'/app/Views/offers/block-edit.php';
