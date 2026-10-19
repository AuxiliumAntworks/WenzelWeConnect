<?php
declare(strict_types=1);
// Reuse the guarded native notification fixture; no production bootstrap or mail transport.
$pdo->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS device_authentication_required TINYINT NOT NULL DEFAULT 1');
$pdo->exec('CREATE TABLE IF NOT EXISTS user_webauthn_credentials(id INT PRIMARY KEY,user_id INT,revoked_at DATETIME NULL)');
$pdo->exec('INSERT INTO user_webauthn_credentials VALUES(11,1,NULL),(12,2,NULL),(13,3,NULL)');
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,is_active) VALUES('auth_sysadmin_device_required','1',1) ON DUPLICATE KEY UPDATE setting_value='1'");
foreach(['documents.approval.approve','documents.approval.reject','documents.release','documents.revoke'] as $a)$pdo->prepare('INSERT INTO tenant_role_action_permissions VALUES(?,1,"offers",?,1) ON DUPLICATE KEY UPDATE is_allowed=1')->execute([$w,'action.offers.'.$a]);
$pdo->exec('CREATE TABLE permissions(id INT PRIMARY KEY,code VARCHAR(100));CREATE TABLE role_permissions(role_id INT,permission_id INT)');
$pdo->exec("INSERT INTO roles VALUES(92,'document_legacy_test','Legacy test');INSERT INTO user_roles VALUES(1,92);INSERT INTO permissions VALUES(101,'customers.edit'),(102,'customers.view'),(103,'offers.edit'),(104,'offers.view');INSERT INTO role_permissions VALUES(92,101),(92,102),(92,103),(92,104)");
$env=getenv();$env['WECONNECT_DOCUMENT_HTTP_DB']=$database;$env['WECONNECT_DOCUMENT_HTTP_W']=(string)$w;$env['WECONNECT_DOCUMENT_HTTP_G']=(string)$g;
$process=proc_open(['python3',__DIR__.'/../tenant_customer_document_completion_http_test.py'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),$env);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);if($code!==0)throw new RuntimeException($err."\n".$out);echo $out;
