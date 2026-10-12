<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Auth\Auth;
use App\Services\{SysadminDeviceAuthenticationPolicy as Policy, LoginSessionService as Login, BrowserTestAccessService as BrowserAccess};
$_ENV['TENANT_WORKSPACE_UI']='0';
$pdo=mailFixture();
$native=($argv[1]??'')==='--mariadb';
$database=null;
if ($native) {
    $uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-device-requests';
    mailCheck(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Isolated database ownership and marker');
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
    mailCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Socket-only synthetic server');
    $pdo->exec("SET time_zone='+00:00'");
    $database='weconnect_sysadmin_device_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$database.'`');$pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(150) PRIMARY KEY,setting_value TEXT,setting_type VARCHAR(20),label TEXT,description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME)');
    (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
}
try {
    $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),device_authentication_required INT)');
    $pdo->exec("INSERT INTO users VALUES(1,'active',0),(2,'active',1),(3,'active',0),(4,'locked',0),(5,'active',1)");
    $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))');
    $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','System'),(2,'superadmin','Superadmin'),(3,'other','SySaDmIn')");
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');
    $pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,2),(4,1),(5,3)');
    $pdo->exec('CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL)');
    $pdo->exec('INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(15,5,NULL)');
    $pdo->exec('CREATE TABLE trusted_networks(ip_address VARCHAR(45),cidr_range VARCHAR(50),is_active INT)');
    $pdo->exec("INSERT INTO trusted_networks VALUES('192.0.2.10',NULL,1)");
    $pdo->exec('CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(150),entity_type VARCHAR(100),entity_id VARCHAR(150),new_data TEXT,created_at DATETIME)');
    $_SESSION=['user_id'=>1,'2fa_passed'=>true];$_SERVER=['REMOTE_ADDR'=>'192.0.2.10'];
    mailSame(true,Policy::enabled($pdo),'Default on');
    mailSame(true,Policy::enforced($pdo,1),'Sysadmin without membership or grant');
    mailSame(true,Policy::enforced($pdo,5),'Role name case-insensitive');
    mailSame(false,Policy::enforced($pdo,3),'Superadmin does not acquire new policy');
    mailSame(false,Auth::check(),'Sysadmin: trusted network and individual exemption cannot bypass');
    $state=[];$user=['id'=>1];
    mailSame('/system/device-verify/',Login::completeMicrosoft($pdo,$_SERVER,$state,$user,'synthetic@example.test'),'Microsoft login requires device inside office');
    mailCheck(!isset($state['user_id'])&&$state['pre_device_user_id']===1,'No complete session before proof');
    $_SESSION['device_credential_id']=12;mailSame(false,Auth::check(),'Foreign device rejected');
    $_SESSION['device_credential_id']=11;mailSame(true,Auth::check(),'Own active device accepted');
    $pdo->exec("UPDATE user_webauthn_credentials SET revoked_at=NOW() WHERE id=11");
    mailSame(false,Auth::check(),'Revocation immediately applies in office');
    mailCheck(str_contains(Login::deviceRedirect($pdo,$_SERVER,$state,$user),'device_error='),'No active device blocks login');
    $pdo->exec('UPDATE user_webauthn_credentials SET revoked_at=NULL WHERE id=11');
    $_SESSION=['user_id'=>2,'2fa_passed'=>true];mailSame(true,Auth::check(),'Normal office user unchanged');
    $_SERVER['REMOTE_ADDR']='192.0.2.20';mailSame(false,Auth::check(),'Normal external user requires device');
    $_SESSION=['user_id'=>3,'2fa_passed'=>true];mailSame(true,Auth::check(),'Superadmin individual exemption unchanged');
    foreach ([2,3,4] as $actor) { mailThrows(fn()=>Policy::save($pdo,$actor,'0','1',[]),'Nur ein aktiver Sysadmin'); }
    foreach ([['superadmin_view_role_id'=>2],['superadmin_impersonation_origin_user_id'=>1]] as $session) { mailThrows(fn()=>Policy::save($pdo,1,'0','1',$session),'Nur ein aktiver Sysadmin'); }
    foreach ([null,[],1,'yes'] as $value) { mailThrows(fn()=>Policy::save($pdo,1,$value,'1',[]),'gültigen Wert'); }
    Policy::save($pdo,1,'0','1',[]);
    mailSame(false,Policy::enabled($pdo),'Save and reload off');
    mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'Changed value audited');
    Policy::save($pdo,1,'0','0',[]);mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),'No duplicate audit on no-op');
    mailThrows(fn()=>Policy::save($pdo,1,'1','1',[]),'inzwischen geändert');
    $_SESSION=['user_id'=>1,'2fa_passed'=>true];mailSame(true,Auth::check(),'Off restores individual exemption');
    $pdo->exec('UPDATE users SET device_authentication_required=1 WHERE id=1');
    mailSame(false,Auth::check(),'Off does not globally remove external device requirement');
    $_SERVER['REMOTE_ADDR']='192.0.2.10';mailSame(true,Auth::check(),'Off restores network exception');
    $token=BrowserAccess::create(1,1,'192.0.2.10');
    $consumed=BrowserAccess::consume($token['token'],'192.0.2.10','Synthetic');mailCheck($consumed!==null,'Off allows existing browser test workflow');
    $_SESSION=['user_id'=>1,'2fa_passed'=>true,'browser_test_access_id'=>$token['id'],'browser_test_access_bound_ip'=>'192.0.2.10','browser_test_access_session_expires_at'=>time()+300];
    mailSame(true,Auth::check(),'Off permits valid browser test session');
    $unused=BrowserAccess::create(1,1,'192.0.2.10');
    Policy::save($pdo,1,'1','0',[]);
    mailSame(false,Auth::check(),'Enabling immediately rejects device-free browser test session');
    mailSame(null,BrowserAccess::consume($unused['token'],'192.0.2.10','Synthetic'),'Outstanding test token cannot bypass active policy');
    mailThrows(fn()=>BrowserAccess::create(1,1,'192.0.2.10'),'Sysadmin-Gerätepflicht');
    $_SESSION=['user_id'=>2,'2fa_passed'=>true,'superadmin_impersonation_origin_user_id'=>1,'superadmin_impersonated_user_id'=>2];
    mailSame(false,Auth::check(),'Impersonation cannot bypass origin sysadmin policy');
    $_SESSION['device_credential_id']=11;mailSame(true,Auth::check(),'Impersonation retains origin device');
    $_SESSION=['user_id'=>1,'2fa_passed'=>true];
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');mailSame(true,Auth::check(),'Role removal falls back to normal network policy');
    mailThrows(fn()=>Policy::save($pdo,1,'0','1',[]),'Nur ein aktiver Sysadmin');
    $pdo->exec('INSERT INTO user_roles VALUES(1,1)');mailSame(false,Auth::check(),'Role promotion immediately enforces device');
    $_SESSION['device_credential_id']=11;$pdo->exec("UPDATE users SET status='locked' WHERE id=1");mailSame(false,Auth::check(),'Locked account denied with valid device');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("UPDATE offer_settings SET setting_value='invalid' WHERE setting_key='".Policy::KEY."'");mailSame(true,Policy::enabled($pdo),'Invalid value fails closed');
    $pdo->exec("UPDATE offer_settings SET setting_value='0',is_active=0 WHERE setting_key='".Policy::KEY."'");mailSame(true,Policy::enabled($pdo),'Inactive exception fails closed');
    Policy::save($pdo,1,'0','1',[]);mailSame(false,Policy::enabled($pdo),'Explicit save can reactivate disabled setting');
    // A failed audit insert rolls back the policy change, rather than silently weakening protection.
    $pdo->exec("UPDATE offer_settings SET setting_value='1' WHERE setting_key='".Policy::KEY."'");
    $pdo->exec('DROP TABLE audit_logs');
    mailThrows(fn()=>Policy::save($pdo,1,'0','1',[]),'audit_logs');mailSame(true,Policy::enabled($pdo),'Audit failure cannot weaken policy');
    $pdo->exec('DROP TABLE offer_settings');mailSame(true,Policy::enabled($pdo),'Unavailable setting storage fails closed');
    echo 'sysadmin device policy '.($native?'MariaDB':'SQLite').' tests passed'.PHP_EOL;
} finally { if ($database!==null) { $pdo->exec('DROP DATABASE `'.$database.'`'); } }
