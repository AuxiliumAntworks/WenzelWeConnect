<?php
declare(strict_types=1);

// This integration test can connect ONLY to the socket of our synthetic local instance.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantAccess.php';


spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }

use App\Database\MigrationRunner;

function repairAssert(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
repairAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
repairAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new class('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]) extends PDO {
    public bool $loseCommitAcknowledgement=false;
    public function commit(): bool {
        $result=parent::commit();
        if($this->loseCommitAcknowledgement){$this->loseCommitAcknowledgement=false;throw new PDOException('Synthetic lost commit acknowledgement');}
        return $result;
    }
};
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events, @@sql_mode sql_mode')->fetch();
repairAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1 && $server['events']==='OFF', 'Server is not the isolated local instance');
repairAssert(str_starts_with($server['version'],'10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_tender_notes_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),status VARCHAR(20))");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    $pdo->exec("INSERT INTO users VALUES(1,'Visible person','active')");
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-permission-administration.sql'] as $file) {
        foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $tenants=$pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w=(int)$tenants['wenzel'];$g=(int)$tenants['globalmind'];
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');
    $pdo->exec("CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready TINYINT)");
    $pdo->exec("INSERT INTO tenant_workspace_releases VALUES($w,1),($g,1)");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$w,'active'),(1,$g,'active')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'tenders',1),($g,'tenders',1)");
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,$w,'reader','Reader'),(2,$g,'reader','Reader')");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1),(1,$g,2)");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders',2),($g,2,'tenders',2)");
    $pdo->exec("CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(100),main_customer_number VARCHAR(40))");
    $pdo->exec("INSERT INTO customers VALUES(1,'Shared company','123'),(2,'Other company','456')");
    $pdo->exec("CREATE TABLE customer_contacts(id INT PRIMARY KEY,customer_id INT,first_name VARCHAR(100),last_name VARCHAR(100))");
    $pdo->exec("INSERT INTO customer_contacts VALUES(1,2,'Wrong','Customer'),(2,1,'Right','Contact')");
    $pdo->exec("CREATE TABLE wenzel_contacts(id INT PRIMARY KEY,name VARCHAR(100))");
    $pdo->exec("INSERT INTO wenzel_contacts VALUES(1,'Inside'),(2,'Sales')");
    $pdo->exec("ALTER TABLE users ADD email VARCHAR(100)");
    $pdo->exec("CREATE TABLE tenders(id INT PRIMARY KEY,tenant_id INT,customer_id INT,customer_contact_id INT,title VARCHAR(255),description TEXT,status_code VARCHAR(40),priority_code VARCHAR(40),submission_deadline DATETIME,created_at DATETIME,updated_at DATETIME,category_code VARCHAR(40),tender_link TEXT,portal_username TEXT,portal_password_encrypted TEXT,price_request_mail_text TEXT,processor_contact_id INT,sales_contact_id INT,expected_revenue DECIMAL(12,2),expected_revenue_period VARCHAR(20),closing_probability INT)");
    $pdo->exec("INSERT INTO tenders VALUES(1,$w,1,1,'Visible tender','Description','draft','normal','2026-12-31 12:00:00',NOW(),NOW(),'annual','javascript:alert(1)','Portal user','NEVER_SECRET','Request mail',1,2,300000,'year',25),(2,$g,2,1,'FOREIGN TENDER','','draft','normal',NULL,NOW(),NOW(),NULL,NULL,NULL,'FOREIGN SECRET',NULL,NULL,NULL,NULL,NULL,NULL)");
    $pdo->exec("CREATE TABLE tender_statuses(id INT PRIMARY KEY,code VARCHAR(40),name VARCHAR(100),is_active TINYINT,is_final TINYINT,sort_order INT)");
    $pdo->exec("INSERT INTO tender_statuses VALUES(1,'draft','Entwurf',1,0,1)");
    $pdo->exec("CREATE TABLE tender_documents(id INT PRIMARY KEY,tender_id INT,document_group VARCHAR(30),original_name VARCHAR(255),size_bytes BIGINT,version_no INT,created_at DATETIME)");
    $pdo->exec("INSERT INTO tender_documents VALUES(1,1,'original','visible.txt',20,1,NOW()),(2,2,'original','FOREIGN DOCUMENT',20,1,NOW()),(3,1,'working','REMOVED DOCUMENT',20,1,NOW())");
    $pdo->exec("ALTER TABLE tender_documents ADD note TEXT NULL");
    $pdo->exec("CREATE TABLE tenant_tender_document_versions(document_id INT,previous_document_id INT)");
    $pdo->exec("CREATE TABLE tenant_tender_document_removals(document_id INT)");
    $pdo->exec("INSERT INTO tenant_tender_document_removals VALUES(3)");
    $pdo->exec("CREATE TABLE tender_price_requests(id INT PRIMARY KEY,tender_id INT,request_type VARCHAR(40),reference_text TEXT,description TEXT,status_code VARCHAR(40),internal_due_at DATETIME,created_at DATETIME,created_by INT,assigned_user_id INT,assigned_contact_id INT,access_token TEXT)");
    $pdo->exec("INSERT INTO tender_price_requests VALUES(1,1,'price_request','Internal','Description','internal_open',NOW(),NOW(),1,1,NULL,'NEVER_TOKEN'),(2,1,'price_request','Historical','Description','accepted',NOW(),NOW(),1,NULL,1,'NEVER_LEGACY_TOKEN'),(3,2,'price_request','FOREIGN REQUEST','FOREIGN','open',NOW(),NOW(),1,1,NULL,'FOREIGN TOKEN')");
    $pdo->exec("CREATE TABLE tenant_tender_request_writes(request_id INT,tender_id INT,tenant_id INT)");
    $pdo->exec("INSERT INTO tenant_tender_request_writes VALUES(1,1,$w),(3,2,$g)");
    $pdo->exec("CREATE TABLE tender_price_request_messages(id INT PRIMARY KEY,request_id INT,sender_user_id INT,sender_name TEXT,message_text TEXT,is_result TINYINT,created_at DATETIME)");
    $pdo->exec("INSERT INTO tender_price_request_messages VALUES(1,1,1,'Visible sender','Visible reply',0,NOW()),(2,2,NULL,'Historical sender','Historical reply',1,NOW()),(3,3,1,'FOREIGN','FOREIGN MESSAGE',0,NOW())");
    $pdo->exec("CREATE TABLE tender_price_request_documents(request_id INT,document_id INT)");
    $pdo->exec("INSERT INTO tender_price_request_documents VALUES(1,1),(1,2),(1,3),(3,2)");
    $pdo->exec("CREATE TABLE tenant_tender_reply_documents(message_id INT,request_id INT,tenant_id INT,tender_id INT,document_id INT)");
    $pdo->exec("INSERT INTO tenant_tender_reply_documents VALUES(1,1,$w,1,1),(1,1,$g,1,2),(3,1,$w,1,1)");
    $pdo->exec("CREATE TABLE tender_price_request_message_attachments(message_id INT,request_id INT,tender_document_id INT)");
    $pdo->exec("INSERT INTO tender_price_request_message_attachments VALUES(2,2,1),(2,3,2)");
    $pdo->exec("CREATE TABLE tender_notes(id INT PRIMARY KEY,tender_id INT,body_html TEXT,status_code VARCHAR(40),created_at DATETIME,updated_at DATETIME,created_by INT,document_id INT)");
    $pdo->exec("INSERT INTO tender_notes VALUES(1,1,'Visible note','note',NOW(),NULL,1,1),(2,2,'FOREIGN NOTE','note',NOW(),NULL,1,2)");
    $pdo->exec("CREATE TABLE tender_activity_log(id INT PRIMARY KEY,tender_id INT,event_type VARCHAR(40),message TEXT,created_at DATETIME,actor_user_id INT,metadata_json TEXT)");
    $pdo->exec("INSERT INTO tender_activity_log VALUES(1,1,'created','Visible activity',NOW(),1,'SECRET METADATA'),(2,2,'created','FOREIGN ACTIVITY',NOW(),1,'FOREIGN METADATA')");
    foreach (MigrationRunner::splitStatements(explode('ALTER TABLE',file_get_contents(dirname(__DIR__).'/_database/migrations/147_tender_general_reminders.sql'))[0]) as $sql)$pdo->exec($sql);
    $pdo->exec("INSERT INTO tender_general_reminders(tender_id,title,created_at,updated_at) VALUES(1,'Visible reminder',NOW(),NOW()),(2,'FOREIGN REMINDER',NOW(),NOW())");
    $pdo->exec('DROP TABLE tender_notes');
    foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/259_tender_notes.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec('ALTER TABLE tender_activity_log MODIFY id INT AUTO_INCREMENT');
    $root=sys_get_temp_dir().'/tender-notes-'.bin2hex(random_bytes(5));mkdir($root,0700);
    $notes=new App\Tenancy\TenantTenderNotes($pdo,$root);
    $fails=static function(callable $call):void{try{$call();}catch(DomainException|InvalidArgumentException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException('Expected denial');};
    $request=static fn()=>bin2hex(random_bytes(16));
    $save=fn($id,$expected,$key,$html,$images=[])=>$notes->save(1,$w,1,$id,$expected,$key,$html,'note',0,$images);
    $fails(fn()=>$save(0,'',$request(),'<p>Denied reader</p>'));
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND scope_code='tenders'");
    $key=$request();$note=$save(0,'',$key,'<p>Visible <strong>note</strong><script>evil</script></p>');
    repairAssert($save(0,'',$key,'<p>Visible <strong>note</strong><script>evil</script></p>')===$note,'Create replay duplicated note');
    $fails(fn()=>$save(0,'',$key,'Changed request'));
    $row=$notes->note(1,$w,$note);$version=App\Tenancy\TenantTenderNotes::version($row);
    repairAssert(!str_contains($row['body_html'],'script'),'Unsafe note HTML stored');
    $fails(fn()=>$notes->note(1,$g,$note));
    $fails(fn()=>$notes->save(1,$w,2,$note,$version,$request(),'cross tenant','note',0,[]));
    $fails(fn()=>$notes->save(1,$w,1,$note,$version,$request(),'foreign document','note',2,[]));
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6FuoAAAAASUVORK5CYII=');
    $image=$notes->upload(1,$w,1,'screenshot.png',$png);
    repairAssert($notes->image(1,$w,$image)['bytes']===$png,'Pending image byte mismatch');
    $pdo->exec("INSERT INTO users(id,name,status) VALUES(9,'Sysadmin','active'),(3,'Second writer','active'); INSERT INTO roles VALUES(99,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(9,99)");
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'active'); INSERT INTO tenant_user_roles VALUES(3,$w,1)");
    $fails(fn()=>$notes->image(3,$w,$image));$fails(fn()=>$notes->image(1,$g,$image));
    repairAssert($notes->image(9,$w,$image)['bytes']===$png,'Global sysadmin pending image denied');
    $fails(fn()=>$notes->save(3,$w,1,0,'',$request(),'<img data-tender-note-image-id="'.$image.'">','note',0,[$image]));
    $body='<p>Screenshot</p><img data-tender-note-image-id="'.$image.'"><img src="https://example.invalid/track.png">';
    $save($note,$version,$request(),$body,[$image]);$row=$notes->note(1,$w,$note);
    repairAssert($notes->imageIds(1,$w,1,$note)===[$image]&&!str_contains($row['body_html'],'example.invalid'),'Image linking/sanitization failed');
    $imagePath=$pdo->query('SELECT storage_path FROM tender_note_images WHERE id='.$image)->fetchColumn();
    $pdo->prepare('UPDATE tender_note_images SET storage_path=? WHERE id=?')->execute(['../outside.png',$image]);
    $fails(fn()=>$notes->image(1,$w,$image));
    $pdo->prepare('UPDATE tender_note_images SET storage_path=? WHERE id=?')->execute([$imagePath,$image]);
    rename($root.'/'.$imagePath,$root.'/held.png');symlink($root.'/held.png',$root.'/'.$imagePath);
    $fails(fn()=>$notes->image(1,$w,$image));unlink($root.'/'.$imagePath);rename($root.'/held.png',$root.'/'.$imagePath);
    $pdo->exec('UPDATE tender_note_images SET tender_id=2 WHERE id='.$image);
    $fails(fn()=>$notes->image(1,$g,$image));
    $pdo->exec('UPDATE tender_note_images SET tender_id=1 WHERE id='.$image);
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=2 WHERE tenant_id=$w AND scope_code='tenders'");
    repairAssert($notes->image(1,$w,$image)['bytes']===$png,'Reader denied attached image');
    $fails(fn()=>$notes->upload(1,$w,1,'denied.png',$png));$fails(fn()=>$save($note,App\Tenancy\TenantTenderNotes::version($row),$request(),'denied'));
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND scope_code='tenders'");
    $fails(fn()=>$save($note,$version,$request(),'stale'));
    $version=App\Tenancy\TenantTenderNotes::version($row);
    $pdo->exec("CREATE TRIGGER reject_note_audit BEFORE INSERT ON tender_activity_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic note audit failure'");
    try{$save($note,$version,$request(),'remove image');throw new RuntimeException('Expected audit failure');}catch(PDOException){}
    repairAssert($notes->image(1,$w,$image)['bytes']===$png&&App\Tenancy\TenantTenderNotes::version($notes->note(1,$w,$note))===$version,'Rollback lost image or changed note');
    $files=glob($root.'/1/note-images/*');try{$notes->upload(1,$w,1,'rollback.png',$png);throw new RuntimeException('Expected upload audit failure');}catch(PDOException){}
    repairAssert(glob($root.'/1/note-images/*')===$files,'Upload rollback left file');$pdo->exec('DROP TRIGGER reject_note_audit');
    $pdo->loseCommitAcknowledgement=true;
    try{$notes->upload(1,$w,1,'uncertain.png',$png);throw new RuntimeException('Expected lost commit acknowledgement');}catch(PDOException){}
    $uncertain=(int)$pdo->query("SELECT id FROM tender_note_images WHERE original_name='uncertain.png'")->fetchColumn();
    repairAssert($uncertain>0&&$notes->image(1,$w,$uncertain)['bytes']===$png,'Lost commit acknowledgement deleted committed image');
    $uncertainNote=$save(0,'',$request(),'<img data-tender-note-image-id="'.$uncertain.'">',[$uncertain]);
    $notes->save(1,$w,1,$uncertainNote,App\Tenancy\TenantTenderNotes::version($notes->note(1,$w,$uncertainNote)),$request(),'','note',0,[],true);
    $sysNote=$notes->save(9,$w,1,0,'',$request(),'Sysadmin without membership','note',0,[]);
    $pdo->exec("UPDATE users SET status='locked' WHERE id=9");$fails(fn()=>$notes->note(9,$w,$sysNote));$fails(fn()=>$notes->upload(9,$w,1,'locked.png',$png));
    $pdo->exec("UPDATE users SET status='active' WHERE id=9; DELETE FROM user_roles WHERE user_id=9");$fails(fn()=>$notes->note(9,$w,$sysNote));
    $removeKey=$request();$notes->save(1,$w,1,$note,$version,$removeKey,'','note',0,[],true);
    repairAssert($notes->save(1,$w,1,$note,$version,$removeKey,'','note',0,[],true)===$note,'Delete replay failed');
    $fails(fn()=>$notes->image(1,$w,$image));repairAssert(glob($root.'/1/note-images/*')===[],'Deleted note image file remains');
    $fails(fn()=>$notes->upload(1,$w,1,'fake.png','not an image'));
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='tenders'; INSERT INTO user_roles VALUES(9,99)");$fails(fn()=>$notes->note(9,$w,$sysNote));
    echo "Tenant tender notes: create/edit/delete, replay/stale forms, image lifecycle, document/tenant boundaries, reader/sysadmin/revocation, disabled scope and atomic audit rollback passed.\n";
} finally {
    if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');
    if(isset($root)&&is_dir($root)){$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);}
}
