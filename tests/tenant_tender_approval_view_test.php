<?php
declare(strict_types=1);
function approvalCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
foreach(['request','empty','reader','pending','approved','rejected','submit','result','archive','reopen','withdrawn','legacy_status','pending_reopen','new_round','no_documents','working_only','required','confirmed'] as $state){
    $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php','state='.$state.'&long=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    approvalCheck(proc_close($process)===0&&$error==='','Render failed: '.$state.' '.$error);
    $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
    approvalCheck($x->query('//h:details[@data-tender-workflow-details]')->length===1,'Standalone history lost');
    approvalCheck($x->query('//h:h1')->length===1,'Single page header lost');
    approvalCheck($x->query('//h:header[contains(@class,"wc-page-header")]//h:a[contains(@class,"wc-page-header__back")]')->length===1,'Shared header return missing');
    approvalCheck($x->query('//h:details[@data-tender-step]')->length===7,'Seven guided steps missing');
    approvalCheck(!str_contains($html,'data-tender-approval-summary'),'Duplicate header returned');
    approvalCheck($x->query('//h:input[@name="destination" or @name="external_reference" or @name="result_reference"]')->length===0,'Unneeded metadata fields are still rendered');
    approvalCheck($x->query('//h:form[@data-tender-result]')->length===0&&!str_contains($html,'Ausschreibungsergebnis dokumentieren'),'Removed result form returned');
    if($state==='result')approvalCheck(str_contains($html,'Beispielportal')&&str_contains($html,'Beleg-123'),'Historical submission metadata lost');
    if($state==='archive')approvalCheck(str_contains($html,'Zuschlag-123'),'Historical result reference lost');
    $resolved=in_array($state,['approved','submit','result','archive','reopen','confirmed'],true);
    approvalCheck(str_contains($html,'Per E-Mail absenden')===$resolved,'Sending exposed before approval resolved');
    if($state==='no_documents')approvalCheck(!str_contains($html,'data-tender-confirm-no-approval'),'Approval options before documents');
    if(in_array($state,['request','empty','withdrawn','working_only','required'],true))approvalCheck($x->query('//h:input[@name="confirm_no_approval" and @required and not(@checked)]')->length===1,'Explicit confirmation missing');
    approvalCheck(!str_contains($html,'/system/tenders/send-approval'),'Legacy mail endpoint exposed');
    foreach($x->query('//h:form') as $form){
        approvalCheck($form->getAttribute('method')==='post','POST contract lost');
        foreach(['_csrf'=>'fixture-csrf','context'=>'fixture-context','signature'=>'fixture-signature'] as $name=>$value)approvalCheck($x->query('.//h:input[@name="'.$name.'" and @value="'.$value.'"]',$form)->length===1,'Signed form field lost: '.$name);
    }
    foreach($x->query('//h:a[@href]') as $link){
        if(parse_url($link->getAttribute('href'),PHP_URL_HOST)==='example.invalid'){approvalCheck($resolved,'Portal before approval');continue;}
        parse_str(parse_url($link->getAttribute('href'),PHP_URL_QUERY)??'',$query);
        approvalCheck(($query['tenant']??'')==='1','Tenant context lost');
        if(!str_contains($link->getAttribute('href'),'/approvals?'))approvalCheck(in_array(($query['id']??''),$state==='new_round'?['124','125']:['125'],true),'Tender context lost');
    }
    $request=in_array($state,['request','empty','rejected','withdrawn','working_only','required'],true);
    approvalCheck($x->query('//h:form[@data-tender-approval-request]')->length===($request?1:0),'Request permission presentation changed');
    approvalCheck($x->query('//h:input[@type="checkbox" and @name="approver_user_ids[]"]')->length===($request&&$state!=='empty'?3:0),'Eligible checker selection lost');
    if($request){
        approvalCheck(str_contains($html,'Interne Ansprechpartner')&&str_contains($html,'Abbrechen')&&str_contains($html,'name="approval_mode"'),'Original form or current rule lost');
        approvalCheck($x->query('//h:form[@data-tender-approval-request]//h:button[@type="submit" and @disabled]')->length===($state==='empty'?1:0),'Empty candidate handling changed');
    }
    approvalCheck($x->query('//h:form[@data-tender-reopen]')->length===(in_array($state,['reopen','legacy_status','pending_reopen'],true)?1:0),'Reopen form visibility changed');
    if($state==='reopen')approvalCheck($x->query('//h:textarea[@name="reopen_reason" and @required and @maxlength="1000"]')->length===1,'Reopen reason not required');
    if($state==='withdrawn')approvalCheck(str_contains($html,'Zur Bearbeitung geöffnet')&&str_contains($html,'Ausschreibung bearbeiten')&&!str_contains($html,'Freigegebene Unterlagen herunterladen'),'Withdrawn approval remains usable');
    if($state==='legacy_status')approvalCheck(str_contains($html,'Altstatus: Zur Freigabe gesendet')&&str_contains($html,'Keine Freigaberunde vorhanden')&&!str_contains($html,'Freigegebene Unterlagen herunterladen'),'Legacy evidence misrepresented');
    if($state==='new_round')approvalCheck($x->query('//h:form[@data-tender-new-round]//h:input[@name="round_deadline" and @required]')->length===1&&str_contains($html,'Neue Kundenrunde anlegen'),'Customer round form or separate deadline missing');
    if($state==='new_round')approvalCheck($x->query('//h:select[@name="round_reason_code" and @required]')->length===1&&str_contains($html,'Nachbessern, da Konditionen nicht gut genug'),'Round reason catalog lost');
    if($state==='reader')approvalCheck($x->query('//h:form')->length===0,'Reader can write');
    if($state==='pending')approvalCheck($x->query('//h:textarea[@name="note" and @required]')->length===1,'Rejection justification lost');
    foreach(['submit'=>'data-tender-submission','archive'=>'data-tender-archive-create'] as $expected=>$attribute)approvalCheck($x->query('//h:form[@'.$attribute.']')->length===(($state===$expected||($state==='confirmed'&&$expected==='submit'))?1:0),'Workflow form visibility changed: '.$attribute);
    if(!$request&&!in_array($state,['reader','legacy_status','pending_reopen','new_round','no_documents','confirmed'],true))approvalCheck($x->query('//h:details[@data-approval-round and contains(@class,"wc-accordion") and not(@open)]')->length===1,'History structure or opening state changed');
}
foreach(['result','archive'] as $state){
    $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php','state='.$state.'&without_metadata=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    approvalCheck(proc_close($process)===0&&$error==='','Empty-metadata record failed to render');
    approvalCheck(!str_contains($html,'<dt>Ziel</dt>')&&!str_contains($html,'<dt>Externer Nachweis</dt>'),'Empty metadata labels still rendered');
    approvalCheck(str_contains($html,'Dokumentierte Abgabe')&&str_contains($html,'30.09.2026 12:00'),'Submission without metadata is unreadable');
}
echo "Tender approval view: seven guided steps, explicit confirmation, delivery gate, eligible cards, signed forms, tenant links, reader/empty/pending/approved/rejected/submission/result/archive states passed.\n";

