<?php
declare(strict_types=1);
use App\Tenancy\TenantOfferSourceMailImport as Import;
use App\Tenancy\TenantOfferSourceMailForm as Form;
$checks=[];
$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $fn)use($assert,$pdo):void{try{$fn();}catch(DomainException|App\Tenancy\PermissionConflict){$assert(!$pdo->inTransaction(),$name);return;}throw new RuntimeException('Expected denial: '.$name);};
$pdo->exec('CREATE TABLE user_m365_connections(id INT PRIMARY KEY,user_id INT,tenant_id VARCHAR(80),microsoft_user_id VARCHAR(80),connection_status VARCHAR(30),granted_scopes TEXT) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE user_m365_mailboxes(id INT PRIMARY KEY,connection_id INT,mailbox_address VARCHAR(255),mailbox_type VARCHAR(20),graph_mailbox_id VARCHAR(255),is_enabled TINYINT,can_read TINYINT) ENGINE=InnoDB');
$pdo->exec("INSERT INTO user_m365_connections VALUES(10,1,'provider-a','user-a','connected','Mail.Read Mail.Read.Shared'),(20,2,'provider-b','user-b','connected','Mail.Read'),(30,3,'provider-c','user-c','connected','Mail.Read')");
$pdo->exec("INSERT INTO user_m365_mailboxes VALUES(100,10,'own@example.invalid','personal',NULL,1,1),(101,10,'shared@example.invalid','shared','shared-id',1,1),(200,20,'foreign@example.invalid','personal',NULL,1,1),(300,30,'admin@example.invalid','personal',NULL,1,1)");
$pdo->exec('CREATE TABLE offer_documents(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT UNSIGNED,document_type VARCHAR(40),file_name VARCHAR(255),file_path VARCHAR(500),mime_type VARCHAR(120),file_size BIGINT,sha256 CHAR(64),is_immutable TINYINT,created_by INT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(45),user_agent VARCHAR(500),new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.source_mail.attach',1),($w,1,'offers','action.offers.documents.download',1)");
if(getenv('WECONNECT_SOURCE_MAIL_AUDITED_TEST')==='1'){
 $pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);App\Core\Audit::ensureChangeLogStorage($pdo);$pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=900000');$_SESSION['user_id']=1;
}
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';
$root='/private/tmp/weconnect-source-mail-synthetic-'.bin2hex(random_bytes(6));mkdir($root,0700);
$transportCalls=0;$hook=null;
$transport=static function(array $source,string $message)use(&$transportCalls,&$hook,$pdo):array{
 repairAssert(!$pdo->inTransaction(),'Transport holds no transaction');$transportCalls++;
 if($hook){$h=$hook;$hook=null;$h();}
 return ['subject'=>'Original Äö mit Anlage','mime'=>"From: synthetic@example.invalid\r\nSubject: Synthetic\r\n\r\nExact bytes\x00end\r\n"];
};
$service=new Import($pdo,$root,$transport);$source=fn(int $actor=1,int $conn=10,int $box=100,int $offer=1)=>$service->source($actor,$w,$offer,$conn,$box);
$expected=Import::fingerprint($source(),'message-A');
$call=fn(?string $request=null,?string $fingerprint=null,string $message='message-A')=>$service->attach(1,$w,1,10,100,$message,$fingerprint??$expected,$request??bin2hex(random_bytes(16)),'192.0.2.1','Synthetic');
$files=static function()use($root):array{$all=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS))as$f)if($f->isFile())$all[]=$f->getPathname();sort($all);return $all;};
$state=fn()=>[$pdo->query('SELECT * FROM offer_documents')->fetchAll(),$pdo->query('SELECT * FROM audit_logs')->fetchAll(),$files()];
try {
 $assert($source()['identity']['provider_user']==='user-a','exact source identity returned without token');
 $assert($source(1,10,101)['identity']['graph_base']==='https://graph.microsoft.com/v1.0/users/shared-id','readable shared source preserved');
 $before=$transportCalls;
 foreach([[1,10,200,1],[1,20,200,1],[1,20,100,1],[1,10,100,4],[1,10,100,3],[1,10,100,5],[1,10,100,6]]as$args)$deny('source and offer boundary '.implode(':',$args),fn()=>$source(...$args));
 $assert($transportCalls===$before,'denied source preparation never contacts Microsoft');
 $request=bin2hex(random_bytes(16));$stored=$call($request);$bytes=$transport($source(),'message-A')['mime'];
 $assert(file_get_contents($root.'/'.$stored['file_path'])===$bytes&&$stored['sha256']===hash('sha256',$bytes),'immutable EML byte-for-byte and checksum');
 $row=$pdo->query('SELECT * FROM offer_documents')->fetch();
 $assert((int)$row['created_by']===1&&(int)$row['offer_id']===1&&(int)$row['is_immutable']===1&&$row['mime_type']==='message/rfc822','legacy attachment metadata retained');
 $audit=$pdo->query('SELECT * FROM audit_logs')->fetch();$data=json_decode($audit['new_data'],true);
 $assert((int)$audit['user_id']===1&&$data['tenant_id']===$w&&$data['document_id']===(int)$row['id']&&$data['message_id']==='message-A','actual actor tenant and original message audited');
 $before=$state();$replay=$call($request);$assert((int)$replay['id']===(int)$stored['id']&&$state()===$before,'same request returns one file and one audit');
 $deny('same request with another source rejected',fn()=>$call($request,Import::fingerprint($source(),'message-B'),'message-B'));
 $assert($state()===$before,'conflicting replay has no writes');
 $download=(new App\Tenancy\TenantOfferSourceMail($pdo,$root))->download(1,$w,(int)$stored['id']);$assert($download['binary']===$bytes,'existing tenant download reads imported bytes');
 file_put_contents($root.'/'.$stored['file_path'],'changed');$deny('retry cannot silently accept a changed stored file',fn()=>$call($request));file_put_contents($root.'/'.$stored['file_path'],$bytes);
 $linkRoot=$root.'/link-test';mkdir($linkRoot);symlink($root.'/storage',$linkRoot.'/storage');$linked=new Import($pdo,$linkRoot,$transport);
 $deny('linked storage path cannot receive imported data',fn()=>$linked->attach(1,$w,1,10,100,'message-A',$expected,bin2hex(random_bytes(16))));unlink($linkRoot.'/storage');rmdir($linkRoot);
 $pdo->exec("CREATE TRIGGER fail_mail_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'");
 $failed=false;try{$call();}catch(PDOException){$failed=true;}$assert($failed&&$state()===$before&&!$pdo->inTransaction(),'audit failure rolls back document and removes newly created file');$pdo->exec('DROP TRIGGER fail_mail_audit');
 foreach(['view','source_mail.attach']as$action){$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.$action',0)");$deny('revoked '.$action,$call);$pdo->exec('DELETE FROM tenant_user_action_overrides');}
 foreach(['is_enabled','can_read']as$col){$pdo->exec("UPDATE user_m365_mailboxes SET $col=0 WHERE id=100");$deny('mailbox '.$col.' disabled',$call);$pdo->exec("UPDATE user_m365_mailboxes SET $col=1 WHERE id=100");}
 $pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Send' WHERE id=10");$deny('read scope revoked',$call);$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Read Mail.Read.Shared' WHERE id=10");
 foreach(['connection_status'=>['error','connected'],'microsoft_user_id'=>['changed','user-a'],'tenant_id'=>['changed','provider-a']]as$col=>$values){$pdo->prepare("UPDATE user_m365_connections SET $col=? WHERE id=10")->execute([$values[0]]);$deny('changed connection '.$col,$call);$pdo->prepare("UPDATE user_m365_connections SET $col=? WHERE id=10")->execute([$values[1]]);}
 $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 foreach(["UPDATE users SET status='locked' WHERE id=1"=>"UPDATE users SET status='active' WHERE id=1","UPDATE user_m365_mailboxes SET mailbox_address='changed@example.invalid' WHERE id=100"=>"UPDATE user_m365_mailboxes SET mailbox_address='own@example.invalid' WHERE id=100","UPDATE user_m365_connections SET microsoft_user_id='changed' WHERE id=10"=>"UPDATE user_m365_connections SET microsoft_user_id='user-a' WHERE id=10","UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w"=>"UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w"]as$change=>$restore){$hook=static fn()=>$writer->exec($change);$deny('revocation during transport '.$change,$call);$writer->exec($restore);$assert($state()===$before,'revoked transport creates no file or audit');}
 $pdo->exec("UPDATE offers SET status='sent',sent_at=NOW(),approval_status='approved' WHERE id=1");$call();$assert(true,'source attachment retains legacy availability on sent approved offer');
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 $admin=$source(3,30,300);$s=$service->attach(3,$w,1,30,300,'admin-message',Import::fingerprint($admin,'admin-message'),bin2hex(random_bytes(16)));$assert((int)$s['id']>0,'global sysadmin without membership imports from own connection');
 $deny('sysadmin cannot take another users Microsoft connection',fn()=>$source(3,10,100));
 $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked sysadmin',fn()=>$source(3,30,300));$pdo->exec("UPDATE users SET status='active' WHERE id=3;DELETE FROM user_roles WHERE user_id=3");$deny('sysadmin role revoked',fn()=>$source(3,30,300));
 $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$deny('workspace disabled',$call);$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
 $pdo->beginTransaction();$caught=false;try{$call();}catch(LogicException){$caught=true;}$assert($caught&&$pdo->inTransaction(),'caller transaction preserved');$pdo->rollBack();
 $ctx=['actor'=>1,'tenant'=>$w,'workspace'=>'workspace-revision'];$secret=str_repeat('s',40);
 $signed=Form::sign($ctx,$source(),'message-A','folder-A',$secret);
 $input=$signed+['offer_id'=>'1','connection_id'=>'10','mailbox_id'=>'100','mail_message_id'=>'message-A','folder_id'=>'folder-A'];
 $form=Form::verify(1,$input,$secret);$assert($form['source']===$expected&&$form['workspace']==='workspace-revision','signed actor workspace and source preserved');
 foreach(['offer_id','connection_id','mailbox_id','mail_message_id','folder_id','signature']as$key){$bad=$input;$bad[$key].='x';$deny('form tamper '.$key,fn()=>Form::verify(1,$bad,$secret));}
 $deny('other actor cannot use form',fn()=>Form::verify(2,$input,$secret));$deny('other session cannot use form',fn()=>Form::verify(1,$input,str_repeat('t',40)));
 $expired=$form;$expired['expires']=time()-1;$expired=App\Tenancy\PermissionFormContext::sign($expired,$secret);$deny('expired form',fn()=>Form::verify(1,array_replace($input,$expired),$secret));
 $deny('missing binding',fn()=>Form::verify(1,array_diff_key($input,['context'=>true]),$secret));
 if($pdo instanceof SourceMailImportTestPdo){
  foreach(['before','after']as$failure){
   $prior=$state();$key=bin2hex(random_bytes(16));
   // The source preparation commits too: inject only after the transport has returned.
   $hook=static function()use($pdo,$failure):void{$pdo->commitFailure=$failure;};
   $failed=false;try{$call($key);}catch(RuntimeException){$failed=true;}
   $after=$state();$assert($failed&&!$pdo->inTransaction()&&count($after[2])===count($prior[2])+1,'uncertain '.$failure.' commit retains complete file');
   if($failure==='before')$assert(count($after[0])===count($prior[0])&&count($after[1])===count($prior[1]),'uncommitted document and audit rolled back without deleting uncertain file');
   else{$again=$call($key);$assert($state()===$after&&(int)$again['id']>0,'lost successful commit response retries without another document or audit');}
  }
 }
 $_ENV['APP_ENV']='production';$deny('production offer gate unchanged',$call);
 if(getenv('WECONNECT_SOURCE_MAIL_AUDITED_TEST')==='1')$assert((int)$pdo->query('SELECT COUNT(*) FROM change_logs')->fetchColumn()>0&&(int)$stored['id']<900000,'real audit adapter records changes without replacing document identity');
 $assert(!$pdo->inTransaction(),'no leaked transaction');
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'real_network_calls'=>0,'http_connected'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST)as$f){if($f->isDir())rmdir($f->getPathname());else unlink($f->getPathname());}rmdir($root);}
