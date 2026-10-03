<?php
declare(strict_types=1);
function tabsCheck(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
foreach(['confirmed','submit','approved','pending','rejected','reader','result','archive'] as $state){
 $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php','state='.$state.'&step=7&submission_tabs=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);tabsCheck(proc_close($process)===0&&$error==='','Fixture failed: '.$error);
 $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
 tabsCheck($x->query('//*[@data-submission-tab]')->length===3,'Three tabs missing');
 tabsCheck($x->query('//*[@data-submission-panel]')->length===3,'Three panels missing');
 tabsCheck($x->query('//*[@data-submission-panel="portal"]//*[text()="Gewähltes Testportal"]')->length===1,'Assigned portal missing');
 tabsCheck($x->query('//*[@data-submission-panel="mail"]//*[@id="tender-guide-delivery"]')->length===1,'Mail panel not embedded');
 tabsCheck($x->query('//*[@data-submission-panel="mail"]//*[@id="tender-guide-links"]')->length===1,'Link panel not embedded');
 tabsCheck(str_contains($html,'Ergebnisdokumente als ZIP herunterladen')===in_array($state,['confirmed','submit','approved','result','archive'],true),'Approval gate changed');
 tabsCheck($x->query('//*[@data-submission-panel="download"]//h:form[@data-tender-submission]')->length===(in_array($state,['confirmed','submit'],true)?1:0),'Submission form gate/position changed');
 tabsCheck($x->query('//*[@data-submission-panel="mail"]//h:form[@data-tender-delivery]')->length===(in_array($state,['confirmed','submit','approved'],true)?1:0),'Delivery form gate/position changed');
 tabsCheck($x->query('//*[@data-submission-panel="mail"]//h:form[@data-tender-public-link-create]')->length===0,'Mail tab still asks to create a link');
 tabsCheck($x->query('//h:select[@name="channel"]')->length===0,'Tab workflow asks for channel again');
 tabsCheck($x->query('//h:input[@data-submission-channel][@value="other"]')->length===(in_array($state,['confirmed','submit'],true)?1:0),'Download channel missing');
 tabsCheck($x->query('//h:form[@data-tender-submission]')->length===(in_array($state,['confirmed','submit'],true)?1:0),'Submission form duplicated');
 foreach($x->query('//h:form') as $form)foreach(['_csrf','context','signature'] as $field)tabsCheck($x->query('.//h:input[@name="'.$field.'"]',$form)->length===1,'Signed field missing: '.$field);
 tabsCheck($x->query('//*[@data-tender-specific-portal]')->length===($state==='reader'?0:1),'Specific portal write gate');
 tabsCheck($x->query('//h:select[@name="channel"]')->length===0,'Redundant submission channel remains');
 tabsCheck($x->query('//h:input[@type="password"][@value!=""]')->length===0,'Password prefilled in HTML');
 $hash=substr(hash_file('sha256',dirname(__DIR__).'/public/assets/admin/tender-submission-tabs.js'),0,12);tabsCheck(str_contains($html,'tender-submission-tabs.js?v='.$hash),'Asset hash missing');
}
echo "Submission tabs: content placement, signed forms, resolved/pending/reader/submitted/archive states and content-hashed asset passed.\n";

$process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php','state=result&step=7&submission_tabs=1&revoked=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
tabsCheck(proc_close($process)===0&&$error==='','Revoked-link fixture failed');
tabsCheck(substr_count($html,'data-tender-delivery>')===1,'Revoked link lacks existing delivery form');
tabsCheck(!str_contains($html,'Ein weiterer Versand ist'),'Resend form shows blocking submission hint');
tabsCheck(str_contains($html,'data-editor-type="mail"')&&str_contains($html,'data-approval-field="recipient_contact_id"'),'Existing mail editor/picker changed');
echo "Revoked link: existing signed mail form restored without contradictory submission block.\n";

$selectionDom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$selectionXpath=new Dom\XPath($selectionDom);$selectionXpath->registerNamespace('h','http://www.w3.org/1999/xhtml');
$checks=$selectionXpath->query('//h:form[@data-tender-delivery]//h:input[@name="document_ids[]"]');
tabsCheck($checks->length===2,'Delivery file choice missing');
foreach($checks as $check)tabsCheck(!$check->hasAttribute('checked')&&!$check->hasAttribute('required'),'File selection default or optionality wrong');
tabsCheck($selectionXpath->query('//h:form[@data-tender-delivery]//h:input[@name="document_selection_present"]')->length===1,'Explicit empty selection marker missing');
tabsCheck($selectionXpath->query('//h:form[@data-tender-delivery]//h:textarea[@id="tender-delivery-body"]/parent::h:div/following-sibling::h:div[1][@aria-labelledby="tender-delivery-files-label"]')->length===1,'File choices must follow the message field directly');
echo "Delivery selection: unchecked result choices below message, explicit empty selection and no required file passed.\n";
