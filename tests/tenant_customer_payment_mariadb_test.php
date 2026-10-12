<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
use App\Tenancy\{TenantCustomerPaymentTerms as Store,CustomerPaymentAuthority as Authority,CustomerPaymentRollout as Rollout,CustomerPaymentRequest as Request,PermissionFormContext};
function payAssert(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function payReject(callable $call,int $code=0):void{try{$call();}catch(RuntimeException $e){if($code)payAssert($e->getCode()===$code,'Unexpected code: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection');}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-contacts-20261007';
payAssert(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic marker required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
payAssert(realpath($server['d'])===realpath($runtime.'/data')&&(int)$server['n']===1&&$server['e']==='OFF','Isolated server required');
$db='weconnect_payment_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$preview=in_array('--preview',$argv,true);
try{
 $pdo->exec('USE `'.$db.'`');
 foreach([
 'CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20))',
 'CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(80))',
 'CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id))',
 'CREATE TABLE permissions(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80))',
 'CREATE TABLE role_permissions(role_id INT UNSIGNED,permission_id INT UNSIGNED,PRIMARY KEY(role_id,permission_id))',
 'CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(80),name VARCHAR(180),access_enabled TINYINT)',
 'CREATE TABLE user_tenant_memberships(user_id INT UNSIGNED,tenant_id INT UNSIGNED,status VARCHAR(20),PRIMARY KEY(user_id,tenant_id))',
 'CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(200),payment_terms_days INT NULL,invoice_cycle VARCHAR(120))',
 'CREATE TABLE customer_payment_discount_tiers(id INT UNSIGNED PRIMARY KEY,customer_id INT UNSIGNED,sort_order SMALLINT,days INT,discount_percent DECIMAL(5,2))',
 'CREATE TABLE tenant_customer_defaults(tenant_id INT UNSIGNED PRIMARY KEY,payment_terms_days INT,invoice_cycle_days INT,revision INT,use_base TINYINT DEFAULT 0)',
 'CREATE TABLE customer_default_base(id INT PRIMARY KEY,payment_terms_days INT,invoice_cycle_days INT,revision INT)'
 ] as $sql)$pdo->exec($sql.' ENGINE=InnoDB');
 $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active'),(5,'active')");
 $pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'editor','Editor'),(3,'superadmin','Superadmin'),(4,'viewer','Viewer')");
 $pdo->exec('INSERT INTO user_roles VALUES(1,1),(2,2),(3,1),(4,3),(5,4)');
 $pdo->exec("INSERT INTO permissions VALUES(1,'customers.edit'),(2,'customers.view')");$pdo->exec('INSERT INTO role_permissions VALUES(2,1),(2,2),(4,2)');
 $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel',1),(2,'globalmind','Global Mind mit langem Mandantennamen',1),(3,'wecombi','WeCombi',0)");
 $pdo->exec("INSERT INTO user_tenant_memberships VALUES(2,1,'active'),(4,1,'active'),(5,1,'active')");
 $pdo->exec("INSERT INTO customers VALUES(42,'Synthetischer Zahlungstest',30,'14'),(43,'Leere Konditionen',NULL,NULL)");
 $pdo->exec('INSERT INTO customer_payment_discount_tiers VALUES(1,42,10,10,2),(2,42,20,20,1)');
 $pdo->exec('INSERT INTO customer_default_base VALUES(1,30,30,1)');
 $pdo->exec('INSERT INTO tenant_customer_defaults VALUES(1,30,30,1,0),(2,60,90,1,0)');
 $store=new Store($pdo);payAssert(!$store->enabled(),'Uninstalled inactive');
 $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/396_tenant_customer_payment_terms.sql');
 foreach([1,2] as $_)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
 payAssert(!$store->enabled(),'Schema alone does not activate');
 $legacy=$pdo->query('SELECT * FROM customers ORDER BY id')->fetchAll();$legacyTiers=$pdo->query('SELECT * FROM customer_payment_discount_tiers ORDER BY id')->fetchAll();
 $rollout=new Rollout($pdo);payReject(fn()=>$rollout->adopt(2),403);payReject(fn()=>$rollout->adopt(3),403);
 payAssert($rollout->adopt(1)['adopted']===2,'Wenzel adoption');$rollout->adopt(1);
 payAssert($store->read(1,42)['payment_terms_days']===30&&count($store->read(1,42)['tiers'])===2,'Adopted values');
 payAssert(!$store->read(2,42)['exists'],'No automatic other-tenant copy');
 $pdo->exec('UPDATE customer_tenant_relations SET payment_terms_days=99 WHERE tenant_id=1 AND customer_id=42');
 payReject(fn()=>$rollout->adopt(1));
 $pdo->exec('UPDATE customer_tenant_relations SET payment_terms_days=30 WHERE tenant_id=1 AND customer_id=42');
 $pdo->exec('UPDATE customers SET payment_terms_days=35 WHERE id=42');
 $pdo->exec("INSERT INTO customers VALUES(44,'Concurrent creation',0,'nach Vereinbarung')");
 $bulk=$pdo->prepare("INSERT INTO customers VALUES(?,'Synthetic load test',30,'14')");
 for($i=100;$i<815;$i++)$bulk->execute([$i]);
 $adoptStart=microtime(true);
 payAssert($rollout->adopt(1,true)['adopted']===718&&$store->enabled(),'Activation refreshes intervening values and creations');
 $adoptSeconds=microtime(true)-$adoptStart;
 $second=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $store->locked(function()use($second):void{$q=$second->prepare('SELECT GET_LOCK(?,0)');$q->execute([Store::LOCK]);payAssert((int)$q->fetchColumn()===0,'Second connection cannot cross activation/form lock');});
 unset($second);
 payAssert($store->read(1,42)['payment_terms_days']===35&&$store->read(1,44)['payment_terms_days']===0,'Latest values adopted including zero');
 $authority=new Authority($pdo);payAssert(count($authority->contexts(1,true))===3,'Sysadmin all tenants incl disabled, no membership');
 payAssert(count($authority->contexts(2,true))===1,'Editor membership');
 payReject(fn()=>$authority->require(2,2,true),403);payReject(fn()=>$authority->require(4,2,true),403);payReject(fn()=>$authority->require(3,1,true),403);payReject(fn()=>$authority->require(5,1,true),403);$authority->require(5,1);
 $session=[];$request=new Request($pdo);
 $ctx=$request->resolve(1,42,['payment_tenant'=>2],[],$session,'GET',true);
 $profiles=$request->profiles($ctx,42,$session['customer_payment_form_key']);$post=$profiles[2]['fields'];
 $context=$request->resolve(1,42,['payment_tenant'=>1],$post,$session,'POST',true);
 payAssert($context['tenant']===2,'Signed tenant wins over URL; no cross-tenant post');
 payReject(fn()=>$request->resolve(1,43,[],$post,$session,'POST',true),409);
 $forged=$post;$forged['payment_signature']='wrong';payReject(fn()=>$request->resolve(1,42,[],$forged,$session,'POST',true),409);
 payReject(fn()=>$request->resolve(2,42,[],$post,$session,'POST',true),409);
 $write=function(array $c,int $id,?int $net,string $cycle,array $tiers=[])use($store,$pdo):void{$pdo->beginTransaction();try{$store->save($c,$id,$net,$cycle,$tiers);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();throw $e;}};
 $expiredFields=PermissionFormContext::sign(['type'=>'customer_payment','actor'=>1,'tenant'=>2,'customer'=>42,'expected'=>Store::version($store->read(2,42)),'expires'=>time()-1],$session['customer_payment_form_key']);
 $expiredContext=$request->resolve(1,42,[],['payment_context'=>$expiredFields['context'],'payment_signature'=>$expiredFields['signature']],$session,'POST',true);
 payAssert(!empty($expiredContext['expired']),'Expired genuine input can reach recovery');payReject(fn()=>$write($expiredContext,42,90,'90'),409);
 $write($context,42,60,'90',[['days'=>14,'discount_percent'=>3]]);
 payAssert($store->read(1,42)['payment_terms_days']===35&&$store->read(2,42)['payment_terms_days']===60,'Same customer independent tenant terms');
 payReject(fn()=>$write($context,42,90,'100'),409);payAssert($store->read(2,42)['payment_terms_days']===60,'Stale post no overwrite');
 $legacyContext=$request->resolve(1,42,[],[],$session,'POST',true);payAssert($legacyContext['tenant']===1&&$legacyContext['legacy'],'Old forms Wenzel only');
 payReject(fn()=>$request->resolve(1,42,['payment_tenant'=>2],[],$session,'POST',true),409);
 $write($legacyContext,42,40,'21');payReject(fn()=>$write($legacyContext,42,50,'30'),409);
 $fresh=fn(int $tenant,int $id,int $actor=1):array=>['actor'=>$actor,'tenant'=>$tenant,'expected'=>Store::version($store->read($tenant,$id))];
 $normal=$fresh(1,43,2);$pdo->exec('DELETE FROM role_permissions WHERE role_id=2 AND permission_id=1');payReject(fn()=>$write($normal,43,20,'20'),403);$pdo->exec('INSERT INTO role_permissions VALUES(2,1)');
 $admin=$fresh(3,43);$pdo->exec('DELETE FROM user_roles WHERE user_id=1');payReject(fn()=>$write($admin,43,20,'20'),403);$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
 $write($admin,43,null,'',[['days'=>10,'discount_percent'=>2]]);payAssert($store->read(3,43)['payment_terms_days']===null,'Discount-only preserves null net');
 $pdo->exec("UPDATE customer_tenant_relations SET internal_note='Other private data' WHERE tenant_id=2 AND customer_id=42");
 $write($fresh(2,42),42,0,'nach Vereinbarung');
 payAssert($pdo->query('SELECT internal_note FROM customer_tenant_relations WHERE tenant_id=2 AND customer_id=42')->fetchColumn()==='Other private data','Payment save preserves other private fields');
 $before=$store->read(2,42);$audit=(int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_audit')->fetchColumn();
 payReject(fn()=>$write($fresh(2,42),42,30,'14',[['days'=>40,'discount_percent'=>2]]));
 payAssert($store->read(2,42)===$before&&(int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_audit')->fetchColumn()===$audit,'Invalid tiers rollback');
 $pdo->exec("CREATE TRIGGER fail_payment_audit BEFORE INSERT ON customer_tenant_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
 payReject(fn()=>$write($fresh(2,42),42,30,'14'));$pdo->exec('DROP TRIGGER fail_payment_audit');
 payAssert($store->read(2,42)===$before,'Audit failure rolls back values and tiers');
 payAssert($rollout->adopt(1,true)['unchanged'],'Repeated activation never reimports stale legacy values');
 payAssert($pdo->query('SELECT * FROM customer_payment_discount_tiers ORDER BY id')->fetchAll()===$legacyTiers,'Legacy tiers unchanged');
 payAssert((int)$pdo->query('SELECT payment_terms_days FROM customers WHERE id=42')->fetchColumn()===35,'Global customer column not updated by tenant writes');
 payAssert((int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_audit')->fetchColumn()===4,'One audit per successful payment write');
 // Restore predictable synthetic preview profiles, through the same guarded writer.
 $write($fresh(1,42),42,30,'14',[['days'=>10,'discount_percent'=>2],['days'=>20,'discount_percent'=>1]]);
 $write($fresh(2,42),42,60,'90',[['days'=>14,'discount_percent'=>3]]);
 echo "718-profile atomic adoption: ".round($adoptSeconds,3)." seconds locally.\n";
 echo "PASS payment tenancy: repeatable additive adoption, concurrent legacy changes, isolation, live authority, signed/old/stale forms, null/zero/free-text, atomic audit and preservation.\n";
 if($preview)echo 'PREVIEW_DATABASE='.$db."\n";
}finally{if(!$preview)$pdo->exec('DROP DATABASE `'.$db.'`');}
