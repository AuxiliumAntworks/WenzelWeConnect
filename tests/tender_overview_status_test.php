<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
function overviewCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
foreach(['state=done'=>true,'state=approval'=>true,'state=not_offered'=>true,'state=won'=>true,'state=lost'=>true,'state=review'=>true,'state=draft&reader=1'=>false,'submitted=1'=>true,'submitted=1&no_documents=1'=>true,'submitted=1&reader=1'=>false,'submitted=1&long=1'=>true,''=>true,'submitted=1&section=notes'=>false,'submitted=1&section=reminders'=>false,'submitted=1&section=activity'=>false] as $query=>$editable){
    $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step=7&tab=overview&'.$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    overviewCheck(proc_close($p)===0&&$error==='','Overview render failed: '.$query.' '.$error);
    $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
    overviewCheck($x->query('//h:form[@data-tender-status-form]')->length===($editable?1:0),'Status form visibility: '.$query);
    if(!$editable)continue;
    overviewCheck($x->query('//*[@data-tender-overview-status]//h:form[@data-tender-status-form]')->length===1,'Editor outside status section');
    overviewCheck($x->query('//*[@data-tender-overview-status]//h:section')->length===0,'Nested section changes shared layout');
    overviewCheck($x->query('//*[@data-tender-status-timeline]//h:form')->length===0,'Editor placed in timeline');
    overviewCheck($x->query('//h:select[@name="status_code"]/h:option')->length>=2,'Status choices missing');
    $current=$x->query('//*[@data-tender-current-status]');
    overviewCheck($current->length===1&&trim($current->item(0)->textContent)==='Aktueller Status: '.trim($x->query('//h:select[@name="status_code"]/h:option[@selected]')->item(0)->textContent),'Saved status text missing or incorrect');
    overviewCheck($x->query('//*[@data-tender-current-status]/following-sibling::h:div[contains(@class,"wc-form-grid")]')->length===1,'Current status must precede aligned fields');
    if($query==='state=done')overviewCheck($x->query('//h:select[@name="status_code"]/h:option[@value="draft"]')->length===1,'Done-to-draft option missing');
    overviewCheck($x->query('//h:option[@selected]')->item(0)->getAttribute('value')===(str_starts_with($query,'state=')?explode('&',substr($query,6))[0]:($query===''?'draft':'submitted')),'Current status lost');
    overviewCheck($x->query('//h:input[@name="context"]')->length===1&&$x->query('//h:input[@name="signature"]')->length===1,'Signed fields missing or duplicated');
    overviewCheck($x->query('//*[@name="reason" and @maxlength="1000"]')->length===1,'Shared reason missing');
    overviewCheck($x->query('//h:script[contains(@src,"tender-status.js?v=")]')->length===1,'Status script missing/duplicated');
    overviewCheck($x->query('//*[@data-tender-overview-status]//h:dt')->length>=6,'Existing status facts lost');
}
echo "Overview status: submitted editor, reader, document rights, step 7, long content, other statuses/subtabs and shared form passed.\n";
