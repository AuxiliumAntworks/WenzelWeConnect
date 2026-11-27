<?php
declare(strict_types=1);
// Nutzerauftrag 23.11.2026: Geräte-Registrierung je Mandantendomain (Migration 531), alle Mandanten.
// Läuft nur gegen die isolierte lokale MariaDB-Instanz (…-device-requests), lädt keine .env.
require dirname(__DIR__).'/app/bootstrap.php';
use App\Auth\WebAuthn;
use App\Services\DevicePairingService as Pairing;
use App\Services\DeviceRegistrationRequestService as Requests;
use App\Services\LoginSessionService;
function rpCheck(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
function rpDenied(callable $fn,string $message):void { try{$fn();}catch(DomainException){return;}throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-device-requests';
rpCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local instance ownership');
rpCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
rpCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1,'Isolated socket-only instance');
$db='weconnect_webauthn_rp_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
 $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
 $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,username VARCHAR(100),name VARCHAR(200),email VARCHAR(200),status VARCHAR(20),deleted_at DATETIME NULL,device_authentication_required TINYINT NULL,force_two_factor_setup TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO users VALUES(1,'sysadmin','Sysadmin','sysadmin@example.test','active',NULL,1,0),(2,'normal','Benutzer','user@example.test','active',NULL,1,0)");
 $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30)) ENGINE=InnoDB');$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
 $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $pdo->exec('CREATE TABLE trusted_networks(ip_address VARCHAR(45),cidr_range VARCHAR(60),is_active TINYINT) ENGINE=InnoDB');$pdo->exec("INSERT INTO trusted_networks VALUES('192.0.2.10','',1)");
 $pdo->exec('CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(100),entry_domain VARCHAR(253) NULL,access_enabled TINYINT) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel','weconnect.wenzel-logistics.com',1),(2,'globalmind','GlobalMind','weconnect.global-mind.at',1),(3,'wecombi','WeCombi','weconnect.wecombi-intermodal.com',1)");
 $pdo->exec('CREATE TABLE tenant_domains(tenant_id INT,domain VARCHAR(253),is_exclusive TINYINT,requires_workspace TINYINT,login_branding TINYINT) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO tenant_domains VALUES(2,'wemail.global-mind.at',1,0,1)");
 $core=file_get_contents(dirname(__DIR__).'/_database/migrations/001_core.sql');
 rpCheck((bool)preg_match('/CREATE TABLE IF NOT EXISTS user_webauthn_credentials \(.*?\) ENGINE=InnoDB[^;]*;/s',$core,$m),'Core credential schema found');
 $pdo->exec($m[0]);
 foreach(['aaguid CHAR(36) NULL','authenticator_attachment VARCHAR(20) NULL','user_agent TEXT NULL','registered_ip VARCHAR(45) NULL'] as $col){$pdo->exec('ALTER TABLE user_webauthn_credentials ADD COLUMN '.$col);}
 $runner=new App\Database\MigrationRunner($pdo,dirname(__DIR__).'/_database/migrations');
 $runner->migrateSelected(['403_device_registration_requests.sql']);
 Pairing::invitation($pdo,'');
 $wenzel=['HTTP_HOST'=>'weconnect.wenzel-logistics.com','REMOTE_ADDR'=>'198.51.100.5'];
 $wecombi=['HTTP_HOST'=>'weconnect.wecombi-intermodal.com','REMOTE_ADDR'=>'198.51.100.5','HTTP_USER_AGENT'=>'Macintosh'];
 $legacy=WebAuthn::rpId();

 // Stand vor Migration 531: unverändertes Verhalten (feste bisherige RP-ID), auch auf Mandantendomains.
 rpCheck(!WebAuthn::domainScoped($pdo),'Not scoped before 531');
 rpCheck(WebAuthn::relyingPartyId($pdo,$wecombi)===$legacy,'Before 531 WeCombi keeps previous RP-ID');
 $pdo->exec("INSERT INTO user_webauthn_credentials(user_id,credential_id,public_key,sign_count,name,device_type,created_at,updated_at) VALUES(1,'legacy-key','pk',0,'Altgerät','laptop',NOW(),NOW())");
 $s1=[];rpCheck(LoginSessionService::deviceRedirect($pdo,$wecombi,$s1,['id'=>1])==='/system/device-verify/','Before 531 any device counts (unchanged)');

 // Migration 531: Vorschau, Anwendung, Wiederholung.
 rpCheck(count($runner->migrateSelected(['531_webauthn_rp_per_domain.sql'],true))===1,'531 dry-run lists migration');
 rpCheck(!WebAuthn::domainScoped($pdo),'Dry-run changes nothing');
 $runner->migrateSelected(['531_webauthn_rp_per_domain.sql']);
 App\Core\DatabaseSchema::forget($pdo);
 rpCheck(WebAuthn::domainScoped($pdo),'Scoped after 531');
 rpCheck($runner->migrateSelected(['531_webauthn_rp_per_domain.sql'])===[],'Journaled repeat is a no-op');
 $pdo->exec(file_get_contents(dirname(__DIR__).'/_database/migrations/531_webauthn_rp_per_domain.sql'));
 rpCheck($pdo->query("SELECT rp_id FROM user_webauthn_credentials WHERE credential_id='legacy-key'")->fetchColumn()===null,'Existing device untouched (NULL = previous RP-ID)');

 // RP-ID-Ermittlung: nur eingetragene Einstiegs-/Zusatzdomains, sonst bisherige RP-ID.
 rpCheck(WebAuthn::relyingPartyId($pdo,$wecombi)==='weconnect.wecombi-intermodal.com','WeCombi entry domain');
 rpCheck(WebAuthn::relyingPartyId($pdo,['HTTP_HOST'=>'WECONNECT.GLOBAL-MIND.AT:443'])==='weconnect.global-mind.at','GlobalMind entry domain, case/port normalised');
 rpCheck(WebAuthn::relyingPartyId($pdo,['HTTP_HOST'=>'wemail.global-mind.at'])==='wemail.global-mind.at','Additional tenant domain');
 rpCheck(WebAuthn::relyingPartyId($pdo,$wenzel)===$legacy,'Wenzel unchanged');
 foreach(['attacker.example','weconnect.wecombi-intermodal.com:8443','','127.0.0.1:8088','weconnect.wecombi-intermodal.com/x'] as $host){
  rpCheck(WebAuthn::relyingPartyId($pdo,['HTTP_HOST'=>$host])===$legacy,'Unregistered host falls back: '.$host);
 }

 // Echte Attestation (P-256) mit RP-Hash und Origin der jeweiligen Domain.
 $bytes=static fn(string $v):string=>(strlen($v)<24?chr(0x40+strlen($v)):(strlen($v)<256?"\x58".chr(strlen($v)):"\x59".pack('n',strlen($v)))).$v;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);$ec=openssl_pkey_get_details($key)['ec'];
 $cose="\xa5\x01\x02\x03\x26\x20\x01\x21".$bytes(str_pad($ec['x'],32,"\0",STR_PAD_LEFT))."\x22".$bytes(str_pad($ec['y'],32,"\0",STR_PAD_LEFT));
 $credential=static function(string $challenge,string $id,string $rp,?string $origin=null)use($bytes,$cose):array{
  $authData=hash('sha256',$rp,true)."\x45".pack('N',0).str_repeat("\0",16).pack('n',strlen($id)).$id.$cose;
  return ['authenticatorAttachment'=>'platform','response'=>['clientDataJSON'=>WebAuthn::base64url(json_encode(['type'=>'webauthn.create','challenge'=>$challenge,'origin'=>$origin??'https://'.$rp])),'attestationObject'=>WebAuthn::base64url("\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData".$bytes($authData)),'transports'=>['internal']]];
 };

 // Registrierungslink auf WeCombi.
 $insert=$pdo->prepare("INSERT INTO device_pairing_invites(user_id,token_hash,device_label,expires_at,created_at,updated_at) VALUES(1,?,'WeCombi-Gerät',DATE_ADD(NOW(),INTERVAL 1 HOUR),NOW(),NOW())");
 foreach(['combi','combi-wrong-rp','combi-host-switch'] as $t){$insert->execute([hash('sha256',$t)]);}
 $state=[];$data=Pairing::pageData($pdo,'combi-wrong-rp',$state,$wecombi);$options=json_decode($data['optionsJson'],true);
 rpCheck($options['rp']['id']==='weconnect.wecombi-intermodal.com','Pairing options use WeCombi RP-ID');
 rpCheck($options['excludeCredentials']===[],'Devices of other domains are not excluded');
 $r=Pairing::register($pdo,'combi-wrong-rp',['credential'=>$credential($state['device_pairing_challenge'],'k-wrong',$legacy,'https://weconnect.wecombi-intermodal.com')],$wecombi,$state);
 rpCheck($r['ok']===false,'Key bound to Wenzel RP rejected on WeCombi');
 $state=[];Pairing::pageData($pdo,'combi-host-switch',$state,$wecombi);
 $r=Pairing::register($pdo,'combi-host-switch',['credential'=>$credential($state['device_pairing_challenge'],'k-switch',$legacy)],$wenzel,$state);
 rpCheck(($r['status']??0)===400,'Ceremony cannot switch domain');
 $state=[];Pairing::pageData($pdo,'combi',$state,$wecombi);
 $r=Pairing::register($pdo,'combi',['credential'=>$credential($state['device_pairing_challenge'],'k-combi','weconnect.wecombi-intermodal.com')],$wecombi,$state);
 rpCheck($r['ok']===true,'WeCombi pairing succeeds');
 rpCheck($pdo->query("SELECT rp_id FROM user_webauthn_credentials WHERE credential_id='k-combi'")->fetchColumn()==='weconnect.wecombi-intermodal.com','WeCombi device stores its domain');
 // Wenzel-Link speichert wie bisher NULL.
 $insert->execute([hash('sha256','wenzel')]);$state=[];Pairing::pageData($pdo,'wenzel',$state,$wenzel);
 $r=Pairing::register($pdo,'wenzel',['credential'=>$credential($state['device_pairing_challenge'],'k-wenzel',$legacy)],$wenzel,$state);
 rpCheck($r['ok']===true&&$pdo->query("SELECT rp_id FROM user_webauthn_credentials WHERE credential_id='k-wenzel'")->fetchColumn()===null,'Wenzel pairing stores NULL as before');

 // Login-Weiche: Geräte zählen nur auf ihrer Domain.
 $globalmind=['HTTP_HOST'=>'weconnect.global-mind.at','REMOTE_ADDR'=>'198.51.100.5'];
 $s=[];rpCheck(LoginSessionService::deviceRedirect($pdo,$wecombi,$s,['id'=>1])==='/system/device-verify/','WeCombi device found on WeCombi');
 $s=[];rpCheck(LoginSessionService::deviceRedirect($pdo,$wenzel,$s,['id'=>1])==='/system/device-verify/','Legacy device still valid on Wenzel');
 $s=[];rpCheck(str_contains((string)LoginSessionService::deviceRedirect($pdo,$globalmind,$s,['id'=>1]),'device_error='),'No GlobalMind device: registration required');
 [$where,$params]=WebAuthn::rpCondition($pdo,'weconnect.wecombi-intermodal.com');
 $q=$pdo->prepare('SELECT credential_id FROM user_webauthn_credentials WHERE user_id=1 AND revoked_at IS NULL AND '.$where.' ORDER BY id');$q->execute($params);
 rpCheck($q->fetchAll(PDO::FETCH_COLUMN)===['k-combi'],'Device verification lists only WeCombi devices');
 [$where,$params]=WebAuthn::rpCondition($pdo,$legacy);$q=$pdo->prepare('SELECT credential_id FROM user_webauthn_credentials WHERE user_id=1 AND revoked_at IS NULL AND '.$where.' ORDER BY id');$q->execute($params);
 rpCheck($q->fetchAll(PDO::FETCH_COLUMN)===['legacy-key','k-wenzel'],'Device verification on Wenzel lists legacy + Wenzel devices');

 // Geräteantrag im vertrauenswürdigen Netz auf WeCombi; Freigabe übernimmt die Domain.
 $office=['HTTP_HOST'=>'weconnect.wecombi-intermodal.com','REMOTE_ADDR'=>'192.0.2.10','HTTP_USER_AGENT'=>'Synthetic Windows'];
 $user=['user_id'=>2,'2fa_passed'=>true];
 $opt=Requests::options($pdo,$user,$office,'Büro WeCombi');rpCheck($opt['rp']['id']==='weconnect.wecombi-intermodal.com','Request options use WeCombi RP-ID');
 rpDenied(function()use($pdo,&$user,$credential,$opt,$legacy){Requests::submit($pdo,$user,['HTTP_HOST'=>$legacy,'REMOTE_ADDR'=>'192.0.2.10'],$credential($opt['challenge'],'r-switch',$legacy));},'Request ceremony cannot switch domain');
 $opt=Requests::options($pdo,$user,$office,'Büro WeCombi');
 $id=Requests::submit($pdo,$user,$office,$credential($opt['challenge'],'r-combi','weconnect.wecombi-intermodal.com'));
 rpCheck($pdo->query('SELECT rp_id FROM device_registration_requests WHERE id='.$id)->fetchColumn()==='weconnect.wecombi-intermodal.com','Request stores domain');
 Requests::decide($pdo,['user_id'=>1,'2fa_passed'=>true],$id,'approved');
 rpCheck($pdo->query("SELECT rp_id FROM user_webauthn_credentials WHERE credential_id='r-combi'")->fetchColumn()==='weconnect.wecombi-intermodal.com','Approved device keeps request domain');
 $opt=Requests::options($pdo,$user,['HTTP_HOST'=>$legacy,'REMOTE_ADDR'=>'192.0.2.10','HTTP_USER_AGENT'=>'x'],'Büro Wenzel');
 $id=Requests::submit($pdo,$user,['HTTP_HOST'=>$legacy,'REMOTE_ADDR'=>'192.0.2.10','HTTP_USER_AGENT'=>'x'],$credential($opt['challenge'],'r-wenzel',$legacy));
 Requests::decide($pdo,['user_id'=>1,'2fa_passed'=>true],$id,'approved');
 rpCheck($pdo->query("SELECT rp_id FROM user_webauthn_credentials WHERE credential_id='r-wenzel'")->fetchColumn()===null,'Wenzel request/device store NULL as before');
 echo "webauthn rp per domain MariaDB tests passed\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
