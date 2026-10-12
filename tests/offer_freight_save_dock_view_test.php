<?php
declare(strict_types=1);
function dockView(string $query): DOMXPath {
 $p=proc_open([PHP_BINARY,__DIR__.'/support/offer_freight_save_dock_page.php',$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
 if(proc_close($p)!==0||$errors!=='')throw new RuntimeException($errors);
 $d=new DOMDocument();@$d->loadHTML('<?xml encoding="utf-8" ?>'.$html);return new DOMXPath($d);
}
function dockCheck(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
foreach(['open','complete','skipped'] as $status){
 $x=dockView('status='.$status);$dock='//div[contains(@class,"w-block-save-dock__actions")]';
 dockCheck($x->query($dock.'/button')->length===5,'Five save commands required');
 dockCheck($x->query($dock.'/button[@value="save_offer_matrix_and_previous"][@form="customerMatrixForm"][@title="Speichert mit aktuellem Status und öffnet den vorigen Baustein"]')->length===1,'Previous save missing');
 dockCheck($x->query($dock.'/a')->length===1,'Close action required');
 dockCheck($x->query('//button[contains(@value,"save_offer_matrix") or contains(@value,"finish_offer_matrix")]')->length===5,'Duplicate save');
 dockCheck($x->query('//select[@name="edit_status"][@form="customerMatrixForm"]/option[@selected]')->item(0)->getAttribute('value')===$status,'Stored status missing');
 dockCheck($x->query('//a[contains(@href,"settings/tariff-matrix")]')->length===0,'Matrixpflege remains');
 dockCheck($x->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1,'Header return missing');
 dockCheck($x->query('//form[@id="customerMatrixForm"]')->length===1,'Wrong form owner');
}
$x=dockView('empty=1');dockCheck($x->query('//select[@name="edit_status"]')->length===0,'Empty matrix offers status save');
dockCheck($x->query('//button[@form="customerMatrixForm"]')->length===0,'Empty matrix offers unavailable save');
if(is_dir(__DIR__.'/../baseline')){
 $controls=function(DOMXPath $x):array{$out=[];foreach($x->query('//input|//select|//textarea') as $e){if(in_array($e->getAttribute('name'),['_csrf','edit_status'],true))continue;$out[]=[$e->tagName,$e->getAttribute('name'),$e->getAttribute('type'),$e->getAttribute('value'),$e->getAttribute('form'),$e->getAttribute('required'),$e->textContent];}return $out;};
 dockCheck($controls(dockView('before=1'))===$controls(dockView('')),'Existing fields or form assignments changed');
}
echo "PASS freight dock view: one action group, stored states, empty matrix, header return, existing fields preserved.\n";
