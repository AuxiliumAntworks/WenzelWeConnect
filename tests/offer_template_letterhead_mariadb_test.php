<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
use App\Services\OfferTemplateLetterheadService as Service;
use App\Database\MigrationRunner;
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $call,string $why):void{try{$call();}catch(App\Tenancy\PermissionConflict|DomainException|InvalidArgumentException|PDOException){return;}throw new RuntimeException('Expected rejection: '.$why);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic DB required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();check(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Synthetic server required');
$db='weconnect_letterhead_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
$keep=false;
try{
 $pdo->exec('USE `'.$db.'`');
 $pdo->exec("CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),access_enabled INT); INSERT INTO app_tenants VALUES(1,'wenzel','Test Wenzel',1),(2,'other','Test Andere',1);
 CREATE TABLE offer_templates(id INT PRIMARY KEY,name VARCHAR(100),pdf_layout_key VARCHAR(40),is_active INT); INSERT INTO offer_templates VALUES(1,'Jahresofferte','annual',1),(2,'Tagespreisofferte','daily',1),(3,'Standard',NULL,1);
 CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(10,'active'),(11,'active'),(12,'active'),(13,'blocked');
 CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(40)); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'normal','Normal');
 CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)); INSERT INTO user_roles VALUES(10,1),(11,2),(12,2),(13,1);
 CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(40)); INSERT INTO permissions VALUES(1,'offers.templates');
 CREATE TABLE role_permissions(role_id INT,permission_id INT); INSERT INTO role_permissions VALUES(2,1);
 CREATE TABLE user_tenant_memberships(user_id INT,tenant_id INT,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id)); INSERT INTO user_tenant_memberships VALUES(11,1,'active'),(12,2,'active');
 CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(40),resource_id INT,owner_tenant_id INT,PRIMARY KEY(resource_kind,resource_id)); INSERT INTO tenant_offer_resources VALUES('template',1,1),('company',1,1);
 CREATE TABLE tenant_offer_resource_grants(resource_kind VARCHAR(40),resource_id INT,tenant_id INT,PRIMARY KEY(resource_kind,resource_id,tenant_id));
 CREATE TABLE offer_companies(id INT PRIMARY KEY,letterhead_path VARCHAR(255)); INSERT INTO offer_companies VALUES(1,NULL);
 CREATE TABLE audit_logs(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),new_data TEXT,created_at DATETIME);");
 $s=new Service($pdo);check(!$s->ready(),'Must be inactive without migration');
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/418_offer_template_letterheads.sql');
 foreach([1,2] as $run)foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 if (($argv[1]??'')==='--fixture') { $keep=true; echo $db; return; }
 check($s->ready(),'Ready after migration');check($s->annual(10,2)['id']===1,'Global sysadmin no membership/grant');check($s->annual(11,1)['id']===1,'Normal owner');
 reject(fn()=>$s->annual(12,1),'foreign tenant');reject(fn()=>$s->annual(12,2),'missing template grant');reject(fn()=>$s->annual(13,1),'blocked sysadmin');
 $paper=new Mpdf\Mpdf();$paper->WriteHTML('<div style="position:absolute;left:15mm;top:5mm;color:#005588;font-size:12pt">JAHRESOFFERTE TESTBRIEFPAPIER</div>');$bytes=$paper->Output('','S');
 $followingPaper=new Mpdf\Mpdf();$followingPaper->WriteHTML('<div style="position:absolute;left:15mm;top:5mm;color:#885500">FOLGESEITEN TESTBRIEFPAPIER</div>');$followingBytes=$followingPaper->Output('','S');
 $upload=['first'=>['bytes'=>$bytes,'filename'=>'Jahresofferte ä.pdf'],'following'=>['bytes'=>$followingBytes,'filename'=>'Folgeseiten.pdf']];$offer=['id'=>7,'tenant_id'=>1,'template_id'=>1,'offer_company_id'=>1];
 reject(fn()=>Service::uploaded(['error'=>UPLOAD_ERR_OK,'tmp_name'=>__FILE__]),'fake HTTP upload');reject(fn()=>Service::validate('%PDF-not-real'),'corrupt PDF');reject(fn()=>Service::validate(str_repeat('x',Service::MAX_BYTES+1)),'oversized PDF');
 reject(fn()=>$s->save(11,1,1,0,['first'=>$upload['first']]),'missing following page');
 $s->save(11,1,1,0,$upload);$metadata=$s->metadata(1,1);check((int)$metadata['revision']===1&&$metadata['first_filename']===$upload['first']['filename']&&$metadata['following_filename']==='Folgeseiten.pdf','Save/reload filename and revision');
 $asset=$s->capture($offer);check($asset!==null,'Saved combined bytes');check($s->download(11,1,'first')===$bytes&&$s->download(11,1,'following')===$followingBytes,'Separate sources roundtrip');
 check($s->capture(['tenant_id'=>1,'template_id'=>2])===null,'Daily unchanged');check($s->capture(['tenant_id'=>1,'template_id'=>3])===null,'Standard unchanged');check($s->capture(['tenant_id'=>2,'template_id'=>1])===null,'Tenant separated');reject(fn()=>$s->capture($offer,2),'explicit conflicting tenant');
 reject(fn()=>$s->save(11,1,2,0,$upload),'daily modification');reject(fn()=>$s->save(11,1,1,0,$upload),'stale version');
 $pdo->exec('DELETE FROM role_permissions');reject(fn()=>$s->save(11,1,1,1,$upload),'permission revoked');$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=10');reject(fn()=>$s->save(10,2,1,0,$upload),'sysadmin revoked');$pdo->exec('INSERT INTO user_roles VALUES(10,1)');
 $s->save(10,2,1,0,$upload);check($s->capture(['tenant_id'=>2,'template_id'=>1])!==null,'Sysadmin cross tenant');
 $pdo->exec("CREATE TRIGGER reject_letterhead_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit fixture rejection'");
 reject(fn()=>$s->save(10,1,1,1,null),'audit rollback');check($s->metadata(1,1)===$metadata,'Failed audit changed settings');$pdo->exec('DROP TRIGGER reject_letterhead_audit');
 $pdo->beginTransaction();$design=['tenant_id'=>1,'values'=>App\Tenancy\TenantDesignCatalog::defaults()];
 $captured=(new App\Tenancy\TenantOfferPdfAssets($pdo,dirname(__DIR__)))->capture(1,$offer,$design);check($captured['letterhead']===$asset,'Tenant pipeline captures custom bytes');
 check((new App\Tenancy\TenantOfferPdfAssets($pdo,dirname(__DIR__)))->capture(1,$offer,$design,false)['letterhead']===null,'Disabled background respected');$pdo->rollBack();
 $native=new App\Pdf\SimplePdf();$native->heading('ANGEBOTSINHALT TEST',16);for($n=2;$n<=4;$n++){$native->addPage();$native->heading('ANGEBOTSINHALT TEST '.$n,16);}$nativeBytes=$native->output();$overlaid=$s->applyToNative($nativeBytes,$offer);
 check($s->applyToNative($nativeBytes,['tenant_id'=>1,'template_id'=>2])===$nativeBytes,'Daily native byte unchanged');
 $out=getenv('LETTERHEAD_EVIDENCE_DIR');if($out){file_put_contents($out.'/letterhead.pdf',$bytes);file_put_contents($out.'/following.pdf',$followingBytes);file_put_contents($out.'/combined.pdf',base64_decode($asset['content_base64']));file_put_contents($out.'/native-before.pdf',$nativeBytes);file_put_contents($out.'/native-after.pdf',$overlaid);file_put_contents($out.'/captured-asset.json',json_encode($asset));}
 $s->save(10,1,1,1,['first'=>['bytes'=>$bytes,'filename'=>'Ersetzt.pdf']]);check((int)$s->metadata(1,1)['revision']===2,'Replace');check($s->download(10,1,'following')===$followingBytes,'Replacing first must retain following');
 $s->save(10,1,1,2,['following'=>['bytes'=>$followingBytes,'filename'=>'Neue Folgeseiten.pdf']]);check($s->download(10,1,'first')===$bytes,'Replacing following must retain first');
 reject(fn()=>$s->save(13,1,1,3,$upload),'blocked sysadmin write');
 $s->save(10,1,1,3,null);check($s->capture($offer)===null,'Remove restores fallback');check($captured['letterhead']===$asset,'Historical captured bytes changed');
 check((int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()===5,'Atomic audit count');
 echo "PASS: repeatable migration; upload/replace/remove/reload; daily/default/tenant isolation; Sysadmin without grants; normal/blocked/revoked roles; stale form; audit rollback; captured historic bytes; native overlay; disabled background.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();if(!$keep)$pdo->exec('DROP DATABASE `'.$db.'`');}
