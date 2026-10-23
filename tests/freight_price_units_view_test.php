<?php
declare(strict_types=1);
function unitView(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function unitPage(array $get,bool $settings=false,array $post=[]):DOMXPath {
 $code='$_GET='.var_export($get,true).';$_POST='.var_export($post,true).';$_SERVER["REQUEST_METHOD"]="'.($post?'POST':'GET').'";'.($settings?'$priceUnitSettingsPreview=true;':'').'require '.var_export(__DIR__.'/support/freight_price_units_page.php',true).';';
 $p=proc_open([PHP_BINARY,'-r',$code],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$html=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);unitView(proc_close($p)===0&&$err==='',$err);
 $d=new DOMDocument();@$d->loadHTML('<?xml encoding="UTF-8">'.$html);return new DOMXPath($d);
}
foreach(['empty','filled','saved','long'] as $state){
 $x=unitPage(['state'=>$state]);$select=$x->query('//select[@id="matrix_basis_price_unit"]')->item(0);
 unitView($select&&$select->getAttribute('form')==='customerMatrixForm','Form association missing');
 unitView($x->query('//option[@value="package"][text()="je Paket"]')->length===1,'Package label wrong');
 unitView($x->query('//select[@id="matrix_basis_price_unit"]/option')->length===($state==='saved'?8:7),'Options missing');
 $selected=$x->query('//select[@id="matrix_basis_price_unit"]/option[@selected]')->item(0)?->getAttribute('value')??'';
 unitView($selected===match($state){'empty'=>'','saved'=>'__saved',default=>'shipment'},'Selection changed '.$state);
 unitView($x->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1,'Header return missing');
 unitView($x->query('//input[starts-with(@name,"offer_line_price")]')->length===4,'Matrix changed');
}
$x=unitPage([],true);unitView($x->query('//input[@required]')->length===12,'Setting fields missing');
unitView($x->query('//script[contains(@src,"freight-price-units.js?v=")]')->length===1,'Missing asset version');
unitView($x->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1,'Setting return missing');
$x=unitPage([],true,['units'=>['kg'=>['label'=>'','order'=>'40','active'=>'1']],'new_label'=>'Beibehalten']);
unitView($x->query('//input[@id="unit-kg"][@aria-invalid="true"]')->length===1,'Server missing field not marked');
unitView($x->query('//input[@id="new-price-unit"][@value="Beibehalten"]')->length===1,'Draft lost');
// Render the actual overview, desktop and mobile menu from one shared catalog.
$p=proc_open([PHP_BINARY,__DIR__.'/support/settings_scope_page.php'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$html=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);unitView(proc_close($p)===0&&$err==='',$err);
$d=new DOMDocument();@$d->loadHTML('<?xml encoding="UTF-8">'.$html);$x=new DOMXPath($d);
$links=$x->query('//a[contains(@href,"/system/settings/freight-price-units")][not(@target)]');unitView($links->length===3,'Unit must appear in overview, desktop and mobile menu');
foreach($links as $link)unitView(str_contains($link->textContent,'Preiseinheiten'),'Menu label differs');
echo "PASS unit views: defaults, empty/saved/long labels, form ownership, unchanged matrix controls, required field errors, draft retention, header return and all three settings navigation surfaces.\n";
