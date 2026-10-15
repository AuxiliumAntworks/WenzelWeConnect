<?php
declare(strict_types=1);
// Local visual fixture, no application bootstrap credentials or external actions.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'], true)) { http_response_code(404); exit; }
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
require dirname(__DIR__,2).'/app/bootstrap.php';
function page_start(string $title,string $subtitle=''):void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p><a href="/system/settings/offers">Zurück zu den Einstellungen</a></header>';
}
function page_end():void {echo '</main></body></html>';}
if(!function_exists('selected')) { function selected($value,$expected):string{return (string)$value===(string)$expected?' selected':'';} }
if($path==='/template') {
 $kind=($_GET['kind']??'daily')==='annual'?'annual':'daily';
 page_start(($kind==='annual'?'Jahresofferte':'Tagespreisofferte').' – lokale Vorschau');
 $pdfId=99;$pdfTemplate=['pdf_layout_key'=>$kind,'pdf_cover_layout_json'=>json_encode(['metadata_line_style'=>'01','block_line_style'=>'02'])];
 require dirname(__DIR__,2).'/app/Views/settings/cover-layout-fields.php';page_end();return;
}
$values=App\Tenancy\TenantDesignParameterCatalog::formValues([]);
$values['pdf_customer_logo_max_width_mm']='60';$values['pdf_customer_logo_max_height_mm']='18';
$settings=$offerSettings=[];$assets=[];$errors=[];$savedPdfValues=[];
foreach($values as $key=>$value){$settings[$key]=['setting_value'=>$value];$offerSettings[$key]=['setting_value'=>$value];}
$customerDocumentLetterheadAvailable=$customerDocumentFollowingLetterheadAvailable=$customerDocumentPdfPasswordConfigured=false;
$customerDocumentLetterheadPath=$customerDocumentFollowingLetterheadPath='';$customerDocumentPdfPasswordHistory=[];
$panel=['scope'=>1,'page'=>'design','error'=>'','can_write'=>true,'own'=>$values,'base'=>$values,'submitted'=>[],
    'contexts'=>[['scope_id'=>0,'name'=>'Grundwert'],['scope_id'=>1,'name'=>'Synthetisches Testunternehmen mit langer Bezeichnung Österreich GmbH']],
    'history'=>[],'sources'=>[],'form'=>['context'=>'synthetic','signature'=>'synthetic']];
App\Tenancy\TenantDesignParameterContext::within(1,$values,function()use($settings,$offerSettings,$assets,$errors,$savedPdfValues,$customerDocumentLetterheadAvailable,$customerDocumentFollowingLetterheadAvailable,$customerDocumentPdfPasswordConfigured,$customerDocumentLetterheadPath,$customerDocumentFollowingLetterheadPath,$customerDocumentPdfPasswordHistory){
    require dirname(__DIR__,2).'/app/Views/settings/design.php';
},$panel);
