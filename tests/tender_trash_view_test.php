<?php
declare(strict_types=1);
function trashHtml(string $file,string $query): string {
    $p=proc_open([PHP_BINARY,__DIR__.'/support/'.$file,$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);foreach($pipes as $pipe)fclose($pipe);
    if(proc_close($p)!==0||$error!=='')throw new RuntimeException($error);
    return $html;
}
foreach(['guided=1','guided=1&sysadmin=1','guided=1&sysadmin=1&reader=1','guided=1&sysadmin=1&long=1'] as $query){
    $html=trashHtml('tender_detail_page.php',$query);
    $doc=Dom\HTMLDocument::createFromString($html,LIBXML_NOERROR);$x=new Dom\XPath($doc);$x->registerNamespace('h','http://www.w3.org/1999/xhtml');
    $forms=$x->query('//h:form[contains(@action,"/system/tenders/delete")]');
    $visible=str_contains($query,'sysadmin=1')&&!str_contains($query,'reader=1');
    if($forms->length!==($visible?1:0))throw new RuntimeException('Wrong delete action visibility');
    if($visible){
        $form=$forms->item(0);
        if($form->getAttribute('method')!=='post'||!str_contains($form->getAttribute('onsubmit'),'Papierkorb'))throw new RuntimeException('Missing POST/confirmation');
        if($x->query('.//h:input[@name="context" or @name="signature" or @name="_csrf" or @name="tender_id"]',$form)->length!==4)throw new RuntimeException('Incomplete signed delete form');
        if($x->query('.//h:button[contains(@class,"wc-button--danger") and contains(.,"Ausschreibung löschen")]',$form)->length!==1)throw new RuntimeException('Wrong shared button');
    }
    if($x->query('//*[contains(@class,"wc-workflow-nav")]/h:a')->length!==8)throw new RuntimeException('Workflow navigation changed');
}
foreach(['','long=1','empty=1'] as $query){
    $html=trashHtml('tender_trash_page.php',$query);
    if(str_contains($query,'empty')){if(!str_contains($html,'Keine Ausschreibungen im Papierkorb'))throw new RuntimeException('Missing empty state');continue;}
    if(!str_contains($html,'wc-table--responsive')||!str_contains($html,'Wiederherstellen')||!str_contains($html,'/system/tenders/restore?tenant=1'))throw new RuntimeException('Missing responsive restore flow');
}
foreach(['tenant=1','tenant=1&sysadmin=1&trashed=1','tenant=1&sysadmin=1&restored=1'] as $query){
    $html=trashHtml('tender_list_page.php',$query);
    if(str_contains($html,'/system/tenders/trash?tenant=1')!==str_contains($query,'sysadmin=1'))throw new RuntimeException('Wrong cockpit trash access');
    if(str_contains($query,'trashed=1')&&!str_contains($html,'wurde in den Papierkorb verschoben'))throw new RuntimeException('Missing trash feedback');
    if(str_contains($query,'restored=1')&&!str_contains($html,'wurde wiederhergestellt'))throw new RuntimeException('Missing restore feedback');
}
echo "Tender trash views: signed POST forms, confirmation, role visibility, preserved workflow, long titles and empty state passed.\n";
