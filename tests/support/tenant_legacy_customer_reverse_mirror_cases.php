<?php
declare(strict_types=1);
// Wenzel-Umschaltung Kunden (26.11.2026, Entscheidung B8): Mandantenwerte des Bestandsmandanten werden in derselben
// Transaktion nach `customers` übernommen; weitere Mandanten und Zahlungsfelder nie. Fixture: tenants 1 (legacy) and 2.
use App\Tenancy\TenantLegacyCustomerMirror;

$tables=array_flip($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
if(!isset($tables['tenant_operation_primary']))foreach(\App\Database\MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-operation-settings.sql')) as $sql)$pdo->exec($sql);
\App\Core\DatabaseSchema::forget($pdo);
$pdo->exec('INSERT IGNORE INTO tenant_operation_primary(id,tenant_id) VALUES(1,1)');
$pdo->exec('CREATE TABLE IF NOT EXISTS tenant_customer_payment_rollout(id TINYINT PRIMARY KEY,enabled TINYINT NOT NULL DEFAULT 0)');
$pdo->exec('INSERT INTO tenant_customer_payment_rollout VALUES(1,1) ON DUPLICATE KEY UPDATE enabled=1');
\App\Core\DatabaseSchema::forget($pdo);
repairAssert(TenantLegacyCustomerMirror::tenant($pdo)===1,'Legacy owner mirror not active in fixture');
TenantLegacyCustomerMirror::syncAll($pdo);
repairAssert(TenantLegacyCustomerMirror::pending($pdo,1)===0,'Forward mirror incomplete before test');
$customer=static fn():array=>$pdo->query('SELECT status,default_sales_contact_id,internal_note,payment_terms_days FROM customers WHERE id=1')->fetch(PDO::FETCH_ASSOC);
$before=$customer();

// Tenant path write of the legacy owner: relation changed, reverse copy inside the transaction.
$pdo->beginTransaction();
$pdo->exec("UPDATE customer_tenant_relations SET default_sales_contact_id=12,internal_note='NEU-WENZEL',status='inactive',payment_terms_days=99 WHERE tenant_id=1 AND customer_id=1");
TenantLegacyCustomerMirror::reverse($pdo,1,[1]);
$pdo->commit();
$after=$customer();
repairAssert((int)$after['default_sales_contact_id']===12 && $after['internal_note']==='NEU-WENZEL' && $after['status']==='inactive','Reverse mirror did not copy tenant values');
repairAssert((int)$after['payment_terms_days']===(int)$before['payment_terms_days'],'Payment field must not be reverse mirrored');
$pdo->exec('UPDATE customer_tenant_relations SET payment_terms_days='.(int)$before['payment_terms_days'].' WHERE tenant_id=1 AND customer_id=1');
repairAssert(TenantLegacyCustomerMirror::pending($pdo,1)===0,'Both stores must be equal after reverse mirror');

// A later legacy writer (forward sync) keeps the new values instead of restoring old ones.
$pdo->beginTransaction();TenantLegacyCustomerMirror::sync($pdo,[1]);$pdo->commit();
repairAssert($pdo->query('SELECT internal_note FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=1')->fetchColumn()==='NEU-WENZEL','Forward sync restored stale value');

// Further tenant: never written back to the shared customer row.
$pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,status,internal_note) VALUES(2,1,'active','GM-SECRET') ON DUPLICATE KEY UPDATE internal_note='GM-SECRET'");
$pdo->beginTransaction();TenantLegacyCustomerMirror::reverse($pdo,2,[1]);$pdo->commit();
repairAssert($customer()['internal_note']==='NEU-WENZEL','Further tenant value leaked into customers');

// Outside a transaction the reverse copy is refused (callers hold their write transaction).
try{TenantLegacyCustomerMirror::reverse($pdo,1,[1]);throw new RuntimeException('Reverse mirror outside transaction accepted');}catch(LogicException){}

// Writers of the tenant path call the reverse copy.
$root=dirname(__DIR__,2);
foreach(['app/Tenancy/TenantCustomerRelation.php','app/Tenancy/TenantCustomerOfferContacts.php'] as $file)repairAssert(str_contains((string)file_get_contents($root.'/'.$file),'TenantLegacyCustomerMirror::reverse('),'Writer without reverse mirror: '.$file);
echo "Legacy customer reverse mirror: tenant values copied in the write transaction, payment fields excluded, forward sync keeps new values, further tenants never written back, transaction required, writers wired.\n";
