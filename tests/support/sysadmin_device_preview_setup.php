<?php
declare(strict_types=1);
// Explicitly isolated socket-only test database. Never loads .env or production credentials.
require __DIR__.'/../../app/bootstrap.php';
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-device-requests';
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic MariaDB required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch(PDO::FETCH_ASSOC);
if(realpath($server['datadir'])!==realpath($runtime.'/data')||(int)$server['socket_only']!==1||$server['events']!=='OFF')throw new RuntimeException('Unexpected server');
$db='weconnect_sysadmin_preview_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'`');$pdo->exec('USE `'.$db.'`');
$pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(150) PRIMARY KEY,setting_value TEXT,setting_type VARCHAR(20),label TEXT,description TEXT,is_active INT,created_at DATETIME,updated_at DATETIME)');
$pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20),name VARCHAR(150),email VARCHAR(200),device_authentication_required INT)');
$pdo->exec("INSERT INTO users VALUES(1,'active','Synthetic Sysadmin','sysadmin@example.test',1),(2,'active','Synthetic Network Manager','manager@example.test',1),(3,'active','Synthetic Superadmin','superadmin@example.test',1)");
$pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))');$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'network','Network manager'),(3,'superadmin','Superadmin')");
$pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');$pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,3)');
$pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(50))');$pdo->exec("INSERT INTO permissions VALUES(1,'networks.manage')");
$pdo->exec('CREATE TABLE role_permissions(role_id INT,permission_id INT)');$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
$pdo->exec('CREATE TABLE user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL)');$pdo->exec('INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL)');
$pdo->exec('CREATE TABLE trusted_networks(id INT PRIMARY KEY,name VARCHAR(150),ip_address VARCHAR(45),cidr_range VARCHAR(50),location_name VARCHAR(150),description TEXT,is_active INT,created_by INT,created_at DATETIME,updated_at DATETIME)');
$pdo->exec("INSERT INTO trusted_networks(id,name,ip_address,location_name,description,is_active) VALUES(1,'Synthetischer Standort mit längerem Namen','192.0.2.10','Teststandort','',1)");
$pdo->exec('CREATE TABLE audit_logs(user_id INT,event_type VARCHAR(150),entity_type VARCHAR(100),entity_id VARCHAR(150),new_data TEXT,created_at DATETIME)');
file_put_contents(dirname(__DIR__,2).'/preview-db.txt',$db);
echo $db.PHP_EOL;
