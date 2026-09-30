<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
function page_start(string $title,string $subtitle=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__content"><div class="wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions">'.App\Admin\SettingsNavigation::backButton('/system/settings/customer-types').'</div></header>';
}
function page_end(): void { echo '</main></body></html>'; }
$scenario=$argv[1] ?? 'edit';
$rows=[];
foreach (App\Services\CustomerTypeService::TYPES as $code=>$name) $rows[]=['code'=>$code,'name'=>$name,'sort_order'=>10*(count($rows)+1),'is_active'=>1];
$rows[]=['code'=>'custom','name'=>str_repeat('Öffentliche Einrichtung ',7),'sort_order'=>40,'is_active'=>0];
$canEdit=$scenario!=='readonly';
$installed=$scenario!=='missing';
$error=$scenario==='invalid'?'Diese Bezeichnung ist bereits vorhanden.':'';
$input=$scenario==='invalid'?['code'=>'','name'=>'Unternehmen','sort_order'=>'5','is_active'=>'1']:[];
if($scenario==='empty')$rows=[];
require __DIR__.'/../../app/Views/settings/customer-types.php';
