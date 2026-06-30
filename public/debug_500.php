<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../app/bootstrap.php';
\App\Core\Env::load(__DIR__ . '/../.env');

header('Content-Type: text/plain; charset=utf-8');
echo "PHP: " . PHP_VERSION . "\n";
echo "Document root: " . ($_SERVER['DOCUMENT_ROOT'] ?? '') . "\n";
echo "Public index: " . (is_file(__DIR__ . '/index.php') ? 'OK' : 'FEHLT') . "\n";
echo "Admin physical login fallback: " . (is_file(__DIR__ . '/admin/login/index.php') ? 'OK' : 'FEHLT') . "\n";
echo "Admin subdir .htaccess removed: " . (!is_file(__DIR__ . '/admin/.htaccess') ? 'OK' : 'NOCH VORHANDEN') . "\n";

try {
    $pdo = \App\Core\Database::pdo();
    echo "DB: OK\n";
    $tables = ['users','roles','permissions','user_roles','role_permissions','design_settings','branding_assets','customers','customer_contacts','customer_addresses','trusted_networks','audit_logs'];
    foreach ($tables as $table) {
        try {
            $pdo->query("SELECT 1 FROM `$table` LIMIT 1");
            echo "Table `$table`: OK\n";
        } catch (Throwable $e) {
            echo "Table `$table`: FEHLT/FEHLER - " . $e->getMessage() . "\n";
        }
    }
    try {
        $pdo->query('SELECT setting_key, setting_value FROM design_settings WHERE is_active = 1 LIMIT 1');
        echo "Design query: OK\n";
    } catch (Throwable $e) {
        echo "Design query: FEHLER - " . $e->getMessage() . "\n";
    }
} catch (Throwable $e) {
    echo "DB: FEHLER - " . $e->getMessage() . "\n";
}
