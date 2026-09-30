<?php
declare(strict_types=1);

namespace App\Auth {
    final class Auth {
        public static bool $allowed = true;
        public static function can(string $permission): bool { return self::$allowed && $permission === 'customers.edit'; }
        public static function requirePermission(string $permission): void { if (!self::can($permission)) throw new \RuntimeException('forbidden'); }
    }
}
namespace App\Services {
    final class AddressTestRedirect extends \RuntimeException {}
    function redirect(string $url): never { throw new AddressTestRedirect($url); }
    function require_login(): void {}
    function current_user_id(): int { return 7; }
    function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'fixture') throw new \RuntimeException('csrf'); }
}
namespace {
    require dirname(__DIR__).'/app/bootstrap.php';
    set_error_handler(static function(int $severity, string $message, string $file, int $line): never { throw new ErrorException($message, 0, $severity, $file, $line); });
    function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
    function checked(bool $value): string { return $value ? ' checked' : ''; }
    function page_start(string $title): void { echo '<h1>'.e($title).'</h1>'; }
    function page_end(): void {}
    function checkTl(bool $value, string $message): void { if (!$value) throw new RuntimeException($message); }
    final class AddressTestPDO extends PDO {
        public bool $denyNameAdditionAlter = false;
        public function exec(string $statement): int|false {
            if ($this->denyNameAdditionAlter && str_starts_with($statement, 'ALTER TABLE customer_addresses ADD COLUMN name_addition')) {
                throw new PDOException('Synthetic ALTER permission denied');
            }
            return parent::exec($statement);
        }
        public function lastInsertIdForTable(string $table): string|false { return $this->lastInsertId(); }
    }
    $uid = posix_geteuid();
    $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
    checkTl(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Unsafe local runtime');
    checkTl(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Wrong local instance');
    $pdo = new AddressTestPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
    $server = $pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
    checkTl(realpath($server['d']) === realpath($runtime.'/data') && (int)$server['n'] === 1 && $server['e'] === 'OFF', 'Not isolated synthetic MariaDB');
    $database = 'weconnect_address_tl_test_'.bin2hex(random_bytes(6));
    $pdo->exec('CREATE DATABASE `'.$database.'`');
    try {
        $pdo->exec('USE `'.$database.'`');
        $pdo->exec('CREATE TABLE customers(id INT UNSIGNED PRIMARY KEY,name VARCHAR(255))');
        $pdo->exec("INSERT INTO customers VALUES(1,'Synthetic company'),(2,'Other company')");
        $pdo->exec("CREATE TABLE customer_addresses(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,customer_id INT UNSIGNED,address_type VARCHAR(30),label VARCHAR(255),name VARCHAR(255),street VARCHAR(255),zip VARCHAR(30),city VARCHAR(255),country_code VARCHAR(2),region_id INT,is_default TINYINT DEFAULT 0,default_delivery_equipment VARCHAR(80),default_loading_time_from TIME NULL,default_loading_time_to TIME NULL,default_loading_schedule_json TEXT,default_loading_note TEXT,note TEXT,created_by INT,updated_by INT,created_at DATETIME,updated_at DATETIME)");
        $pdo->exec("INSERT INTO customer_addresses(id,customer_id,address_type,label,name) VALUES(10,1,'branch','Niederlassung','Synthetic branch'),(11,1,'branch','Andere Niederlassung','Other branch'),(20,2,'branch','Fremdadresse','Foreign branch')");
        $schema = file_get_contents(dirname(__DIR__).'/_database/migrations/164_revenue_import_and_reporting.sql');
        $pdo->exec(substr($schema, 0, strpos($schema, 'CREATE TABLE IF NOT EXISTS revenue_import_profiles')));
        App\Services\CustomerExternalMappingService::ensureShippingnetAddressSchema($pdo);
        (new ReflectionProperty(App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
        App\Services\CustomerExternalNumberService::saveTranslogica($pdo, 1, null, 'MAIN-TL', 'MAIN-ADDRESS', 'Synthetic company', 7);
        App\Services\CustomerExternalNumberService::saveTranslogica($pdo, 1, 11, 'OTHER-TL', 'OTHER-ADDRESS', 'Synthetic company', 7);
        $base = ['_csrf'=>'fixture','customer_id'=>1,'id'=>10,'address_type'=>'branch','label'=>'Niederlassung','name'=>'Synthetic branch','street'=>'Teststraße 1','zip'=>'00123','city'=>'Testort','country_code'=>'AT','shippingnet_customer_number'=>'SN-10','shippingnet_address_number'=>'SN-A10','translogica_customer_number'=>' TL-10 ','translogica_address_number'=>' TL-A10 '];
        $post = static function(array $values, bool $legacy = false) use ($base): string {
            $_GET=[]; $_POST=array_replace($base,$values); $_SESSION=[]; $_SERVER['REQUEST_METHOD']='POST';
            if ($legacy) unset($_POST['translogica_customer_number'], $_POST['translogica_address_number']);
            try { (new App\Services\CustomerAddressEditService())->handle(); }
            catch (App\Services\AddressTestRedirect $e) { return $e->getMessage(); }
            throw new RuntimeException('Expected redirect');
        };
        $mapping = static fn() => App\Services\CustomerExternalNumberService::translogica($pdo, 1, 10);
        $get = static function(int $id=10): string {
            $_GET=['customer_id'=>1,'id'=>$id]; $_POST=[]; $_SESSION=[]; $_SERVER['REQUEST_METHOD']='GET';
            return (new App\Services\CustomerAddressEditService())->handle();
        };
        $nameAdditionMigration = file_get_contents(dirname(__DIR__).'/_database/migrations/362_customer_address_name_addition.sql');
        $pdo->exec($nameAdditionMigration);
        $pdo->exec($nameAdditionMigration); // Repeated deployment must preserve the column and data.
        $addition = 'Bereich Forschung & Entwicklung "Nord"';
        checkTl(str_contains($post(['name_addition'=>'  '.$addition.'  ']), 'saved=1'), 'Company name addition save failed');
        checkTl($pdo->query('SELECT name_addition FROM customer_addresses WHERE id=10')->fetchColumn() === $addition, 'Company name addition not saved or trimmed');
        checkTl(str_contains($get(), 'name="name_addition" maxlength="255" value="'.e($addition).'"'), 'Company name addition not loaded or escaped');
        checkTl(str_contains($post([]), 'saved=1'), 'Legacy form save failed');
        checkTl($pdo->query('SELECT name_addition FROM customer_addresses WHERE id=10')->fetchColumn() === $addition, 'Legacy form erased company name addition');
        checkTl(str_contains($post(['name_addition'=>'']), 'saved=1'), 'Clearing company name addition failed');
        checkTl($pdo->query('SELECT name_addition FROM customer_addresses WHERE id=10')->fetchColumn() === '', 'Company name addition not cleared');
        checkTl(str_contains($post([]), 'saved=1'), 'Branch save failed');
        checkTl($mapping()['source_customer_number'] === 'TL-10' && $mapping()['external_address_id'] === 'TL-A10', 'Branch mapping missing or untrimmed');
        $mappingId = $mapping()['id'];
        checkTl(str_contains($get(), 'value="TL-10"') && str_contains($get(), 'value="TL-A10"'), 'GET did not load branch TL values');
        checkTl(str_contains($post(['translogica_customer_number'=>'TL-NEW','translogica_address_number'=>'TL-NEW-ADDRESS']), 'saved=1'), 'Edit failed');
        checkTl($mapping()['id'] === $mappingId && $mapping()['source_customer_number'] === 'TL-NEW' && $mapping()['external_address_id'] === 'TL-NEW-ADDRESS', 'Edit must replace the current mapping');
        checkTl((int)$pdo->query("SELECT COUNT(*) FROM customer_external_ids WHERE source='translogica' AND customer_address_id=10 AND is_active=1")->fetchColumn() === 1, 'Edit created extra active mappings');
        checkTl(str_contains($post([], true), 'saved=1') && $mapping()['source_customer_number'] === 'TL-NEW', 'Legacy form erased TL mapping');
        $before = $pdo->query('SELECT * FROM customer_addresses WHERE id=10')->fetch();
        checkTl(str_contains($post(['translogica_customer_number'=>' main-tl ','name'=>'Must not persist']), 'error=translogica-number'), 'Main-address duplicate accepted');
        checkTl($pdo->query('SELECT * FROM customer_addresses WHERE id=10')->fetch() === $before, 'Duplicate changed address');
        $pdo->exec("CREATE TRIGGER fail_tl_update BEFORE UPDATE ON customer_external_ids FOR EACH ROW BEGIN IF NEW.source='translogica' AND NEW.source_customer_number='FAIL-TL' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic TL save failure'; END IF; END");
        checkTl(str_contains($post(['translogica_customer_number'=>'FAIL-TL','shippingnet_customer_number'=>'SN-CHANGED','name'=>'Must roll back','name_addition'=>'Must also roll back']), 'error=save'), 'TL storage failure not reported');
        $pdo->exec('DROP TRIGGER fail_tl_update');
        checkTl($pdo->query('SELECT * FROM customer_addresses WHERE id=10')->fetch() === $before, 'Failure did not roll back address');
        checkTl(App\Services\CustomerExternalNumberService::shippingnet($pdo,1,10)['source_customer_number'] === 'SN-10', 'Failure did not roll back SN');
        checkTl(str_contains($post(['customer_id'=>2]), 'address_error=not_found'), 'Foreign address accepted');
        foreach (['csrf','forbidden'] as $case) {
            App\Auth\Auth::$allowed = $case !== 'forbidden';
            try { $post(['_csrf'=>'invalid']); throw new RuntimeException('Missing access guard'); }
            catch (RuntimeException $e) { checkTl($e->getMessage() === $case, 'Wrong access rejection'); }
        }
        App\Auth\Auth::$allowed = true;
        $mainMapping = App\Services\CustomerExternalNumberService::translogica($pdo,1,null);
        $branchMapping = App\Services\CustomerExternalNumberService::translogica($pdo,1,11);
        // Real form submission: only the visible number is cleared; the hidden reference remains.
        checkTl(str_contains($post(['translogica_customer_number'=>'  ','translogica_address_number'=>'TL-NEW-ADDRESS']), 'saved=1'), 'Clearing visible TL number with hidden reference failed');
        checkTl((int)$mapping()['is_active'] === 0, 'Clearing visible TL number did not deactivate mapping');
        checkTl($mapping()['external_address_id'] === 'TL-NEW-ADDRESS', 'Inactive reference must remain available for history');
        checkTl(App\Services\CustomerExternalNumberService::translogica($pdo,1,null) === $mainMapping, 'Clearing branch changed main mapping');
        checkTl(App\Services\CustomerExternalNumberService::translogica($pdo,1,11) === $branchMapping, 'Clearing branch changed another branch');
        checkTl(!str_contains($get(), 'value="TL-NEW"') && !str_contains($get(), 'value="TL-NEW-ADDRESS"'), 'Cleared values reappeared in form');
        checkTl(App\Services\CustomerExternalNumberService::shippingnet($pdo,1,10)['source_customer_number'] === 'SN-10', 'Clearing TL changed SN');
        checkTl(str_contains($post([]), 'saved=1') && (int)$mapping()['is_active'] === 1, 'Reassigning TL after clearing failed');
        checkTl(str_contains($post(['translogica_customer_number'=>'','translogica_address_number'=>'']), 'saved=1'), 'Clear failed');
        checkTl((int)$mapping()['is_active'] === 0, 'Clear did not deactivate mapping');
        checkTl(!str_contains($get(), 'value="TL-10"'), 'Cleared mapping reappeared');
        checkTl(str_contains($post(['id'=>0,'name_addition'=>'Neuer Adresszusatz','translogica_customer_number'=>'NEW-BRANCH','translogica_address_number'=>'','shippingnet_customer_number'=>'','shippingnet_address_number'=>'']), 'saved=1'), 'New branch failed');
        $new = $pdo->query("SELECT * FROM customer_external_ids WHERE source_customer_number='NEW-BRANCH'")->fetch();
        checkTl($pdo->query('SELECT name_addition FROM customer_addresses WHERE id='.(int)$new['customer_address_id'])->fetchColumn() === 'Neuer Adresszusatz', 'New address lost company name addition');
        checkTl((int)$new['customer_address_id'] > 20 && $new['external_address_id'] === null, 'New TL mapping not assigned to new address');
        checkTl(App\Services\CustomerExternalNumberService::translogica($pdo,1,null)['source_customer_number'] === 'MAIN-TL', 'Main mapping changed');
        checkTl(App\Services\CustomerExternalNumberService::translogica($pdo,1,11)['source_customer_number'] === 'OTHER-TL', 'Other branch changed');
        App\Services\CustomerExternalNumberService::saveTranslogica($pdo, 1, 11, 'OTHER-TL', 'SECOND-REFERENCE', 'Synthetic company', 7);
        checkTl((int)$pdo->query("SELECT COUNT(*) FROM customer_external_ids WHERE source='translogica' AND customer_address_id=11 AND is_active=1")->fetchColumn() === 2, 'Existing multiple-reference workflow changed');
        // Older databases can lack the optional field and deny runtime ALTER privileges.
        $pdo->exec('ALTER TABLE customer_addresses DROP COLUMN name_addition');
        $pdo->denyNameAdditionAlter = true;
        checkTl(str_contains($post(['name_addition'=>'  ','name'=>'Changed without optional column']), 'saved=1'), 'Missing optional column blocked address update');
        checkTl($pdo->query('SELECT name FROM customer_addresses WHERE id=10')->fetchColumn() === 'Changed without optional column', 'Legacy-schema update was not saved');
        checkTl(str_contains($post(['translogica_customer_number'=>'','name_addition'=>'']), 'saved=1'), 'Missing optional column blocked clearing TL');
        checkTl((int)$mapping()['is_active'] === 0, 'TL stayed active with missing optional column');
        $before = $pdo->query('SELECT * FROM customer_addresses WHERE id=10')->fetch();
        checkTl(str_contains($post(['name_addition'=>'Must not disappear','name'=>'Must not persist']), 'error=save'), 'Nonempty addition silently discarded');
        checkTl(str_contains($_SESSION['customer_address_error'] ?? '', '362_customer_address_name_addition.sql'), 'Missing migration instruction');
        checkTl($pdo->query('SELECT * FROM customer_addresses WHERE id=10')->fetch() === $before && (int)$mapping()['is_active'] === 0, 'Rejected addition changed address or TL mapping');
        $count = (int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn();
        checkTl(str_contains($post(['id'=>0,'name_addition'=>'','shippingnet_customer_number'=>'','shippingnet_address_number'=>'','translogica_customer_number'=>'','translogica_address_number'=>'']), 'saved=1'), 'Missing optional column blocked address creation');
        checkTl((int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn() === $count + 1, 'Legacy-schema creation not persisted');
        checkTl(str_contains($post(['id'=>0,'name_addition'=>'Must not disappear','shippingnet_customer_number'=>'','shippingnet_address_number'=>'','translogica_customer_number'=>'','translogica_address_number'=>'']), 'error=save'), 'New addition silently discarded');
        checkTl((int)$pdo->query('SELECT COUNT(*) FROM customer_addresses')->fetchColumn() === $count + 1, 'Rejected new addition created address');
        $pdo->denyNameAdditionAlter = false;
        $migration = file_get_contents(dirname(__DIR__).'/_database/migrations/362_customer_address_name_addition.sql');
        $pdo->exec($migration);
        $pdo->exec($migration);
        checkTl(str_contains($post(['name_addition'=>'After migration']), 'saved=1'), 'Saving after migration failed');
        checkTl($pdo->query('SELECT name_addition FROM customer_addresses WHERE id=10')->fetchColumn() === 'After migration', 'Migrated field not saved');
        echo "Customer address TL and optional name addition: create, load, replace, clear, duplicate, rollback, ownership, permission, CSRF and missing-column/migration cases passed.\n";
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->exec('DROP DATABASE `'.$database.'`');
    }
}
