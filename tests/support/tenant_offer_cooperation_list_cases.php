<?php
declare(strict_types=1);

use App\Services\CooperationAgreementService as LegacyCooperations;
use App\Tenancy\TenantOfferCooperationList;

$schema=App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/183_cooperation_agreements.sql'));
$pdo->exec($schema[0]);
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES ($w,1,'offers','action.offers.cooperation.open',1),($w,1,'offers','action.offers.cooperation.delete',1)");
$insert=$pdo->prepare('INSERT INTO cooperation_agreements(agreement_number,offer_id,original_offer_number,customer_signatory_name,wenzel_signatory_name,created_at,updated_at) VALUES(?,?,?,"Customer","Internal",NOW(),NOW())');
foreach([[1,'KV-OWN-1'],[2,'KV-OWN-2'],[3,'KV-OTHER'],[4,'KV-FOREIGN'],[6,'KV-HIDDEN']] as [$offer,$number])$insert->execute([$number,$offer,'ORIGINAL-'.$offer]);
for($id=11;$id<=38;$id++){
 $pdo->prepare('INSERT INTO offers(id,customer_id,offer_number,title,status,tenant_id,offer_company_id) VALUES(?,1,?,?,"draft",?,1)')->execute([$id,'LIST-'.$id,'List offer '.$id,$w]);
 $pdo->prepare('INSERT INTO tenant_offer_creators(tenant_id,offer_id,user_id) VALUES(?,?,1)')->execute([$w,$id]);
 $insert->execute(['KV-LIST-'.$id,$id,'LIST-'.$id]);
}
$oldEnv=[];
foreach(['APP_ENV'=>'local','TENANT_OFFER_READS'=>'1','TENANT_WORKSPACE_UI'=>'1'] as $key=>$value){$oldEnv[$key]=$_ENV[$key]??null;$_ENV[$key]=$value;}
try {
 $service=new TenantOfferCooperationList($pdo);
 $state=static fn()=>serialize([$pdo->query('SELECT id,agreement_number,offer_id FROM cooperation_agreements ORDER BY id')->fetchAll(),$pdo->query('SELECT id,tenant_id,hidden_at FROM offers ORDER BY id')->fetchAll()]);
 $reject=static function(callable $call)use($state):void{$before=$state();try{$call();throw new LogicException('Expected denial');}catch(Throwable $error){repairAssert($error instanceof DomainException,'Unexpected list denial '.get_class($error).': '.$error->getMessage());}repairAssert($before===$state(),'Denied list mutated data');};
 $before=$state();
 $first=$service->data(1,$w,['per_page'=>'25','page'=>'1']);
 repairAssert($first['total']===30 && count($first['agreements'])===25 && $first['pagination']['pages']===2,'Tenant list count or first page changed');
 repairAssert($first['q']==='' && $first['pagination']['page']===1 && $first['pagination']['per_page']===25,'Existing pagination contract changed');
 $second=$service->data(1,$w,['per_page'=>'25','page'=>'2']);
 repairAssert(count($second['agreements'])===5 && $second['total']===30,'Second page changed');
 $all=array_merge($first['agreements'],$second['agreements']);
 $legacy=array_values(array_filter(LegacyCooperations::forPage($pdo,'',100,0),static fn(array $row):bool=>in_array((int)$row['offer_id'],[1,2,...range(11,38)],true)));
 foreach($all as &$row)unset($row['can_delete']);unset($row);
 repairAssert($all===$legacy,'Visible row fields/order differ from delivered overview');
 repairAssert($state()===$before,'List read changed agreement or offer data');
 $search=$service->data(1,$w,['q'=>' KV-LIST-28 ','per_page'=>'25']);
 repairAssert($search['q']==='KV-LIST-28' && $search['total']===1 && $search['agreements'][0]['agreement_number']==='KV-LIST-28','Existing search fields changed');
 $broad=$service->data(1,$w,['per_page'=>'50']);repairAssert($broad['total']===30 && count($broad['agreements'])===30,'Page length changed');
 repairAssert($first['agreements'][0]['can_delete']===true,'Granted delete action hidden');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.cooperation.delete',0)");
 $readOnly=$service->data(1,$w,['per_page'=>'50']);
 repairAssert(count($readOnly['agreements'])===30 && !array_filter($readOnly['agreements'],static fn(array $row):bool=>$row['can_delete']),'Per-row delete denial leaked into view');
 $pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.cooperation.open',0)");$reject(fn()=>$service->data(1,$w,[]));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.view',0)");$reject(fn()=>$service->data(1,$w,[]));$pdo->exec('DELETE FROM tenant_user_action_overrides');
 $pdo->exec("DELETE FROM tenant_user_roles WHERE user_id=1 AND tenant_id=$w AND role_id=1");$reject(fn()=>$service->data(1,$w,[]));$pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1)");
 $pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$reject(fn()=>$service->data(1,$w,[]));$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
 $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$reject(fn()=>$service->data(1,$w,[]));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
 $pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin');INSERT INTO user_roles VALUES(3,90)");
 $sys=$service->data(3,$w,['per_page'=>'50']);
 repairAssert($sys['total']===31 && count($sys['agreements'])===31 && in_array('KV-OTHER',array_column($sys['agreements'],'agreement_number'),true),'Sysadmin without membership lacked Wenzel rows');
 $foreign=$service->data(3,$g,[]);
 repairAssert($foreign['total']===1 && $foreign['agreements'][0]['agreement_number']==='KV-FOREIGN','Sysadmin foreign tenant list wrong');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=3');$reject(fn()=>$service->data(3,$w,[]));$pdo->exec('DELETE FROM roles WHERE id=90');
 repairAssert(!$pdo->inTransaction(),'Cooperation list left transaction open');
 echo "Offer cooperation list: delivered search/order/pagination, hidden/foreign/object filters, per-row delete right, Sysadmin and read-only snapshot passed.\n";
} finally {
 foreach($oldEnv as $key=>$value){if($value===null)unset($_ENV[$key]);else $_ENV[$key]=$value;}
 $pdo->exec('DROP TABLE cooperation_agreements');
 $pdo->exec('DELETE FROM tenant_offer_creators WHERE offer_id BETWEEN 11 AND 38');
 $pdo->exec('DELETE FROM offers WHERE id BETWEEN 11 AND 38');
}
