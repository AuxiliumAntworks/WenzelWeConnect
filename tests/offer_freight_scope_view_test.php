<?php
declare(strict_types=1);
function scopeAssert(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
foreach(['normal','locked'] as $mode){
 $process=proc_open([PHP_BINARY,__DIR__.'/support/offer_freight_scope_page.php',$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);
 scopeAssert(proc_close($process)===0&&$errors==='','Rendering error: '.$errors);
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);$x=new DOMXPath($dom);
 $rows=$x->query('//table/tbody/tr');scopeAssert($rows->length===12,'Block rows lost.');
 $expected=[0=>'AT 8324 Kirchberg/Raab',1=>'DE 20095 Hamburg',4=>'<script>alert("x")</script> & Test',5=>'Sehr langer Geltungsbereich'];
 foreach($rows as $i=>$row){$cells=$x->query('./td',$row);scopeAssert($cells->length===5,'Existing columns changed.');
  $hints=$x->query('./td[3]/div[contains(@class,"uk-text-break")]',$row);
  scopeAssert($hints->length===(isset($expected[$i])?1:0),'Missing, empty or unrelated scope in row '.$i);
  scopeAssert(!str_contains($cells->item(2)->textContent,'Geltungsbereich:'),'Scope label still visible.');
  scopeAssert($x->query('./td[3]/div[text()="Frachtkosten" or text()="Bedingungen"]',$row)->length===0,'Additional subtitle visible.');
  scopeAssert(!str_contains($cells->item(2)->textContent,'Unterpunkt'),'Child hint still visible.');
  if(isset($expected[$i]))scopeAssert(str_contains($hints->item(0)->textContent,$expected[$i]),'Scope mixed between blocks.');
 }
 scopeAssert($x->query('//table/tbody/tr/td[3]/div[not(contains(@class,"uk-text-break")) and not(contains(@class,"w-offer-block-heading")) and not(starts-with(text(),"Gesperrt:"))]')->length===0,'Additional title/group information remains.');
 scopeAssert($x->query('//td//script')->length===0,'Scope rendered as HTML.');
 scopeAssert($x->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1,'Header return changed.');
 if($mode==='locked')scopeAssert($x->query('//table//a')->length===0,'Locked actions became interactive.');
 else scopeAssert($x->query('//table//a[contains(@href,"/freight?")]')->length===10,'Freight actions changed.');
}
echo "PASS: independent scopes, empty/invalid values, escaping, locked/unlocked rows, existing columns/actions and header return.\n";
