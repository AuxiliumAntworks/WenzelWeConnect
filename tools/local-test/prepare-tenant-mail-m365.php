<?php
declare(strict_types=1);

// Narrow recovery-safe installer for an existing synthetic web fixture whose older
// local migration sources may intentionally differ from their applied revisions.
require dirname(__DIR__,2).'/app/Database/MigrationRunner.php';
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-web-'.$uid;$dbRuntime='/private/tmp/weconnect-mariadb-'.$uid;
foreach([$runtime=>'weconnect-local-web-synthetic-only-v1',$dbRuntime=>'weconnect-local-synthetic-only-v1'] as $path=>$marker){
    if(is_link($path)||!is_dir($path)||fileowner($path)!==$uid||trim((string)file_get_contents($path.'/instance-marker'))!==$marker)throw new RuntimeException('Isolated local runtime required');
}
$ready=json_decode((string)file_get_contents($runtime.'/ready.json'),true,512,JSON_THROW_ON_ERROR);$database=$ready['database']??'';
if(($ready['synthetic_only']??false)!==true||!preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$database))throw new RuntimeException('Synthetic database manifest required');
$pdo=new PDO('mysql:unix_socket='.$dbRuntime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);$pdo->exec('USE `'.$database.'`');
if($pdo->query('SELECT username FROM users WHERE id=1')->fetchColumn()!=='local-admin')throw new RuntimeException('Synthetic admin fixture missing');
$name='060_local_tenant_mail_m365_connections.sql';$file=__DIR__.'/tenant-mail-m365-connections.sql';$checksum=hash_file('sha256',$file);$lock='weconnect-local-m365-install-'.$database;
$s=$pdo->prepare('SELECT GET_LOCK(?,10)');$s->execute([$lock]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Local migration lock unavailable');
try{
    $s=$pdo->prepare('SELECT checksum FROM schema_migrations WHERE migration=?');$s->execute([$name]);$applied=$s->fetchColumn();
    if($applied!==false){if(!hash_equals((string)$applied,$checksum))throw new RuntimeException('Applied migration checksum mismatch: '.$name);echo "Tenant Microsoft connection table already installed.\n";return;}
    if($pdo->query("SHOW TABLES LIKE 'tenant_mail_m365_connections'")->fetchColumn())throw new RuntimeException('Connection table exists without migration evidence.');
    $start=microtime(true);foreach(App\Database\MigrationRunner::splitStatements((string)file_get_contents($file)) as $sql)$pdo->exec($sql);
    $batch=(int)$pdo->query('SELECT COALESCE(MAX(batch),0)+1 FROM schema_migrations')->fetchColumn();$pdo->prepare('INSERT INTO schema_migrations(migration,checksum,batch,execution_ms,executed_at) VALUES(?,?,?,?,NOW())')->execute([$name,$checksum,$batch,(int)round((microtime(true)-$start)*1000)]);
    echo "Tenant Microsoft connection table installed in isolated local database.\n";
}finally{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
