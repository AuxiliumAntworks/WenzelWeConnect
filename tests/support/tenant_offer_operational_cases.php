<?php
declare(strict_types=1);

use App\Services\OfferExternalOrderService as LegacyOrders;
use App\Services\OfferOperationalDataService as LegacySingle;
use App\Tenancy\TenantOfferOperationalData;

$pdo->exec('ALTER TABLE offers ADD shippingnet_order_number VARCHAR(100) NULL');
$pdo->exec('CREATE TABLE change_logs(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT,event_type VARCHAR(120),entity_type VARCHAR(120),entity_id VARCHAR(190),table_name VARCHAR(120),record_id VARCHAR(190),changed_fields LONGTEXT,created_at DATETIME) ENGINE=InnoDB');
$pdo->exec("UPDATE offers SET shippingnet_order_number='SN-ALT',status='accepted' WHERE id IN (1,2)");
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try {
 $service=new TenantOfferOperationalData($pdo);
 $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.operational_data.edit',1)");
 $single=$service->update(1,$w,1,['shippingnet_order_number'=>'  SN-NEU  ']);
 $oldSingle=(new LegacySingle())->updateShippingnetOrderNumber($pdo,2,'  SN-NEU  ');
 repairAssert($single===$oldSingle && $pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=1')->fetchColumn()==='SN-NEU','Old single-field form result changed');
 $pdo->exec("UPDATE offers SET shippingnet_order_number='SN-ALT' WHERE id IN (1,2)");
 $pdo->exec('TRUNCATE TABLE change_logs');
 $pdo->exec('ALTER TABLE offers ADD external_order_numbers_json LONGTEXT NULL');
 $add=static fn(string $system,string $number,int $id=1,int $actor=1,?int $tenant=null)=>$service->update($actor,$tenant??$w,$id,['order_action'=>'add','order_system'=>$system,'order_number'=>$number]);
 $remove=static fn(string $key,int $id=1,int $actor=1,?int $tenant=null)=>$service->update($actor,$tenant??$w,$id,['order_action'=>'remove','order_key'=>$key]);
 $state=static fn()=>serialize([$pdo->query('SELECT id,shippingnet_order_number,external_order_numbers_json,status,updated_at FROM offers ORDER BY id')->fetchAll(),$pdo->query('SELECT * FROM change_logs ORDER BY id')->fetchAll()]);
 $reject=static function(callable $call,string $type=DomainException::class)use($state):void{$before=$state();try{$call();throw new LogicException('Expected denial');}catch(Throwable $error){repairAssert($error instanceof $type,'Unexpected operational denial '.get_class($error).': '.$error->getMessage());}repairAssert($before===$state(),'Denied operational action changed data or audit');};

 $one=$add('translogica','TL-123');
 $old=(new LegacyOrders())->update($pdo,2,['order_action'=>'add','order_system'=>'translogica','order_number'=>'TL-123']);
 repairAssert($one===$old,'Add result differs from delivered service');
 repairAssert($pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=1')->fetchColumn()==='SN-ALT','Legacy Shipping.net mirror lost');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='accepted','Accepted offer was blocked or status changed');
 $add('shippingnet','SN-NEU');(new LegacyOrders())->update($pdo,2,['order_action'=>'add','order_system'=>'shippingnet','order_number'=>'SN-NEU']);
 $remove(LegacyOrders::key(['system'=>'shippingnet','number'=>'SN-ALT']));
 (new LegacyOrders())->update($pdo,2,['order_action'=>'remove','order_key'=>LegacyOrders::key(['system'=>'shippingnet','number'=>'SN-ALT'])]);
 foreach([1,2] as $id){$row=$pdo->query('SELECT * FROM offers WHERE id='.$id)->fetch();repairAssert(LegacyOrders::rows($row)===[['system'=>'translogica','number'=>'TL-123'],['system'=>'shippingnet','number'=>'SN-NEU']] && $row['shippingnet_order_number']==='SN-NEU','Final list or first Shipping.net mirror changed');}
 $before=$pdo->query('SELECT external_order_numbers_json FROM offers WHERE id=1')->fetchColumn();
 $add('shippingnet','SN-NEU');$remove(str_repeat('a',64));
 repairAssert($pdo->query('SELECT external_order_numbers_json FROM offers WHERE id=1')->fetchColumn()===$before,'Duplicate or missing-key remove changed list');
 $events=$pdo->query("SELECT user_id,event_type,entity_type,entity_id,table_name,record_id,changed_fields FROM change_logs ORDER BY id")->fetchAll();
 repairAssert(count($events)===5 && $events[0]['event_type']==='offer.operational_data.updated' && $events[0]['entity_id']==='1' && (int)$events[0]['user_id']===1 && json_decode($events[0]['changed_fields'],true)===['external_order_numbers'] && json_decode($events[3]['changed_fields'],true)===[],'Compact change events or no-op event changed');
 $reject(fn()=>$service->update(1,$w,1,['shippingnet_order_number'=>'STALE']),InvalidArgumentException::class);
 $reject(fn()=>$add('unknown','X'),InvalidArgumentException::class);
 $reject(fn()=>$add('shippingnet',str_repeat('X',101)),InvalidArgumentException::class);
 $reject(fn()=>$add('shippingnet',"X\nY"),InvalidArgumentException::class);
 $reject(fn()=>$remove('bad'),InvalidArgumentException::class);
 foreach([3,4,5,6] as $id)$reject(fn()=>$add('shippingnet','DENIED',$id));
 $reject(fn()=>$add('shippingnet','DENIED',1,1,$g));
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.operational_data.edit',0)");$reject(fn()=>$add('shippingnet','DENIED'));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.edit',0)");$add('shippingnet','OWN-ACTION');$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$add('shippingnet','DENIED'));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");$reject(fn()=>$add('shippingnet','DENIED'));$pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$add('shippingnet','DENIED'));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$add('shippingnet','DENIED'));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("CREATE TRIGGER operational_audit_failure BEFORE INSERT ON change_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 $reject(fn()=>$add('shippingnet','ROLLBACK'),PDOException::class);$pdo->exec('DROP TRIGGER operational_audit_failure');
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 $add('shippingnet','SYS',3,3,$w);repairAssert($pdo->query('SELECT shippingnet_order_number FROM offers WHERE id=3')->fetchColumn()==='SYS','Sysadmin without membership denied');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$add('shippingnet','DENIED',3,3,$w));$pdo->exec('DELETE FROM roles WHERE id=90');
 repairAssert(!$pdo->inTransaction(),'Operational service left transaction open');
 echo "Offer operational data: delivered add/remove parity, accepted-offer rule, legacy mirror, no-op, tenant/object/live rights, Sysadmin and audit rollback passed.\n";
} finally {
 foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
 $pdo->exec('DROP TABLE change_logs');
 $pdo->exec('ALTER TABLE offers DROP COLUMN shippingnet_order_number, DROP COLUMN external_order_numbers_json');
 $pdo->exec("UPDATE offers SET status='draft' WHERE id IN (1,2)");
}
