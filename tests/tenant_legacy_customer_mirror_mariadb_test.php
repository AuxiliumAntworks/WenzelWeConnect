<?php
declare(strict_types=1);
// Paket B-II-a: legacy customer mirror (decision B8) on the real migration 396 schema. Isolated synthetic local MariaDB only.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
use App\Core\DatabaseSchema;
use App\Tenancy\{TenantCustomerPaymentTerms,TenantLegacyCustomerMirror as Mirror};

function mirrorAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
final class MirrorCountingPDO extends PDO
{
    public int $statements = 0;
    public function prepare(string $query, array $options = []): PDOStatement|false { $this->statements++; return parent::prepare($query, $options); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false { $this->statements++; return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args); }
}
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
mirrorAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new MirrorCountingPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
mirrorAssert(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_legacy_mirror_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY,code VARCHAR(32)) ENGINE=InnoDB");
    // Column types as in the local web database (customers lacks potential_*); collation differs from migration 396.
    $pdo->exec("CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190),customer_type ENUM('customer','prospect','partner','other') NOT NULL DEFAULT 'customer',
        status ENUM('active','inactive','blocked','archived') NOT NULL DEFAULT 'active',payment_terms_days INT UNSIGNED NULL,invoice_cycle VARCHAR(120) NULL,responsible_user_id INT UNSIGNED NULL,
        internal_note TEXT NULL,cas_notes TEXT NULL,general_info TEXT NULL,financial_data TEXT NULL,financial_data_source VARCHAR(120) NULL,financial_data_updated_at DATETIME NULL,
        default_processor_contact_id INT UNSIGNED NULL,default_sales_contact_id INT UNSIGNED NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE tenant_operation_primary(id TINYINT UNSIGNED PRIMARY KEY,tenant_id INT UNSIGNED NOT NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO app_tenants VALUES(1,'wenzel'),(2,'globalmind')");
    $pdo->exec("INSERT INTO tenant_operation_primary VALUES(1,1)");
    $pdo->exec("INSERT INTO customers(id,name,status,payment_terms_days,internal_note,general_info,financial_data_updated_at,default_sales_contact_id) VALUES
        (1,'Alpha','active',30,'Notiz Ä ß','Info',NULL,7),(2,'Beta','blocked',NULL,NULL,'',  '2026-10-01 08:00:00',NULL),(3,'Gamma','archived',14,'x',NULL,NULL,9)");
    $pdo->exec((string)file_get_contents(dirname(__DIR__).'/_database/migrations/396_tenant_customer_payment_terms.sql'));
    DatabaseSchema::forget($pdo);

    // Payment rollout not active: no mirrored rows (they would pre-empt the rollout adoption).
    mirrorAssert(Mirror::tenant($pdo) === null, 'Mirror must be inactive without payment rollout');
    Mirror::sync($pdo, [1]); mirrorAssert(Mirror::syncAll($pdo) === 0, 'Inactive mirror must not copy');
    mirrorAssert((int)$pdo->query('SELECT COUNT(*) FROM customer_tenant_relations')->fetchColumn() === 0, 'Inactive mirror wrote rows');

    // Production-like state: payment rollout active, Wenzel payment rows adopted with own revision; Global Mind has its own row.
    $pdo->exec("UPDATE tenant_customer_payment_rollout SET enabled=1 WHERE id=1");
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,payment_terms_days,invoice_cycle,revision) VALUES(1,1,45,'monatlich',3),(1,2,NULL,'',0)");
    $pdo->exec("INSERT INTO customer_tenant_discount_tiers VALUES(1,1,10,10,2.00)");
    $pdo->exec("INSERT INTO customer_tenant_relations(tenant_id,customer_id,status,internal_note,default_sales_contact_id,revision) VALUES(2,1,'inactive','GM eigen',99,5)");
    $store = new TenantCustomerPaymentTerms($pdo);
    $paymentVersion = TenantCustomerPaymentTerms::version($store->read(1, 1));
    mirrorAssert(Mirror::tenant($pdo) === 1, 'Legacy owner must be mirrored');
    mirrorAssert(Mirror::fields($pdo) === ['status','customer_type','responsible_user_id','default_processor_contact_id','default_sales_contact_id','internal_note','cas_notes','general_info','financial_data','financial_data_source','financial_data_updated_at'], 'Mirrored fields: '.json_encode(Mirror::fields($pdo)));
    mirrorAssert(Mirror::pending($pdo, 1) === 3, 'All three customers pending before adoption');

    // Targeted sync inside the writer's transaction; payment values, revision and other tenants untouched.
    $pdo->beginTransaction();
    Mirror::sync($pdo, [1, 1, 0, -4]);
    $pdo->commit();
    $row = $pdo->query('SELECT * FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=1')->fetch();
    mirrorAssert($row['status']==='active' && $row['customer_type']==='customer' && $row['internal_note']==='Notiz Ä ß' && $row['general_info']==='Info' && (int)$row['default_sales_contact_id']===7, 'Mirrored values mismatch: '.json_encode($row));
    mirrorAssert((int)$row['payment_terms_days']===45 && $row['invoice_cycle']==='monatlich' && (int)$row['revision']===3, 'Payment values and revision must stay: '.json_encode($row));
    mirrorAssert(hash_equals($paymentVersion, TenantCustomerPaymentTerms::version($store->read(1, 1))), 'Payment form version must not change (no false 409)');
    $gm = $pdo->query('SELECT status,internal_note,default_sales_contact_id,revision FROM customer_tenant_relations WHERE tenant_id=2 AND customer_id=1')->fetch();
    mirrorAssert($gm === ['status'=>'inactive','internal_note'=>'GM eigen','default_sales_contact_id'=>99,'revision'=>5], 'Other tenant row must stay: '.json_encode($gm));
    mirrorAssert(Mirror::pending($pdo, 1) === 2, 'Customer 1 complete after sync');

    // Bulk/adoption: missing row created with revision 0, existing row updated; byte-exact afterwards.
    mirrorAssert(Mirror::syncAll($pdo) === 2 && Mirror::pending($pdo, 1) === 0, 'syncAll must copy the remaining two');
    $rows = $pdo->query('SELECT customer_id,status,financial_data_updated_at,revision,payment_terms_days FROM customer_tenant_relations WHERE tenant_id=1 ORDER BY customer_id')->fetchAll();
    mirrorAssert($rows[1] === ['customer_id'=>2,'status'=>'blocked','financial_data_updated_at'=>'2026-10-01 08:00:00','revision'=>0,'payment_terms_days'=>null]
        && $rows[2] === ['customer_id'=>3,'status'=>'archived','financial_data_updated_at'=>null,'revision'=>0,'payment_terms_days'=>null], 'Bulk rows mismatch: '.json_encode($rows));
    mirrorAssert(Mirror::syncAll($pdo) === 0, 'Repeated syncAll must be a no-op');

    // Legacy write followed by sync keeps both equal; NULL and empty string are different values.
    $pdo->exec("UPDATE customers SET general_info=NULL,default_sales_contact_id=NULL WHERE id=1");
    mirrorAssert(Mirror::pending($pdo, 1) === 1, 'Legacy change must be detected');
    Mirror::sync($pdo, [1]);
    mirrorAssert(Mirror::pending($pdo, 1) === 0 && $pdo->query('SELECT general_info FROM customer_tenant_relations WHERE tenant_id=1 AND customer_id=1')->fetchColumn() === null, 'NULL must be mirrored');
    $pdo->exec("UPDATE customers SET general_info='' WHERE id=1");
    mirrorAssert(Mirror::pending($pdo, 1) === 1, 'Empty string differs from NULL');
    Mirror::sync($pdo, [1]);

    // Performance: a targeted sync costs a fixed number of statements, independent of the customer volume.
    $pdo->statements = 0; Mirror::sync($pdo, [1]); $small = $pdo->statements;
    $pdo->exec("INSERT INTO customers(id,name) SELECT seq+100,CONCAT('K',seq) FROM seq_1_to_3000");
    $pdo->statements = 0; Mirror::sync($pdo, [1]); $large = $pdo->statements;
    mirrorAssert($small === $large, 'Targeted sync statements grew: '.$small.' -> '.$large);
    $start = hrtime(true); $copied = Mirror::syncAll($pdo); $ms = (hrtime(true) - $start) / 1e6;
    mirrorAssert($copied === 3000 && Mirror::pending($pdo, 1) === 0, 'Bulk adoption of 3000 customers failed');
    echo 'PASS: inactive without payment rollout; 11 mirrored fields; payment values, revision, payment form version and other tenants untouched; missing rows created; repeatable; NULL vs empty; targeted sync '.$small.' statements (constant); adoption of 3000 customers '.round($ms).' ms.'."\n";
} finally {
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
