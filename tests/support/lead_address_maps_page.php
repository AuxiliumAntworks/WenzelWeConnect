<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
$leadId=7;$lead=['id'=>7,'customer_id'=>1];
$map=['id'=>41,'customer_id'=>1,'title'=>'Standorte Österreich','created_at'=>'2026-09-14 10:00:00'];
$leadAddressMapData=['ready'=>true,'canEdit'=>($argv[1]??'edit')!=='view','assigned'=>($argv[1]??'')==='assigned'?[$map]:[],'available'=>($argv[1]??'')==='assigned'?[]:[$map]];
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container"><h1>Lead · Dokumente</h1>';
require __DIR__.'/../../app/Views/leads/address-maps.php';
echo '</main></body></html>';
