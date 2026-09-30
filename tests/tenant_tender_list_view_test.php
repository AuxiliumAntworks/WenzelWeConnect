<?php
declare(strict_types=1);

function cockpitView(string $query): DOMXPath
{
    $process=proc_open([PHP_BINARY,__DIR__.'/support/tender_list_page.php',$query],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $html=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==0 || $errors!=='')throw new RuntimeException('View fixture failed: '.$errors);
    $document=new DOMDocument();libxml_use_internal_errors(true);$document->loadHTML($html);libxml_clear_errors();
    return new DOMXPath($document);
}
function cockpitCheck(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}

$view=cockpitView('tenant=7&status=_all&customer_id=42');
cockpitCheck($view->query('//h2[contains(.,"Ausschreibungs-Cockpit")]')->length===1,'Cockpit missing');
foreach(['tenderLiveSearchInput','tenderLiveSearchStatus','tenderLiveSearchCategory','tenderLiveSearchSort','tenderLiveSearchResults'] as $id) {
    cockpitCheck($view->query('//*[@id="'.$id.'"]')->length===1,'Existing list contract missing: '.$id);
}
cockpitCheck($view->query('//article[contains(@class,"w-tender-list-item")]')->length===25,'Rich list replaced or wrong page size');
cockpitCheck($view->query('//form[@id="tenderLiveSearchForm"]/input[@name="tenant" and @value="7"]')->length===1,'Live search loses tenant');
foreach($view->query('//a[starts-with(@href,"/system/tenders")]') as $link) {
    parse_str((string)parse_url($link->getAttribute('href'),PHP_URL_QUERY),$params);
    cockpitCheck(($params['tenant']??'')==='7','Link loses tenant: '.$link->getAttribute('href'));
}
$create=$view->query('//a[contains(.,"Neue Ausschreibung")]')->item(0);
cockpitCheck(str_contains($create->getAttribute('href'),'customer_id=42'),'Create loses company context');
cockpitCheck($view->query('//a[contains(@href,"send_reminders") or contains(@href,"/analysis") or contains(@href,"/portals")]')->length===0,'Unadapted legacy actions activated by layout restoration');
cockpitCheck($view->query('//a[contains(.,"Meine Freigaben") or contains(.,"Meine Preisabfragen")]')->length===2,'Tenant workflow entry lost');
$readOnly=cockpitView('tenant=7&read_only=1');
cockpitCheck($readOnly->query('//a[contains(.,"Neue Ausschreibung")]')->length===0,'Reader receives create action');
$empty=cockpitView('tenant=7&q=nonexistent-cockpit');
cockpitCheck($empty->query('//*[contains(@class,"w-empty")]')->length===1,'Empty state missing');
$legacy=cockpitView('status=_all');
cockpitCheck($legacy->query('//a[@href="/system/tenders/show?id=80"]')->length===3,'Legacy links changed');
cockpitCheck($legacy->query('//a[@href="/system/tenders/portals"]')->length===1,'Legacy action lost');
echo "Tender cockpit view: existing list, filters, tenant links, pagination, customer context, actions, reader and empty states passed.\n";
