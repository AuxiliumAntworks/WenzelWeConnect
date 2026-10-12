<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\DeviceRegistrationRequestService as Requests;
use App\Services\TrustedNetworkService;
use App\Auth\WebAuthn;
function requestCheck(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
function requestDenied(callable $fn,string $message):void { try{$fn();}catch(DomainException){return;}throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-device-requests';
requestCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local instance ownership');
requestCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker');
$pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
requestCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Isolated socket-only instance');
$db='weconnect_device_requests_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try{
 $pdo->exec('USE `'.$db.'`');(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
 $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,username VARCHAR(100),name VARCHAR(200),email VARCHAR(200),status VARCHAR(20),deleted_at DATETIME NULL) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO users VALUES(1,'sysadmin','Sysadmin','sysadmin@example.test','active',NULL),(2,'normal','Antragsteller','user@example.test','active',NULL),(3,'superadmin','Superadmin','super@example.test','active',NULL),(4,'locked','Gesperrt','locked@example.test','locked',NULL)");
 $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30)) ENGINE=InnoDB');$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
 $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');$pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,2),(4,1)');
 $pdo->exec('CREATE TABLE trusted_networks(ip_address VARCHAR(45),cidr_range VARCHAR(60),is_active TINYINT) ENGINE=InnoDB');$pdo->exec("INSERT INTO trusted_networks VALUES('192.0.2.10','',1),('','2001:db8:1234::/48',1)");
 $pdo->exec('CREATE TABLE user_webauthn_credentials(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT,credential_id VARBINARY(512) UNIQUE,public_key TEXT,sign_count BIGINT,name VARCHAR(150),device_type VARCHAR(20),aaguid CHAR(36),authenticator_attachment VARCHAR(20),transports TEXT,user_agent TEXT,registered_ip VARCHAR(45),revoked_at DATETIME NULL,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB');
 $sql=file_get_contents(dirname(__DIR__).'/_database/migrations/403_device_registration_requests.sql');
 $runner=new App\Database\MigrationRunner($pdo,dirname(__DIR__).'/_database/migrations');
 requestCheck(count($runner->migrateSelected(['403_device_registration_requests.sql'],true))===1,'Scoped migration preview');
 requestCheck(!Requests::available($pdo),'Preview does not enable feature');
 $runner->migrateSelected(['403_device_registration_requests.sql']);
 requestCheck(Requests::available($pdo),'Applied schema enables feature');
 requestCheck($runner->migrateSelected(['403_device_registration_requests.sql'])===[],'Journaled repeat is a no-op');
 $pdo->exec($sql);

 $network=['REMOTE_ADDR'=>'192.0.2.10','HTTP_USER_AGENT'=>'Synthetic test Windows'];
 $outside=['REMOTE_ADDR'=>'198.51.100.5','HTTP_X_FORWARDED_FOR'=>'192.0.2.10','HTTP_CF_CONNECTING_IP'=>'192.0.2.10'];
 requestCheck(Requests::networkAllowed($network),'Trusted office allowed');requestCheck(!Requests::networkAllowed($outside),'Forged forwarding headers rejected');
 requestCheck(Requests::networkAllowed(['REMOTE_ADDR'=>'2001:db8:1234::7']),'Trusted IPv6 allowed');
 $user=['user_id'=>2,'2fa_passed'=>true];$admin=['user_id'=>1,'2fa_passed'=>true];
 requestDenied(fn()=>Requests::applicant($pdo,[],$network),'Network alone must not authenticate');
 requestDenied(fn()=>Requests::applicant($pdo,['user_id'=>2],$network),'Missing MFA completion rejected');
 requestDenied(fn()=>Requests::applicant($pdo,$user,$outside),'Outside rejected');
 requestDenied(fn()=>Requests::applicant($pdo,$user+['superadmin_impersonation_origin_user_id'=>1],$network),'Impersonation rejected');
 requestCheck(!Requests::mayManage($pdo,$user)&&!Requests::mayManage($pdo,['user_id'=>3,'2fa_passed'=>true])&&!Requests::mayManage($pdo,['user_id'=>4,'2fa_passed'=>true]),'Normal/superadmin/locked rejected');
 requestCheck(!Requests::mayManage($pdo,$admin+['superadmin_view_role_id'=>2]),'Role view respected');
 // Real WebAuthn attestation with generated P-256 public key and all server checks.
 $bytes=static fn(string $v):string=>(strlen($v)<24?chr(0x40+strlen($v)):(strlen($v)<256?"\x58".chr(strlen($v)):"\x59".pack('n',strlen($v)))).$v;
 $key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);$ec=openssl_pkey_get_details($key)['ec'];
 $cose="\xa5\x01\x02\x03\x26\x20\x01\x21".$bytes(str_pad($ec['x'],32,"\0",STR_PAD_LEFT))."\x22".$bytes(str_pad($ec['y'],32,"\0",STR_PAD_LEFT));
 $credential=function(string $challenge,string $id,string $origin='https://weconnect.wenzel-logistics.com',int $flags=0x45)use($bytes,$cose):array{
  $authData=hash('sha256',WebAuthn::rpId(),true).chr($flags).pack('N',0).str_repeat("\0",16).pack('n',strlen($id)).$id.$cose;
  return ['authenticatorAttachment'=>'platform','response'=>['clientDataJSON'=>WebAuthn::base64url(json_encode(['type'=>'webauthn.create','challenge'=>$challenge,'origin'=>$origin])),'attestationObject'=>WebAuthn::base64url("\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData".$bytes($authData)),'transports'=>['internal']]];
 };
 $submit=function(string $id)use($pdo,&$user,$network,$credential):int{$options=Requests::options($pdo,$user,$network,'Bürogerät '.$id);return Requests::submit($pdo,$user,$network,$credential($options['challenge'],$id));};
 $options=Requests::options($pdo,$user,$network,'Test');
 requestDenied(function()use($pdo,&$user,$outside,$credential,$options){Requests::submit($pdo,$user,$outside,$credential($options['challenge'],'outside'));},'Network changed before submission');
 foreach([['https://attacker.example',0x45],['https://weconnect.wenzel-logistics.com',0x41]] as [$origin,$flags]){
  $options=Requests::options($pdo,$user,$network,'Test');requestDenied(function()use($pdo,&$user,$network,$credential,$options,$origin,$flags){Requests::submit($pdo,$user,$network,$credential($options['challenge'],'bad',$origin,$flags));},'Bad origin/missing user verification');
 }
 $options=Requests::options($pdo,$user,$network,'Test');$user['device_registration_request']['expires']=time()-1;
 requestDenied(function()use($pdo,&$user,$network,$credential,$options){Requests::submit($pdo,$user,$network,$credential($options['challenge'],'expired'));},'Expired ceremony rejected');
 $id=$submit('approved');
 requestCheck((int)$pdo->query('SELECT COUNT(*) FROM user_webauthn_credentials')->fetchColumn()===0,'Pending key cannot authenticate');
 requestCheck(count(Requests::ownRequests($pdo,2))===1&&Requests::ownRequests($pdo,3)===[],'Own request isolation');
 foreach([$user,['user_id'=>3,'2fa_passed'=>true],['user_id'=>4,'2fa_passed'=>true]] as $denied){requestDenied(fn()=>Requests::decide($pdo,$denied,$id,'approved'),'Unauthorized decision');}
 Requests::decide($pdo,$admin,$id,'approved');
 requestCheck((int)$pdo->query('SELECT COUNT(*) FROM user_webauthn_credentials')->fetchColumn()===1,'Exactly one active key after approval');
 requestCheck($pdo->query('SELECT credential_id FROM user_webauthn_credentials')->fetchColumn()==='approved','Approved exact key');
 requestDenied(fn()=>Requests::decide($pdo,$admin,$id,'approved'),'Repeated approval rejected');
 $reject=$submit('rejected');Requests::decide($pdo,$admin,$reject,'rejected');requestCheck((int)$pdo->query('SELECT COUNT(*) FROM user_webauthn_credentials')->fetchColumn()===1,'Rejection creates no device');
 $pending=$submit('pending');$pdo->exec('DELETE FROM user_roles WHERE user_id=1');requestDenied(fn()=>Requests::decide($pdo,$admin,$pending,'approved'),'Role revocation immediate');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=2");requestDenied(fn()=>Requests::decide($pdo,$admin,$pending,'approved'),'Target deactivation rejected');$pdo->exec("UPDATE users SET status='active' WHERE id=2");
 // Guaranteed transaction rollback when the mandatory event cannot be stored.
 $pdo->exec("CREATE TRIGGER fail_request_event BEFORE INSERT ON device_registration_request_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 try{Requests::decide($pdo,$admin,$pending,'approved');throw new RuntimeException('Audit failure accepted');}catch(PDOException){}
 requestCheck((int)$pdo->query('SELECT COUNT(*) FROM user_webauthn_credentials')->fetchColumn()===1,'Audit failure rolls back credential');
 requestCheck($pdo->query('SELECT status FROM device_registration_requests WHERE id='.$pending)->fetchColumn()==='pending','Audit failure rolls back decision');$pdo->exec('DROP TRIGGER fail_request_event');
 $expired=$submit('expired-request');$pdo->exec('UPDATE device_registration_requests SET expires_at=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE id='.$expired);requestDenied(fn()=>Requests::decide($pdo,$admin,$expired,'approved'),'Expired request rejected');
 $submit('fifth');requestDenied(fn()=>$submit('sixth'),'Per-account limit');
 requestCheck(count(Requests::queue($pdo,$admin))===2,'Queue excludes rejected/approved/expired');
 $pdo->exec($sql);requestCheck((int)$pdo->query('SELECT COUNT(*) FROM device_registration_requests')->fetchColumn()===5,'Migration repeat preserves data');
 requestCheck((int)$pdo->query("SELECT COUNT(*) FROM device_registration_request_events WHERE event_type='approved' AND actor_id=1")->fetchColumn()===1,'Actual deciding Sysadmin recorded');
 echo "device registration requests MariaDB tests passed\n";
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}
