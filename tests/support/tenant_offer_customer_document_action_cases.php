<?php
declare(strict_types=1);
use App\Tenancy\{AccessLevel,OfferActionCatalog,OfferActionPermissionResolver,OfferObjectPermission,OfferRoleDraftCatalog,TenantOfferCustomerDocumentActionCatalog,TenantOfferCustomerDocumentPeople};
$results=[];
foreach(['action.offers.documents.unknown','action.customers.documents.edit'] as $bad){try{OfferActionCatalog::requiredLevel($bad);throw new LogicException('Unknown document right accepted');}catch(InvalidArgumentException){}}$results[]='unknown document rights rejected';
$resolver=new OfferActionPermissionResolver($pdo);$object=new OfferObjectPermission($pdo);
$grant=$pdo->prepare("INSERT INTO tenant_user_action_overrides VALUES(?,?,'offers',?,1)");
foreach(TenantOfferCustomerDocumentActionCatalog::LABELS as $key=>$label) {
    $code='action.offers.'.$key;
    repairAssert(OfferActionCatalog::requiredLevel($code)===AccessLevel::Write,'Document write level');
    repairAssert(!$resolver->resolve(1,$w,$code)->permissionGranted,'Existing role implicitly granted '.$code);
    $grant->execute([1,$w,$code]);repairAssert($resolver->resolve(1,$w,$code)->permissionGranted&&$object->permits(1,$w,1,$code),'Explicit document grant missing');
    repairAssert(!$object->permits(1,$w,3,$code)&&!$object->permits(1,$g,4,$code),'Document grant crossed object/tenant');
    $pdo->exec('DELETE FROM tenant_user_action_overrides');$results[]='independent grant and object scope: '.$key;
}
repairAssert(count(OfferActionCatalog::LABELS)===39,'Existing role catalogue changed');
foreach(OfferRoleDraftCatalog::ROLES as $role=>$name)repairAssert(array_intersect_key(OfferRoleDraftCatalog::proposed($role),TenantOfferCustomerDocumentActionCatalog::LABELS)===[],'Document action default added');$results[]='existing 39-action standards unchanged';
$grant->execute([1,$w,'action.offers.documents.edit']);$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'offers',2)");repairAssert(!$resolver->resolve(1,$w,'action.offers.documents.edit')->permissionGranted,'Read level allowed document edit');$pdo->exec('DELETE FROM tenant_user_permission_overrides;DELETE FROM tenant_user_action_overrides');$results[]='write data level required';
$pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.documents.edit',1);INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.edit',0)");repairAssert(!$resolver->resolve(1,$w,'action.offers.documents.edit')->permissionGranted,'Personal denial ignored');$pdo->exec('DELETE FROM tenant_user_action_overrides');$results[]='personal denial';
$pdo->exec("INSERT INTO roles VALUES(90,'sysadmin','Sysadmin'),(91,'superadmin','Superadmin');INSERT INTO user_roles VALUES(3,90)");
foreach(TenantOfferCustomerDocumentActionCatalog::LABELS as $key=>$label)repairAssert($resolver->resolve(3,$w,'action.offers.'.$key)->permissionGranted,'Sysadmin denied '.$key);$results[]='Sysadmin all document rights without membership';
$pdo->exec("UPDATE users SET status='locked' WHERE id=3");repairAssert(!$resolver->resolve(3,$w,'action.offers.documents.edit')->permissionGranted,'Locked Sysadmin allowed');$pdo->exec("UPDATE users SET status='active' WHERE id=3;UPDATE user_roles SET role_id=91 WHERE user_id=3");repairAssert(!$resolver->resolve(3,$w,'action.offers.documents.edit')->permissionGranted,'Superadmin inherited Sysadmin rights');$pdo->exec('UPDATE user_roles SET role_id=90 WHERE user_id=3');$results[]='Sysadmin account/role revocation';
repairAssert(TenantOfferCustomerDocumentActionCatalog::forFormAction('release_and_send')===['documents.release','documents.send.external'],'Combined release/send not separate');$results[]='combined release and send requires two rights';
foreach(['documents.view','documents.download','documents.remove'] as $key)repairAssert(isset(OfferActionCatalog::LABELS[$key])&&!isset(TenantOfferCustomerDocumentActionCatalog::LABELS[$key]),'Existing document read/remove right duplicated');$results[]='existing document rights retained';
$people=new TenantOfferCustomerDocumentPeople($pdo);
$selection=static function(int $actor=1,int $tenant=0,int $offer=1,int $doc=21)use($pdo,$people,$w,$state):array {
    $before=$state();$pdo->statements=[];$pdo->record=true;
    try{return $people->data($actor,$tenant?:$w,$offer,$doc);}
    finally{$pdo->record=false;foreach($pdo->statements as $sql)repairAssert((bool)preg_match('/\A\s*(SELECT|SHOW|SET TRANSACTION)\b/i',$sql),'Selection mutation');repairAssert(!$pdo->inTransaction()&&$state()===$before,'Selection changed data/transaction');}
};
$ids=static fn(array $users):array=>array_map('intval',array_column($users,'id'));
repairAssert($ids($selection())===[3,1],'Expected entitled user and unassigned Sysadmin only');$results[]='entitled users and global Sysadmin included';
$pdo->exec("UPDATE users SET status='active' WHERE id=2");repairAssert(!in_array(2,$ids($selection()),true),'Membership alone made recipient eligible');$results[]='membership alone insufficient';
$pdo->exec("INSERT INTO tenant_user_roles VALUES(2,$w,1)");repairAssert(!in_array(2,$ids($selection()),true),'Role alone bypassed own-object filter');$results[]='same role without offer scope excluded';
$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,1,2)");repairAssert(in_array(2,$ids($selection()),true),'Assigned visible recipient missing');$results[]='assigned offer recipient included';
// Structured names and original email/name fields remain the existing selection contract.
$pdo->exec("ALTER TABLE users ADD first_name VARCHAR(100),ADD last_name VARCHAR(100);UPDATE users SET first_name='Test',last_name='Person' WHERE id=2");
$rows=$selection();$row=array_values(array_filter($rows,static fn($x)=>(int)$x['id']===2))[0];repairAssert($row['first_name']==='Test'&&$row['last_name']==='Person'&&isset($row['name'],$row['email']),'Recipient metadata changed');$results[]='structured name and email preserved';
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.view',0)");repairAssert(!in_array(2,$ids($selection()),true),'Revoked offer view remained selectable');$pdo->exec('DELETE FROM tenant_user_action_overrides');$results[]='recipient view revocation';
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2");repairAssert(!in_array(2,$ids($selection()),true),'Revoked membership remained selectable');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2;UPDATE users SET status='locked' WHERE id=2");repairAssert(!in_array(2,$ids($selection()),true),'Locked recipient remained selectable');$pdo->exec("UPDATE users SET status='active' WHERE id=2");$results[]='recipient membership/account revocation';
$pdo->exec('DELETE FROM user_roles WHERE user_id=3');repairAssert(!in_array(3,$ids($selection()),true),'Revoked Sysadmin remained selectable');$pdo->exec('INSERT INTO user_roles VALUES(3,90)');$results[]='recipient Sysadmin revocation';
foreach([[1,$w,1,23],[1,$w,3,21],[1,$g,1,21]] as [$a,$t,$o,$d]){try{$selection($a,$t,$o,$d);throw new LogicException('Invalid document selection accepted');}catch(DomainException){}}$results[]='selection document/offer/tenant boundaries';
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.documents.view',0)");try{$selection();throw new LogicException('Actor without document access got users');}catch(DomainException){}$pdo->exec('DELETE FROM tenant_user_action_overrides');$results[]='caller document rights required';
$_ENV['TENANT_OFFER_READS']='0';try{$selection();throw new LogicException('Disabled mode accepted');}catch(DomainException){}$_ENV['TENANT_OFFER_READS']='1';$results[]='selection rollout gate';
// Historical approvals remain in the separate snapshot regardless of current selection eligibility.
$pdo->exec("UPDATE users SET status='locked' WHERE id=2");$detail=$read();repairAssert((int)$detail['approvals'][0]['approver_user_id']===2&&!in_array(2,$ids($selection()),true),'History filtered with new choices');$results[]='historical approver retained separately';
echo json_encode(['passed'=>$results,'count'=>count($results),'no_automatic_grants'=>true,'read_only_selection'=>true,'admin_and_writer_integration'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
