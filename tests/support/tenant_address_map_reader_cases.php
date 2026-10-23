<?php
declare(strict_types=1);
use App\Core\DatabaseSchema;
use App\Services\{AddressMapSnapshotService,AddressMapService};
use App\Tenancy\{TenantAddressMapReader,TenantAddressMapAccess,TenantAddressMapActionCatalog};

$checks=[];
$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $call)use($assert,$pdo):void{try{$call();}catch(DomainException){$assert(!$pdo->inTransaction(),$name);return;}throw new RuntimeException('Expected denial: '.$name);};
$pdo->exec("CREATE TABLE customer_address_maps(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,customer_id BIGINT UNSIGNED NOT NULL,title VARCHAR(180),rows_json MEDIUMTEXT,image_name VARCHAR(80),created_by BIGINT UNSIGNED,created_at DATETIME,tenant_id INT UNSIGNED NULL,INDEX customer_created(customer_id,created_at)) ENGINE=InnoDB");
$pdo->exec('CREATE TABLE offer_address_maps(offer_id INT,map_id INT,PRIMARY KEY(offer_id,map_id))');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'customers',1),($g,'customers',1);INSERT INTO tenant_role_permissions VALUES($w,1,'customers',2),($g,3,'customers',2);INSERT INTO tenant_action_policies VALUES($w,'customers',1),($g,'customers',1)");
foreach(TenantAddressMapActionCatalog::all()as$action=>$spec)$pdo->prepare("INSERT INTO tenant_role_action_permissions VALUES(?,1,'customers',?,1)")->execute([$w,$action]);
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';
$root='/private/tmp/weconnect-map-reader-'.bin2hex(random_bytes(6));mkdir($root.'/storage/customer_address_maps',0700,true);
$name=str_repeat('b',48).'.png';$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6ZocAAAAASUVORK5CYII=');file_put_contents($root.'/storage/customer_address_maps/'.$name,$png);
$rows=[['line'=>1,'label'=>'Synthetic site','street'=>'Test street','zip'=>'1010','city'=>'Wien','country_code'=>'AT','status'=>'located','message'=>'Found','lat'=>48.2,'lng'=>16.37]];
$wrapped=['version'=>2,'rows'=>$rows,'source'=>AddressMapSnapshotService::sourceTable($rows)];
$insert=$pdo->prepare("INSERT INTO customer_address_maps VALUES(?,?,?,?,?,999,'2026-10-19 09:00:00',?)");
foreach([[1,1,'Own legacy',$rows,$w],[2,1,'Foreign same customer',$wrapped,$g],[3,1,'Unassigned',$wrapped,null],[4,2,'Shared customer',$wrapped,$w],[5,1,'Own editable',$wrapped,$w]]as[$id,$customer,$title,$data,$tenant])$insert->execute([$id,$customer,$title,json_encode($data),$name,$tenant]);
$reader=new TenantAddressMapReader($pdo,$root);$access=new TenantAddressMapAccess($pdo);$storage=new AddressMapSnapshotService($root.'/storage/customer_address_maps');
$read=fn(int $id=1,int $actor=1,int $tenant=0)=>$reader->find($actor,$tenant?:$w,$id);
$withoutVersion=static function(array $map):array{unset($map['version'],$map['image_name']);return $map;};
try{
    $before=$pdo->query('SELECT * FROM customer_address_maps ORDER BY id')->fetchAll();
    $assert(count(TenantAddressMapActionCatalog::all())===4,'exactly four independent actions');
    $assert($access->resolve(1,$w,'action.address_map.use')->permissionGranted,'read data and use action permit tool');
    $assert($access->resolve(1,$w,'action.address_map.pdf')->permissionGranted,'PDF action independently permitted');
    foreach(['save','delete']as$action)$assert(!$access->resolve(1,$w,'action.address_map.'.$action)->permissionGranted,'read data cannot '.$action);
    $pdo->exec("UPDATE tenant_role_permissions SET access_level=3 WHERE tenant_id=$w AND role_id=1 AND scope_code='customers'");
    foreach(['save','delete']as$action)$assert($access->resolve(1,$w,'action.address_map.'.$action)->permissionGranted,'write data permits granted '.$action);
    foreach(['use','save','delete','pdf']as$action){$pdo->prepare("INSERT INTO tenant_user_action_overrides VALUES(1,?,'customers',?,0)")->execute([$w,'action.address_map.'.$action]);$assert(!$access->resolve(1,$w,'action.address_map.'.$action)->permissionGranted,'personal '.$action.' denial overrides role');$pdo->exec('DELETE FROM tenant_user_action_overrides');}
    $unknown=false;try{$access->resolve(1,$w,'action.address_map.any');}catch(InvalidArgumentException){$unknown=true;}$assert($unknown,'unknown actions rejected');
    $pdo->exec("ALTER TABLE customers ADD street VARCHAR(100),ADD zip VARCHAR(20),ADD city VARCHAR(100),ADD country_code CHAR(2)");
    $pdo->exec("UPDATE customers SET street='Synthetic street',zip='1010',city='Wien',country_code='AT' WHERE id=1");
    $pdo->exec("CREATE TABLE customer_addresses(id INT PRIMARY KEY,customer_id INT,address_type VARCHAR(30),label VARCHAR(100),street VARCHAR(100),zip VARCHAR(20),city VARCHAR(100),country_code CHAR(2),deleted_at DATETIME NULL,INDEX customer_idx(customer_id))");
    $pdo->exec("INSERT INTO customer_addresses VALUES(1,1,'delivery','Synthetic delivery','Test','80331','München','DE',NULL),(2,1,'other','Deleted','Test','1010','Wien','AT',NOW()),(3,2,'other','Other customer','Test','1010','Wien','AT',NULL)");
    $prepared=$reader->customerRows(1,$w,1);
    $assert($prepared===(new AddressMapService())->customer($pdo,1)&&count($prepared)===2,'customer preparation parity with main address, all types and deleted-address exclusion');
    $deny('preparation missing customer',fn()=>$reader->customerRows(1,$w,999));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'customers','action.address_map.use',0)");
    $deny('customer preparation enforces use right',fn()=>$reader->customerRows(1,$w,1));$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $maps=$reader->forCustomer(1,$w,1);$assert(array_column($maps,'id')===[5,1],'metadata list excludes foreign and unassigned maps and retains order');
    $assert(array_keys($maps[0])===['id','customer_id','title','created_at'],'list loads metadata only');
    foreach([1,5]as$id)$assert($withoutVersion($read($id))===$withoutVersion($storage->find($pdo,$id)),'exact legacy editable content parity '.$id);
    $assert($read(4)['customer_name']==='Foreign Test','shared customer identity is not incorrectly restricted by legacy tenant column');
    foreach([0,-1,2,3,999]as$id)$deny('map boundary '.$id,fn()=>$read($id));
    $deny('cross-tenant ID request',fn()=>$read(1,1,$g));
    $deny('member without role',fn()=>$read(1,2));
    $deny('missing customer',fn()=>$reader->forCustomer(1,$w,999));
    $assert($reader->forCustomer(1,$w,3)===[],'valid shared customer without maps returns empty list');
    $export=$reader->export(1,$w,1,'ignored',$rows,999);
    $assert($withoutVersion($export['map'])===$withoutVersion($storage->exportData($pdo,1,'ignored',[],999))&&$export['image']===$png,'stored export preserves owning map and exact bytes, ignoring stale client fields as before');
    $assert(!isset($export['map']['image_name'])&&!isset($read()['image_name']),'internal file name absent from read responses');
    $plain=$reader->export(1,$w,0,'New',$rows,2);$assert($plain['map']===$storage->exportData($pdo,0,'New',$rows,2)&&$plain['image']===null,'unsaved customer export parity without rendering');
    $plain=$reader->export(1,$w,0,'  ',$rows);$assert($plain['map']===$storage->exportData($pdo,0,'  ',$rows)&&$plain['image']===null,'customer-free list export retained');
    $deny('unsaved export invalid customer',fn()=>$reader->export(1,$w,0,'New',$rows,999));
    $deny('unsaved export empty rows',fn()=>$reader->export(1,$w,0,'New',[]));
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'customers','action.address_map.pdf',0)");$deny('PDF revoked even with tool access',fn()=>$reader->export(1,$w,1,'',[]));$assert($read()['id']===1,'PDF denial does not revoke independent tool read');$pdo->exec('DELETE FROM tenant_user_action_overrides');
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'customers',0)");$deny('customer data denial',$read);$pdo->exec('DELETE FROM tenant_user_permission_overrides');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny('locked ordinary account',$read);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,90)");
    $assert($read(1,3)['id']===1,'active global sysadmin without membership or grants');
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'disabled');INSERT INTO tenant_user_action_overrides VALUES(3,$w,'customers','action.address_map.use',0)");
    $assert($read(1,3)['id']===1,'sysadmin unaffected by personal denial and disabled membership');
    $deny('sysadmin still respects map tenant',fn()=>$read(2,3));
    $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked global sysadmin',fn()=>$read(1,3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
    foreach(['tenant_workspace_releases'=>['is_ready',''], 'tenant_permission_scopes'=>['is_enabled'," AND scope_code='customers'"], 'tenant_action_policies'=>['is_enabled'," AND scope_code='customers'"]]as$table=>[$column,$where]){
        $pdo->exec("UPDATE $table SET $column=0 WHERE tenant_id=$w$where");$deny('sysadmin obeys technical '.$table,fn()=>$read(1,3));$pdo->exec("UPDATE $table SET $column=1 WHERE tenant_id=$w$where");
    }
    $pdo->exec("UPDATE app_tenants SET access_enabled=0 WHERE id=$w");$deny('tenant disabled for global sysadmin',fn()=>$read(1,3));$pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE id=$w");
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('global role revoked',fn()=>$read(1,3));$pdo->exec('INSERT INTO user_roles VALUES(3,91)');$deny('superadmin gains no global bypass',fn()=>$read(1,3));
    $version=$read()['version'];$pdo->exec("UPDATE customer_address_maps SET title='Changed' WHERE id=1");$assert($read()['version']!==$version,'version changes without relying on timestamp');$pdo->exec("UPDATE customer_address_maps SET title='Own legacy' WHERE id=1");
    $pdo->exec("UPDATE customer_address_maps SET rows_json='broken' WHERE id=1");$deny('malformed JSON fails closed',$read);$assert(count($reader->forCustomer(1,$w,1))===2,'metadata listing does not decode unrelated content');$pdo->prepare('UPDATE customer_address_maps SET rows_json=? WHERE id=1')->execute([json_encode($rows)]);
    $pdo->exec("UPDATE customer_address_maps SET image_name='../outside.png' WHERE id=1");$deny('invalid stored image path',fn()=>$reader->export(1,$w,1,'',[]));$pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$name]);
    $path=$root.'/storage/customer_address_maps/'.$name;rename($path,$path.'.original');symlink($path.'.original',$path);$deny('symlink image rejected',fn()=>$reader->export(1,$w,1,'',[]));unlink($path);rename($path.'.original',$path);
    rename($path,$path.'.original');$deny('missing image rejected',fn()=>$reader->export(1,$w,1,'',[]));$assert($read()['id']===1,'editable table remains available without image as before');rename($path.'.original',$path);
    file_put_contents($path,'not a PNG');$deny('invalid image rejected',fn()=>$reader->export(1,$w,1,'',[]));file_put_contents($path,$png);
    $large=fopen($path,'wb');ftruncate($large,10*1024*1024+1);fclose($large);$deny('oversized image rejected before complete read',fn()=>$reader->export(1,$w,1,'',[]));file_put_contents($path,$png);
    $pdo->beginTransaction();$caught=false;try{$read();}catch(LogicException){$caught=true;}$assert($caught&&$pdo->inTransaction(),'caller transaction is not committed or rolled back');$pdo->rollBack();
    $pdo->beforeMap=static function()use($pdo,$assert):void{$failed=false;try{$pdo->exec("UPDATE customer_address_maps SET title='must not write' WHERE id=1");}catch(PDOException){$failed=true;}$assert($failed,'database enforces read-only transaction');};$read();
    $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $initial=$read();$pdo->beforeMap=static function()use($writer,$w):void{$writer->beginTransaction();$writer->exec("UPDATE customer_address_maps SET title='Concurrent' WHERE id=1;UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$writer->commit();};
    $assert($read()===$initial,'two connections retain coherent content and permission snapshot');$deny('next request sees committed membership revocation',$read);$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$assert($read()['title']==='Concurrent','next snapshot sees committed content');$pdo->exec("UPDATE customer_address_maps SET title='Own legacy' WHERE id=1");
    $pdo->exec('ALTER TABLE customer_address_maps CHANGE tenant_id saved_tenant_id INT UNSIGNED NULL');DatabaseSchema::forget($pdo);$deny('missing ownership schema fails closed',$read);$pdo->exec('ALTER TABLE customer_address_maps CHANGE saved_tenant_id tenant_id INT UNSIGNED NULL');DatabaseSchema::forget($pdo);
    $_ENV['APP_ENV']='production';$deny('production mode remains off',$read);$_ENV['APP_ENV']='local';$_ENV['TENANT_WORKSPACE_UI']='0';$deny('workspace mode off',$read);$_ENV['TENANT_WORKSPACE_UI']='1';
    $assert($pdo->query('SELECT * FROM customer_address_maps ORDER BY id')->fetchAll()===$before&&file_get_contents($path)===$png,'all original map records and image bytes retained');
    // Count actual server statements with real AuditedPDO, including cold schema checks.
    $audited=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $ar=new TenantAddressMapReader($audited,$root);$metrics=[];
    $measure=static function(callable $call)use($audited):array{DatabaseSchema::forget($audited);$q=(int)$audited->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];if(function_exists('memory_reset_peak_usage'))memory_reset_peak_usage();$mem=memory_get_usage();$time=hrtime(true);$data=$call();$ms=(hrtime(true)-$time)/1e6;$peak=memory_get_peak_usage()-$mem;$end=(int)$audited->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];return ['queries'=>$end-$q-1,'milliseconds'=>round($ms,3),'additional_peak_bytes'=>$peak,'rows'=>count($data),'data'=>$data];};
    foreach([2,100,1000]as$count){
        $pdo->exec('DELETE FROM customer_address_maps WHERE id>=1000');for($i=0;$i<$count-2;$i++)$insert->execute([1000+$i,1,'Synthetic metadata',json_encode($rows),$name,$w]);
        $b=$measure(fn()=>$storage->forCustomer($audited,1));$a=$measure(fn()=>$ar->forCustomer(1,$w,1));
        $allowed=array_values(array_filter($b['data'],static fn($row)=>!in_array($row['id'],[2,3],true)));$assert($a['data']===$allowed&&count($a['data'])===$count,'AuditedPDO complete metadata parity after tenant filtering: '.$count);
        unset($a['data'],$b['data']);$metrics[$count]=['before'=>$b,'after'=>$a];
    }
    $assert($metrics[2]['after']['queries']===$metrics[1000]['after']['queries'],'metadata query count independent of map count');
    $assert($withoutVersion($ar->find(1,$w,5))===$withoutVersion($storage->find($audited,5)),'AuditedPDO editable content parity');
    $assert($ar->export(1,$w,1,'',[])['image']===$png,'AuditedPDO exact image export');
    $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'customers','action.address_map.use',0)");$deny('AuditedPDO fresh action revocation',fn()=>$ar->find(1,$w,1));$pdo->exec('DELETE FROM tenant_user_action_overrides WHERE user_id=1');
    $plans=$pdo->query('EXPLAIN SELECT id,customer_id,title,created_at FROM customer_address_maps WHERE tenant_id='.$w.' AND customer_id=1 ORDER BY created_at DESC,id DESC')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['count'=>count($checks),'passed'=>$checks,'performance'=>$metrics,'synthetic_explain'=>$plans,'external_calls'=>0,'route_connected'=>false,'production_changes'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$_ENV=$oldEnv;foreach(glob($root.'/storage/customer_address_maps/*')?:[]as$file)unlink($file);rmdir($root.'/storage/customer_address_maps');rmdir($root.'/storage');rmdir($root);}
