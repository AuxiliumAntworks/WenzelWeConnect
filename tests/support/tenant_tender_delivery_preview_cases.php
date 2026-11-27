<?php
// Mail-Vorschau der Ausschreibungsabgabe (Nutzerauftrag 26.11.2026): nur lesend, kein Versand, kein Kundenlink.
[$previewTender]=$createApprovedTender('preview');
$previewDocument=(int)(array_values(array_filter($docs->listing(1,$w,$previewTender,false),static fn(array $document):bool=>$document['document_group']==='final'))[0]['id']??0);repairAssert($previewDocument>0,'Preview fixture document missing');
$counts=static fn():array=>[count($transport->messages),(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_deliveries')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_public_links')->fetchColumn(),(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_submissions')->fetchColumn(),$service->find(1,$w,$previewTender)['status_code']];
$before=$counts();
$previewBody=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{tender.title}</b> / {contact.email} / {documents.count} / {download.url} bis {download.expires_at}']]]],JSON_THROW_ON_ERROR);
$withoutContact=$delivery->preview(1,$w,$previewTender,null,'{{tender.title}}',$previewBody,[]);
repairAssert($withoutContact['subject']==='Synthetic delivery preview'&&$withoutContact['html']&&str_contains($withoutContact['body'],'<b>Synthetic delivery preview</b>')&&!str_contains($withoutContact['body'],'{contact.')&&$withoutContact['recipient']==='','Preview without contact not resolved');
repairAssert((bool)array_filter($withoutContact['hints'],static fn(string $hint):bool=>str_contains($hint,'Kein Kundenansprechpartner')),'Preview without contact lacks hint');
repairAssert(!str_contains($withoutContact['body'],'vorschau=1'),'Preview without selected files shows download link');
$withContact=$delivery->preview(1,$w,$previewTender,1,'{{tender.title}}',$previewBody,[$previewDocument]);
repairAssert($withContact['recipient']==='person@example.invalid'&&str_contains($withContact['body'],'person@example.invalid')&&str_contains($withContact['body'],'/portal/tender?vorschau=1')&&str_contains($withContact['body'],'Ergebnisdokumente öffnen'),'Preview with contact/selected file not resolved');
repairAssert(str_contains($withContact['body'],'max-width:760px;width:100%;background:#ffffff'),'Preview lacks shared mail design');
$missingVariable=$delivery->preview(1,$w,$previewTender,1,'Subject','Ohne Link',[$previewDocument]);
repairAssert((bool)array_filter($missingVariable['hints'],static fn(string $hint):bool=>str_contains($hint,'{download.url}')),'Preview lacks missing-link hint');
$blocked(fn()=>$delivery->preview(1,$g,$previewTender,1,'Subject','Body',[]),'Preview crossed tenant');
$blocked(fn()=>$delivery->preview(1,$w,$previewTender,2,'Subject','Body',[]),'Preview accepted foreign company contact');
$blocked(fn()=>$delivery->preview(1,$w,$previewTender,3,'Subject','Body',[]),'Preview accepted inactive contact');
$blocked(fn()=>$delivery->preview(1,$w,$previewTender,1,'Subject','Body',[999999]),'Preview accepted foreign document');
$blocked(fn()=>$delivery->preview(1,$w,$previewTender,1,'{download.url}','Body',[$previewDocument]),'Preview accepted link in subject');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.delivery',0)");$blocked(fn()=>$delivery->preview(1,$w,$previewTender,1,'Subject','Body',[]),'Preview ignored revoked delivery right');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.delivery'");
repairAssert($counts()===$before,'Preview sent mail or wrote delivery/link/submission/status');
echo "Tender mail preview: resolved message, sample link, hints, tenant/contact/document/right boundaries and no writes passed.\n";
