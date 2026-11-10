<?php
// Included only by the marker-guarded disposable workflow database.
use App\Tenancy\{TenantOfferPdfPreparation,TenantOfferPublicDownload,TenantPublicOfferAccess};
use App\Services\OfferPublicDownloadService;

$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
$_SERVER['HTTP_HOST']='weconnect.wenzel-logistics.com';
$pdo->exec('ALTER TABLE offers ADD public_access_token CHAR(48),ADD public_access_enabled TINYINT DEFAULT 0,ADD delivered_at DATETIME NULL,ADD downloaded_at DATETIME NULL');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-public-links.sql')) as $sql)$pdo->exec($sql);
foreach(['offer_contact_assignments','offer_customer_contacts','offer_approvals','offer_sections','offer_items','offer_block_instances','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_price_adjustments','offer_locations'] as $table){
    $pdo->exec('CREATE TABLE IF NOT EXISTS '.$table.'(id INT PRIMARY KEY,offer_id INT)');
}
foreach(['street','zip','city','country_code'] as $column)$pdo->exec('ALTER TABLE customers ADD COLUMN IF NOT EXISTS '.$column.' VARCHAR(100)');
$pdo->exec("UPDATE customers SET street='Teststraße 1',zip='1000',city='Testort',country_code='AT' WHERE id=1");
$pdo->exec("INSERT INTO offer_companies(id,name,number_prefix) VALUES(9901,'Synthetic carrier','TEST')");
$pdo->exec("INSERT INTO tenant_offer_resources VALUES('company',9901,$w)");
$pdo->exec('DELETE FROM tenant_design_profiles');
$pdo->prepare('INSERT INTO tenant_design_profiles VALUES(0,NULL,?,1),(?,?,?,1)')->execute([json_encode(App\Tenancy\TenantDesignCatalog::defaults()),$w,$w,'{}']);
$token=bin2hex(random_bytes(24));
$pdo->prepare("INSERT INTO offers(id,tenant_id,customer_id,offer_company_id,offer_number,title,status,offer_date,public_access_token,public_access_enabled) VALUES(9901,?,1,9901,'PUBLIC-TEST','Synthetic public download','sent','2026-10-06',?,1)")->execute([$w,$token]);
$pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,9901,1)");
$pdo->prepare('INSERT INTO tenant_offer_public_links(token_hash,tenant_id,offer_id,is_enabled) VALUES(?,?,9901,1)')->execute([hash('sha256',$token),$w]);
$pdo->exec("UPDATE customers SET customer_logo_path=NULL WHERE id=1");
$root=dirname(__DIR__,2);
$capture=new TenantOfferPdfPreparation($pdo,$root);
$public=$capture->capturePublic($token,$_SERVER['HTTP_HOST']);
$internal=$capture->capture(1,$w,9901,'pdf.download');
repairAssert($public===$internal,'Public/internal captured PDF inputs differ');
echo "Public PDF complete capture matches authorized internal capture.\n";

