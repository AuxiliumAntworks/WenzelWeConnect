<?php
declare(strict_types=1);
// Paket B-II-b Kundenansichten, Teilpaket 4 (decisions Z1/Z2, 26.11.2026). Runs inside the synthetic customer relation
// fixture ($pdo; tenants 1 = legacy owner, 2 = further tenant; user 1 member of both; relation (2,1) exists).
use App\Database\MigrationRunner;
use App\Services\SalesAssignmentRequestService;
use App\Tenancy\{TenantCustomerOfferContacts,TenantCustomerRelation};

$tables=array_flip($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
foreach(['tenant_permission_scopes'=>'tenant-permissions.sql','tenant_action_policies'=>'tenant-action-permissions.sql','tenant_operation_primary'=>'tenant-operation-settings.sql'] as $table=>$file){
    if(!isset($tables[$table]))foreach(MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
}
\App\Core\DatabaseSchema::forget($pdo);
$pdo->exec('INSERT IGNORE INTO tenant_operation_primary(id,tenant_id) VALUES(1,1)');
$pdo->exec("INSERT INTO users VALUES(3,'active')");
$pdo->exec("INSERT INTO user_tenant_memberships VALUES(3,1,'active')");
$pdo->exec("INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(2,'customers',1)");
$pdo->exec("INSERT INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(2,'customers',1)");
$pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(50,2,'sales_internal','Innendienst')");
$pdo->exec("INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(2,50,'customers',3)");
$pdo->exec("INSERT INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(2,50,'customers','action.customers.edit',1)");
$pdo->exec("INSERT INTO tenant_user_roles(user_id,tenant_id,role_id) VALUES(1,2,50)");
$relation=new TenantCustomerRelation($pdo);
$rowOf=static fn(int $tenant):array=>$relation->row($tenant,1)??[];
$expectFail=static function(callable $run,int $code,string $why):void{
    try{$run();}catch(Throwable $e){repairAssert((int)$e->getCode()===$code,$why.': '.get_class($e).' '.$e->getCode().' '.$e->getMessage());return;}
    throw new RuntimeException($why.': no error');
};

// Z1: direct responsibility save in the tenant path.
$contacts=new TenantCustomerOfferContacts($pdo);
$legacyBefore=[$rowOf(1),$pdo->query('SELECT default_sales_contact_id,default_processor_contact_id FROM customers WHERE id=1')->fetch()];
$pdo->exec("UPDATE customer_tenant_relations SET default_sales_contact_id=NULL WHERE tenant_id=2 AND customer_id=1");
$contacts->save(['actor'=>1,'tenant'=>2],1,['default_processor_contact_id'=>12,'default_sales_contact_id'=>12],false);
repairAssert((int)$rowOf(2)['default_processor_contact_id']===12 && (int)$rowOf(2)['default_sales_contact_id']===12,'Empty sales contact may be filled without assignment right');
repairAssert([$rowOf(1),$pdo->query('SELECT default_sales_contact_id,default_processor_contact_id FROM customers WHERE id=1')->fetch()]===$legacyBefore,'Legacy owner values or shared customer changed');
$contacts->save(['actor'=>1,'tenant'=>2],1,['default_processor_contact_id'=>0,'default_sales_contact_id'=>0],false);
repairAssert($rowOf(2)['default_processor_contact_id']===null && (int)$rowOf(2)['default_sales_contact_id']===12,'Without assignment right an existing sales contact must stay');
$contacts->save(['actor'=>1,'tenant'=>2],1,['default_processor_contact_id'=>12,'default_sales_contact_id'=>0],true);
repairAssert($rowOf(2)['default_sales_contact_id']===null,'Assignment right may remove the sales contact');
$expectFail(fn()=>$contacts->save(['actor'=>1,'tenant'=>2],1,['default_processor_contact_id'=>11],true),422,'Contact of another tenant');
$expectFail(fn()=>$contacts->save(['actor'=>1,'tenant'=>2],2,['default_processor_contact_id'=>12],true),404,'Customer without tenant relation');
$pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=0 WHERE tenant_id=2 AND role_id=50 AND action_code='action.customers.edit'");
$expectFail(fn()=>$contacts->save(['actor'=>1,'tenant'=>2],1,['default_processor_contact_id'=>0],true),403,'Missing tenant customer edit right');
$pdo->exec("UPDATE tenant_role_action_permissions SET is_allowed=1 WHERE tenant_id=2 AND role_id=50 AND action_code='action.customers.edit'");
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_audit WHERE tenant_id=2 AND customer_id=1')->fetchColumn()>=3,'Tenant responsibility changes audited');

// Z2: tenant-aware sales assignment requests (migration 558, create, visibility, decision).
\App\Services\SalesAssignmentRequestSchema::ensure($pdo);
$pdo->exec("INSERT INTO sales_assignment_requests(request_key,entity_type,entity_id,previous_sales_json,reason,status,requested_by,created_at) VALUES('legacyreq0000000000000000000001','customer',1,'[]','alt','pending',1,NOW())");
$migration=(string)file_get_contents(dirname(__DIR__,2).'/_database/migrations/559_sales_assignment_requests_tenant.sql');
foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
foreach(MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
\App\Core\DatabaseSchema::forget($pdo);
repairAssert((int)$pdo->query("SELECT tenant_id FROM sales_assignment_requests WHERE request_key='legacyreq0000000000000000000001'")->fetchColumn()===1,'Migration 558 assigns existing requests to the legacy owner (repeatable)');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_settings(id INT AUTO_INCREMENT PRIMARY KEY,setting_key VARCHAR(100) UNIQUE,setting_value TEXT,setting_type VARCHAR(20),label VARCHAR(190),is_active TINYINT DEFAULT 1,created_at DATETIME NULL,updated_at DATETIME NULL)');
$pdo->exec("INSERT INTO offer_settings(setting_key,setting_value,setting_type,label,is_active) VALUES('sales_assignment_access','{\"user_ids\":[1,3],\"recipient_id\":0}','json','',1)");
$pdo->exec("UPDATE customer_tenant_relations SET default_sales_contact_id=12 WHERE tenant_id=2 AND customer_id=1");
$expectFail(fn()=>SalesAssignmentRequestService::create($pdo,'customer',1,11,'Wechsel',1,null,2),0,'Requested contact of another tenant');
$request=SalesAssignmentRequestService::create($pdo,'customer',1,0,'Betreuung endet',1,null,2);
repairAssert((int)$request['tenant_id']===2 && json_decode((string)$request['previous_sales_json'],true)===[12],'Tenant request stores tenant and the tenant previous value');
$pdo->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS name VARCHAR(190) NULL');$pdo->exec('ALTER TABLE offers ADD COLUMN IF NOT EXISTS offer_number VARCHAR(50) NULL');\App\Core\DatabaseSchema::forget($pdo);
$ids=static fn(?int $actor):array=>array_map(static fn(array $r):int=>(int)$r['id'],SalesAssignmentRequestService::rows($pdo,$actor));
repairAssert(in_array((int)$request['id'],$ids(1),true) && !in_array((int)$request['id'],$ids(3),true) && count($ids(3))===1,'Reviewer sees only requests of accessible tenants');
$expectFail(fn()=>SalesAssignmentRequestService::decide($pdo,(int)$request['id'],true,'',3,true),0,'Reviewer without tenant access decides');
$legacySales=$pdo->query('SELECT default_sales_contact_id FROM customers WHERE id=1')->fetchColumn();
SalesAssignmentRequestService::decide($pdo,(int)$request['id'],true,'ok',1,true);
repairAssert($rowOf(2)['default_sales_contact_id']===null && $pdo->query('SELECT default_sales_contact_id FROM customers WHERE id=1')->fetchColumn()===$legacySales,'Approval wrote the tenant value only');
echo "Customer responsibility: tenant direct save (own contacts, assignment rule, right, relation, audit) and tenant sales assignment requests (migration 558, own options/values, reviewer visibility, tenant-only approval) passed.\n";
