<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Dieses Script ist nur fuer die CLI gedacht.\n");
    exit(2);
}

$requiredExtensions = [
    'pdo' => 'PDO Basis',
    'pdo_sqlsrv' => 'Microsoft SQL Server ueber PDO',
    'sqlsrv' => 'Microsoft SQL Server sqlsrv API',
];

$recommendedExtensions = [
    'openssl' => 'TLS/verschluesselte Verbindung',
    'mbstring' => 'UTF-8/Textverarbeitung',
];

$pdoDrivers = class_exists(PDO::class) ? PDO::getAvailableDrivers() : [];
$hasPdoSqlsrv = extension_loaded('pdo_sqlsrv') && in_array('sqlsrv', $pdoDrivers, true);
$hasSqlsrv = extension_loaded('sqlsrv');
$hasAnySqlServerDriver = $hasPdoSqlsrv || $hasSqlsrv;

line('MS-SQL Treibercheck');
line(str_repeat('=', 22));
line('PHP Binary: '.PHP_BINARY);
line('PHP Version: '.PHP_VERSION);
line('php.ini: '.((string)php_ini_loaded_file() !== '' ? (string)php_ini_loaded_file() : 'nicht geladen'));
line('');

line('PHP-Erweiterungen');
foreach ($requiredExtensions as $extension => $label) {
    status(extension_loaded($extension), $extension, $label);
}
foreach ($recommendedExtensions as $extension => $label) {
    status(extension_loaded($extension), $extension, $label, false);
}
line('');

line('PDO-Treiber');
if ($pdoDrivers) {
    line('  '.implode(', ', $pdoDrivers));
} else {
    line('  keine PDO-Treiber gefunden');
}
line('');

if ($hasPdoSqlsrv) {
    line('[OK] PDO SQL Server ist verfuegbar. DSN-Beispiel:');
    line('     sqlsrv:Server=SERVERNAME,1433;Database=DATENBANK;TrustServerCertificate=1');
} elseif ($hasSqlsrv) {
    line('[OK] sqlsrv ist verfuegbar. PDO sqlsrv fehlt aber.');
} else {
    line('[FEHLT] Es ist kein SQL-Server-Treiber installiert.');
    line('        Benoetigt wird mindestens pdo_sqlsrv oder sqlsrv.');
}

$server = getenv('MSSQL_TEST_SERVER') ?: '';
$database = getenv('MSSQL_TEST_DATABASE') ?: '';
$user = getenv('MSSQL_TEST_USER') ?: '';
$password = getenv('MSSQL_TEST_PASSWORD') ?: '';

if ($server !== '' || $database !== '' || $user !== '' || $password !== '') {
    line('');
    line('Testverbindung');
    if (!$hasPdoSqlsrv) {
        line('[SKIP] Testverbindung braucht pdo_sqlsrv.');
    } elseif ($server === '' || $database === '' || $user === '') {
        line('[SKIP] Bitte MSSQL_TEST_SERVER, MSSQL_TEST_DATABASE und MSSQL_TEST_USER setzen.');
    } else {
        $dsn = 'sqlsrv:Server='.$server.';Database='.$database.';TrustServerCertificate=1';
        try {
            $pdo = new PDO($dsn, $user, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $version = $pdo->query('SELECT @@VERSION AS version')->fetchColumn();
            line('[OK] Verbindung erfolgreich.');
            line('     '.shorten((string)$version, 220));
        } catch (Throwable $e) {
            line('[FAIL] Verbindung fehlgeschlagen: '.$e->getMessage());
            exit(1);
        }
    }
} else {
    line('');
    line('Optionale Testverbindung:');
    line('  MSSQL_TEST_SERVER="server,1433" MSSQL_TEST_DATABASE="db" MSSQL_TEST_USER="user" MSSQL_TEST_PASSWORD="pass" php tools/check-mssql-drivers.php');
}

exit($hasAnySqlServerDriver ? 0 : 1);

function line(string $message): void
{
    fwrite(STDOUT, $message."\n");
}

function status(bool $ok, string $name, string $label, bool $required = true): void
{
    $prefix = $ok ? '[OK]' : ($required ? '[FEHLT]' : '[INFO]');
    line(sprintf('  %-7s %-12s %s', $prefix, $name, $label));
}

function shorten(string $value, int $maxLength): string
{
    $value = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    if (strlen($value) <= $maxLength) {
        return $value;
    }
    return substr($value, 0, $maxLength - 3).'...';
}
