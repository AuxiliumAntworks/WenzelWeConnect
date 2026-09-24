<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_spot_bootstrap.php';
function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; }
function checked(mixed $value): string { return $value ? ' checked' : ''; }
$countries = ['AT'=>'Österreich','DE'=>'Deutschland'];
$payload = stream_get_contents(STDIN);
parse_str($payload, $post);
if (($argv[1] ?? '') === 'save') {
    $rows = \App\Services\OfferFreightTourService::fromPost($post, [], $countries);
    $data = \App\Services\OfferBlockDataService::instanceData(['data_json'=>json_encode(['spot_tours'=>$rows])]);
    echo json_encode(['data'=>$data,'html'=>\App\Views\OfferFreightSpotRenderer::html($data)], JSON_THROW_ON_ERROR);
    exit;
}
$blockData = $payload !== '' ? ['spot_tours'=>\App\Services\OfferFreightTourService::fromPost($post, [], $countries)] : [];
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/country-select.css">
</head><body class="wc-design-system"><main style="padding:16px"><form><input type="hidden" id="spotOfferCustomerId" value="42">
<?= (new \App\Views\ViewRenderer())->render('offers/spot/tours',['blockData'=>$blockData,'countryOptions'=>$countries]) ?>
</form></main><script src="/assets/admin/country-select.js"></script><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editorjs-init.js"></script></body></html>
