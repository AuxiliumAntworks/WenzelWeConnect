<?php
declare(strict_types=1);
// Wenzel-Umschaltung Angebote (Nutzerentscheidung W9, 26.11.2026): TenantLegacyNumberAlignment hebt die Angebots- und
// KV-Zähler des Bestandsmandanten auf den bisherigen Zählerstand an (Grund- und Jahreszähler), senkt nie, ist
// wiederholbar und wirkt nur auf den angegebenen Mandanten. Nur gegen die isolierte lokale Instanz.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($file)) require_once $file; }
});
use App\Tenancy\TenantLegacyNumberAlignment;
function numCheck(bool $ok, string $m): void { if (!$ok) throw new RuntimeException($m); }
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
numCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime ownership mismatch');
numCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local instance marker missing');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir, @@skip_networking socket_only')->fetch();
numCheck(realpath($server['datadir'])===realpath($runtime.'/data') && (int)$server['socket_only']===1, 'Server is not the isolated local instance');
$database = 'weconnect_number_alignment_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE offer_settings(setting_key VARCHAR(100) PRIMARY KEY,setting_value TEXT)");
    $pdo->exec("CREATE TABLE tenant_number_ranges(tenant_id INT UNSIGNED,kind VARCHAR(20),prefix VARCHAR(20),format VARCHAR(60),next_value INT UNSIGNED NOT NULL,revision INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(tenant_id,kind))");
    $pdo->exec("CREATE TABLE number_range_years(scope_key VARCHAR(40),kind VARCHAR(20),number_year SMALLINT UNSIGNED,initial_value INT UNSIGNED NOT NULL,next_value INT UNSIGNED NOT NULL,created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),PRIMARY KEY(scope_key,kind,number_year))");
    // Live values 26.11.2026 (Wenzel): legacy 1037/5, tenant 608/3; second tenant must stay untouched.
    $pdo->exec("INSERT INTO offer_settings VALUES('offer_number_next','1037'),('cooperation_number_next','5')");
    $pdo->exec("INSERT INTO tenant_number_ranges(tenant_id,kind,prefix,format,next_value) VALUES(1,'offers','WEL','{prefix}{yy}-{number:5}',608),(1,'cooperations','WEL-KV','{prefix}{yy}-{number:5}',3),(1,'customers','K','{prefix}{number:5}',1),(3,'offers','WEC','{prefix}{yy}-{number:5}',25)");
    $pdo->exec("INSERT INTO number_range_years(scope_key,kind,number_year,initial_value,next_value) VALUES('legacy','offers',2026,697,1037),('legacy','cooperations',2026,3,5),('legacy','offers',2025,1,900),('tenant:1','offers',2026,608,608),('tenant:1','cooperations',2026,3,3),('tenant:3','offers',2026,1,25)");
    $state = static fn(): array => [
        $pdo->query("SELECT CONCAT(tenant_id,':',kind,'=',next_value) FROM tenant_number_ranges ORDER BY tenant_id,kind")->fetchAll(PDO::FETCH_COLUMN),
        $pdo->query("SELECT CONCAT(scope_key,':',kind,':',number_year,'=',next_value) FROM number_range_years ORDER BY scope_key,kind,number_year")->fetchAll(PDO::FETCH_COLUMN),
    ];
    $pdo->beginTransaction(); [$before, $after] = TenantLegacyNumberAlignment::align($pdo, 1); $pdo->commit();
    [$ranges, $years] = $state();
    numCheck($ranges === ['1:cooperations=5','1:customers=1','1:offers=1037','3:offers=25'], 'Ranges: '.json_encode($ranges));
    numCheck(in_array('tenant:1:offers:2026=1037', $years, true) && in_array('tenant:1:cooperations:2026=5', $years, true) && in_array('tenant:1:offers:2025=900', $years, true) && in_array('tenant:3:offers:2026=25', $years, true), 'Years: '.json_encode($years));
    numCheck(in_array('legacy:offers:2026=1037', $years, true), 'Legacy counter must stay unchanged');
    numCheck($before['offers'] === ['legacy'=>1037,'tenant'=>608] && $after['offers'] === ['tenant'=>1037] && $before['years']['offers:2026'] === ['legacy'=>1037,'tenant'=>608], 'Audit values: '.json_encode([$before,$after]));
    // Repeatable; never lowers a tenant counter that is already ahead.
    $pdo->exec("UPDATE tenant_number_ranges SET next_value=1200 WHERE tenant_id=1 AND kind='offers'");
    $pdo->exec("UPDATE number_range_years SET next_value=1200 WHERE scope_key='tenant:1' AND kind='offers' AND number_year=2026");
    $pdo->beginTransaction(); TenantLegacyNumberAlignment::align($pdo, 1); $pdo->commit();
    [$ranges, $years] = $state();
    numCheck(in_array('1:offers=1200', $ranges, true) && in_array('tenant:1:offers:2026=1200', $years, true), 'Alignment must never lower a counter');
    echo "Legacy number alignment: base and annual counters raised to the legacy value (incl. missing year), legacy and other tenants unchanged, audit values, repeatable, never lowered.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE IF EXISTS `'.$database.'`');
}
