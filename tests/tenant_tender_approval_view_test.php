<?php
declare(strict_types=1);
function approvalCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
foreach(['request','empty','reader','pending','approved','rejected','submit','result','archive'] as $state){
    $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_approval_page.php','state='.$state.'&long=1'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    approvalCheck(proc_close($process)===0&&$error==='','Render failed: '.$state.' '.$error);
    $dom=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($dom);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
    approvalCheck($x->query('//h:h1')->length===1,'Single page header lost');
    approvalCheck($x->query('//h:header[contains(@class,"wc-page-header")]//h:a[contains(@class,"wc-page-header__back")]')->length===1,'Shared header return missing');
    approvalCheck($x->query('//h:div[@data-tender-approval-summary and contains(@class,"w-actionbar")]')->length===1,'Original actionbar lost');
    approvalCheck(!str_contains($html,'/system/tenders/send-approval'),'Legacy mail endpoint exposed');
    foreach($x->query('//h:form') as $form){
        approvalCheck($form->getAttribute('method')==='post','POST contract lost');
        foreach(['_csrf'=>'fixture-csrf','context'=>'fixture-context','signature'=>'fixture-signature'] as $name=>$value)approvalCheck($x->query('.//h:input[@name="'.$name.'" and @value="'.$value.'"]',$form)->length===1,'Signed form field lost: '.$name);
    }
    foreach($x->query('//h:a[@href]') as $link){
        parse_str(parse_url($link->getAttribute('href'),PHP_URL_QUERY)??'',$query);
        approvalCheck(($query['tenant']??'')==='1','Tenant context lost');
        if(!str_contains($link->getAttribute('href'),'/approvals?'))approvalCheck(($query['id']??'')==='125','Tender context lost');
    }
    $request=in_array($state,['request','empty','rejected'],true);
    approvalCheck($x->query('//h:form[@data-tender-approval-request]')->length===($request?1:0),'Request permission presentation changed');
    approvalCheck($x->query('//h:input[@type="checkbox" and @name="approver_user_ids[]"]')->length===($request&&$state!=='empty'?3:0),'Eligible checker selection lost');
    if($request){
        approvalCheck(str_contains($html,'Interne Ansprechpartner')&&str_contains($html,'Abbrechen')&&str_contains($html,'name="approval_mode"'),'Original form or current rule lost');
        approvalCheck($x->query('//h:form[@data-tender-approval-request]//h:button[@type="submit" and @disabled]')->length===($state==='empty'?1:0),'Empty candidate handling changed');
    }
    if($state==='reader')approvalCheck($x->query('//h:form')->length===0,'Reader can write');
    if($state==='pending')approvalCheck($x->query('//h:textarea[@name="note" and @required]')->length===1,'Rejection justification lost');
    foreach(['submit'=>'data-tender-submission','result'=>'data-tender-result','archive'=>'data-tender-archive-create'] as $expected=>$attribute)approvalCheck($x->query('//h:form[@'.$attribute.']')->length===($state===$expected?1:0),'Workflow form visibility changed: '.$attribute);
    if(!$request&&$state!=='reader')approvalCheck($x->query('//h:details[@data-approval-round and contains(@class,"wc-accordion") and not(@open)]')->length===1,'History structure or opening state changed');
}
echo "Tender approval view: original layout, eligible cards, signed forms, tenant links, reader/empty/pending/approved/rejected/submission/result/archive states passed.\n";
