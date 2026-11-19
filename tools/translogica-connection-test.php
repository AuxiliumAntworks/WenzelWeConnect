<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

/**
 * Verbindungstest Translogica (Microsoft SQL Server) – nur lesend.
 *
 * Nur vom WeConnect-Host erreichbar (IP-Freigabe). Auf dem Server mit Plesk-PHP 8.5
 * aufrufen – nur dieses hat sqlsrv/pdo_sqlsrv (das SSH-Standard-php nicht):
 *   /opt/plesk/php/8.5/bin/php tools/translogica-connection-test.php
 * Das Kennwort wird verdeckt abgefragt; alternativ TL_PASSWORD setzen.
 * Liest keine .env und schreibt nichts.
 *
 * Optionale Übersteuerung per Umgebungsvariable:
 *   TL_HOST (80.122.187.250), TL_PORT (51170), TL_INSTANCE (TL),
 *   TL_DATABASE (master), TL_USER (tl_reader), TL_TIMEOUT (10)
 *
 * Das Kennwort wird weder gespeichert noch ausgegeben.
 */

$host     = getenv('TL_HOST') ?: '80.122.187.250';
$port     = (int) (getenv('TL_PORT') ?: 51170);
$instance = getenv('TL_INSTANCE') ?: 'TL';
$database = getenv('TL_DATABASE') ?: 'master';
$user     = getenv('TL_USER') ?: 'tl_reader';
$timeout  = (int) (getenv('TL_TIMEOUT') ?: 10);

function out(string $label, string $value): void
{
    printf("  %-22s %s\n", $label . ':', $value);
}

function readPassword(): string
{
    $env = getenv('TL_PASSWORD');
    if ($env !== false && $env !== '') {
        return $env;
    }
    fwrite(STDOUT, "Kennwort für den Datenbankbenutzer: ");
    $tty = stream_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    $pw = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
    }
    fwrite(STDOUT, "\n");
    return $pw;
}

echo "Translogica – Verbindungstest\n";
out('Server', "$host\\$instance");
out('Port', (string) $port);
out('Datenbank', $database);
out('Benutzer', $user);
echo "\n";

// 1) TCP-Erreichbarkeit
echo "[1] TCP-Verbindung zu $host:$port …\n";
$t0 = microtime(true);
$sock = @fsockopen($host, $port, $errno, $errstr, $timeout);
if ($sock === false) {
    out('Ergebnis', "FEHLER – $errstr ($errno)");
    echo "\nPort nicht erreichbar (Firewall, VPN oder IP-Freigabe prüfen). Abbruch.\n";
    exit(2);
}
fclose($sock);
out('Ergebnis', sprintf('OK (%.0f ms)', (microtime(true) - $t0) * 1000));

// 2) Treiber wählen
$drivers = PDO::getAvailableDrivers();
if (in_array('sqlsrv', $drivers, true)) {
    $driver = 'sqlsrv';
    $dsn = sprintf('sqlsrv:Server=%s,%d;Database=%s;LoginTimeout=%d;Encrypt=yes;TrustServerCertificate=yes',
        $host, $port, $database, $timeout);
} elseif (in_array('dblib', $drivers, true)) {
    $driver = 'dblib';
    // Bei festem Port wird der Instanzname nicht benötigt (kein SQL-Browser-Lookup).
    $dsn = sprintf('dblib:host=%s:%d;dbname=%s;charset=UTF-8', $host, $port, $database);
} elseif (in_array('odbc', $drivers, true)) {
    $driver = 'odbc';
    $odbcDriver = getenv('TL_ODBC_DRIVER') ?: 'ODBC Driver 18 for SQL Server';
    $dsn = sprintf('odbc:Driver={%s};Server=%s,%d;Database=%s;Encrypt=yes;TrustServerCertificate=yes',
        $odbcDriver, $host, $port, $database);
} else {
    echo "\nKein SQL-Server-PDO-Treiber (sqlsrv, dblib, odbc) verfügbar. Abbruch.\n";
    exit(3);
}

echo "\n[2] Anmeldung über PDO-Treiber '$driver' …\n";
$password = readPassword();

try {
    $t0 = microtime(true);
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    if ($driver !== 'sqlsrv') {
        $options[PDO::ATTR_TIMEOUT] = $timeout;
    }
    $pdo = new PDO($dsn, $user, $password, $options);
    unset($password);
    out('Ergebnis', sprintf('OK (%.0f ms)', (microtime(true) - $t0) * 1000));
} catch (PDOException $e) {
    out('Ergebnis', 'FEHLER');
    out('Meldung', $e->getMessage());
    exit(4);
}

// 3) Lesende Prüfabfragen
echo "\n[3] Prüfabfragen (nur lesend) …\n";
try {
    $info = $pdo->query(
        "SELECT CAST(SERVERPROPERTY('ServerName') AS nvarchar(128))     AS server_name,
                CAST(SERVERPROPERTY('ProductVersion') AS nvarchar(128)) AS product_version,
                CAST(SERVERPROPERTY('Edition') AS nvarchar(128))        AS edition,
                DB_NAME()                                               AS current_db,
                SUSER_SNAME()                                           AS login_name,
                SYSDATETIME()                                           AS server_time"
    )->fetch(PDO::FETCH_ASSOC);
    foreach ($info as $k => $v) {
        out($k, (string) $v);
    }

    echo "\n  Sichtbare Datenbanken:\n";
    $rows = $pdo->query(
        "SELECT name, state_desc FROM sys.databases
          WHERE HAS_DBACCESS(name) = 1 ORDER BY name"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        printf("    - %s (%s)\n", $r['name'], $r['state_desc']);
    }
    if ($rows === []) {
        echo "    (keine)\n";
    }
} catch (PDOException $e) {
    out('Fehler', $e->getMessage());
    exit(5);
}

echo "\nVerbindungstest erfolgreich.\n";
exit(0);
