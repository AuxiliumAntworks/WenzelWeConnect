<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__,2).'/app/bootstrap.php';
$runtime='/private/tmp/weconnect-mariadb-'.posix_geteuid().'-device-requests';
if (is_link($runtime) || fileowner($runtime)!==posix_geteuid() || trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') { throw new RuntimeException('Isolated synthetic instance required'); }
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE DATABASE weconnect_device_request_browser');$pdo->exec('USE weconnect_device_request_browser');
 $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,username VARCHAR(100),name VARCHAR(200),email VARCHAR(200),status VARCHAR(20),deleted_at DATETIME NULL) ENGINE=InnoDB');
 $pdo->exec("INSERT INTO users VALUES(1,'sysadmin','Sysadmin','sysadmin@example.test','active',NULL),(2,'normal','Antragsteller','user@example.test','active',NULL),(3,'superadmin','Superadmin','super@example.test','active',NULL),(4,'locked','Gesperrt','locked@example.test','locked',NULL)");
 $pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(30),name VARCHAR(30)) ENGINE=InnoDB');$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");
 $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');$pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,2),(4,1)');
 $pdo->exec('CREATE TABLE trusted_networks(ip_address VARCHAR(45),cidr_range VARCHAR(60),is_active TINYINT) ENGINE=InnoDB');$pdo->exec("INSERT INTO trusted_networks VALUES('192.0.2.10','',1),('','2001:db8:1234::/48',1)");
 $pdo->exec('CREATE TABLE user_webauthn_credentials(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,user_id INT,credential_id VARBINARY(1024) UNIQUE,public_key TEXT,sign_count BIGINT,name VARCHAR(150),device_type VARCHAR(20),aaguid CHAR(36),authenticator_attachment VARCHAR(20),transports TEXT,user_agent TEXT,registered_ip VARCHAR(45),revoked_at DATETIME NULL,created_at DATETIME,updated_at DATETIME) ENGINE=InnoDB');
 $sql=file_get_contents(dirname(__DIR__,2).'/_database/migrations/403_device_registration_requests.sql');$pdo->exec($sql);$pdo->exec($sql);

$pdo->exec('CREATE TABLE permissions(id INT,code VARCHAR(100))');$pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT)');
$pdo->exec("UPDATE users SET name='Alexandra Maria Musterfrau mit einem sehr langen Doppelnamen',email='alexandra.musterfrau@example.test' WHERE id=2");
$pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(100),setting_value TEXT,is_active TINYINT)");
$pdo->exec("INSERT INTO offer_settings VALUES('auth_m365_enabled','1',1)");
$insert=$pdo->prepare("INSERT INTO device_registration_requests(user_id,device_label,credential_hash,credential_id,public_key,user_agent,requested_ip,created_at,expires_at)VALUES(2,?,?,?,?,?,'192.0.2.10',NOW(),DATE_ADD(NOW(),INTERVAL 7 DAY))");
$insert->execute(['Büro-Notebook für die internationale Disposition – Niederlassung mit langem Namen',hash('sha256','preview'),'preview','SYNTHETIC KEY – DO NOT APPROVE','Mozilla/5.0 (Windows NT 10.0; Win64; x64) Synthetic Browser']);

$pdo->exec('CREATE TABLE IF NOT EXISTS design_settings(setting_key VARCHAR(100),setting_value TEXT,is_active TINYINT)');
$pdo->exec("INSERT INTO design_settings VALUES('login_logo_height','59',1),('admin_brand_title','WeConnect',1),('login_brand_subtitle','Backend-Zugang',1)");
