<?php
// Uses the same disposable native database and an in-memory Graph adapter.
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/388_lead_microsoft_bindings.sql'))as$sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE user_m365_connections(id BIGINT UNSIGNED PRIMARY KEY,user_id INT,tenant_id VARCHAR(100),microsoft_user_id VARCHAR(190),microsoft_email VARCHAR(190),display_name VARCHAR(190),connection_status VARCHAR(30),granted_scopes TEXT,access_token_cipher TEXT,token_expires_at BIGINT,last_used_at DATETIME)');
$pdo->exec('CREATE TABLE user_m365_mailboxes(id BIGINT UNSIGNED PRIMARY KEY,connection_id BIGINT,mailbox_address VARCHAR(190),display_name VARCHAR(190),mailbox_type VARCHAR(30),can_read TINYINT,is_enabled TINYINT)');
foreach([101=>$w,102=>$g,103=>$w]as$id=>$tenant){
    $pdo->prepare("INSERT INTO user_m365_connections VALUES(?,1,'synthetic-provider',?,?,?,'connected','Mail.Read',?,UNIX_TIMESTAMP()+3600,NULL)")->execute([$id,'account-'.$id,'mail'.$id.'@example.test','Synthetic '.$id,'token-'.$id]);
    $pdo->prepare("INSERT INTO user_m365_mailboxes VALUES(?,?,?,?,'personal',1,1)")->execute([$id,$id,'mail'.$id.'@example.test','Mailbox '.$id]);
    $pdo->prepare("INSERT INTO tenant_lead_microsoft_bindings(id,binding_hash,tenant_id,user_id,connection_id,provider_tenant_id,provider_user_id,source_kind,source_id,source_name,source_hash,mailbox_id,created_by) VALUES(?,?,?,1,?,'synthetic-provider',?,'mailbox',?,?,?,?,1)")->execute([$id,hash('sha256','binding-'.$id),$tenant,$id,'account-'.$id,'mail'.$id.'@example.test','Mailbox '.$id,hash('sha256','source-'.$id),$id]);
    if($id!==103)$pdo->prepare("INSERT INTO tenant_lead_microsoft_defaults VALUES(1,?,'mailbox',?)")->execute([$tenant,$id]);
}
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($g,'leads',1)");
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$g,'leads',3)");
$pdo->exec("INSERT INTO leads(id,customer_id,tenant_id,subject,status_code,lead_type_code,created_at) VALUES(900,1,$g,'Global synthetic','open','note',NOW())");
$pdo->exec('ALTER TABLE lead_documents MODIFY id INT NOT NULL AUTO_INCREMENT, ADD uploaded_by INT,ADD stored_name VARCHAR(255),ADD mime_type VARCHAR(100),ADD file_size BIGINT,ADD storage_path VARCHAR(500),ADD created_at DATETIME');
$pdo->exec('CREATE TABLE IF NOT EXISTS lead_entries(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,lead_id BIGINT UNSIGNED,user_id INT,entry_text LONGTEXT,result_code VARCHAR(30),follow_up_at DATETIME,created_at DATETIME,updated_at DATETIME)');
$pdo->exec('ALTER TABLE lead_entries ADD COLUMN IF NOT EXISTS result_code VARCHAR(30),ADD COLUMN IF NOT EXISTS updated_at DATETIME');
App\Services\LeadMailImportSchemaService::ensure($pdo);
for($pass=0;$pass<2;$pass++)foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/390_lead_mail_source_context.sql'))as$sql)$pdo->exec($sql);
$graph=new class implements App\Services\GraphHttpTransport {
    public array $responses=[],$requests=[];
    public function request(string $method,string $url,array $headers,?string $body,int $timeout,int $connectTimeout=8):array{
        $this->requests[]=compact('method','url','headers');
        if(!$this->responses)throw new RuntimeException('No external request is allowed in this test');
        $response=array_shift($this->responses);if(is_callable($response))$response=$response();
        return ['body'=>json_encode($response,JSON_THROW_ON_ERROR),'status'=>200,'content_type'=>'application/json'];
    }
    public function multiGet(array $urls,array $headers):array{throw new RuntimeException('No external multi-request allowed');}
};
$message=['id'=>'same-message','subject'=>'Synthetic source message','body'=>['contentType'=>'text','content'=>'Synthetic body'],'hasAttachments'=>true];
$attachment=['value'=>[['@odata.type'=>'#microsoft.graph.fileAttachment','id'=>'attachment-one','name'=>'synthetic.txt','contentType'=>'text/plain','contentBytes'=>base64_encode('synthetic attachment')]]];
$storage=sys_get_temp_dir().'/lead-mail-tenant-'.bin2hex(random_bytes(8));
$import=static function(int $lead,int $connection,string $mode='mail_with_attachments')use($pdo,$graph,$storage):array{
    return App\Services\GraphClient::usingTransport($graph,fn()=>App\Services\LeadMailImportService::import(1,$pdo,$lead,'same-message',true,$connection,$connection,'inbox',$mode,$storage,false));
};
try{
    $graph->responses=[$message,$attachment];$result=$import(1,101);
    repairAssert($result['attachments']===1,'Bound mail attachment not stored');
    repairAssert((int)$pdo->query('SELECT source_binding_id FROM lead_email_imports WHERE lead_id=1')->fetchColumn()===101,'Mail lost source binding');
    $requests=count($graph->requests);
    repairAssert($refused(fn()=>$import(900,101)),'Wenzel mailbox imported into Global lead');
    repairAssert(count($graph->requests)===$requests,'Foreign lead caused an external source read');
    $graph->responses=[$message,$attachment];$import(900,102);
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM lead_email_imports')->fetchColumn()===2,'Equal IDs in different sources collided');
    // Change the current account; keep an old mail and its original attachment intact.
    $pdo->exec("UPDATE tenant_lead_microsoft_defaults SET binding_id=103 WHERE user_id=1 AND tenant_id=$w AND source_kind='mailbox'");
    $graph->responses=[array_replace($message,['subject'=>'Other account message','hasAttachments'=>false])];$import(1,103,'mail_only');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM lead_email_imports WHERE lead_id=1')->fetchColumn()===2,'New account overwrote same-ID historical mail');
    repairAssert($pdo->query('SELECT mail_subject FROM lead_email_imports WHERE source_binding_id=101')->fetchColumn()==='Synthetic source message','Old mail content changed');
    $before=(int)$pdo->query('SELECT COUNT(*) FROM lead_entries')->fetchColumn();
    $graph->responses=[function()use($pdo,$message,$w){$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");return $message;}];
    repairAssert($refused(fn()=>$import(1,103,'mail_only')),'Membership revoked during Graph read still imported');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM lead_entries')->fetchColumn()===$before,'Rejected source read left a lead entry');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    repairAssert(!App\Services\TenantMailTemplateStore::explicitTenant($pdo),'Import leaked tenant context into another task');
}finally{
    if(is_dir($storage)){
        $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($storage,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($files as$file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($storage);
    }
}
unset($_ENV['TENANT_LEAD_WORKFLOWS']);
echo "Mail import: source-bound message IDs, own attachment storage, cross-tenant denial and mid-read revocation passed.\n";
