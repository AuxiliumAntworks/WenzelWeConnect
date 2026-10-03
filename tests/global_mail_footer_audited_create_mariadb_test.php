<?php
declare(strict_types=1);

// Exercise the actual production PDO/audit layer on a disposable local database.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    }
});

use App\Core\{Audit, AuditedPDO};
use App\Database\MigrationRunner;
use App\Services\MailFooterCatalog;

function check(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime) && fileowner($runtime) === $uid
    && trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$pdo = new AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$server = $pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path']) === realpath($runtime.'/data') && (int)$server['isolated'] === 1 && $server['events'] === 'OFF', 'Wrong server');
$db = 'weconnect_footer_audited_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    foreach ([
        'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
        'CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(50),name VARCHAR(50))',
        'CREATE TABLE user_roles(user_id INT,role_id INT)',
        "INSERT INTO users VALUES(1,'active'),(2,'active')",
        "INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')",
        'INSERT INTO user_roles VALUES(1,1)',
    ] as $sql) { $pdo->exec($sql); }
    foreach (MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/375_global_mail_footers.sql')) as $sql) {
        $pdo->exec($sql);
    }
    Audit::ensureChangeLogStorage($pdo);
    // Existing production audit sequences are independent of the new catalog.
    $pdo->exec('ALTER TABLE change_logs AUTO_INCREMENT=9000');
    $_SESSION['user_id'] = 1;
    $catalog = new MailFooterCatalog($pdo);
    $body = '{"blocks":[{"type":"paragraph","data":{"text":"{company.name}"}}]}';
    $first = $catalog->save(1, 0, 0, 'Erste Fußzeile', $body);
    $second = $catalog->save(1, 0, 0, 'Zweite Fußzeile', $body);
    check($first === 1 && $second === 2, 'Returned IDs belong to the footer table');
    check($catalog->find($first)['name'] === 'Erste Fußzeile' && $catalog->find($second)['name'] === 'Zweite Fußzeile', 'Created records reload independently');
    $logs = $pdo->query("SELECT id FROM change_logs WHERE table_name='global_mail_footers' ORDER BY id")->fetchAll();
    check(count($logs) === 2 && (int)$logs[0]['id'] >= 9000, 'Real central audit creates entries from its independent ID sequence');
    $audit = $pdo->query('SELECT footer_id,before_values,after_values FROM global_mail_footer_audit ORDER BY id')->fetchAll();
    check(count($audit) === 2, 'Both creations committed their catalog audit');
    foreach ($audit as $index => $entry) {
        $row = $catalog->find($index + 1);
        check((int)$entry['footer_id'] === (int)$row['id'] && $entry['before_values'] === null
            && json_decode($entry['after_values'], true) === $row, 'Catalog audit points to the exact new row');
    }
    check($catalog->save(1, $second, 1, 'Geändert', $body) === $second, 'Editing retains the footer ID');
    check((int)$catalog->find($second)['revision'] === 2 && $catalog->find($first)['name'] === 'Erste Fußzeile', 'Only the selected footer changes');
    foreach ([fn() => $catalog->save(2, 0, 0, 'Verboten', $body), fn() => $catalog->save(1, $second, 1, 'Veraltet', $body)] as $reject) {
        try { $reject(); throw new RuntimeException('Expected rejection'); }
        catch (DomainException|App\Tenancy\PermissionConflict $expected) {}
    }
    check(count($catalog->all()) === 2 && (int)$pdo->query('SELECT COUNT(*) FROM global_mail_footer_audit')->fetchColumn() === 3, 'Rejected writes preserve catalog and audit');
    // A failed audit must roll back the new catalog row as well.
    $pdo->exec("CREATE TRIGGER reject_footer_audit BEFORE INSERT ON global_mail_footer_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    try { $catalog->save(1, 0, 0, 'Rollback', $body); throw new RuntimeException('Expected audit failure'); }
    catch (PDOException $expected) { check(str_contains($expected->getMessage(), 'Synthetic audit failure'), 'Expected synthetic failure'); }
    check(count($catalog->all()) === 2 && !$pdo->inTransaction(), 'Audit failure rolls back the new footer');
    check((int)$pdo->query("SELECT COUNT(*) FROM change_logs WHERE table_name='global_mail_footers' AND event_type='db.insert'")->fetchColumn() === 2, 'Central audit also rolls back failed creation');
    echo "Audited footer creation passed: real audit layer, separate sequences, create/reload/edit, authority, stale revisions and atomic rollback.\n";
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->exec('DROP DATABASE `'.$db.'`');
}
