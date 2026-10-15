<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c): void { if(str_starts_with($c,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php'; });
use App\Services\{AnnualNumberSequence as Annual,OfferNumberService as Offers,CooperationNumberService as Cooperations,CustomerNumberService as Customers};
use App\Tenancy\{TenantNumberService as Tenant,TenantOfferNumberingSettings as Settings,PermissionConflict};
function ok(bool $condition,string $message): void { if(!$condition)throw new RuntimeException($message); }
function denied(callable $fn,string $class): void { try{$fn();}catch(Throwable $e){ok($e instanceof $class,$e::class.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$class); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-numbering-mariadb-'.$uid;
ok(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Unsafe test instance');
$dsn='mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';$user=posix_getpwuid($uid)['name'];
$connect=static fn()=>new PDO($dsn,$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo=$connect();$s=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();ok(realpath($s['d'])===realpath($runtime.'/data')&&(int)$s['n']===1&&$s['e']==='OFF','Production connection forbidden');
$db='weconnect_annual_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);
$date=static fn(string $s)=>new DateTimeImmutable($s,new DateTimeZone('Europe/Vienna'));
$old=$date('2026-12-31 23:59:59');$new=$date('2027-01-01 00:00:00');
try {
 require __DIR__.'/support/tenant_numbering_fixture.php';
 $pdo->exec("INSERT INTO offers VALUES('WEL26-00606'); INSERT INTO cooperation_agreements VALUES('KV26-00002')");
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/446_annual_number_sequences.sql');
 $migrate=static function()use($pdo,$migration):void { foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql); };
 $pdo->exec('SET timestamp=1791028800');$migrate();$migrate();$pdo->exec('SET timestamp=DEFAULT');
 ok((int)$pdo->query('SELECT COUNT(*) FROM number_range_years')->fetchColumn()===4,'Migration seeded duplicate/customer periods');
 ok((int)$pdo->query("SELECT next_value FROM number_range_years WHERE scope_key='legacy' AND kind='offers'")->fetchColumn()===607,'Migration reset current counter');
 ok(Offers::reserve($pdo,'WEL',null,$old)==='WEL26-00607','Current year did not continue');
 ok(Cooperations::reserve($pdo,null,$old)==='KV26-00003','Current KV year did not continue');
 $beforePreview=$pdo->query('SELECT * FROM number_range_years ORDER BY scope_key,kind,number_year')->fetchAll();
 ok(Offers::preview($pdo,'',null,$new,'WEL')==='WEL27-00001','New-year preview incorrect');
 ok($pdo->query('SELECT * FROM number_range_years ORDER BY scope_key,kind,number_year')->fetchAll()===$beforePreview,'Preview wrote periods');
 $settings=new Settings($pdo);$panel=$settings->load(1,1,$old);
 $input=static function(array $panel):array{$out=$panel['defaults'];foreach(['offers'=>'offer','customers'=>'customer','cooperations'=>'cooperation'] as $kind=>$stem){$r=$panel['ranges'][$kind];foreach(['prefix'=>$r['prefix'],'format'=>$r['format'],'digits'=>'5','next'=>(string)$r['next_value']] as $k=>$v)$out[$stem.'_number_'.$k]=$v;}return $out;};
 $seen=static fn(array $p)=>array_map(static fn($r)=>(int)$r['next_value'],$p['ranges']);
 denied(fn()=>$settings->save(1,1,$panel['version'],$seen($panel),$input($panel),$new),PermissionConflict::class);
 ok(Offers::reserve($pdo,'WEL',null,new DateTimeImmutable('2026-12-31 23:00:00+00:00'))==='WEL27-00001','Vienna midnight did not reset to 1');
 ok(Cooperations::reserve($pdo,null,$new)==='KV27-00001','KV did not reset independently');
 ok(Offers::reserve($pdo,'WEL',null,$date('2027-02-01'))==='WEL27-00002','Monthly rollover incorrectly resets');
 ok(Customers::reserve($pdo)==='K15736','Customer counter reset');
 ok((int)$pdo->query("SELECT next_value FROM number_range_years WHERE scope_key='legacy' AND kind='offers' AND number_year=2026")->fetchColumn()===608,'Old counter overwritten');
 ok((int)$pdo->query("SELECT initial_value FROM number_range_years WHERE scope_key='legacy' AND kind='offers' AND number_year=2027")->fetchColumn()===1,'Rollover evidence missing');
 ok($pdo->query('SELECT offer_number FROM offers')->fetchColumn()==='WEL26-00606','Historical offer changed');
 ok($pdo->query('SELECT agreement_number FROM cooperation_agreements')->fetchColumn()==='KV26-00002','Historical agreement changed');
 denied(fn()=>Offers::reserve($pdo,'WEL',null,$old),RuntimeException::class);
 // Prepared tenant counters from last year cannot block the legacy settings bridge.
 $panel=$settings->load(1,1,$new);$i=$input($panel);
 Offers::reserve($pdo,'WEL',null,$new);
 $settings->save(1,1,$panel['version'],$seen($panel),$i,$new);
 ok($settings->load(1,1,$new)['ranges']['offers']['next_value']===4,'Open same-year form reset a concurrent number');
 ok((int)$pdo->query("SELECT next_value FROM tenant_number_ranges WHERE tenant_id=1 AND kind='offers'")->fetchColumn()===4,'Bridge blocked by previous-year prepared counter');
 $panel=$settings->load(1,1,$new);$i=$input($panel);$i['offer_number_next']='1';denied(fn()=>$settings->save(1,1,$panel['version'],$seen($panel),$i,$new),PermissionConflict::class);
 $i=$input($panel);$i['offer_number_format']='{prefix}-{number:5}';denied(fn()=>$settings->save(1,1,$panel['version'],$seen($panel),$i,$new),InvalidArgumentException::class);
 // Configuration and annual counters roll back atomically when auditing fails.
 $pdo->exec("CREATE TRIGGER annual_audit_failure BEFORE INSERT ON tenant_operation_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 $i=$input($panel);$i['offer_number_next']='20';denied(fn()=>$settings->save(1,1,$panel['version'],$seen($panel),$i,$new),PDOException::class);
 ok($settings->load(1,1,$new)['ranges']['offers']['next_value']===4,'Audit failure changed counter');$pdo->exec('DROP TRIGGER annual_audit_failure');
 // Business rollback includes both annual state and the compatibility counter.
 foreach(['offers','cooperations'] as $kind){
   $reserve=static fn()=> $kind==='offers'?Offers::reserve($pdo,'WEL',null,$new):Cooperations::reserve($pdo,null,$new);
   $pdo->beginTransaction();$temporary=$reserve();ok($pdo->inTransaction(),'Number service implicitly committed');$pdo->rollBack();ok($reserve()===$temporary,'Outer rollback consumed number');
 }
 $pdo->exec("CREATE TRIGGER annual_write_failure BEFORE UPDATE ON number_range_years FOR EACH ROW BEGIN IF NEW.next_value>OLD.next_value THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic annual failure'; END IF; END");
 $beforeFailure=(int)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_next'")->fetchColumn();
 $pdo->beginTransaction();$pdo->exec("INSERT INTO offers VALUES('outer-work')");denied(fn()=>Offers::reserve($pdo,'WEL',null,$new),PDOException::class);ok($pdo->inTransaction(),'Failure destroyed outer transaction');$pdo->commit();
 ok((int)$pdo->query("SELECT COUNT(*) FROM offers WHERE offer_number='outer-work'")->fetchColumn()===1,'Savepoint lost unrelated outer work');ok((int)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_next'")->fetchColumn()===$beforeFailure,'Late failure left flat counter advanced');
 denied(fn()=>Cooperations::reserve($pdo,null,$new),PDOException::class);ok(!$pdo->inTransaction(),'KV failure retained own transaction');
 $pdo->exec('DROP TRIGGER annual_write_failure');
 // A settings save waiting on a legacy writer must not use its earlier REPEATABLE READ snapshot.
 $pdo->beginTransaction();$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_next' FOR UPDATE")->fetchColumn();
 $pipes=[];$child=proc_open([PHP_BINARY,__DIR__.'/support/annual_number_worker.php',$db,'settings'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
 ok(trim(fgets($pipes[1]))==='ready','Settings worker did not load');$blocked=false;
 for($attempt=0;$attempt<200;$attempt++){
  foreach($pdo->query('SHOW PROCESSLIST')->fetchAll() as $process)if(($process['db']??null)===$db&&str_starts_with((string)($process['Info']??''),'SELECT setting_key FROM offer_settings'))$blocked=true;
  if($blocked)break;usleep(10000);
 }
 ok($blocked,'Concurrent save did not wait on the legacy counter');
 $pdo->exec("UPDATE offer_settings SET setting_value='25' WHERE setting_key='offer_number_next'");Annual::save($pdo,null,'offers',25,$new);$pdo->commit();
 $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ok(proc_close($child)===0,'Concurrent save failed: '.$error);ok(json_decode($out,true)===25,'Waiting save lost a committed reservation');
 ok((int)$pdo->query("SELECT setting_value FROM offer_settings WHERE setting_key='offer_number_next'")->fetchColumn()===25,'Flat counter moved backwards after waiting save');
 // Tenant/kind separation, disabled tenant and annual rollback.
 $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=2; INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES(2,'offers','GM','{prefix}{yy}-{number:5}',50),(2,'cooperations','GM-KV','{prefix}{yy}-{number:5}',10),(2,'customers','GM-K','{prefix}{number:5}',900)");
 $pdo->beginTransaction();Annual::save($pdo,2,'offers',50,$old);Annual::save($pdo,2,'cooperations',10,$old);$pdo->commit();
 ok(Tenant::reserve($pdo,2,'offers',$new)==='GM27-00001','Tenant offer rollover');
 ok(Tenant::reserve($pdo,2,'cooperations',$new)==='GM-KV27-00001','Tenant cooperation rollover');
 ok(Tenant::reserve($pdo,2,'customers',$new)==='GM-K00900','Tenant customer counter changed');
 $pdo->beginTransaction();$temp=Tenant::reserve($pdo,2,'offers',$new);$pdo->rollBack();ok(Tenant::reserve($pdo,2,'offers',$new)===$temp,'Tenant rollback lost reservation');
 $pdo->exec("UPDATE app_tenants SET access_enabled=0 WHERE id=2");denied(fn()=>Tenant::reserve($pdo,2,'offers',$new),RuntimeException::class);$pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=2");
 foreach([2,3,4] as $actor)denied(fn()=>$settings->load($actor,1,$new),DomainException::class);
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1');denied(fn()=>$settings->save(1,1,$panel['version'],$seen($panel),$input($panel),$new),DomainException::class);$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 // Re-running migration in a later year never initializes that year from the old flat counter.
 $before=$pdo->query('SELECT * FROM number_range_years ORDER BY scope_key,kind,number_year')->fetchAll();
 $pdo->exec('SET timestamp=1830297600');$migrate();$pdo->exec('SET timestamp=DEFAULT');
 ok($pdo->query('SELECT * FROM number_range_years ORDER BY scope_key,kind,number_year')->fetchAll()===$before,'Repeated migration seeded wrong year');
 ok(Tenant::reserve($pdo,2,'offers',$date('2029-01-01'))==='GM29-00001','Idle/skipped year did not restart');
 // Parallel first allocations in a fresh year use the real services and independent DB sessions.
 $worker=__DIR__.'/support/annual_number_worker.php';
 foreach(['legacy-offer','legacy-cooperation','tenant-offer','tenant-cooperation'] as $mode){
  $children=[];for($i=0;$i<4;$i++){$pipes=[];$proc=proc_open([PHP_BINARY,$worker,$db,$mode], [1=>['pipe','w'],2=>['pipe','w']],$pipes);ok(is_resource($proc),'Worker failed');$children[]=[$proc,$pipes];}
  $numbers=[];foreach($children as [$proc,$pipes]){$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ok(proc_close($proc)===0,'Worker error: '.$error);$numbers=array_merge($numbers,json_decode($out,true,512,JSON_THROW_ON_ERROR));}
  sort($numbers);ok(count(array_unique($numbers))===40,'Duplicate concurrent numbers: '.$mode);$suffixes=array_map(static fn($n)=>(int)substr($n,-5),$numbers);sort($suffixes);ok($suffixes===range(1,40),'Concurrent rollover skipped/reset numbers: '.$mode);
 }
 echo "PASS annual numbering: migration/repeat, current and next year, Vienna midnight, idle years, read-only preview, stale forms, concurrent edits, tenant/kind/customer separation, authorization, audit/savepoint rollback, history and 160 parallel allocations.\n";
} finally { if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE '.$db); }
