<?php
declare(strict_types=1);
$root='placeholder';
if(!defined('STDERR'))define('STDERR',fopen('php://stderr','w'));
try{
require $root.'/app/bootstrap.php';App\Core\Env::load($root.'/.env');$pdo=App\Core\Database::pdo();$pdo->exec('SET SESSION max_statement_time=5');
$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
$actor=$pdo->query("SELECT id FROM users WHERE name='WeConnect Admin' AND status='active'")->fetchAll(PDO::FETCH_COLUMN);if(count($actor)!==1||!App\Auth\SysadminAccess::allows($pdo,(int)$actor[0]))throw new RuntimeException('Actor unavailable');
$tenant=(int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel' AND access_enabled=1")->fetchColumn();if($tenant<1)throw new RuntimeException('Tenant unavailable');
$scopes=$pdo->query("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=$tenant AND scope_code IN('customers','documents','offers') ORDER BY scope_code")->fetchAll(PDO::FETCH_ASSOC);if(count($scopes)!==3)throw new RuntimeException('Scope record missing');
$modeBefore=App\Tenancy\TenantCustomerDocumentMode::selected();
// Projection only: SELECT expressions assume the three existing scopes and offers policy enabled.
// No live resolver, setting, environment or database row is altered.
$base=App\Tenancy\OfferActionPermissionResolver::DECISION_SQL;
foreach(['AND s.is_enabled=1','AND policy.is_enabled=1'] as $gate){if(substr_count($base,$gate)!==1)throw new RuntimeException('Projection source changed');$base=str_replace($gate,'',$base);}
$cache=[];$queries=0;
$scope=function(int $user,string $code,int $minimum)use($pdo,$tenant,&$cache,&$queries):bool{$key="scope:$user:$code:$minimum";if(array_key_exists($key,$cache))return $cache[$key];$f=App\Tenancy\TenantScopeReadFilter::forUser($user,$tenant,$code,'',$minimum);if(substr_count($f['where'],'AND s.is_enabled=1')!==1)throw new RuntimeException('Scope projection source changed');$q=$pdo->prepare('SELECT '.str_replace('AND s.is_enabled=1','',$f['where']));$q->execute($f['params']);$queries++;return $cache[$key]=(bool)$q->fetchColumn();};
$action=function(int $user,string $code,int $offer=0)use($pdo,$tenant,$base,&$cache,&$queries):bool{$key="action:$user:$code:$offer";if(array_key_exists($key,$cache))return $cache[$key];$full='action.offers.'.$code;$level=App\Tenancy\OfferActionCatalog::requiredLevel($full)->value;$sql=$base;$params=['role_action'=>$full,'user_action'=>$full,'user_id'=>$user,'tenant_id'=>$tenant,'required_level'=>$level];
if(!$offer)$sql=str_replace(['dp.scope_code=s.scope_code','du.scope_code=s.scope_code'],["dp.scope_code='documents'","du.scope_code='documents'"],$sql);
$permission='SELECT 1 AS permitted FROM ('.$sql.') permission_rows HAVING COALESCE(MAX(data_override),MAX(data_level),0)>=:required_level AND COALESCE(MAX(action_override),MAX(action_allowed),0)=1';
if($offer){$sql='SELECT o.id FROM offers o JOIN customers c ON c.id=o.customer_id JOIN ('.$permission.') permission ON permission.permitted=1 WHERE o.id=:offer AND o.tenant_id=:object_tenant AND '.App\Tenancy\OfferObjectScope::SQL;
$params+=['offer'=>$offer,'object_tenant'=>$tenant,'scope_user'=>$user,'scope_level'=>$level];if($code!=='view')$sql.=' AND o.hidden_at IS NULL';
}else $sql=$permission;
$q=$pdo->prepare($sql);$q->execute($params);$queries++;return $cache[$key]=(bool)$q->fetchColumn();};
$documents=$pdo->query("SELECT id,customer_id,COALESCE(offer_id,0) offer_id FROM customer_documents WHERE tenant_id=$tenant ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$users=$pdo->query('SELECT id,status,'.App\Auth\SysadminAccess::USER_SQL.' AS is_sysadmin FROM users u ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$rows=[];$recipientCounts=[];
foreach($users as $user){$uid=(int)$user['id'];$counts=['view'=>0,'download'=>0,'edit'=>0,'reconcile'=>0,'bound_view'=>0,'unbound_view'=>0];$allowed=[];
foreach($documents as $d){$id=(int)$d['id'];$offer=(int)$d['offer_id'];$customer=$scope($uid,'customers',2);$view=$customer&&($offer?($action($uid,'view',$offer)&&$action($uid,'documents.view',$offer)):$scope($uid,'documents',2));
$recipient=$offer?$action($uid,'view',$offer):$view;$recipientCounts[$id]=($recipientCounts[$id]??0)+(int)$recipient;
if(!$view)continue;$counts['view']++;$counts[$offer?'bound_view':'unbound_view']++;$allowed[]=$id;
foreach(['download'=>'documents.download','edit'=>'documents.edit','reconcile'=>'documents.delivery.reconcile'] as $key=>$code){$counts[$key]+=(int)(($key==='download'?(($offer||$scope($uid,'documents',2))&&$action($uid,$code,$offer)):($scope($uid,'documents',3)&&$action($uid,$code,0))));}}
$roles=$pdo->prepare('SELECT r.code FROM tenant_user_roles ur JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id WHERE ur.tenant_id=? AND ur.user_id=? ORDER BY r.code');$roles->execute([$tenant,$uid]);
$rows[]=['user_id'=>$uid,'status'=>$user['status'],'active_global_sysadmin'=>(bool)$user['is_sysadmin'],'tenant_role_codes'=>$roles->fetchAll(PDO::FETCH_COLUMN),'projected_document_counts'=>$counts,'projected_view_document_ids'=>$allowed];}
$modeAfter=App\Tenancy\TenantCustomerDocumentMode::selected();$pdo->rollBack();
echo json_encode(['ok'=>true,'read_only'=>true,'projection_only'=>true,'approved_document_write_with_offer_read'=>true,'checked_at_utc'=>gmdate('c'),'assumption'=>'Existing customers/documents/offers scopes and offers policy enabled in SELECT projection only; no database changes','tenant_id'=>$tenant,'document_count'=>count($documents),'user_count'=>count($users),'query_count'=>$queries,'actual_scopes'=>$scopes,'actual_document_mode_before'=>$modeBefore,'actual_document_mode_after'=>$modeAfter,'users'=>$rows,'projected_recipient_counts_by_document'=>$recipientCounts,'limits'=>['Does not activate or prove actual HTTP access','Workflow states, PDF integrity, sender availability and sending are not exercised']],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){if(isset($pdo)&&$pdo->inTransaction())$pdo->rollBack();echo json_encode(['ok'=>false,'read_only'=>true,'error_type'=>get_class($e),'error_file'=>basename($e->getFile()),'error_line'=>$e->getLine()]);exit(1);}
