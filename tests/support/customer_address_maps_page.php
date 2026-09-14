<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
$id=1;$permissions=['customers.edit'=>($argv[1]??'edit')==='edit'];
$customerAddressMaps=[['id'=>41,'title'=>'Standorte Österreich','created_at'=>'2026-09-14 10:00:00']];
echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container"><h1>Kunde · Dokumente</h1>';
require __DIR__.'/../../app/Views/customers/address-maps.php';
echo '</main></body></html>';
