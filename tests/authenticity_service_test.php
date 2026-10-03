<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/mail_log_isolation.php';
use App\Core\Database;
use App\Services\{AuthenticityFileIndexer, AuthenticityRegistry, AuthenticityService, MailLogService, MailMessage, PhpMailTransport, TenantMailTemplateStore};
function proofCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER);
    INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel Test','wenzel.example.test',1),(22,'other','Anderer Mandant','other.example.test',1),(33,'blocked','Gesperrt','blocked.example.test',0);
    CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER);
    CREATE TABLE offers(id INTEGER PRIMARY KEY,tenant_id INTEGER);
    CREATE TABLE offer_documents(id INTEGER PRIMARY KEY,offer_id INTEGER,file_path TEXT,sha256 TEXT,file_size INTEGER,document_type TEXT,is_immutable INTEGER,archive_event TEXT,created_at TEXT);
    INSERT INTO offers VALUES(9,11),(10,22);");
(new ReflectionProperty(Database::class, 'pdo'))->setValue(null, $pdo);
$_SESSION=['user_id'=>7,'tenant_workspace'=>['actor'=>7,'tenant'=>22]];
$canonicalTestRoot = realpath(dirname($mailLogTestDirectory)).'/'.basename($mailLogTestDirectory);
$registry = new AuthenticityRegistry($canonicalTestRoot.'/proofs');
$service = new AuthenticityService($pdo, $registry);
$rows = []; $log = new MailLogService(indexWriter: static function(array $row) use (&$rows): void { $rows[]=$row; }, authenticity: $service);
$file = "%PDF-1.7\nsynthetic\0\xff";
$mail = new MailMessage('secret-recipient@example.test','Angebot <script>unsafe()</script>','Synthetischer Inhalt {mail.pruefhinweis}','sender@example.test','Absender','reply@example.test',bcc:'hidden@example.test',attachments:[['name'=>'test.pdf','content'=>$file]],format:'attachments',tenantId:11);
$delivered=null;
proofCheck($log->send($mail,'test',static function(MailMessage $prepared) use (&$delivered, &$rows, $service, $log):bool {
    $delivered=$prepared;
    preg_match('/Prüfcode: ([A-F0-9-]+)/',$prepared->body,$m);
    proofCheck(isset($m[1]),'Code in actual transport payload');
    proofCheck($service->checkMail($m[1],'wenzel.example.test',$log)===null,'Pending mail not verified');
    proofCheck($rows[0]['message']['body']===$prepared->body,'Archive equals transport body');
    return true;
}), 'Accepted send');
preg_match('/Prüfcode: ([A-F0-9-]+)/',$delivered->body,$m);$code=$m[1];
$result=$service->checkMail(strtolower(str_replace('-', ' ', $code)),'wenzel.example.test',$log);
proofCheck($result['company']==='Wenzel Test' && $result['subject']===$mail->subject && $result['sender']===$mail->fromEmail,'Exact allowed result');
proofCheck(array_keys($result)===['kind','company','sent_at','subject','sender'],'No recipients, body, record IDs or download links disclosed');
proofCheck($service->checkMail($code,'other.example.test',$log)===null,'Mail domain isolation');
proofCheck($service->checkMail(str_repeat('F',32),'wenzel.example.test',$log)===null,'Unknown code');
proofCheck($service->checkMail('../../.env','wenzel.example.test',$log)===null,'Invalid code');
proofCheck($service->checkFile(hash('sha256',$file),'wenzel.example.test')[0]['company']==='Wenzel Test','Accepted attachment registered');
proofCheck($service->checkFile(hash('sha256',$file),'other.example.test')===[],'File tenant isolation');
proofCheck($service->checkFile(hash('sha256',$file.'x'),'wenzel.example.test')===[],'Changed bytes rejected');
$service->registerFile(22,hash('sha256',$file),strlen($file),'mail','separate');
proofCheck($service->checkFile(hash('sha256',$file),'other.example.test')[0]['company']==='Anderer Mandant','Identical bytes retain separate tenant identities');
foreach(['rejected','uncertain'] as $state){
    $attemptCode='';
    try{$log->send($mail,'test',static function(MailMessage $prepared) use ($state,&$attemptCode):bool{preg_match('/Prüfcode: ([A-F0-9-]+)/',$prepared->body,$m);$attemptCode=$m[1];if($state==='uncertain')throw new RuntimeException('transport');return false;});}catch(RuntimeException){}
    proofCheck($service->checkMail($attemptCode,'wenzel.example.test',$log)===null,$state.' never verifies');
}
$service->publish($rows[0]);
proofCheck($service->checkMail($code,'wenzel.example.test',$log)!==null,'Stale pending replay cannot downgrade accepted proof');
$completionRegistry=new AuthenticityRegistry($canonicalTestRoot.'/completion-proofs');
$completionService=new AuthenticityService($pdo,$completionRegistry);$completionRows=[];
$completionLog=new MailLogService(indexWriter:static function(array $r)use(&$completionRows):void{$completionRows[]=$r;},authenticity:$completionService);
proofCheck($completionLog->send($mail,'test',static function()use($completionRegistry):bool{rename($completionRegistry->root(),$completionRegistry->root().'-saved');file_put_contents($completionRegistry->root(),'blocked');return true;}),'Proof completion failure never requests duplicate send');
unlink($completionRegistry->root());rename($completionRegistry->root().'-saved',$completionRegistry->root());
$completionService->publish(end($completionRows));
proofCheck($completionRegistry->get('mail',end($completionRows)['authenticity']['code_hash'])['status']==='accepted','Accepted mail proof can be rebuilt after storage failure');
$pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=11');
proofCheck($service->checkMail($code,'wenzel.example.test',$log)===null && $service->checkFile(hash('sha256',$file),'wenzel.example.test')===[],'Disabled tenant immediately hidden');
proofCheck($service->prepare(11)===null && $service->prepare(0)===null,'No fallback for explicit disabled/invalid tenant');
$pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=11');
proofCheck($service->prepare(null)['tenant_id']===11,'Authorized Wenzel legacy mapping ignores active workspace');
proofCheck(TenantMailTemplateStore::within($pdo,22,fn()=>$service->prepare(null))['tenant_id']===22,'Explicit record template context precedes legacy binding');
proofCheck($service->prepare(null)['tenant_id']===11,'Tenant context restored after operation');

