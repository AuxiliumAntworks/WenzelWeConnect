<?php
declare(strict_types=1);

// Gesamtprüfung 23.11.2026: lastInsertId() einer AuditedPDO muss sich exakt wie eine Verbindung ohne Audit verhalten.
// Vorher lieferte es nach jedem auditierten INSERT die ID des change_logs-Eintrags (z. B. Transportauftrags-Dokumente).
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    }
});

use App\Core\{Audit, AuditedPDO};

function check(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
check(!is_link($runtime) && fileowner($runtime) === $uid
    && trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];
$dsn = 'mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4';
$user = posix_getpwuid($uid)['name'];
$audited = new AuditedPDO($dsn, $user, '', $options);
$plain = new PDO($dsn, $user, '', $options);
$server = $audited->query('SELECT @@datadir path,@@skip_networking isolated')->fetch();
check(realpath($server['path']) === realpath($runtime.'/data') && (int)$server['isolated'] === 1, 'Wrong server');

$prodMode = 'ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION';
$dbA = 'weconnect_lastid_audited_'.bin2hex(random_bytes(5));
$dbP = 'weconnect_lastid_plain_'.bin2hex(random_bytes(5));
$schema = [
    'CREATE TABLE users(id INT PRIMARY KEY,status VARCHAR(20))',
    "INSERT INTO users VALUES(1,'active')",
    'CREATE TABLE docs(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(40) NOT NULL,code VARCHAR(20) NULL,UNIQUE KEY uq_code(code)) AUTO_INCREMENT=100',
    'CREATE TABLE parts(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,doc_id INT UNSIGNED NOT NULL) AUTO_INCREMENT=500',
    'CREATE TABLE settings(setting_key VARCHAR(40) PRIMARY KEY,setting_value VARCHAR(40))',
    'CREATE TABLE revenue_cache(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,v INT) AUTO_INCREMENT=7000',
];
try {
    foreach ([[$audited, $dbA], [$plain, $dbP]] as [$pdo, $db]) {
        $pdo->exec('CREATE DATABASE `'.$db.'`');
        $pdo->exec('USE `'.$db.'`');
        $pdo->exec("SET SESSION sql_mode='".$prodMode."'");
        foreach ($schema as $sql) { $pdo instanceof AuditedPDO ? $pdo->withoutAudit(fn($p) => $p->exec($sql)) : $pdo->exec($sql); }
    }
    Audit::ensureChangeLogStorage($audited);
    $audited->withoutAudit(fn($p) => $p->exec('ALTER TABLE change_logs AUTO_INCREMENT=900000'));
    $_SESSION['user_id'] = 1;

    // Identische Abfolge auf beiden Verbindungen; nach jedem Schritt wird lastInsertId() verglichen.
    $steps = [
        'prepared insert' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['A']),
        'select between' => fn(PDO $p) => $p->query('SELECT COUNT(*) FROM docs')->fetchColumn(),
        'second insert' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name,code) VALUES(:n,:c)')->execute([':n' => 'B', ':c' => 'X1']),
        'child insert uses id' => function (PDO $p) { $p->prepare('INSERT INTO parts(doc_id) VALUES(?)')->execute([(int)$p->lastInsertId()]); },
        'exec insert' => fn(PDO $p) => $p->exec("INSERT INTO docs(name) VALUES('C')"),
        'query insert' => fn(PDO $p) => $p->query("INSERT INTO docs(name) VALUES('D')"),
        'audited update' => fn(PDO $p) => $p->prepare('UPDATE docs SET name=? WHERE id=?')->execute(['A2', 100]),
        'audited delete' => fn(PDO $p) => $p->prepare('DELETE FROM parts WHERE id=?')->execute([999]),
        'insert ignore duplicate' => fn(PDO $p) => $p->prepare('INSERT IGNORE INTO docs(name,code) VALUES(?,?)')->execute(['dup', 'X1']),
        'insert ignore new' => fn(PDO $p) => $p->prepare('INSERT IGNORE INTO docs(name,code) VALUES(?,?)')->execute(['ign', 'X2']),
        'upsert new row' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name,code) VALUES(?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)')->execute(['E', 'X3']),
        'upsert existing row' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name,code) VALUES(?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)')->execute(['E2', 'X3']),
        'upsert without auto id' => fn(PDO $p) => $p->prepare('INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')->execute(['k', 'v']),
        'insert after keyless upsert' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['F']),
        'excluded table insert' => fn(PDO $p) => $p->prepare('INSERT INTO revenue_cache(v) VALUES(?)')->execute([1]),
        'audited insert again' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['G']),
        'without audit insert' => fn(PDO $p) => $p instanceof AuditedPDO
            ? $p->withoutAudit(fn($q) => $q->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['H']))
            : $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['H']),
        'transaction insert' => function (PDO $p) { $p->beginTransaction(); $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['T']); },
        'transaction commit' => fn(PDO $p) => $p->commit(),
        'rolled back insert' => function (PDO $p) { $p->beginTransaction(); $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['R']); $p->rollBack(); },
        'replace' => fn(PDO $p) => $p->prepare('REPLACE INTO settings(setting_key,setting_value) VALUES(?,?)')->execute(['k', 'w']),
        'final insert' => fn(PDO $p) => $p->prepare('INSERT INTO docs(name) VALUES(?)')->execute(['Z']),
    ];
    $compared = 0;
    foreach ($steps as $label => $step) {
        $step($plain);
        $step($audited);
        $expected = $plain->lastInsertId();
        $actual = $audited->lastInsertId();
        check($expected === $actual, "lastInsertId nach '$label': erwartet ".var_export($expected, true).', erhalten '.var_export($actual, true));
        $compared++;
    }

    // Audit muss tatsächlich mitgeschrieben haben, sonst wäre der Vergleich wertlos.
    $logs = (int)$audited->query("SELECT COUNT(*) FROM change_logs WHERE table_name='docs' AND id>=900000")->fetchColumn();
    check($logs >= 8, 'Zentrales Audit hat die Fachanweisungen protokolliert ('.$logs.')');
    // Fachdaten identisch, insbesondere die Kindzeile verweist auf die echte Dokument-ID.
    $rowsA = $audited->query('SELECT * FROM docs ORDER BY id')->fetchAll();
    $rowsP = $plain->query('SELECT * FROM docs ORDER BY id')->fetchAll();
    check($rowsA === $rowsP, 'Fachdaten beider Verbindungen identisch');
    $part = $audited->query('SELECT doc_id FROM parts ORDER BY id LIMIT 1')->fetchColumn();
    check((int)$part === 101, 'Kindzeile verweist auf die Dokument-ID 101, nicht auf change_logs ('.$part.')');
    // Tabellengebundener Snapshot bleibt unverändert verfügbar.
    check($audited->lastInsertIdForTable('docs') !== false && (int)$audited->lastInsertIdForTable('docs') < 900000, 'lastInsertIdForTable liefert weiterhin die Fach-ID');

    echo "audited_pdo_raw_last_insert_id_mariadb_test: OK ($compared Schritte identisch zu PDO ohne Audit, native Prepares, Produktiv-sql_mode)\n";
} finally {
    foreach ([[$audited, $dbA], [$plain, $dbP]] as [$pdo, $db]) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
    }
}
