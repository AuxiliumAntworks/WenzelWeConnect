<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use App\Views\TenderGuide;
function guideCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$detail=['canDocuments'=>true,'counts'=>['open_requests'=>0,'requests'=>0],'documents'=>[]];
$guide=TenderGuide::build($detail,[]);
guideCheck(count($guide['steps'])===7&&!$guide['resolved'],'Seven steps / default gate');
guideCheck($guide['steps'][5]['disabled']===true&&$guide['steps'][3]['disabled']===true,'Missing final / missing original prerequisite');
$withOriginal=$detail;$withOriginal['documents']=[['document_group'=>'original','successor_id'=>null]];
guideCheck(TenderGuide::build($withOriginal,[])['requestsAvailable'],'Original upload does not enable price requests');
$withOriginal['documents'][0]['successor_id']=2;
guideCheck(!TenderGuide::build($withOriginal,[])['requestsAvailable'],'Superseded original alone enables requests');
$withOriginal['documents']=[['document_group'=>'working'],['document_group'=>'final']];
guideCheck(!TenderGuide::build($withOriginal,[])['requestsAvailable'],'Working/final documents enable requests');
foreach(['pending','rejected','withdrawn',null] as $state){$g=TenderGuide::build($detail,['round_status'=>$state]);guideCheck(!$g['resolved'],'Unresolved round exposed delivery');}
foreach(['approved','prepared'] as $state){$g=TenderGuide::build($detail,['round_status'=>$state]);guideCheck($g['resolved'],'Valid decision did not open delivery');}
guideCheck(!TenderGuide::build($detail,['legacy'=>true,'status'=>'approval'])['resolved'],'Legacy status masquerades as approval');
$detail['documents']=[['document_group'=>'original','successor_id'=>null],['document_group'=>'final','successor_id'=>2],['document_group'=>'final','successor_id'=>null]];
guideCheck(TenderGuide::build($detail,[])['steps'][5]['status']==='1 Dokument(e)','Previous version counted as current');
$stopped=TenderGuide::build($detail+['t'=>['status_code'=>'not_offered']],['round_status'=>'approved']);
guideCheck($stopped['stopped']&&!$stopped['resolved']&&$stopped['steps'][7]['status']==='Teilnahme beendet','Ended participation exposes old approval');
$detail['canDocuments']=false;
guideCheck(TenderGuide::build($detail,[])['steps'][5]['status']==='Kein Dokumentrecht','Document evidence leaked to reader without document rights');
foreach([[],['step'=>0],['step'=>8],['step'=>[]]] as $query)guideCheck(TenderGuide::selectedStep($query)===1,'Invalid tab not safely bounded');
guideCheck(TenderGuide::selectedStep(['step'=>5])===5,'Selected step lost');
guideCheck(TenderGuide::overviewSelected([]),'Default does not open overview');
guideCheck(TenderGuide::overviewSelected(['step'=>5,'tab'=>'overview']),'Explicit overview missing');
guideCheck(!TenderGuide::overviewSelected(['step'=>5]),'Working step opens overview');
guideCheck(TenderGuide::overviewSelected(['step'=>5,'reminder_saved'=>1]),'Saved reminder loses overview');
$url='/system/tenders/requests?id=23&tenant=1&conversation=4&replied=1';
guideCheck(TenderGuide::returnUrl($url,['guide'=>3])==='/system/tenders/show?id=23&tenant=1&conversation=4&replied=1&step=3','POST return context lost');
guideCheck(TenderGuide::returnUrl($url,[])===$url,'Standalone return changed');
guideCheck(TenderGuide::returnUrl('/system/tenders/documents?id=23&tenant=1&saved=1',['guide'=>4])==='/system/tenders/show?id=23&tenant=1&saved=1&step=4','Version upload return context lost');
guideCheck(TenderGuide::returnUrl('/system/tenders/edit?id=24&tenant=1',['guide'=>6])==='/system/tenders/edit?id=24&tenant=1','New customer round return changed');
foreach([1,2,3,4,5,6,7] as $step){
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step='.$step],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
 guideCheck(proc_close($p)===0&&$error==='','Detail entry rendering failed: '.$step.' '.$error);
 $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
 guideCheck($x->query('//h:nav[@data-tender-guide]/h:a')->length===8,'Main detail missing overview plus seven steps');
 guideCheck($x->query('//h:nav/h:a[@aria-current="step" and contains(.,"'.$step.'. ")]')->length===1,'Current step not identified');
 guideCheck($x->query('//h:h1')->length===1,'Duplicate page header');
 guideCheck($x->query('//*[@id="tender-detail-tabs"]')->length===0,'Legacy secondary tabs returned');
 guideCheck($x->query('//*[contains(concat(" ",normalize-space(@class)," ")," w-tender-kpi-grid ")]')->length===0,'Duplicate KPI cards returned');
 if(in_array($step,[1,6],true))guideCheck($x->query('//*[@data-tender-workflow-summary]')->length===0,'Status and approval summary returned to step '.$step);

 guideCheck($x->query('//h:aside[@data-tender-sidebar]')->length===0,'Removed sidebar returned');
 guideCheck($x->query('//h:nav/h:a[1][contains(.,"Übersicht") and contains(@href,"tab=overview")]')->length===1,'Overview does not precede step 1');
 guideCheck($x->query('//*[@data-tender-timeline]')->length===0,'Timeline still appears within a working step');
 guideCheck($x->query('//*[@id="tender-guide-heading"]')->length===0,'Redundant step navigation block returned');

 guideCheck($x->query('//*[@data-tender-participation]')->length===0,'Separate participation action returned');
 if(in_array($step,[2,4,5],true)){
  $group=[2=>'original',4=>'working',5=>'final'][$step];
  guideCheck($x->query('//h:form[@data-tender-document-upload]//h:input[@name="document_group" and @value="'.$group.'"]')->length===1,'Wrong upload group');
  guideCheck($x->query('//h:input[@name="tender_files[]" and @multiple]')->length===1,'Batch upload lost');
  guideCheck($x->query('//h:form[@data-tender-document-upload and contains(@action,"guide='.$step.'")]')->length===1,'Upload leaves selected step');
 }
}
foreach([1,2,3,4,5,6,7] as $step){
 foreach(['','&reader=1','&no_documents=1','&empty=1'] as $mode){
  $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step='.$step.'&tab=notes'.$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
  guideCheck(proc_close($p)===0&&$error==='','Shared notes failed: '.$step.$mode.' '.$error);
  $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
  guideCheck($x->query('//*[@data-tender-overview-page]')->length===1,'Overview status section missing');
  guideCheck($x->query('//h:nav/h:a[@aria-current="step" and contains(@href,"tab=overview")]')->length===1,'Overview is not active');
  guideCheck($x->query('//h:nav[@data-tender-overview-nav]//h:a[@aria-current="page" and contains(@href,"section=notes")]')->length===1,'Notes subtab is not active');
  guideCheck($x->query('//*[@id="tender-notes"]')->length===1,'Shared notes missing or duplicated');
  guideCheck($x->query('//h:nav/h:a[@aria-current="step" and contains(@href,"step='.$step.'")]')->length===1,'Notes changed selected step');
  guideCheck($x->query('//h:a[@data-guide-step-link and contains(@href,"step='.$step.'") and not(contains(@href,"tab="))]')->length===0,'Redundant return button in overview');
  guideCheck($x->query('//h:form[@data-tender-note-editor]')->length===($mode==='&reader=1'?0:1),'Note editor permission changed');
  if($mode!=='&reader=1')guideCheck($x->query('//h:form[@data-tender-note-editor]//h:input[@name="step" and @value="'.$step.'"]')->length===1,'Note save loses step');
  if($mode==='&no_documents=1')guideCheck(!str_contains($html,'Ausschreibungsunterlagen.pdf'),'Document information leaked in notes');
 }
}
foreach(['reminder'=>'tender-general-reminders','activity'=>'tender-activity-log'] as $tab=>$panel){
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step=4&tab='.$tab.'&reader=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
 guideCheck(proc_close($p)===0&&$error==='','Shared area failed: '.$tab.' '.$error);
 $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
 guideCheck($x->query('//*[@id="'.$panel.'"]')->length===1,'Shared area missing: '.$tab);
 guideCheck($x->query('//*[@id="tender-detail-tabs"]')->length===0,'Shared area restores old tabs');
 guideCheck($x->query('//h:nav/h:a[@aria-current="step" and contains(@href,"step=4")]')->length===1,'Shared area changes step');
 guideCheck($x->query('//h:form')->length===0,'Reader gained write form in shared area');
}
foreach(['status','timeline','reminders','notes','activity'] as $section){
 foreach(['','&reader=1','&empty=1','&long=1'] as $mode){
  $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&tab=overview&section='.$section.$mode],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
  guideCheck(proc_close($p)===0&&$error==='','Overview subtab failed '.$section.$mode.' '.$error);
  $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
  $selectedSection=$section==='timeline'?'status':$section;
  guideCheck($x->query('//h:nav[@data-tender-overview-nav]/h:a')->length===4,'Overview must expose four subtabs');
  guideCheck($x->query('//h:nav[@data-tender-overview-nav]//h:a[contains(@href,"section=timeline")]')->length===0,'Redundant timeline tab returned');
  guideCheck($x->query('//h:nav[@data-tender-overview-nav and contains(concat(" ",normalize-space(@class)," ")," wc-tabs ")]/h:a[contains(concat(" ",normalize-space(@class)," ")," wc-tabs__item ")]')->length===4,'Overview does not use shared tabs');
  guideCheck($x->query('//h:nav[@data-tender-overview-nav]//h:a[@aria-current="page" and contains(@href,"section='.$selectedSection.'")]')->length===1,'Wrong subtab selected');
  guideCheck($x->query('//h:details')->length===0,'Accordion returned to overview');
  guideCheck($x->query('//h:nav[@data-tender-overview-nav]//h:a[contains(@href,"section=notes")]/h:span[contains(@class,"wc-badge")]')->item(0)->textContent===($mode==='&empty=1'?'0':'1'),'Visible notes count missing');
  if(in_array($section,['status','timeline'],true)){
   guideCheck($x->query('//*[contains(concat(" ",normalize-space(@class)," ")," w-tender-timeline-marker ")]')->length===($mode==='&empty=1'?3:4),'Graphical timeline markers missing');
   guideCheck($x->query('//h:form[not(@data-tender-status-form)]')->length===0,'Timeline duplicated reminder editors');
  }
  if($section==='reminders'){
   guideCheck($x->query('//*[@data-tender-reminder-layout]/*')->length===2,'Reminder/timeline columns missing');
   guideCheck($x->query('//*[@data-tender-reminder-layout]/*[1]//*[@data-timeline-reminder-form]')->length===($mode==='&reader=1'?0:($mode==='&empty=1'?1:2)),'Reminder editors must remain in the left column');
   guideCheck($x->query('//*[@data-tender-reminder-layout]/*[2]//*[@data-tender-status-timeline]')->length===1,'Timeline must be in the right column');
   guideCheck($x->query('//*[@data-tender-reminder-layout]/*[2]//h:form')->length===0,'Read-only timeline duplicates write forms');
   guideCheck($x->query('//*[@data-tender-reminder-layout]/*[2]//*[contains(concat(" ",normalize-space(@class)," ")," w-tender-timeline-marker ")]')->length===($mode==='&empty=1'?3:4),'Reminder timeline events missing');
   $forms=$mode==='&reader=1'?0:($mode==='&empty=1'?1:2);
   guideCheck($x->query('//h:form[@data-timeline-reminder-form]')->length===$forms,'Reminder permissions changed');
   guideCheck($x->query('//h:form[@data-timeline-reminder-form]//h:input[@name="signature"]')->length===$forms,'Reminder signature lost');
  }
  guideCheck($x->query('//*[contains(@class,"wc-page-header__subtitle")]//h:span[contains(@class,"wc-badge") and . = "Entwurf"]')->length===1,'Status is not a header badge');
  guideCheck(!str_contains($html,'Zurück zu '),'Redundant return button in overview');
  guideCheck($x->query('//*[contains(@class,"wc-page-header__kicker")]')->item(0)->textContent===($mode==='&long=1'?str_repeat('Langes Beispielunternehmen ',7):'Beispielunternehmen Logistik GmbH'),'Company kicker missing');
  guideCheck($x->query('//*[contains(@class,"wc-page-header__subtitle")]//h:span[contains(@class,"wc-badge") and contains(.,"02.10.2026 12:00 Uhr")]')->length===1,'Header deadline badge missing time');
  if($selectedSection==='status'){
   guideCheck($x->query('//*[@data-tender-status-layout]/*')->length===2,'Status/timeline columns missing');
   guideCheck($x->query('//*[@data-tender-overview-status]//h:dt[.="Abgabefrist"]/following-sibling::h:dd')->item(0)->textContent==='02.10.2026 12:00 Uhr','Deadline contains duplicate status');
  }
  if($section==='status')guideCheck(!str_contains($x->query('//*[@data-tender-overview-page]')->item(0)->textContent,'Priorität'),'Priority returned');
 }
}
foreach(range(3,7) as $blockedStep){
$p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step='.$blockedStep.'&empty=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
guideCheck(proc_close($p)===0&&$error==='','Blocked step rendering failed');
$dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
guideCheck($x->query('//h:nav[@data-tender-guide]/h:a[@aria-disabled="true" and not(@href) and @tabindex="0" and contains(@title,"technische Softwareanalyse") and contains(.,"Originaldokumente fehlen")]')->length===5,'Missing original does not disable all downstream steps');
guideCheck(str_contains($html,'mindestens ein Originaldokument hochladen')&&!str_contains($html,'Preisanfragen &amp; Chat'),'Direct step 3 bypasses original requirement');
guideCheck($x->query('//*[@data-tender-step-content]//h:a[contains(@href,"step=2")]')->length===1,'Missing link to original upload');
guideCheck($x->query('//*[@data-tender-step-content]//h:form')->length===0,'Blocked downstream step exposes a form');
}
$p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','note_edit=1&step=5'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
guideCheck(proc_close($p)===0&&$error==='','Note edit rendering failed');
$dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
guideCheck($x->query('//h:form//h:input[@name="step" and @value="5"]')->length===1,'Note edit save loses step');
guideCheck($x->query('//h:a[contains(@href,"step=5&tab=notes")]')->length===2,'Note edit back/cancel loses step');

