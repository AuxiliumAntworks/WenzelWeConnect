<?php
declare(strict_types=1);

// Nutzerentscheidung 23.11.2026: Bei aktivem Microsoft-365-Login ist die Passwortanmeldung nur für aktive globale
// Sysadmins zulässig (Notzugang). Live-Prüfung über SysadminAccess, native Prepares, produktiver sql_mode.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
use App\Auth\PasswordLoginPolicy;

function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

// Struktur: Regel erst nach erfolgreicher Passwortprüfung, innerhalb der Transaktion, vor der Rückgabe des Benutzers.
$source = (string)file_get_contents(dirname(__DIR__).'/public/admin/_direct_bootstrap.php');
$start = strpos($source, 'function direct_password_login_user(');
$login = substr($source, (int)$start, strpos($source, 'function direct_password_login_failure_delay(') - (int)$start);
$verify = strpos($login, "password_verify(\$password, (string)\$user['password_hash'])");
$policy = strpos($login, 'PasswordLoginPolicy::allows($pdo, (int)$user[\'id\'])');
$return = strpos($login, 'return $user;');
check($verify !== false && $policy !== false && $return !== false && $verify < $policy && $policy < $return, 'Regel liegt zwischen Passwortprüfung und Rückgabe');
check(str_contains(substr($login, $policy, $return - $policy), "login.password_blocked_m365") && str_contains(substr($login, $policy, $return - $policy), 'return null;'), 'Abgewiesene Anmeldung wird protokolliert und gibt null zurück');

$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid;
check(trim((string)file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4', posix_getpwuid($uid)['name'], '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
check((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'Socket-only instance');
$db = 'weconnect_pw_policy_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec("SET SESSION sql_mode='ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION'");
    foreach ([
        "CREATE TABLE offer_settings (id INT AUTO_INCREMENT PRIMARY KEY, setting_key VARCHAR(120) NOT NULL UNIQUE, setting_value TEXT NULL, is_active TINYINT(1) NOT NULL DEFAULT 1)",
        "CREATE TABLE users (id INT UNSIGNED PRIMARY KEY, status VARCHAR(20) NOT NULL)",
        "CREATE TABLE roles (id INT UNSIGNED PRIMARY KEY, code VARCHAR(50), name VARCHAR(80))",
        "CREATE TABLE user_roles (user_id INT UNSIGNED NOT NULL, role_id INT UNSIGNED NOT NULL)",
        "INSERT INTO users VALUES (1,'active'),(2,'active'),(3,'locked'),(4,'active')",
        "INSERT INTO roles VALUES (1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin'),(3,'sales','Kundenbetreuer')",
        "INSERT INTO user_roles VALUES (1,1),(2,2),(2,3),(3,1)",
    ] as $sql) { $pdo->exec($sql); }

    $matrix = static function () use ($pdo): array {
        $out = [];
        foreach ([1, 2, 3, 4] as $user) {
            $pdo->beginTransaction();
            try { $out[$user] = PasswordLoginPolicy::allows($pdo, $user); } finally { $pdo->rollBack(); }
        }
        return $out;
    };
    // M365 nicht eingerichtet bzw. aus: bisheriges Verhalten (Regel greift nicht).
    check($matrix() === [1 => true, 2 => true, 3 => true, 4 => true], 'M365 nicht eingerichtet: Passwortanmeldung unverändert');
    $pdo->exec("INSERT INTO offer_settings (setting_key,setting_value) VALUES ('auth_m365_enabled','0')");
    check($matrix() === [1 => true, 2 => true, 3 => true, 4 => true], 'M365 aus: Passwortanmeldung unverändert');
    // M365 an: nur aktiver Sysadmin; Superadmin, normale Benutzer und gesperrter Sysadmin abgewiesen.
    $pdo->exec("UPDATE offer_settings SET setting_value='1' WHERE setting_key='auth_m365_enabled'");
    check($matrix() === [1 => true, 2 => false, 3 => false, 4 => false], 'M365 an: nur aktiver Sysadmin');
    // Rollenentzug wirkt sofort (Live-Prüfung).
    $pdo->exec('DELETE FROM user_roles WHERE user_id=1');
    check($matrix()[1] === false, 'Rollenentzug wirkt sofort');
    // Inaktive Einstellung gilt als aus (wie MicrosoftLoginConfig::isEnabled).
    $pdo->exec("UPDATE offer_settings SET is_active=0 WHERE setting_key='auth_m365_enabled'");
    check($matrix()[4] === true, 'Inaktive Einstellung: Regel greift nicht');
    echo "password_login_m365_policy_mariadb_test: OK (Struktur, M365 aus/an, Sysadmin/Superadmin/Benutzer/gesperrt, Rollenentzug)\n";
} finally {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
}
