<?php
declare(strict_types=1);

function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function page_back_action(string $url,string $label='Zurück'):void{echo '<header class="wc-page-header__back"><a href="'.e($url).'">'.e($label).'</a></header>';}
function page_start(string $title,string $subtitle):void{echo '<main><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';}
function page_end():void{echo '</main>';}
$render=static function(string $url,string $label):string{
    $backUrl=$url;$backLabel=$label;$message='Fehler <intern>';$reference='KV-PDF-TEST';
    ob_start();require __DIR__.'/../app/Views/offers/tenant-cooperation-pdf-error.php';return (string)ob_get_clean();
};
$offer=$render('/system/offers/show?tenant=1&id=10','Zurück zum Angebot');
$list=$render('/system/offers?tenant=1','Zur Angebotsliste');
foreach([$offer,$list] as $html){
    if(substr_count($html,'wc-page-header__back')!==1||str_contains($html,'uk-button uk-button-default')
        ||!str_contains($html,'Fehler &lt;intern&gt;'))throw new RuntimeException('KV PDF error view lost single header return or escaping');
}
if(!str_contains($offer,'Zurück zum Angebot')||!str_contains($list,'Zur Angebotsliste'))throw new RuntimeException('Contextual KV return label lost');
echo "Tenant KV PDF error view: contextual single header return and escaped error passed.\n";