// Prerequisite matrix: only current final documents and a resolved decision unlock steps 6/7.
foreach([false,true] as $original)foreach([false,true] as $final)foreach([null,'pending','rejected','withdrawn','approved','prepared'] as $round){
 $d=['canDocuments'=>true,'documents'=>[['document_group'=>'working'],['document_group'=>'final','successor_id'=>42]]];
 if($original)$d['documents'][]=['document_group'=>'original'];
 if($final)$d['documents'][]=['document_group'=>'final'];
 $g=TenderGuide::build($d,['round_status'=>$round]);
 guideCheck(empty($g['steps'][6]['disabled'])===($original&&$final),'Step 6 prerequisite mismatch');
 guideCheck(empty($g['steps'][7]['disabled'])===($original&&$final&&in_array($round,['approved','prepared'],true)),'Step 7 prerequisite mismatch');
 if($original&&!$final)guideCheck(str_contains($g['steps'][6]['hint'],'5. Ergebnisse')&&str_contains($g['steps'][7]['hint'],'5. Ergebnisse'),'Missing final hint');
}
foreach(['&no_final=1'=>2,''=>1,'&round_status=pending'=>1,'&round_status=approved'=>0,'&round_status=prepared'=>0] as $query=>$blocked){
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step=5'.$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
 guideCheck(proc_close($p)===0&&$error==='','Prerequisite rendering failed');
 $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
 guideCheck($x->query('//h:nav[@data-tender-guide]/h:a[@aria-disabled="true" and not(@href) and @tabindex="0"]')->length===$blocked,'Rendered disabled step count mismatch');
 guideCheck($x->query('//h:nav[@data-tender-guide]/h:a[contains(.,"5. Ergebnisse") and @href]')->length===1,'Result upload is blocked');
}