foreach(['request','reader','pending','approved','confirmed','reopen','legacy_status','pending_reopen','result','archive','new_round'] as $state)foreach([6,7] as $step){
    $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php','state='.$state.'&step='.$step.'&long=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    approvalCheck(proc_close($process)===0&&$error==='','Embedded render failed: '.$state.'/'.$step.' '.$error);
    $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
    approvalCheck($x->query('//h:details[@data-tender-workflow-details]')->length===0&&!str_contains($html,'Status, Kundenrunden und Verlauf'),'Removed details returned in step '.$step);
    approvalCheck($x->query('//h:'.($step===6?'section':'details').'[@data-tender-step="'.$step.'"]')->length===1,'Selected workflow step lost');
    if($step===6){
        $reopening=in_array($state,['reopen','legacy_status','pending_reopen'],true);
        approvalCheck($x->query('//h:section[@id="tender-reopen"]')->length===($reopening?1:0),'Separate optional reopen section missing');
        approvalCheck($x->query('//h:section[@data-tender-step="6"]//h:form[@data-tender-reopen]')->length===0,'Reopening appears as approval requirement');
        if($reopening){
            approvalCheck(str_contains($html,'Optionale Überarbeitung · Keine Voraussetzung für die Freigabe'),'Optional purpose missing');
            approvalCheck($x->query('//h:section[@id="tender-reopen"]/preceding-sibling::h:section[@data-tender-step="6"]')->length===1,'Reopen section is not after approval');
            approvalCheck($x->query('//h:section[@id="tender-reopen"]//h:textarea[@name="reopen_reason" and @required and @maxlength="1000"]')->length===1,'Reopen reason contract lost');
        }
        approvalCheck($x->query('//h:details')->length===0,'Accordion returned in step 6');
        approvalCheck(!str_contains($html,'Meine Freigaben'),'Overview link returned in step 6');
        approvalCheck($x->query('//h:header//h:small')->length===0,'Status returned in heading');
        if($state==='confirmed')approvalCheck($x->query('//*[@data-approval-status]')->length===1&&str_contains($html,'Keine Freigabe nötig – bestätigt'),'Approval status lost');
    }
    if($step===6)foreach(['Dokumentiertes Ausschreibungsergebnis','Abschlussarchiv','Weitere Kundenrunde','data-tender-result-withdraw','data-tender-archive-create','data-tender-new-round'] as $removed)approvalCheck(!str_contains($html,$removed),'Removed follow-up returned in step 6: '.$removed);
    if($state==='archive'&&$step===7)approvalCheck(str_contains($html,'Zuschlag-123')&&str_contains($html,'data-tender-archive-create'),'Historical result/archive lost in step 7');
    if($state==='new_round'&&$step===7)approvalCheck(str_contains($html,'data-tender-new-round'),'Separate new-round action lost in step 7');
    if($state==='result'&&$step===7)approvalCheck(str_contains($html,'Dokumentierte Abgabe')&&str_contains($html,'Beleg-123'),'Submission record lost');
}
echo "Embedded steps 6/7: redundant details absent, selected steps, step 6 follow-ups absent, step 7 submission/result/archive and new-round actions retained.\n";

foreach([0,6,7] as $step){
    $query='state=approved&corrections=1'.($step?'&step='.$step:'');
    $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php',$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    approvalCheck(proc_close($process)===0&&$error==='','Correction render failed: '.$step.' '.$error);
    approvalCheck(str_contains($html,'data-tender-correction-history')===($step===0),'Correction history visibility changed: '.$step);
    approvalCheck(str_contains($html,'Synthetische Ergebniskorrektur')===($step===0)&&str_contains($html,'Synthetische Abgabekorrektur')===($step===0),'Correction evidence visibility changed: '.$step);
    approvalCheck(str_contains($html,'data-tender-workflow-summary')===($step===0),'Standalone summary visibility changed: '.$step);
}
echo "Correction evidence retained in standalone workflow; absent from steps 6 and 7.\n";
