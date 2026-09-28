<?php
declare(strict_types=1);
// This guarded installer permits only the isolated socket-only synthetic database.
ob_start();require dirname(__DIR__,2).'/tools/local-test/prepare-tenant-foundation.php';ob_end_clean();
$action=$argv[1]??'';$key=$argv[2]??'';
if(!preg_match('/^[a-f0-9]{32}$/D',$key))throw new RuntimeException('Synthetic key required');
$marker='/private/tmp/weconnect-web-'.posix_geteuid().'/tender-actors-'.$key.'.json';
if($action==='setup'){
 if(file_exists($marker))throw new RuntimeException('Fixture already exists');
 $pdo->beginTransaction();
 try{
  $pdo->prepare("INSERT INTO roles(name,code,description,is_system,created_at,updated_at) VALUES(?,?,?,0,NOW(),NOW())")->execute(['Synthetic tender actors','test-tender-'.$key,'Isolated test only']);$role=(int)$pdo->lastInsertId();
  $createdPermissions=[];
  foreach(['tenders.view','tenders.edit'] as $code){
   $s=$pdo->prepare('SELECT id FROM permissions WHERE code=?');$s->execute([$code]);
   if(!$s->fetchColumn()){$pdo->prepare("INSERT INTO permissions(code,name,category,created_at,updated_at) VALUES(?,?,'Ausschreibungen',NOW(),NOW())")->execute([$code,$code]);$createdPermissions[]=(int)$pdo->lastInsertId();}
  }
  $pdo->prepare("INSERT INTO role_permissions(role_id,permission_id) SELECT ?,id FROM permissions WHERE code IN ('tenders.view','tenders.edit')")->execute([$role]);
  $actors=[];
  foreach(['creator','recipient','blocked'] as $kind){
   $username='tender-'.$kind.'-'.$key;$password=bin2hex(random_bytes(16));$name='Synthetic '.$kind.' '.substr($key,0,8);
   $pdo->prepare("INSERT INTO users(username,email,name,password_hash,status,two_factor_enabled,force_password_change,force_two_factor_setup,device_pairing_required,created_at,updated_at) VALUES(?,?,?,?,'active',0,0,0,0,NOW(),NOW())")->execute([$username,$username.'@example.invalid',$name,password_hash($password,PASSWORD_DEFAULT)]);$id=(int)$pdo->lastInsertId();
   $pdo->prepare('INSERT INTO user_roles(user_id,role_id) VALUES(?,?)')->execute([$id,$role]);
   $pdo->prepare("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(?,1,'active')")->execute([$id]);
   foreach(['tenders','tenders.documents','tenders.approval','tenders.submission','tenders.result','tenders.submission.correction','tenders.result.correction','tenders.archive','tenders.delivery','tenders.delivery.reconcile','tenders.public_link'] as $scope)$pdo->prepare('INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,1,?,?)')->execute([$id,$scope,$kind==='blocked'?0:3]);
   $actors[$kind]=compact('id','username','password','name');
  }
  $data=['role'=>$role,'actors'=>$actors,'created_permissions'=>$createdPermissions];
  if(file_put_contents($marker,json_encode($data,JSON_THROW_ON_ERROR))===false)throw new RuntimeException('Fixture marker failed');chmod($marker,0600);
  $pdo->commit();echo json_encode($actors,JSON_THROW_ON_ERROR);
 }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();if(is_file($marker))unlink($marker);throw $error;}
}elseif(is_file($marker)){
 $data=json_decode(file_get_contents($marker),true,512,JSON_THROW_ON_ERROR);
 if(in_array($action,['revoke','restore'],true)){
  $pdo->prepare("UPDATE tenant_user_permission_overrides SET access_level=? WHERE user_id=? AND tenant_id=1 AND scope_code='tenders'")->execute([$action==='revoke'?0:3,$data['actors']['recipient']['id']]);
 }elseif(in_array($action,['approval-revoke','approval-restore','approval-reader'],true)){
  $id=$data['actors']['recipient']['id'];
  if($action==='approval-reader')$pdo->prepare("UPDATE tenant_user_permission_overrides SET access_level=2 WHERE user_id=? AND tenant_id=1 AND scope_code IN ('tenders','tenders.documents')")->execute([$id]);
  else $pdo->prepare("UPDATE tenant_user_permission_overrides SET access_level=? WHERE user_id=? AND tenant_id=1 AND scope_code='tenders.approval'")->execute([$action==='approval-revoke'?0:3,$id]);
 }elseif($action==='release'){
  foreach($data['actors'] as $actor)$pdo->prepare('DELETE FROM tenant_user_permission_overrides WHERE user_id=? AND tenant_id=1')->execute([$actor['id']]);
 }elseif($action==='cleanup'){
  $pdo->beginTransaction();
  foreach($data['actors'] as $actor){
   $s=$pdo->prepare('SELECT username FROM users WHERE id=?');$s->execute([$actor['id']]);if($s->fetchColumn()!==$actor['username'])throw new RuntimeException('Fixture identity mismatch');
   foreach(['tenant_user_permission_overrides','user_tenant_memberships','user_roles','user_preferences','audit_logs'] as $table)$pdo->prepare('DELETE FROM '.$table.' WHERE user_id=?')->execute([$actor['id']]);
   $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$actor['id']]);
  }
  $pdo->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$data['role']]);$pdo->prepare('DELETE FROM roles WHERE id=?')->execute([$data['role']]);
  foreach($data['created_permissions']??[] as $permission)$pdo->prepare('DELETE FROM permissions WHERE id=? AND NOT EXISTS(SELECT 1 FROM role_permissions WHERE permission_id=permissions.id)')->execute([$permission]);
  $pdo->commit();unlink($marker);
 }else throw new RuntimeException('Unknown action');
}else throw new RuntimeException('Fixture marker missing');