echo "Tender guide: main detail entry, seven steps, native navigation, truthful status, optional steps, document rights, version counts, shared overview, notes, timeline and upload/return context passed.\n";

$collisionDetail=['canDocuments'=>true,'documents'=>[['document_group'=>'original'],['document_group'=>'final']]];
foreach([null,'pending','approved','prepared'] as $round){
 $collisionGuide=TenderGuide::build($collisionDetail,['round_status'=>$round,'document_content'=>['blockers'=>['Dateien identisch'],'duplicates'=>[]]]);
 guideCheck(!$collisionGuide['resolved']&&!empty($collisionGuide['steps'][6]['disabled'])&&!empty($collisionGuide['steps'][7]['disabled']),'Content collision did not block workflow');
}

// Completed-step colour must follow current evidence and never leak restricted state.
foreach([false,true] as $original)foreach([false,true] as $final)foreach([null,'pending','rejected','withdrawn','approved','prepared'] as $round)foreach([false,true] as $submitted)foreach([false,true] as $readable)foreach([false,true] as $stopped)foreach([false,true] as $blocked){
 $d=['canDocuments'=>$readable,'t'=>['status_code'=>$stopped?'not_offered':'draft'],'documents'=>[['document_group'=>'final','successor_id'=>99]]];
 if($original)$d['documents'][]=['document_group'=>'original'];
 if($final)$d['documents'][]=['document_group'=>'final'];
 $g=TenderGuide::build($d,['round_status'=>$round,'submitted'=>$submitted,'document_content'=>['blockers'=>$blocked?['Dateiinhalte prüfen']:[]]]);
 $visible=$readable&&$original&&!$stopped&&!$blocked;
 guideCheck($g['steps'][5]['complete']===($visible&&$final),'Result colour mismatch');
 guideCheck($g['steps'][6]['complete']===($visible&&$final&&in_array($round,['approved','prepared'],true)),'Approval colour mismatch');
 guideCheck($g['steps'][7]['complete']===($visible&&$final&&in_array($round,['approved','prepared'],true)&&$submitted),'Submission colour mismatch');
}
echo "Completed step colours: current results, approval, submission and restricted states passed.\n";

guideCheck(TenderGuide::build($collisionDetail,['round_status'=>'approved','submitted'=>true])['steps'][7]['hint']==='Abgabe dokumentiert.','Submission hint refers to removed result step');

foreach (['submitted'=>'success', 'draft'=>'neutral', 'won'=>'neutral'] as $status=>$tone) {
 $p=proc_open([PHP_BINARY,__DIR__.'/support/tender_detail_page.php','guided=1&step=7&state='.$status],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
 guideCheck(proc_close($p)===0&&$error==='','Status header rendering failed: '.$error);
 $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
 $badges=$x->query('//h:header//h:p[contains(@class,"wc-page-header__subtitle")]/h:span');
 guideCheck($badges->length===2,'Status or deadline badge missing');
 guideCheck($badges->item(0)->getAttribute('class')==='wc-badge wc-badge--'.$tone,'Wrong header status colour: '.$status);
 guideCheck($badges->item(1)->getAttribute('class')==='wc-badge wc-badge--neutral','Deadline colour changed');
}
echo "Submitted header badge: green; other states and deadline unchanged.\n";