$graph=['subject'=>'Graph', 'body'=>['contentType'=>'Text','content'=>'Original {mail.pruefhinweis}'], 'toRecipients'=>[['emailAddress'=>['address'=>'secret@example.test']]],'attachments'=>[['name'=>'zip','contentBytes'=>base64_encode('PK synthetic')]]];
$graphSent=null;
$log->sendGraph($graph,'graph@example.test',static function(array $prepared)use(&$graphSent):bool{$graphSent=$prepared;return true;},22);
proofCheck(str_contains($graphSent['body']['content'],'https://other.example.test/check'),'Graph actual payload has tenant-specific code URL');
proofCheck(end($rows)['message']['body']===$graphSent['body']['content'],'Graph archive equals actual transport');

$htmlProof=$service->prepare(11);
$html=AuthenticityService::append('<html><body><p>Unverändert &amp; Inhalt</p></body></html>',true,$htmlProof);
proofCheck(str_contains($html,'<p>Unverändert &amp; Inhalt</p>') && strpos($html,'E-Mail prüfen')<strpos($html,'</body>'),'HTML original preserved, footer inside document');
proofCheck(str_contains($html,'>E-Mail prüfen</a>') && !str_contains($html,'href="https://wenzel.example.test/check?'),'Labelled button, no code in URL');

for($i=0;$i<30;$i++)proofCheck($registry->allow('192.0.2.1',120),'Throttle initial capacity');
proofCheck(!$registry->allow('192.0.2.1',120) && $registry->allow('192.0.2.1',180),'Throttle limit and reset');
try{$registry->get('mail','../../.env');throw new LogicException('Path accepted');}catch(RuntimeException){}
$badRoot=$canonicalTestRoot.'/linked';symlink($registry->root(),$badRoot);
try{(new AuthenticityRegistry($badRoot))->get('mail',str_repeat('a',64));throw new LogicException('Link accepted');}catch(RuntimeException){}unlink($badRoot);

$archiveRoot=$canonicalTestRoot.'/source';$relative='storage/offer_pdf_archive/2026/10/9/test.pdf';
mkdir(dirname($archiveRoot.'/'.$relative),0700,true);file_put_contents($archiveRoot.'/'.$relative,$file);
$s=$pdo->prepare("INSERT INTO offer_documents VALUES(?,?,?, ?,?,'pdf',1,'sent','2026-10-02 12:00:00')");
$s->execute([1,9,$relative,hash('sha256',$file),strlen($file)]);
$s->execute([2,10,$relative,hash('sha256',$file),strlen($file)]); // wrong tenant-owned directory
$s->execute([3,9,$relative,str_repeat('0',64),strlen($file)]); // altered checksum
$indexer=new AuthenticityFileIndexer($pdo,$archiveRoot,$service);
$batch=$indexer->batch('offer_pdf',limit:1,apply:true);
proofCheck($batch['registered']===1 && $batch['more'] && $batch['after']===1,'Bounded, resumable index');
$next=$indexer->batch('offer_pdf',after:1,apply:true);
proofCheck($next['invalid']===2 && $next['registered']===0,'Wrong ownership and changed bytes rejected');
proofCheck($indexer->batch('offer_pdf',from:'2026-10-03 00:00:00')['checked']===0,'No retrospective import without selected date');
$pdo->beginTransaction();try{$indexer->batch('offer_pdf');throw new LogicException('Uncommitted read');}catch(RuntimeException){}finally{$pdo->rollBack();}
proofCheck($indexer->batch('tender_archive')['available']===false,'Absent optional source reported');
echo "Authenticity: transport/archive agreement, accepted-only proofs, tenant/domain isolation, legacy/explicit context, binary integrity, privacy, throttle and resumable indexing passed.\n";
