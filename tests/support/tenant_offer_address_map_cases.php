<?php
declare(strict_types=1);
$checks=[];$assert=static function(bool $ok,string $name)use(&$checks):void{repairAssert($ok,$name);$checks[]=$name;};
$deny=static function(string $name,callable $call)use($assert,$pdo):void{try{$call();}catch(DomainException){$assert(!$pdo->inTransaction(),$name);return;}throw new RuntimeException('Expected denial: '.$name);};
$pdo->exec('CREATE TABLE customer_address_maps(id INT PRIMARY KEY,tenant_id INT UNSIGNED NULL,customer_id INT UNSIGNED,title VARCHAR(180),rows_json LONGTEXT,image_name VARCHAR(80),created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE offer_address_maps(offer_id INT UNSIGNED,map_id INT,created_by INT,created_at DATETIME,PRIMARY KEY(offer_id,map_id)) ENGINE=InnoDB');
$pdo->exec('CREATE TABLE audit_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(100),entity_type VARCHAR(100),entity_id VARCHAR(100),ip_address VARCHAR(45),user_agent VARCHAR(500),new_data LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec('ALTER TABLE offers ADD deleted_at DATETIME NULL,ADD sent_edit_unlocked_at DATETIME NULL');
$pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'customers',1);INSERT INTO tenant_role_permissions VALUES($w,1,'customers',2)");
$root='/private/tmp/weconnect-offer-map-synthetic-'.bin2hex(random_bytes(6));mkdir($root.'/storage/customer_address_maps',0700,true);
$projectRoot=$root;$root.='/storage/customer_address_maps';
$name=str_repeat('a',48).'.png';file_put_contents($root.'/'.$name,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a5nUAAAAASUVORK5CYII='));
$insert=$pdo->prepare("INSERT INTO customer_address_maps VALUES(?,?,?,?,?,?, '2026-10-19 09:00:00')");
foreach([[1,$w,1,'Own map'],[2,$g,1,'Same customer foreign tenant'],[3,null,1,'Unassigned map'],[4,$w,2,'Different customer'],[5,$w,1,'Missing image']]as$row)$insert->execute([...$row,'[]',$row[0]===5?str_repeat('b',48).'.png':$name]);
$oldEnv=$_ENV;$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';
$storage=new App\Services\AddressMapSnapshotService($root);$service=new App\Tenancy\TenantOfferAddressMaps($pdo,$storage,new App\Tenancy\TenantAddressMapFiles($projectRoot));
$call=static fn(bool $remove=false,int $map=1,int $actor=1,int $offer=1,?int $tenant=null)=>$service->assign($actor,$tenant??$w,$offer,$map,$remove,'192.0.2.1','Synthetic test');
$state=static fn()=>[$pdo->query('SELECT * FROM offer_address_maps ORDER BY offer_id,map_id')->fetchAll(),$pdo->query('SELECT id,updated_at FROM offers ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll()];
$baseline=static function(bool $remove)use($storage,$pdo):array{$storage->assign($pdo,1,1,1,$remove);return [$pdo->query('SELECT * FROM offer_address_maps ORDER BY offer_id,map_id')->fetchAll(),$pdo->query('SELECT id,updated_at FROM offers ORDER BY id')->fetchAll()];};
try {
 $pdo->exec('SET timestamp=1792404000');
 $mapsBefore=$pdo->query('SELECT * FROM customer_address_maps ORDER BY id')->fetchAll();$imageBefore=hash_file('sha256',$root.'/'.$name);
 $expected=$baseline(false);$pdo->exec('DELETE FROM offer_address_maps;UPDATE offers SET updated_at=NULL');$call();
 $assert(array_slice($state(),0,2)===$expected,'assign matches production rows timestamp actor and ordering');
 $audit=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();$assert($audit['event_type']==='offer.address_map.added'&&(int)$audit['user_id']===1&&json_decode($audit['new_data'],true)===['map_id'=>1,'tenant_id'=>$w],'actual actor tenant map audited atomically');
 $expected=$baseline(true);$storage->assign($pdo,1,1,1);$call(true);$assert(array_slice($state(),0,2)===$expected,'remove matches production and retains map');
 $assert($pdo->query('SELECT * FROM customer_address_maps ORDER BY id')->fetchAll()===$mapsBefore&&hash_file('sha256',$root.'/'.$name)===$imageBefore,'map metadata image bytes and identity unchanged');
 $call();$before=$state();foreach([2,3,4]as$map)$deny('map tenant/customer boundary '.$map,fn()=>$call(false,$map));$assert($state()===$before,'denied maps do not change assignment offer or audit');
 $before=$state();$failed=false;try{$call(false,5);}catch(RuntimeException|DomainException){$failed=true;}$assert($failed&&$state()===$before&&!$pdo->inTransaction(),'missing image rolls back replacement and timestamp');
 $pdo->exec("CREATE TRIGGER map_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic audit failure'");
 $before=$state();$failed=false;try{$call(true);}catch(PDOException){$failed=true;}$assert($failed&&$state()===$before&&!$pdo->inTransaction(),'audit failure rolls back removal and timestamp');$pdo->exec('DROP TRIGGER map_audit_failure');
 foreach([0,3,4,5,6]as$offer)$deny('offer boundary '.$offer,fn()=>$call(false,1,1,$offer));
 $deny('wrong workspace tenant',fn()=>$call(false,1,1,1,$g));
 $pdo->exec("UPDATE offers SET status='review',approval_status='requested' WHERE id=1");$call();$assert(true,'review and existing approval status do not acquire extra workflow lock');
 foreach(['sent','accepted','cancelled']as$status){$pdo->exec("UPDATE offers SET status='$status' WHERE id=1");$deny('existing status lock '.$status,$call);}
 $pdo->exec("UPDATE offers SET status='draft',sent_at='2026-10-19 09:00:00' WHERE id=1");$deny('existing sent lock',$call);
 $pdo->exec("UPDATE offers SET sent_edit_unlocked_at='2026-10-19 10:00:00' WHERE id=1");$call();$assert(true,'existing sent edit unlock preserved');
 $pdo->exec("UPDATE offers SET sent_at=NULL,sent_edit_unlocked_at=NULL,approval_status=NULL,deleted_at=NOW() WHERE id=1");$deny('deleted offer',$call);$pdo->exec('UPDATE offers SET deleted_at=NULL WHERE id=1');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.edit',0)");$deny('edit revoked',$call);$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'customers',0)");$deny('customer read revoked',$call);$pdo->exec('DELETE FROM tenant_user_permission_overrides');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny('account locked',$call);$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");$call(false,1,3);$assert((int)$pdo->query('SELECT user_id FROM audit_logs ORDER BY id DESC LIMIT 1')->fetchColumn()===3,'sysadmin without membership or grants audited as actor');
 $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'disabled');INSERT INTO tenant_user_action_overrides VALUES(3,$w,'offers','action.offers.edit',0)");$call(false,1,3);$assert(true,'personal denial does not restrict active global sysadmin');$pdo->exec('DELETE FROM tenant_user_action_overrides WHERE user_id=3;DELETE FROM user_tenant_memberships WHERE user_id=3');
 $pdo->exec("UPDATE users SET status='locked' WHERE id=3");$deny('locked global sysadmin',fn()=>$call(false,1,3));$pdo->exec("UPDATE users SET status='active' WHERE id=3");
 $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=$w AND scope_code='customers'");$deny('global sysadmin cannot bypass disabled customer scope',fn()=>$call(false,1,3));$pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=$w AND scope_code='customers'");
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$deny('sysadmin role revoked',fn()=>$call(false,1,3));
 $pdo->exec("UPDATE tenant_workspace_releases SET is_ready=0 WHERE tenant_id=$w");$deny('technical workspace disabled',$call);$pdo->exec("UPDATE tenant_workspace_releases SET is_ready=1 WHERE tenant_id=$w");
 $pdo->beginTransaction();$caught=false;try{$call();}catch(LogicException){$caught=true;}$assert($caught&&$pdo->inTransaction(),'caller transaction retained');$pdo->rollBack();
 // Removing a historically selected same-tenant map remains possible after a customer change.
 $pdo->exec("INSERT INTO offer_address_maps VALUES(1,4,1,NOW())");$call(true,4);$assert((int)$pdo->query('SELECT COUNT(*) FROM offer_address_maps WHERE map_id=4')->fetchColumn()===0,'historic different-customer map can still be removed');
 $writer=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$writer->exec('SET innodb_lock_wait_timeout=1');
 $pdo->beforeMap=static function()use($writer):void{$writer->exec('UPDATE customer_address_maps SET tenant_id=NULL WHERE id=1');};
 $before=$state();$deny('concurrent map ownership change before map lock',$call);$assert($state()===$before,'concurrent foreign map produces no mutation');$pdo->prepare('UPDATE customer_address_maps SET tenant_id=? WHERE id=1')->execute([$w]);
 $blocked=false;$pdo->beforeMap=static function()use($writer,$w,&$blocked):void{try{$writer->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");}catch(PDOException $e){if(($e->errorInfo[1]??0)!==1205)throw $e;$blocked=true;}};
 $call();$assert($blocked,'concurrent membership revocation waits for complete atomic assignment');$writer->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$deny('following request sees committed membership revocation',$call);$writer->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");

 $files=new App\Tenancy\TenantAddressMapFiles($projectRoot);$new=$files->create($w,(string)file_get_contents($root.'/'.$name));
 try{
  $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$new['image_name']]);
  $call();$assert((int)$pdo->query('SELECT COUNT(*) FROM offer_address_maps WHERE offer_id=1 AND map_id=1')->fetchColumn()===1,'new tenant image can be assigned');
  rename($new['path'],$new['path'].'.hold');symlink($root.'/'.$name,$new['path']);
  $before=$state();$deny('symlinked tenant image cannot be assigned',$call);$assert($state()===$before,'symlink denial does not mutate offer or audit');
  unlink($new['path']);rename($new['path'].'.hold',$new['path']);
  $pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute(['tenants/'.$g.'/'.basename($new['image_name'])]);
  $before=$state();$deny('foreign image directory despite own map row',$call);$assert($state()===$before,'foreign image rejection retains previous assignment and audit');
  $call(true);$assert((int)$pdo->query('SELECT COUNT(*) FROM offer_address_maps WHERE offer_id=1 AND map_id=1')->fetchColumn()===0,'remove remains possible with invalid or missing image');
 }finally{$pdo->prepare('UPDATE customer_address_maps SET image_name=? WHERE id=1')->execute([$name]);$files->removeOwned($new);rmdir($root.'/tenants/'.$w);rmdir($root.'/tenants');}

 $baselinePath=getenv('WECONNECT_MAP_ASSIGNMENT_BASELINE');
 if(is_string($baselinePath)&&str_starts_with($baselinePath,'/private/tmp/weconnect-address-map-pdf-')&&is_file($baselinePath))require $baselinePath;
 $baselineService=class_exists(App\Tenancy\BaselineTenantOfferAddressMaps::class)?new App\Tenancy\BaselineTenantOfferAddressMaps($pdo,$storage):null;
 $performance=[];$originalPng=(string)file_get_contents($root.'/'.$name);
 foreach([strlen($originalPng),2*1024*1024] as $bytes){
  file_put_contents($root.'/'.$name,str_pad($originalPng,$bytes,"x"));
  foreach($baselineService?['baseline','current']:['current'] as $variant){
   $pdo->record=true;$pdo->queries=0;memory_reset_peak_usage();$startMemory=memory_get_usage();$start=hrtime(true);
   if($variant==='baseline')$baselineService->assign(1,$w,1,1,false,'192.0.2.1','Synthetic test');else $call();
   $pdo->record=false;$performance[]=['variant'=>$variant,'image_bytes'=>$bytes,'queries'=>$pdo->queries,'milliseconds'=>round((hrtime(true)-$start)/1e6,3),'peak_additional_bytes'=>memory_get_peak_usage()-$startMemory];
  }
 }
 file_put_contents($root.'/'.$name,$originalPng);
 $_ENV['APP_ENV']='production';$deny('production gate unchanged',$call);
 echo json_encode(['count'=>count($checks),'passed'=>$checks,'server_assignment_parity'=>true,'transport_calls'=>0,'performance'=>$performance],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
} finally {if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('SET timestamp=0');$_ENV=$oldEnv;unlink($root.'/'.$name);rmdir($root);rmdir($projectRoot.'/storage');rmdir($projectRoot);}
