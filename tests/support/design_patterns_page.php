<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><h1>'.e($title).'</h1></header>';
}
function page_end(): void { echo '</main></body></html>'; }
$settings = [];
$tokens = [['label'=>'Primärfarbe','key'=>'color_primary','value'=>'#82BC21','role'=>'primary']];
$actionColors = ['positive'=>'#82BC21','review'=>'#fbba02','negative'=>'#d93025'];
$tabDesign = ['style'=>'underline','alignment'=>'left','size'=>'standard'];
require __DIR__.'/../../app/Views/settings/design-patterns.php';
