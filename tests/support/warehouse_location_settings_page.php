<?php
declare(strict_types=1);
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="synthetic">'; }
function page_start(string $title, string $subtitle=''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).'</title>';
    foreach (['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container uk-margin-top"><header class="wc-page-header"><div><span>EINSTELLUNGEN</span><h1>'.e($title).'</h1></div><a class="wc-button wc-button--secondary wc-page-header__back" data-settings-back href="/system/settings/offers">Zurück zu den Einstellungen</a></header>';
}
function page_end(): void { echo '</main><script src="/assets/admin/country-select.js"></script><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script>document.addEventListener("DOMContentLoaded",()=>{document.querySelector("[data-warehouse-settings-form]").addEventListener("submit",event=>{event.preventDefault();let result=document.createElement("pre");result.id="synthetic-save-result";result.textContent=document.querySelector("[data-locations-payload]").value;document.body.append(result);});});</script></body></html>'; }
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$path=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){header('Content-Type: application/json; charset=utf-8');echo json_encode(App\Services\WarehouseDeliveryHours::fromPayload((string)($_POST['locations_payload']??'')),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);return;}
$tenantName='Wenzel Logistics GmbH';$tenantId=1;$revision=2;$configured=true;$error='';$history=[];
$locations=[
 ['name'=>'Lager Werndorf','order_email'=>'lager.werndorf@example.invalid','order_email_name'=>'','delivery_hours'=>App\Services\WarehouseDeliveryHours::normalize(null)],
 ['name'=>'Lager St. Michael in Obersteiermark','order_email'=>'lager.stmichael@example.invalid','order_email_name'=>'','delivery_hours'=>App\Services\WarehouseDeliveryHours::normalize(['mon'=>[['from'=>'07:00','to'=>'12:00'],['from'=>'13:00','to'=>'16:00']]])],
];
$countryOptions=['AT'=>'Österreich (AT)','DE'=>'Deutschland (DE)','PL'=>'Polen (PL)'];
$services=['Entladen und Einlagern von angelieferter Ware','Ladehilfe für Monteure bei schweren Teilen'];
$moduleTypesText='inbound | Einlagern | Wareneingang';$unitOptionsText='inbound | per_loading_unit | je Lademittel';$storageTypesText='Blocklager | Blocklager';
require dirname(__DIR__,2).'/app/Views/settings/warehouse-logistics.php';
