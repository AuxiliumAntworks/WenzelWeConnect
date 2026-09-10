<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_start(...$args): void {
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><style>:root{--w-dark:#111429;--w-primary:#82bc21;--w-font:Arial,sans-serif}body{padding:20px;max-width:1200px;margin:auto}</style></head><body class="wc-design-system">';
}
function page_end(): void { echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
function alert_saved(): void {}
$blocks=[['id'=>1,'name'=>'Seefracht Österreich','is_active'=>1],['id'=>2,'name'=>'Seefracht Import','is_active'=>0]];
$selectedBlock=$blocks[0];
$defaults=App\Services\SeaFreightOfferService::emptyData();
$revision='fixture-revision';$error='';
require __DIR__.'/../../app/Views/settings/sea-freight.php';
