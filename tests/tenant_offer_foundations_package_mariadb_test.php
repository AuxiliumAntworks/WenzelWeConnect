<?php
declare(strict_types=1);

// Disposable synthetic schema only; no application bootstrap or environment credentials.
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferResources.php';
require_once dirname(__DIR__).'/app/Tenancy/TenantOfferRolloutCheck.php';

use App\Database\MigrationRunner;
use App\Tenancy\TenantOfferResources;
use App\Tenancy\TenantOfferRolloutCheck;

function foundationAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

/** Stable structural signature that ignores generated constraint/index names. */
function foundationSchemaSignature(PDO $pdo, string $table): string
{
    $stmt = $pdo->prepare("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,IFNULL(COLUMN_DEFAULT,'<NULL>') COLUMN_DEFAULT,EXTRA,IFNULL(CHARACTER_SET_NAME,'') CHARACTER_SET_NAME,IFNULL(COLLATION_NAME,'') COLLATION_NAME,IFNULL(GENERATION_EXPRESSION,'') GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION");
    $stmt->execute([$table]); $columns = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT NON_UNIQUE,INDEX_TYPE,GROUP_CONCAT(CONCAT(IFNULL(COLUMN_NAME,''),':',IFNULL(SUB_PART,''),':',IFNULL(COLLATION,'')) ORDER BY SEQ_IN_INDEX SEPARATOR ',') columns_spec FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE,INDEX_TYPE ORDER BY NON_UNIQUE,INDEX_TYPE,columns_spec");
    $stmt->execute([$table]); $indexes = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT k.REFERENCED_TABLE_NAME,GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') local_columns,GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') referenced_columns,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL GROUP BY k.CONSTRAINT_NAME,k.REFERENCED_TABLE_NAME,r.UPDATE_RULE,r.DELETE_RULE ORDER BY k.REFERENCED_TABLE_NAME,local_columns,referenced_columns");
    $stmt->execute([$table]); $foreignKeys = $stmt->fetchAll();
    return hash('sha256', json_encode([$columns,$indexes,$foreignKeys], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
}

$root = dirname(__DIR__);
$package = $root.'/_database/staged/tenant-offer-foundations';
$manifest = json_decode((string)file_get_contents($package.'/sources.json'), true, 512, JSON_THROW_ON_ERROR);
$expectedSignatures = json_decode((string)file_get_contents($package.'/schema-signatures.json'), true, 512, JSON_THROW_ON_ERROR)['tables'];
$baselineSignatures = json_decode((string)file_get_contents($package.'/schema-signatures-pre-366.json'), true, 512, JSON_THROW_ON_ERROR)['tables'];
foreach ($manifest['required_schema_migrations'] as $file => $source) {
    foundationAssert(hash_file('sha256', $root.'/'.$file) === $source['sha256'], 'Required schema migration checksum mismatch: '.$file);
}
foundationAssert(hash_file('sha256', $package.'/'.$manifest['package']['file']) === $manifest['package']['sha256'], 'Package checksum mismatch');
foreach ($manifest['sources'] as $file => $source) {
    foundationAssert(hash_file('sha256', $root.'/'.$file) === $source['sha256'], 'Source changed; review staged schema: '.$file);
}
foreach ($manifest['production_differences'] as $file => $source) {
    foundationAssert(hash_file('sha256', $package.'/'.$file) === $source['sha256'], 'Production difference changed; review and retest: '.$file);
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
foundationAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership mismatch');
foundationAssert(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$user = posix_getpwuid($uid)['name'];
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', $user, '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT VERSION() version, @@datadir datadir, @@skip_networking socket_only, @@event_scheduler events')->fetch();
foundationAssert(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Server is not the isolated local instance');
foundationAssert(str_starts_with($server['version'], '10.11.'), 'Expected MariaDB 10.11');
$database = 'weconnect_offer_foundations_test_'.bin2hex(random_bytes(6));
$combined = sys_get_temp_dir().'/weconnect-offer-packages-'.bin2hex(random_bytes(6));
mkdir($combined, 0700);
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO users VALUES(1),(2)');
    foreach (['tenant-foundation.sql','tenant-permissions.sql','tenant-action-permissions.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $tenants = $pdo->query('SELECT code,id FROM app_tenants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $w = (int)$tenants['wenzel']; $g = (int)$tenants['globalmind'];
    $pdo->exec("INSERT INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(1,$w,'active'),(2,$g,'active')");
    $pdo->exec("CREATE TABLE offers(id INT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL,status VARCHAR(30),approval_status VARCHAR(30),UNIQUE(tenant_id,id)) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO offers VALUES(1,$w,'sent','approved'),(2,$g,'draft','not_requested')");
    $pdo->exec('CREATE TABLE wenzel_contacts(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO wenzel_contacts VALUES(11),(12)');
    $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO customers VALUES(1,'Shared company')");
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES($w,'offers',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_roles(id,tenant_id,code,name) VALUES(1,$w,'sales_external','External'),(2,$g,'reader','Reader')");
    $pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'offers',2),($g,2,'offers',1)");
    $pdo->exec("INSERT INTO tenant_user_roles VALUES(1,$w,1),(2,$g,2)");
    $pdo->exec("INSERT INTO tenant_action_policies VALUES($w,'offers',1),($g,'offers',1)");
    $pdo->exec("INSERT INTO tenant_role_action_permissions VALUES($w,1,'offers','action.offers.view',1)");
    $pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'offers',2)");
    // Existing role scopes/audit must coexist with the new assignment tables.
    foreach (MigrationRunner::splitStatements((string)file_get_contents($root.'/tools/local-test/tenant-offer-scopes.sql')) as $sql) {
        if (preg_match('/CREATE TABLE (tenant_role_offer_scopes|tenant_offer_scope_audit)\s*\(/', $sql)) $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO tenant_role_offer_scopes VALUES($w,1,'own',1)");
    $preserved = ['app_tenants','user_tenant_memberships','users','customers','wenzel_contacts','tenant_roles','tenant_user_roles','tenant_role_permissions','tenant_role_action_permissions','tenant_user_permission_overrides','tenant_role_offer_scopes','tenant_offer_scope_audit','tenant_permission_scopes'];
    $before = [];
    foreach ($preserved as $table) $before[$table] = $pdo->query('SELECT * FROM '.$table)->fetchAll();
    $offers = $pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll();
    $runner = new MigrationRunner($pdo, $package);
    foundationAssert(count($runner->migrate()) === 1, 'Expected one foundation migration');
    foundationAssert($runner->migrate() === [], 'Successful migration reran');
    foreach ($before as $table => $rows) foundationAssert($pdo->query('SELECT * FROM '.$table)->fetchAll() === $rows, 'Existing data changed: '.$table);
    foundationAssert($pdo->query('SELECT id,tenant_id,status,approval_status FROM offers ORDER BY id')->fetchAll() === $offers, 'Offer history changed');
    foundationAssert((int)$pdo->query('SELECT COUNT(*) FROM offers WHERE tenant_status_revision<>0')->fetchColumn() === 0, 'Invalid initial revision');
    foreach ($manifest['tables'] as $table) foundationAssert((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn() === 0, 'Unexpected adoption or activation: '.$table);

    $reject = static function(string $sql) use ($pdo): void {
        try { $pdo->exec($sql); } catch (PDOException $e) {
            foundationAssert(in_array((int)($e->errorInfo[1] ?? 0), [1062,1452,4025], true), 'Unexpected database failure: '.$e->getMessage());
            return;
        }
        throw new RuntimeException('Expected constraint rejection: '.$sql);
    };
    foreach (['tenant_offer_creators','tenant_offer_assignments'] as $table) {
        $reject("INSERT INTO $table VALUES($g,1,2)"); // offer belongs to Wenzel
        $reject("INSERT INTO $table VALUES($w,1,2)"); // user lacks Wenzel membership
        $pdo->exec("INSERT INTO $table VALUES($w,1,1)");
    }
    $reject("INSERT INTO tenant_internal_contacts VALUES($w,999)");
    $pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,11)");
    $pdo->exec("INSERT INTO tenant_workspace_releases(tenant_id) VALUES($w)");
    foundationAssert((int)$pdo->query('SELECT is_ready FROM tenant_workspace_releases')->fetchColumn() === 0, 'Workspace activated by default');
    $reject("INSERT INTO tenant_workspace_releases VALUES($g,2)");
    $reject("INSERT INTO tenant_offer_status_audit(tenant_id,offer_id,actor_id,old_status,new_status,revision) VALUES($g,1,2,'draft','sent',1)");
    $reject("INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,after_values) VALUES($g,1,2,'test','foreign','{}')");

    $resources = new TenantOfferResources($pdo);
    foreach (TenantOfferResources::TABLES as $kind => $table) {
        $pdo->exec("CREATE TABLE $table(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB");
        $pdo->exec("INSERT INTO $table VALUES(1)");
        foundationAssert(!$resources->permitted($w,$kind,1) && !$resources->permitted($g,$kind,1), 'Absent ownership granted access: '.$kind);
        $pdo->prepare('INSERT INTO tenant_offer_resources VALUES(?,1,?)')->execute([$kind,$w]);
        foundationAssert($resources->permitted($w,$kind,1) && !$resources->permitted($g,$kind,1), 'Ownership crossed tenant boundary: '.$kind);
        $pdo->prepare('INSERT INTO tenant_offer_resource_grants(resource_kind,resource_id,tenant_id,created_by) VALUES(?,1,?,1)')->execute([$kind,$g]);
        foundationAssert($resources->permitted($g,$kind,1), 'Explicit grant ignored: '.$kind);
        $pdo->prepare('DELETE FROM tenant_offer_resource_grants WHERE resource_kind=?')->execute([$kind]);
        foundationAssert(!$resources->permitted($g,$kind,1), 'Revocation ignored: '.$kind);
    }
    $pdo->exec("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format) VALUES($w,'offers','W','{prefix}{number}')");
    $reject("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format) VALUES($g,'offers','W','{prefix}{number}')");
    $reject("INSERT INTO tenant_number_reservations(tenant_id,kind,number) VALUES($g,'offers','W1')");
    $pdo->exec("INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES($w,'{}')");
    foundationAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_mail_settings WHERE tenant_id=$g")->fetchColumn() === 0, 'Mail settings copied implicitly');

    // A runner must see already recorded migrations as well as new ones.
    foreach ([$package, $root.'/_database/staged/tenant-offer-workflow'] as $directory) {
        foreach (glob($directory.'/*.sql') as $file) copy($file, $combined.'/'.basename($file));
    }
    $runner = new MigrationRunner($pdo, $combined);
    foundationAssert(count($runner->migrate()) === 1 && $runner->migrate() === [], 'Foundation/delivery package composition failed');
    foundationAssert(count($runner->applied()) === 2, 'Combined migration evidence missing');
    foreach (['tenant_offer_approval_documents','tenant_offer_deliveries','tenant_offer_customer_links','tenant_offer_customer_link_accesses','tenant_offer_customer_link_deliveries','tenant_offer_internal_deliveries','tenant_offer_approval_notifications','tenant_offer_sent_notifications'] as $table) {
        foundationAssert((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn() === 0, 'Historical delivery adopted: '.$table);
    }
    foreach ($baselineSignatures as $table => $signature) foundationAssert(foundationSchemaSignature($pdo,$table) === $signature, 'Historical package signature mismatch: '.$table);
    $beforeMigration = (new TenantOfferRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    foundationAssert($beforeMigration['nonmatching_tables'] === ['tenant_offer_creators','tenant_offer_internal_deliveries','tenant_offer_approval_notifications','tenant_offer_sent_notifications'], 'Current checker must reject all four unmigrated actor tables');
    $preserved366 = [];
    foreach (array_unique(array_merge($preserved, array_keys($expectedSignatures), ['offers'])) as $table) $preserved366[$table] = $pdo->query('SELECT * FROM `'.$table.'`')->fetchAll();
    $migration366 = MigrationRunner::splitStatements((string)file_get_contents($root.'/_database/migrations/366_global_sysadmin_actors.sql'));
    foreach ($migration366 as $sql) $pdo->exec($sql);
    foreach ($preserved366 as $table => $rows) foundationAssert($pdo->query('SELECT * FROM `'.$table.'`')->fetchAll() === $rows, 'Actor migration changed data: '.$table);
    foreach ($expectedSignatures as $table => $signature) foundationAssert(foundationSchemaSignature($pdo,$table) === $signature, 'Post-366 schema signature mismatch: '.$table);

    // Reproduce the observed production partial state: only the sent actor FK is still old.
    $pdo->exec('ALTER TABLE tenant_offer_sent_notifications DROP FOREIGN KEY fk_global_sent_notifications_actor_id, ADD CONSTRAINT old_sent_actor FOREIGN KEY(actor_id,tenant_id) REFERENCES user_tenant_memberships(user_id,tenant_id) ON DELETE RESTRICT');
    $partial = (new TenantOfferRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    foundationAssert($partial['table_counts']['matching'] === 22 && $partial['nonmatching_tables'] === ['tenant_offer_sent_notifications'], 'Partial actor migration was hidden');
    foundationAssert(foundationSchemaSignature($pdo,'tenant_offer_sent_notifications') === $baselineSignatures['tenant_offer_sent_notifications'], 'Production baseline was not reproduced exactly');
    // Bound metadata-lock waiting for the small, targeted correction; never disable FK checks.
    $pdo->exec('SET SESSION lock_wait_timeout=5');
    $pdo->exec('SET SESSION max_statement_time=5');
    $pdo->exec('ALTER TABLE tenant_offer_sent_notifications DROP FOREIGN KEY old_sent_actor, ADD CONSTRAINT fk_global_sent_notifications_actor_id FOREIGN KEY(actor_id) REFERENCES users(id) ON DELETE RESTRICT');
    $pdo->exec('SET SESSION max_statement_time=0');
    foreach ($migration366 as $sql) $pdo->exec($sql);
    foreach ($expectedSignatures as $table => $signature) foundationAssert(foundationSchemaSignature($pdo,$table) === $signature, 'Actor migration repeat changed schema: '.$table);
    foreach ($preserved366 as $table => $rows) foundationAssert($pdo->query('SELECT * FROM `'.$table.'`')->fetchAll() === $rows, 'Repeated actor migration changed data: '.$table);

    // Actual package tables: a global actor need not belong to this tenant;
    // offer/delivery references and recipients still cannot cross tenant boundaries.
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO users VALUES(3)");
    $pdo->exec("INSERT INTO offers(id,tenant_id,status,approval_status) VALUES(3,$w,'draft','not_requested')");
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,3,3)");
    $reject("INSERT INTO tenant_offer_assignments VALUES($w,3,3)");
    $reject("INSERT INTO tenant_offer_creators VALUES($w,2,3)");
    $pdo->exec("INSERT INTO tenant_offer_deliveries(id,tenant_id,offer_id,actor_id,request_key,payload_hash,document_id,status,recipient,subject) VALUES(1,$w,1,3,REPEAT('a',32),REPEAT('b',64),1,'sent','test@example.test','Synthetic'),(2,$g,2,3,REPEAT('c',32),REPEAT('b',64),2,'sent','test@example.test','Synthetic')");
    $pdo->exec("INSERT INTO tenant_offer_internal_deliveries(tenant_id,offer_id,actor_id,recipient_user_id,request_key,payload_hash,content_hash,document_sha256,status,recipient,subject,reconciled_by) VALUES($w,1,3,1,REPEAT('a',32),REPEAT('b',64),REPEAT('b',64),REPEAT('b',64),'sent','test@example.test','Synthetic',3)");
    $pdo->exec("INSERT INTO tenant_offer_approval_notifications(tenant_id,offer_id,actor_id,recipient_user_id,workflow_request_key,event_type,recipient,subject,body_sha256) VALUES($w,1,3,1,REPEAT('a',32),'requested','test@example.test','Synthetic',REPEAT('b',64))");
    $pdo->exec("INSERT INTO tenant_offer_sent_notifications(tenant_id,offer_id,delivery_id,actor_id,recipient_user_id,recipient,subject,body_sha256) VALUES($w,1,1,3,1,'test@example.test','Synthetic',REPEAT('b',64))");
    foreach (['tenant_offer_internal_deliveries','tenant_offer_approval_notifications','tenant_offer_sent_notifications'] as $table) {
        $reject("UPDATE $table SET offer_id=2 WHERE tenant_id=$w");
        $reject("UPDATE $table SET actor_id=999 WHERE tenant_id=$w");
        $reject("UPDATE $table SET recipient_user_id=2 WHERE tenant_id=$w");
        $reject("UPDATE $table SET recipient_user_id=3 WHERE tenant_id=$w");
    }
    $reject("UPDATE tenant_offer_sent_notifications SET delivery_id=2 WHERE tenant_id=$w");
    $reject("UPDATE tenant_offer_internal_deliveries SET reconciled_by=999 WHERE tenant_id=$w");
    foundationAssert((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships WHERE user_id=3')->fetchColumn() === 0, 'Global actor acquired an implicit membership');
    $pdo->rollBack();

    $rollout = (new TenantOfferRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    foundationAssert($rollout['schema_compatible'] === true && $rollout['table_counts']['matching'] === count($expectedSignatures), 'Read-only rollout checker rejected tested schema');
    foundationAssert($rollout['activation']['ready_workspaces'] === 0, 'Rollout checker missed disabled workspace state');
    foundationAssert($rollout['activation']['mail_settings'] === 1 && $rollout['activation']['number_ranges'] === 1, 'Rollout checker population evidence mismatch');
    $pdo->exec('ALTER TABLE tenant_number_reservations DROP FOREIGN KEY tenant_number_reservations_ibfk_1');
    foreach ([
        "ALTER TABLE tenant_offer_status_audit MODIFY old_status VARCHAR(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, MODIFY new_status VARCHAR(100) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci",
        "ALTER TABLE tenant_operation_permissions MODIFY area ENUM('mail','numbering') CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci",
        "ALTER TABLE tenant_mail_settings MODIFY smtp_password_encrypted TEXT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NULL, DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci",
        "ALTER TABLE tenant_number_ranges MODIFY kind ENUM('offers','customers','cooperations') CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci",
        "ALTER TABLE tenant_number_reservations MODIFY kind ENUM('offers','customers','cooperations') CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci, ADD CONSTRAINT tenant_number_reservations_ibfk_1 FOREIGN KEY(tenant_id,kind) REFERENCES tenant_number_ranges(tenant_id,kind) ON DELETE RESTRICT",
        "ALTER TABLE tenant_operation_audit MODIFY area ENUM('mail','numbering') CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, MODIFY reason VARCHAR(190) CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci NOT NULL, DEFAULT CHARACTER SET utf8mb3 COLLATE utf8mb3_general_ci",
    ] as $sql) $pdo->exec($sql);
    $utf8mb3 = (new TenantOfferRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    foundationAssert($utf8mb3['nonmatching_tables'] === ['tenant_offer_status_audit','tenant_operation_permissions','tenant_mail_settings','tenant_number_ranges','tenant_number_reservations','tenant_operation_audit'], 'Production charset drift was not isolated');
    foreach (MigrationRunner::splitStatements((string)file_get_contents($package.'/production-differences/01_utf8mb4_general_ci.sql')) as $sql) $pdo->exec($sql);
    $corrected = (new TenantOfferRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    foundationAssert($corrected['schema_compatible'] === true, 'Charset difference patch did not restore the tested schema');
    $pdo->exec('ALTER TABLE tenant_operation_audit ADD unexpected_column INT NULL');
    $mismatch = (new TenantOfferRolloutCheck($pdo, $package.'/schema-signatures.json'))->run();
    foundationAssert($mismatch['schema_compatible'] === false && $mismatch['nonmatching_tables'] === ['tenant_operation_audit'], 'Rollout checker accepted a schema drift');
    $pdo->exec('ALTER TABLE tenant_operation_audit DROP COLUMN unexpected_column');
    $contactPackage=dirname(__DIR__).'/_database/staged/tenant-offer-contact-notifications';
    foreach(MigrationRunner::splitStatements(file_get_contents($contactPackage.'/offer_contact_notifications_01.sql')) as $sql)$pdo->exec($sql);
    $contactRollout=(new TenantOfferRolloutCheck($pdo,$contactPackage.'/schema-signatures.json'))->run();
    foundationAssert($contactRollout['schema_compatible']===true&&$contactRollout['table_counts']['matching']===23,'Contact schema manifest rejected complete package');
    foreach(MigrationRunner::splitStatements(file_get_contents($contactPackage.'/offer_contact_notifications_01.sql')) as $sql)$pdo->exec($sql);
    foundationAssert((new TenantOfferRolloutCheck($pdo,$contactPackage.'/schema-signatures.json'))->run()['schema_compatible']===true,'Repeated contact migration drifted');
    $pdo->exec('ALTER TABLE tenant_offer_approval_notifications ADD unexpected_column INT NULL');
    foundationAssert((new TenantOfferRolloutCheck($pdo,$contactPackage.'/schema-signatures.json'))->run()['nonmatching_tables']===['tenant_offer_approval_notifications'],'Contact manifest accepted unrelated schema drift');
    echo "Contact notification package: online migration, repeated execution, full 23/23 manifest and drift rejection passed.\n";
    echo "Offer foundations: preservation, disabled defaults, tenant constraints, all nine resource kinds, numbering constraints delivery-package composition, full/partial/repeated migration 366, global actor references and retained recipient/object constraints passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
    foreach (glob($combined.'/*.sql') as $file) unlink($file);
    rmdir($combined);
}