// Real storage effects, explicit settings and the normal audit connection.
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$pdo->exec('CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(100),user_agent TEXT,message TEXT,new_data TEXT,created_at DATETIME)');
$pdo->exec('CREATE TABLE offer_public_pdf_access_log(id INT AUTO_INCREMENT PRIMARY KEY,offer_id INT,customer_id INT,customer_contact_id INT,client_ip TEXT,proxy_ip TEXT,user_agent TEXT,accept_language TEXT,referrer TEXT,request_method TEXT,request_path TEXT,cf_ray TEXT,cf_country TEXT,filename TEXT,file_size INT,status_before TEXT,status_after TEXT,metadata_json TEXT,created_at DATETIME)');
foreach(['sales','customer'] as $type)foreach(['days'=>'INT','due_at'=>'DATETIME','sent_at'=>'DATETIME','last_error'=>'TEXT'] as $suffix=>$sql)$pdo->exec("ALTER TABLE offers ADD {$type}_reminder_{$suffix} $sql NULL");
$pdo->exec('CREATE TABLE tenant_mail_configuration_binding(id INT PRIMARY KEY,legacy_tenant_id INT,is_active TINYINT)');
$pdo->exec("INSERT INTO tenant_mail_configuration_binding VALUES(1,$g,1)");
$pdo->exec('CREATE TABLE tenant_mail_configuration(tenant_id INT PRIMARY KEY,values_json JSON,revision INT)');
$pdo->prepare('INSERT INTO tenant_mail_configuration VALUES(?,?,1),(?,?,1)')->execute([$w,json_encode(['offer_sales_reminder_enabled'=>'1','offer_sales_reminder_default_days'=>'3','offer_customer_reminder_enabled'=>'1','offer_customer_reminder_default_days'=>'4']),$g,json_encode(['offer_sales_reminder_default_days'=>'88','offer_customer_reminder_default_days'=>'99'])]);
$http=['HTTP_HOST'=>$_SERVER['HTTP_HOST'],'REQUEST_METHOD'=>'GET','REQUEST_URI'=>'/angebot/download?token='.$token,'HTTP_REFERER'=>'https://example.invalid/angebot?token='.$token,'REMOTE_ADDR'=>'192.0.2.3','HTTP_USER_AGENT'=>'Synthetic test'];
$pdfBytes='%PDF-1.4 controlled synthetic bytes';
$download=new TenantOfferPublicDownload($pdo,$root,static fn(array $stand):string=>$pdfBytes);
$reset=static function(string $status='sent')use($pdo):void{
    $pdo->prepare("UPDATE offers SET status=?,sent_at='2026-10-01 12:00:00',delivered_at=NULL,downloaded_at=NULL,updated_at=NULL,sales_reminder_due_at=NULL,customer_reminder_due_at=NULL WHERE id=9901")->execute([$status]);
    $pdo->exec('DELETE FROM offer_public_pdf_access_log; DELETE FROM audit_logs');
};
$row=static fn():array=>$pdo->query('SELECT * FROM offers WHERE id=9901')->fetch();
$counts=static fn():array=>[$pdo->query('SELECT COUNT(*) FROM offer_public_pdf_access_log')->fetchColumn(),$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()];
$reset();$result=$download->create($token,$http);
repairAssert($result===['binary'=>$pdfBytes,'filename'=>'ANGEBOT-PUBLIC-TEST.pdf'],'Returned bytes or legacy filename changed');
$after=$row();$log=$pdo->query('SELECT * FROM offer_public_pdf_access_log')->fetch();
repairAssert($after['status']==='downloaded'&&$after['sent_at']==='2026-10-01 12:00:00'&&$after['downloaded_at']!==null&&$after['delivered_at']!==null,'Download status/timestamps differ');
repairAssert($after['sales_reminder_days']===3&&$after['customer_reminder_days']===4,'Reminder settings came from ambient tenant');
repairAssert((int)$pdo->query('SELECT DATEDIFF(sales_reminder_due_at,delivered_at) FROM offers WHERE id=9901')->fetchColumn()===3,'Sales due date differs');
repairAssert($log['offer_id']===9901&&$log['status_before']==='sent'&&$log['status_after']==='downloaded'&&$log['request_path']==='/angebot/download'&&$log['referrer']==='https://example.invalid/angebot'&&!str_contains(json_encode($log),$token),'Access log identity/status or token redaction differs');
repairAssert($counts()===[1,1],'Download log or audit missing');
foreach(['accepted','rejected','change_requested','expired','cancelled','archived','viewed'] as $status){$reset($status);$download->create($token,$http);repairAssert($row()['status']===$status,'Protected status overwritten: '.$status);}
$reset();$before=$row();App\Services\OfferReminderScheduleService::schedule($pdo,9901,$g);repairAssert($row()===$before,'Explicit foreign tenant updated reminder');
foreach([
    ["UPDATE tenant_offer_public_links SET is_enabled=0","UPDATE tenant_offer_public_links SET is_enabled=1"],
    ["UPDATE offers SET public_access_enabled=0 WHERE id=9901","UPDATE offers SET public_access_enabled=1 WHERE id=9901"],
    ["UPDATE offers SET hidden_at=NOW() WHERE id=9901","UPDATE offers SET hidden_at=NULL WHERE id=9901"],
    ["UPDATE app_tenants SET access_enabled=0 WHERE id=$w","UPDATE app_tenants SET access_enabled=1 WHERE id=$w"],
    ["UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w","UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w"],
] as [$deny,$restore]){
    $pdo->exec($deny);$before=$row();$fails(fn()=>$download->create($token,$http));repairAssert($row()===$before&&$counts()===[0,0]&&!$pdo->inTransaction(),'Denied download caused effects');$pdo->exec($restore);
}
$fails(fn()=>$download->create($token,array_replace($http,['HTTP_HOST'=>'weconnect.global-mind.at'])));
// A link revoked during rendering is rechecked; not returned or logged.
$revoking=new TenantOfferPublicDownload($pdo,$root,static function(array $stand)use($pdo,$pdfBytes):string{$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');return $pdfBytes;});
$fails(fn()=>$revoking->create($token,$http));repairAssert($counts()===[0,0],'Render-time revocation logged');$pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=1');
// Drift must not be mistaken for tolerable log failure.
$changing=new TenantOfferPublicDownload($pdo,$root,static function(array $stand)use($pdo,$pdfBytes):string{$pdo->exec("UPDATE offers SET status='accepted' WHERE id=9901");return $pdfBytes;});
try{$changing->create($token,$http);throw new RuntimeException('Concurrent acceptance ignored');}catch(App\Tenancy\PermissionConflict){}
repairAssert($row()['status']==='accepted'&&$counts()===[0,0],'Concurrent acceptance overwritten');
$reset();$stale=$capture->capturePublic($token,$http['HTTP_HOST'])['content'];$pdo->exec("UPDATE offers SET title='Changed before lock' WHERE id=9901");
try{OfferPublicDownloadService::trackPublic($pdo,$token,'test.pdf',20,$http,$stale);throw new RuntimeException('Stale locked content accepted');}catch(App\Tenancy\PermissionConflict){}
repairAssert($counts()===[0,0]&&$row()['status']==='sent'&&!$pdo->inTransaction(),'Stale lock wrote download');
$pdo->exec("UPDATE offers SET title='Synthetic public download' WHERE id=9901");
// Logging failure preserves legacy PDF availability but rolls back all partial effects.
$pdo->exec("CREATE TRIGGER fail_download_log BEFORE INSERT ON offer_public_pdf_access_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic log failure'");
$before=$row();repairAssert($download->create($token,$http)['binary']===$pdfBytes,'Legacy best-effort logging availability lost');
repairAssert($row()===$before&&$counts()===[0,0]&&!$pdo->inTransaction(),'Failed log left partial mutations');$pdo->exec('DROP TRIGGER fail_download_log');
echo "Public download effects: bytes/filename, protected statuses, explicit reminder tenant, live revocation, render and locked-content drift, audit, metadata and rollback passed.\n";

// No impersonation: internal action denial does not revoke a deliberately public bearer.
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.pdf.download',0)");
$fails(fn()=>$capture->capture(1,$w,9901,'pdf.download'));
repairAssert($capture->capturePublic($token,$http['HTTP_HOST'])['offer_id']===9901,'Public bearer borrowed logged-in role');
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE action_code='action.offers.pdf.download'");
// The write-time bearer lock serializes offer decisions and token revocation.
$parallel=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$parallel->exec('SET SESSION innodb_lock_wait_timeout=1');
$pdo->beginTransaction();TenantPublicOfferAccess::offer($pdo,$token,$http['HTTP_HOST'],true);
try{
    foreach(["UPDATE offers SET status='accepted' WHERE id=9901",'UPDATE tenant_offer_public_links SET is_enabled=0 WHERE offer_id=9901'] as $write){
        try{$parallel->exec($write);throw new RuntimeException('Concurrent mutation bypassed public bearer lock');}
        catch(PDOException $error){repairAssert((int)($error->errorInfo[1]??0)===1205,'Unexpected lock error');}
    }
}finally{$pdo->rollBack();$parallel=null;}
// Only explicitly attached maps belonging to this tenant/customer enter the public PDF.
$mapName=str_repeat('9',48).'.png';$mapDirectory=$root.'/storage/customer_address_maps';if(!is_dir($mapDirectory))mkdir($mapDirectory,0700,true);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jM1sAAAAASUVORK5CYII=');
file_put_contents($mapDirectory.'/'.$mapName,$png);
try{
    $pdo->prepare('INSERT INTO customer_address_maps VALUES(9901,?,1,?,?,?)')->execute([$w,'Attached synthetic map',json_encode([['line'=>1,'label'=>'Synthetic location','street'=>'Test','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','lat'=>48.2,'lng'=>16.3]]),$mapName]);
    $pdo->exec('INSERT INTO offer_address_maps VALUES(9901,9901,NOW())');
    $withMap=$capture->capturePublic($token,$http['HTTP_HOST']);repairAssert(count($withMap['assets']['maps'])===1&&base64_decode($withMap['assets']['maps'][0]['image']['content_base64'])===$png,'Attached map bytes lost');
    $pdo->exec("UPDATE customer_address_maps SET tenant_id=$g WHERE id=9901");$fails(fn()=>$capture->capturePublic($token,$http['HTTP_HOST']));
    $pdo->exec("UPDATE customer_address_maps SET tenant_id=$w,customer_id=2 WHERE id=9901");$fails(fn()=>$capture->capturePublic($token,$http['HTTP_HOST']));
}finally{$pdo->exec('DELETE FROM offer_address_maps WHERE offer_id=9901; DELETE FROM customer_address_maps WHERE id=9901');unlink($mapDirectory.'/'.$mapName);}

// Real HTTP controller, real mPDF renderer, only the synthetic socket/database.
$composer=require $root.'/vendor/autoload.php';$composer->unregister();spl_autoload_register([$composer,'loadClass'],true,false);
$directory=$root.'/storage/tmp/public-download-test-'.bin2hex(random_bytes(5));mkdir($directory,0700,true);
$serverProcess=null;
try{
    $reset();$internalStand=$capture->capture(1,$w,9901,'pdf.download');
    $internalPdf=(new App\Tenancy\TenantOfferPdfRenderer($directory))->render($internalStand);
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);repairAssert($socket!==false,'No test port');$address=stream_socket_get_name($socket,false);fclose($socket);
    $serverProcess=proc_open([PHP_BINARY,'-S',$address,__DIR__.'/tenant_public_offer_download_router.php'],[['pipe','r'],['file',$directory.'/http.log','a'],['file',$directory.'/http.log','a']],$pipes,$root,['WECONNECT_TRANSITION_TEST_RUNTIME'=>$runtime,'WECONNECT_PORTAL_TEST_DATABASE'=>$database]);
    repairAssert(is_resource($serverProcess),'No HTTP test process');fclose($pipes[0]);
    for($i=0;$i<40;$i++){$probe=@stream_socket_client('tcp://'.$address,$errno,$error,0.05);if($probe){fclose($probe);break;}usleep(25000);}
    $request=static function(string $query,string $host='weconnect.wenzel-logistics.com')use($address):array{
        $context=stream_context_create(['http'=>['header'=>'Host: '.$host."\r\n",'ignore_errors'=>true,'timeout'=>20]]);
        $body=file_get_contents('http://'.$address.'/angebot/download?'.$query,false,$context);
        return [$body,strtolower(implode("\n",$http_response_header??[]))];
    };
    $query=http_build_query(['token'=>$token]);[$body,$headers]=$request($query);
    repairAssert(str_contains($headers,'200 ok')&&str_contains($headers,'content-type: application/pdf')&&str_starts_with($body,'%PDF-'),'Real public PDF HTTP failed: '.file_get_contents($directory.'/http.log'));
    foreach(['no-store','referrer-policy: no-referrer','noindex','filename="angebot-public-test.pdf"','content-length: '.strlen($body)] as $header)repairAssert(str_contains($headers,$header),'Missing download header: '.$header);
    repairAssert($row()['status']==='downloaded'&&$counts()===[1,1],'Real HTTP did not track once');
    $evidence=getenv('WECONNECT_PDF_TEST_EVIDENCE');
    if($evidence){repairAssert(is_dir($evidence)&&str_starts_with(realpath($evidence),'/private/tmp/'),'Invalid evidence directory');file_put_contents($evidence.'/internal.pdf',$internalPdf);file_put_contents($evidence.'/public.pdf',$body);}
    foreach([$query.'&link=1','token[]=bad','token=bad','link[]=1'] as $invalid){[$body,$headers]=$request($invalid);repairAssert(str_contains($headers,'404')&&!str_starts_with($body,'%PDF-'),'Malformed token/link accepted');}
    [$body,$headers]=$request($query,'weconnect.global-mind.at');repairAssert(str_contains($headers,'404'),'Foreign host PDF available');
    $pdo->exec('UPDATE tenant_offer_public_links SET is_enabled=0');[$body,$headers]=$request($query);repairAssert(str_contains($headers,'404'),'Revoked HTTP PDF available');
    repairAssert($counts()===[1,1],'Denied HTTP download changed logs');
    echo "Public PDF native HTTP: real rendering, filename, privacy headers, exact tracking count, invalid/mixed parameters and foreign/revoked bearer passed.\n";
}finally{
    if(is_resource($serverProcess)){proc_terminate($serverProcess);proc_close($serverProcess);}
    $remove=static function(string $path)use(&$remove):void{if(is_dir($path)&&!is_link($path)){foreach(scandir($path) as $entry)if($entry!=='.'&&$entry!=='..')$remove($path.'/'.$entry);rmdir($path);}else unlink($path);};$remove($directory);
}
