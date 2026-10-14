<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="synthetic">';}
function alert_saved():void{}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 foreach(['/vendor/uikit/uikit.min.css','/assets/admin/admin-pro.css','/assets/design-system/wc-design-system.css'] as $asset)echo '<link rel="stylesheet" href="'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Einstellungen</div><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions w-page-header-aside">'.($GLOBALS['wenzel_page_header_aside_html']??'').'</div></header>';
 unset($GLOBALS['wenzel_page_header_aside_html']);
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
require dirname(__DIR__,2).'/app/Helpers/admin.php';

$offerId=1;$blockInstanceId=120;$error=($_GET['error']??'')!==''?'Die Frachtmatrix konnte nicht sicher erkannt werden. Nicht zugeordnete Zahl in R4C3.':'';$token='synthetic-preview-token';
[$source,$mapping,$basis]=json_decode(file_get_contents(__DIR__.'/../fixtures/freight_matrix_ai.json'),true)[$_GET['fixture']??'pallet_vp'];
$result=(new App\Services\FreightMatrixAiValidation(new App\Services\FreightMatrixAiGrid($source)))->validate($mapping,$basis);
if(isset($_GET['image'])){$result['source_image']=App\Services\FreightMatrixAiImage::fromBytes(file_get_contents(__DIR__.'/../fixtures/freight_matrix_ai.png'));$result['preview']['warnings'][]='Aus einem Screenshot erkannt: Alle Werte mit dem Bild vergleichen.';}
$post=['matrix_import_price_basis'=>$basis,'freight_sender_country'=>'AT','freight_sender_zip'=>'8502','freight_sender_city'=>'Synthetischer Absenderort mit sehr langem Namen','freight_load_unit_code'=>'EUP','excel_matrix_data'=>$source];
require dirname(__DIR__,2).'/app/Views/offers/freight-ai-preview.php';
