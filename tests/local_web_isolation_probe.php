<?php
declare(strict_types=1);
// Copy this file into WEB_ROOT and invoke under the exact web sandbox profile.
$root=__DIR__;
$uid=posix_geteuid();
if ($root!=='/private/tmp/weconnect-web-'.$uid) { throw new RuntimeException('Run a copied probe from WEB_ROOT'); }
$source=json_decode((string)file_get_contents($root.'/source.json'),true,512,JSON_THROW_ON_ERROR);
if (@file_get_contents($source['repository'].'/.env')!==false) { throw new RuntimeException('Original environment is readable'); }
$socket=@stream_socket_client('tcp://127.0.0.1:8088',$errno,$error,2);
if ($socket!==false || !str_contains(strtolower($error),'not permitted')) { throw new RuntimeException('Outbound TCP is not positively blocked'); }
$env=parse_ini_file($root.'/site/.env',false,INI_SCANNER_RAW);
$pdo=new PDO('mysql:unix_socket=/private/tmp/weconnect-mariadb-'.$uid.'/mysql.sock;dbname='.$env['DB_DATABASE'],$env['DB_USERNAME'],$env['DB_PASSWORD'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn()!==$env['DB_DATABASE']) { throw new RuntimeException('Wrong local database'); }
try { $pdo->query('SELECT User FROM mysql.user LIMIT 1'); throw new LogicException('App user can read other databases'); }
catch (PDOException $e) { if (!in_array($e->errorInfo[1] ?? 0,[1142,1044],true)) { throw $e; } }
if (@file_put_contents($source['repository'].'/.local-isolation-probe','blocked')!==false) { throw new RuntimeException('Original checkout is writable'); }
echo json_encode(['status'=>'passed','checks'=>['Original .env read denied','Original checkout write denied','Outbound TCP denied with EPERM','Local database connection allowed','Database account cannot read mysql.user']],JSON_PRETTY_PRINT)."\n";
