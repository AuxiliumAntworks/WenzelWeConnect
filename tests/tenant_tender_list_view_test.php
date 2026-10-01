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
foreach($view->query('//article[contains(@class,"w-tender-list-item")]') as $row) {
    $action=$view->query('.//div[contains(@class,"w-tender-list-item__actions")]/a',$row)->item(0);
    cockpitCheck($row->getAttribute('data-row-link')===$action->getAttribute('href'),'Full entry loses existing tenant detail destination');
    cockpitCheck($row->getAttribute('aria-label')!=='','Entry link needs an accessible name');
}
cockpitCheck($view->query('//form[@id="tenderLiveSearchForm"]/input[@name="tenant" and @value="7"]')->length===1,'Live search loses tenant');
foreach($view->query('//a[starts-with(@href,"/system/tenders")]') as $link) {
    parse_str((string)parse_url($link->getAttribute('href'),PHP_URL_QUERY),$params);
    cockpitCheck(($params['tenant']??'')==='7','Link loses tenant: '.$link->getAttribute('href'));
}
$create=$view->query('//a[contains(.,"Neue Ausschreibung")]')->item(0);
cockpitCheck(str_contains($create->getAttribute('href'),'customer_id=42'),'Create loses company context');
// Portal management and the read-only reminder preview now have tenant-aware handlers.
cockpitCheck($view->query('//a[starts-with(@href,"/system/tenders/portals?") and contains(.,"Portalliste")]')->length===1,'Tenant portal entry missing');
cockpitCheck($view->query('//a[starts-with(@href,"/system/tenders?") and contains(@href,"send_reminders=1") and contains(.,"Reminder prüfen")]')->length===1,'Writer loses tenant reminder preview');
cockpitCheck($view->query('//a[contains(@href,"/analysis")]')->length===0,'Unadapted analytics exposed in tenant list');
cockpitCheck($view->query('//a[contains(.,"Meine Freigaben") or contains(.,"Meine Preisabfragen")]')->length===2,'Tenant workflow entry lost');
$readOnly=cockpitView('tenant=7&read_only=1');
cockpitCheck($readOnly->query('//a[contains(.,"Neue Ausschreibung")]')->length===0,'Reader receives create action');
cockpitCheck($readOnly->query('//a[contains(@href,"send_reminders")]')->length===0,'Reader receives write-protected reminder preview');
cockpitCheck($readOnly->query('//a[@href="/system/tenders/portals?tenant=7"]')->length===1,'Reader loses tenant portal list');
$empty=cockpitView('tenant=7&q=nonexistent-cockpit');
cockpitCheck($empty->query('//*[contains(@class,"w-empty")]')->length===1,'Empty state missing');
$legacy=cockpitView('status=_all');
cockpitCheck($legacy->query('//a[@href="/system/tenders/show?id=80"]')->length===3,'Legacy links changed');
cockpitCheck($legacy->query('//a[@href="/system/tenders/portals"]')->length===1,'Legacy action lost');
echo "Tender cockpit view: existing list, filters, tenant links, pagination, customer context, actions, reader and empty states passed.\n";
