<?php
declare(strict_types=1);
function overviewAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
foreach(['normal','locked','readonly','no-ui','empty'] as $mode){
 $p=proc_open([PHP_BINARY,__DIR__.'/support/offer_block_overview_page.php',$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);
 overviewAssert(proc_close($p)===0&&$errors==='','Render error: '.$errors);
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$x=new DOMXPath($dom);
 overviewAssert($x->query('//header//a[contains(@class,"wc-page-header__back")]')->length===1,'Header return missing/duplicated');
 overviewAssert(!str_contains($html,'Empfohlener Ablauf:')&&!str_contains($html,'Baustein über Eingabefilter auswählen'),'Obsolete workflow instructions remain');
 $groupAdd=$x->query('//a[normalize-space(.)="Leistungsgruppe hinzufügen"]');
 overviewAssert($groupAdd->length===(in_array($mode,['normal','empty'],true)?1:0),'Group add link duplicated or permission changed');
 if($groupAdd->length){$link=$groupAdd->item(0);overviewAssert($link->getAttribute('href')==='/system/offers/service-groups?offer_id=10','Group add destination changed');overviewAssert($x->query('ancestor::div[contains(@class,"uk-card")][h2[normalize-space(.)="Baustein laden"]]',$link)->length===1,'Group add link not in the block loading card');}

 overviewAssert($x->query('//script[contains(@src,"offer-block-overview.js?v=")]')->length===1,'Read-only interaction asset missing');
 if($mode==='empty'){overviewAssert($x->query('//td[@colspan="5"]')->length===1,'Empty state columns');continue;}
 overviewAssert($x->query('//table/tbody/tr')->length===21,'A block was lost or duplicated');
 overviewAssert($x->query('//tr[@data-logistics-parent="100"]')->length===12,'Legacy group children missing');
 overviewAssert($x->query('//tr[@id="moved-500"][@data-logistics-parent]')->length===0,'Separate terms hidden with group');
 overviewAssert($x->query('//tr[@id="moved-401"][@data-logistics-parent]')->length===0,'Contact child included in logistics group');
 overviewAssert($x->query('//button[@data-logistics-toggle]')->length===3,'Multiple legacy/managed groups missing');
 overviewAssert($x->query('//tr/td[2]//button[@data-logistics-toggle]')->length===3,'Toggle must be beside group marker');
 overviewAssert($x->query('//tr/td[3]//button[@data-logistics-toggle]')->length===0,'Toggle indents title');
 overviewAssert($x->query('//div[@id="offer-blocks"][@data-offer-id="10"]')->length===1,'Offer-scoped state missing');
 foreach($x->query('//button[@data-logistics-toggle]') as $toggle){
  overviewAssert($toggle->getAttribute('type')==='button'&&$toggle->getAttribute('aria-expanded')==='true','Toggle must not submit or start closed');
  foreach(explode(' ',$toggle->getAttribute('aria-controls')) as $id)overviewAssert($x->query('//tr[@id="'.$id.'"]')->length===1,'Broken/ambiguous controlled row');
 }
 foreach($x->query('//table/tbody/tr') as $row)overviewAssert($x->query('./td',$row)->length===5,'Missing number/group/title/status/actions column');
 if(in_array($mode,['locked','readonly'],true))overviewAssert($x->query('//button[@data-service-handle]')->length===0,'Readonly view gained drag rights');
 if($mode==='locked')overviewAssert($x->query('//table//a')->length===0,'Locked offer gained mutation actions');
 // Nutzerauftrag 27.11.2026: gesperrt = ursprüngliche Buttons ohne Funktion, keine „… gesperrt“-Buttons.
 if($mode==='locked'){
  overviewAssert(!preg_match('/(Bearbeiten|Entfernen|Fracht) gesperrt/u',$html),'Locked label buttons still rendered');
  $lockedRows=$x->query('//table/tbody/tr');
  foreach($lockedRows as $row){
   overviewAssert($x->query('./td[5]//span[contains(@class,"uk-disabled")][@aria-disabled="true"][.//span[@uk-icon="pencil"]]',$row)->length===1,'Locked row lost disabled edit button');
   overviewAssert($x->query('./td[5]//span[contains(@class,"uk-disabled")][@aria-disabled="true"][.//span[@uk-icon="trash"]]',$row)->length===1,'Locked row lost disabled remove button');
   overviewAssert($x->query('./td[5]//*[@href]',$row)->length===0,'Locked button has a target');
  }
 }
 if($mode==='readonly')overviewAssert($x->query('//span[@uk-icon="pencil"]|//span[@uk-icon="trash"]')->length===0,'Readonly view without edit right gained buttons');
 overviewAssert($x->query('//tr[@hidden]')->length===0,'Children inaccessible without JavaScript');
}
echo "PASS: multiple groups, 12 children, separate terms/contact rows, locked/readonly/no-group-UI, empty state, accessible non-submitting toggles, assets and header.\n";
