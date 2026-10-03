<?php
// Synthetic DB and in-memory transport inherited from the delivery suite.
$selectionTenderData=$data;$selectionTenderData['title']='Synthetic selected documents';
$selectionTender=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$selectionTenderData);
$selectionVersion=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$selectionTender));
$selectionIds=$docs->storeBatch(1,$w,$selectionTender,$selectionVersion,bin2hex(random_bytes(16)),'final',[
 ['name'=>'selected.txt','bytes'=>'ONLY SELECTED FILE'],['name'=>'excluded.txt','bytes'=>'MUST NEVER LEAVE']], '');
$selectionRound=$approval->request(1,$w,$selectionTender,$approval->version(1,$w,$selectionTender),bin2hex(random_bytes(16)),'any',[1]);
$approval->decide(1,$w,$selectionTender,$selectionRound,$approval->version(1,$w,$selectionTender),bin2hex(random_bytes(16)),'approved','');
$selectionExpected=$approval->version(1,$w,$selectionTender);$selectionKey=bin2hex(random_bytes(16));
$selectionBody=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{documents.count}: {documents.list} {download.url}']]]],JSON_THROW_ON_ERROR);
$selectionBody=str_replace('{download.url}',chr(92).'u007bdownload.url'.chr(92).'u007d',$selectionBody);
$before=count($transport->messages);
$beforeMissing=$pdo->query('SELECT COUNT(*) FROM tenant_tender_deliveries')->fetchColumn();
$beforeMissingLinks=$pdo->query('SELECT COUNT(*) FROM tenant_tender_public_links')->fetchColumn();
foreach(['Ohne Link','Nur Gültigkeit {download.expires_at}'] as $missingBody){
 try{$delivery->send(1,$w,$selectionTender,$selectionRound,$selectionExpected,bin2hex(random_bytes(16)),1,'Betreff {download.url}',$missingBody,[$selectionIds[0]]);throw new RuntimeException('Missing body link accepted');}
 catch(InvalidArgumentException $e){repairAssert(str_contains($e->getMessage(),'{download.url}'),'Missing link error not actionable');}
}
repairAssert($pdo->query('SELECT COUNT(*) FROM tenant_tender_deliveries')->fetchColumn()===$beforeMissing&&$pdo->query('SELECT COUNT(*) FROM tenant_tender_public_links')->fetchColumn()===$beforeMissingLinks&&count($transport->messages)===$before,'Missing link created side effects');
$blocked(fn()=>$delivery->send(1,$w,$selectionTender,$selectionRound,$selectionExpected,bin2hex(random_bytes(16)),1,'Selected files',$selectionBody,[PHP_INT_MAX]),'Unknown document accepted');
$foreignId=(int)$pdo->query('SELECT id FROM tender_documents WHERE tender_id<>'.$selectionTender.' LIMIT 1')->fetchColumn();
$blocked(fn()=>$delivery->send(1,$w,$selectionTender,$selectionRound,$selectionExpected,bin2hex(random_bytes(16)),1,'Selected files',$selectionBody,[$foreignId]),'Other tender document accepted');
repairAssert(count($transport->messages)===$before,'Invalid selection contacted transport');
repairAssert($delivery->send(1,$w,$selectionTender,$selectionRound,$selectionExpected,$selectionKey,1,'Selected files',$selectionBody,[$selectionIds[0]])==='sent','Selected send failed');
$selectedMessage=$transport->messages[$before];
$selectedLink=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$selectionTender.' ORDER BY id DESC LIMIT 1')->fetch();
$selectedBytes=file_get_contents($root.'/storage/tender_public_packages/'.$selectedLink['storage_path']);
repairAssert($selectedMessage->attachments===[]&&$selectedMessage->format==='text','Selected documents attached to message');
$zipPath=tempnam(sys_get_temp_dir(),'selected-test-');
try{
 file_put_contents($zipPath,$selectedBytes);$zip=new ZipArchive();repairAssert($zip->open($zipPath)===true,'Selected ZIP unreadable');
 repairAssert($zip->numFiles===1&&$zip->getFromIndex(0)==='ONLY SELECTED FILE','ZIP contains excluded file or wrong bytes');$zip->close();
}finally{unlink($zipPath);}
repairAssert(str_contains($selectedMessage->body,'selected.txt')&&!str_contains($selectedMessage->body,'excluded.txt'),'Document variables include excluded files');
$selectedLink=$pdo->query('SELECT * FROM tenant_tender_public_links WHERE tender_id='.$selectionTender.' ORDER BY id DESC LIMIT 1')->fetch();
repairAssert(hash('sha256',$selectedBytes)===$pdo->query('SELECT package_sha256 FROM tenant_tender_deliveries WHERE tender_id='.$selectionTender)->fetchColumn(),'Selected download differs from delivery evidence');
repairAssert($delivery->send(1,$w,$selectionTender,$selectionRound,$selectionExpected,$selectionKey,1,'Selected files',$selectionBody,[$selectionIds[0],$selectionIds[0]])==='sent'&&count($transport->messages)===$before+1,'Canonical replay sends twice');
$blocked(fn()=>$delivery->send(1,$w,$selectionTender,$selectionRound,$selectionExpected,$selectionKey,1,'Selected files',$selectionBody,[]),'Changed selection replay accepted');
$publicLinks->revoke(1,$w,$selectionTender,(int)$selectedLink['id'],'Synthetic selection resend',bin2hex(random_bytes(16)));
$before=count($transport->messages);$linkBefore=count($publicLinks->listing(1,$w,$selectionTender));
$noneKey=bin2hex(random_bytes(16));
repairAssert($delivery->send(1,$w,$selectionTender,$selectionRound,$approval->version(1,$w,$selectionTender),$noneKey,1,'No files','{documents.count} {documents.list} {download.url} {download.expires_at}',[])==='sent','Empty selection resend failed');
$noneMessage=$transport->messages[$before];
repairAssert($noneMessage->attachments===[]&&$noneMessage->format==='text'&&!str_contains($noneMessage->body,'/tender/package')&&!str_contains($noneMessage->body,'/portal/tender')&&!str_contains($noneMessage->body,'selected.txt')&&!str_contains($noneMessage->body,'{download.'),'Empty selection sends attachment/link/unresolved variables');
repairAssert(count($publicLinks->listing(1,$w,$selectionTender))===$linkBefore,'Empty selection created public link');
$history=$delivery->history(1,$w,$selectionTender);repairAssert($history[0]['submission_id']===$history[1]['submission_id'],'Selection resend replaced submission proof');
[$emptyTender,$emptyRound]=$createApprovedTender('empty-selection');$emptyExpected=$approval->version(1,$w,$emptyTender);$emptyKey=bin2hex(random_bytes(16));
$before=count($transport->messages);
repairAssert($delivery->send(1,$w,$emptyTender,$emptyRound,$emptyExpected,$emptyKey,1,'Message only','Message only',[])==='sent','Initial empty selection failed');
repairAssert($transport->messages[$before]->attachments===[]&&(new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$emptyTender)!==null,'Message-only send lacks proof or sends files');
repairAssert($delivery->send(1,$w,$emptyTender,$emptyRound,$emptyExpected,$emptyKey,1,'Message only','Message only',[])==='sent'&&count($transport->messages)===$before+1,'Empty selection replay sent twice');
echo "Tender file selection: subset ZIP/link/variables, foreign IDs, replay, zero files/link, initial and repeat submission proof passed.\n";
require __DIR__.'/tenant_tender_no_link_resend_cases.php';
