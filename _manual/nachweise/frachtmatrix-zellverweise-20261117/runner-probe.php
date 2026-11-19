<?php
declare(strict_types=1);
$root=$argv[1]; $dataDir=$argv[2]; $migDir=$argv[3];
spl_autoload_register(static function(string $c) use ($root): void { if (str_starts_with($c,'App\\')) { $p=$root.'/app/'.str_replace('\\','/',substr($c,4)).'.php'; if (is_file($p)) require_once $p; } });
$uid=posix_geteuid(); $rt='/private/tmp/weconnect-mariadb-'.$uid;
if (trim((string)@file_get_contents($rt.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') throw new RuntimeException('Marker');
$user=posix_getpwuid($uid)['name']; $o=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false];
$admin=new PDO('mysql:unix_socket='.$rt.'/mysql.sock;charset=utf8mb4',$user,'',$o);
$db='weconnect_runner_507_'.bin2hex(random_bytes(5)); $admin->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
  $pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$rt.'/mysql.sock;dbname='.$db.';charset=utf8mb4',$user,'',$o);
  $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
  (new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
  $pdo->withoutAudit(function() use($pdo,$dataDir){ foreach(glob($dataDir.'/*.json') as $f){$t=basename($f,'.json');$j=json_decode(file_get_contents($f),true);
    $pdo->exec(preg_replace('/,\s*\n\s*\)/',"\n)",preg_replace('/^\s*CONSTRAINT [^\n]+\n/m','',$j['ddl'])));
    foreach($j['rows'] as $r){$c=array_keys($r);$pdo->prepare('INSERT INTO `'.$t.'` (`'.implode('`,`',$c).'`) VALUES ('.implode(',',array_fill(0,count($c),'?')).')')->execute(array_values($r));}}});
  $orph=fn()=>(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells c LEFT JOIN offer_freight_matrix_rows cur ON cur.id=c.offer_matrix_row_id AND cur.offer_matrix_id=c.offer_matrix_id WHERE c.offer_matrix_row_id>0 AND cur.id IS NULL')->fetchColumn();
  $runner=new App\Database\MigrationRunner($pdo,$migDir);
  $out['dry_run']=$runner->migrate(true); $out['orphans_after_dry_run']=$orph();
  $out['migrate']=$runner->migrate(false); $out['orphans_after_migrate']=$orph();
  $out['status']=$runner->status();
  $out['second_migrate']=$runner->migrate(false);
  $out['change_logs_written']=(int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='offer_freight_matrix_cells'")->fetchColumn();
  echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),"\n";
} finally { $admin->exec('DROP DATABASE IF EXISTS `'.$db.'`'); }
