<?php
declare(strict_types=1);
require __DIR__.'/support/mail_calendar_customer_bootstrap.php';
use App\Services\GraphClient;
use App\Services\LeadMailImportService as Import;
use App\Services\LeadMailMessageService as Message;
$pdo=packageFixture();packageCalendarConnection($pdo);
$message=['id'=>'graph-message-ä','internetMessageId'=>'<stable@example.test>','subject'=>'Grüße Österreich','from'=>['emailAddress'=>['name'=>'Jörg Müller','address'=>'sender@example.test']],'toRecipients'=>[['emailAddress'=>['address'=>'recipient@example.test']]],'receivedDateTime'=>'2026-09-08T10:00:00Z','body'=>['contentType'=>'html','content'=>'<style>hide</style><p>Grüße &amp; Rückfrage</p>'],'hasAttachments'=>true];
mailSame(Message::sourceReference(8,$message,21),Message::sourceReference(7,array_replace($message,['id'=>'moved-id']),21),'Internet ID remains stable after move and across users of same mailbox');
mailCheck(Message::sourceReference(8,$message,21)!==Message::sourceReference(8,$message,22),'Different mailboxes have different source references');
mailSame('Grüße & Rückfrage',Message::plainText($message['body']['content']),'HTML conversion preserves umlauts and removes style');
$graph=new MailGraphAdapter();$graph->responses=[['body'=>json_encode($message)],['body'=>json_encode($message)]];
$pdo->noisyInsertId=true;
GraphClient::usingTransport($graph,function()use($pdo){
 Import::import(8,$pdo,31,'graph-message-ä',false,0,0,'inbox','mail_only');
 Import::import(8,$pdo,31,'graph-message-ä',false,0,0,'inbox','mail_only');
});
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM lead_email_imports')->fetchColumn(),'Repeated import updates one source record');
mailSame('Grüße & Rückfrage',$pdo->query('SELECT body_text FROM lead_email_imports')->fetchColumn(),'Imported text remains UTF-8');
$root=sys_get_temp_dir().'/weconnect-mail-import-'.bin2hex(random_bytes(6));mkdir($root);
try {
 $eml="From: sender@example.test\r\nSubject: Grüße Österreich\r\n\r\nOriginalmail";
 $graph->responses=[['body'=>json_encode($message)],['body'=>$eml,'content_type'=>'message/rfc822']];
 GraphClient::usingTransport($graph,fn()=>Import::import(8,$pdo,31,'graph-message-ä',false,0,0,'inbox','eml',$root));
 $doc=$pdo->query('SELECT * FROM lead_documents ORDER BY id DESC LIMIT 1')->fetch();
 mailSame($eml,file_get_contents($root.'/storage/lead_documents/'.$doc['storage_path']),'Original MIME bytes preserved');
 mailSame((int)$pdo->query('SELECT id FROM lead_email_imports')->fetchColumn(),(int)$doc['source_email_import_id'],'Document points to actual import despite noisy audit insert ID');
 $graph->responses=[['body'=>json_encode($message)],['body'=>json_encode(['value'=>[['id'=>'attachment-1','@odata.type'=>'#microsoft.graph.fileAttachment','name'=>'Größe.txt','contentType'=>'text/plain','contentBytes'=>base64_encode('Größe Österreich')],['id'=>'inline','@odata.type'=>'#microsoft.graph.fileAttachment','isInline'=>true,'contentBytes'=>'eA==']]])]];
 $result=GraphClient::usingTransport($graph,fn()=>Import::import(8,$pdo,31,'graph-message-ä',true,0,0,'inbox','attachments_only',$root));
 mailSame(1,$result['attachments'],'File attachments imported; inline files excluded');
 mailSame(2,(int)$pdo->query('SELECT COUNT(*) FROM lead_documents')->fetchColumn(),'EML and selected attachment stored');
 mailSame($message['body']['content'],$pdo->query('SELECT body_html FROM lead_email_imports')->fetchColumn(),'EML and attachment imports retain saved HTML mail');
} finally {
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry){$entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname());}rmdir($root);
}
$requests=count($graph->requests);
mailThrows(fn()=>GraphClient::usingTransport($graph,fn()=>Import::import(7,$pdo,31,'id',false,999,999)), 'nicht lesbar');
mailSame($requests,count($graph->requests),'Foreign mailbox rejected before Graph access');
echo "lead mail import service test passed\n";
