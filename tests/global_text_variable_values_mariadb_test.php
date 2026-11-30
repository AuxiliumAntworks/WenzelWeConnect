<?php
declare(strict_types=1);
// GM-5 (29./30.11.2026, Migration 572): own text variables per tenant – legacy owner keeps today's values, base value empty,
// further tenants get {company.name} from their headquarters and {system.name}=WeConnect; reader: own before base; tenant PDF
// capture for every tenant. Isolated synthetic local MariaDB only.
require dirname(__DIR__).'/app/bootstrap.php';
function tvAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
tvAssert(trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$db = 'weconnect_text_vars_'.bin2hex(random_bytes(5)); $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$db.'`'); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (App\Database\MigrationRunner::splitStatements((string)file_get_contents(__DIR__.'/support/gm5_text_variables_schema.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec("SET SESSION sql_mode=''");
    $pdo->exec("INSERT INTO app_tenants(id,code,name) VALUES(1,'wenzel','Wenzel Logistics GmbH'),(2,'globalmind','Global Mind GmbH'),(3,'wecombi','WeCombi GmbH')");
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
    $pdo->exec("INSERT INTO tenant_company_contacts(tenant_id,central_json,branches_json) VALUES(1,'{\"company_name\":\"Wenzel Logistics GmbH\"}','[]'),(2,'{\"company_name\":\"Global Mind GmbH\"}','[]'),(3,'{\"company_name\":\"WeCombi Intermodal GmbH\"}','[]')");
    $pdo->exec("INSERT INTO global_text_variables(id,variable_key,label,variable_value,is_active,sort_order) VALUES(1,'company.name','Unternehmen','Wenzel Logistics',1,10),(2,'company.website','Website','https://wenzel.example.invalid',1,20),(3,'system.name','Systemname','Wenzel Kalkulation',1,30),(4,'old.key','Alt','alt',0,40)");
    (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
    $V = App\Services\GlobalTextVariableValues::class;
    // Before migration 572: previous behaviour (legacy owner only).
    tvAssert($V::forTenant($pdo, 1)['company.name'] === 'Wenzel Logistics' && $V::forTenant($pdo, 2) === [], 'Previous behaviour before migration');
    $migration = (string)file_get_contents(dirname(__DIR__).'/_database/migrations/572_global_text_variable_tenant_values.sql');
    foreach ([1, 2] as $_) foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    App\Core\DatabaseSchema::forget($pdo);
    $rows = $pdo->query('SELECT CONCAT(scope_id,":",variable_id) k, variable_value FROM global_text_variable_values ORDER BY scope_id, variable_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    tvAssert($rows === ['1:1'=>'Wenzel Logistics','1:2'=>'https://wenzel.example.invalid','1:3'=>'Wenzel Kalkulation','1:4'=>'alt','2:1'=>'Global Mind GmbH','2:3'=>'WeConnect','3:1'=>'WeCombi Intermodal GmbH','3:3'=>'WeConnect'], 'Migration 572 start values (repeatable): '.json_encode($rows));
    tvAssert($V::forTenant($pdo, 1) === ['company.name'=>'Wenzel Logistics','company.website'=>'https://wenzel.example.invalid','system.name'=>'Wenzel Kalkulation'], 'Legacy owner unchanged');
    tvAssert($V::forTenant($pdo, 2) === ['company.name'=>'Global Mind GmbH','company.website'=>'','system.name'=>'WeConnect'], 'Further tenant own values, empty base');
    // Base value applies where no own value exists; an empty own value falls back to the base value.
    $V::save($pdo, 2, 0, 'https://base.example.invalid', 7);
    $V::save($pdo, 3, 3, '', 7);
    tvAssert($V::forTenant($pdo, 3)['company.website'] === 'https://base.example.invalid' && $V::forTenant($pdo, 3)['system.name'] === '', 'Base fallback for missing own value');
    tvAssert($V::forTenant($pdo, 1)['company.website'] === 'https://wenzel.example.invalid', 'Own value wins over base');
    $V::save($pdo, 1, 0, 'Basisfirma', 7);
    tvAssert($V::forTenant($pdo, 3)['company.name'] === 'WeCombi Intermodal GmbH', 'Own company name wins over base');
    // Tenant PDF capture for every tenant.
    $pdo->beginTransaction();
    $gm = (new App\Tenancy\TenantOfferPdfGlobalVariables())->capture($pdo, 2);
    $pdo->commit();
    tvAssert($gm['tenant_id'] === 2 && $gm['values']['company.name'] === 'Global Mind GmbH' && App\Tenancy\TenantOfferPdfGlobalVariables::values(['tenant_id'=>2,'global_text_variables'=>$gm]) === $gm['values'], 'PDF capture for a further tenant');
    echo "global_text_variable_values_mariadb_test: OK\n";
} finally { $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`'); }
