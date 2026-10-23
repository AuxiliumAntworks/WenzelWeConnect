<?php
declare(strict_types=1);
// Visual fixture only; all storage and authorization are tested separately in an isolated MariaDB.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/navigation-preview'){require __DIR__.'/settings_scope_page.php';return;}
require_once dirname(__DIR__,2).'/app/bootstrap.php';
$priceUnitSettingsPreview=$path==='/system/settings/freight-price-units';
if(!$priceUnitSettingsPreview)unset($priceUnitSettingsPreview);
require __DIR__.'/freight_price_units_page.php';
