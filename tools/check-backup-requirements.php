<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$configFile = getenv('WECONNECT_BACKUP_CONFIG') ?: $root.'/.backup.env';
$errors = 0;
$warnings = 0;
$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    $tokenFile = __DIR__.'/backup-requirements-check.token';
    $expectedToken = defined('WECONNECT_BACKUP_CHECK_TOKEN')
        ? trim((string)constant('WECONNECT_BACKUP_CHECK_TOKEN'))
        : (is_readable($tokenFile) ? trim((string)file_get_contents($tokenFile)) : '');
    $providedToken = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
    if (strlen($expectedToken) < 32 || !hash_equals($expectedToken, $providedToken)) {
        http_response_code(404);
        echo "Nicht gefunden.\n";
        exit(2);
    }
}

$arguments = $isCli ? array_slice($argv, 1) : [];
foreach ($arguments as $argument) {
    if ($argument === '--help' || $argument === '-h') {
        line('Verwendung: php tools/check-backup-requirements.php [--config=/absoluter/pfad/backup.env]');
        exit(0);
    }
    if (str_starts_with($argument, '--config=')) {
        $configFile = substr($argument, strlen('--config='));
        continue;
    }
    line('[FEHLER] Unbekannte Option: '.$argument);
    exit(2);
}

$config = readEnvFile($configFile);
$appRoot = absoluteConfiguredPath($config['WECONNECT_ROOT'] ?? '', $root);
$appEnv = absoluteConfiguredPath($config['ENV_FILE'] ?? '', $appRoot.'/.env');
$workDir = absoluteConfiguredPath($config['BACKUP_WORK_DIR'] ?? '', sys_get_temp_dir().'/weconnect-backup');
$localBackupDir = absoluteConfiguredPath($config['LOCAL_BACKUP_DIR'] ?? '', '');
$passwordFile = absoluteConfiguredPath($config['ARCHIVE_PASSWORD_FILE'] ?? '', '');
$keepLocal = strtolower(trim($config['KEEP_LOCAL_AFTER_UPLOAD'] ?? 'false')) === 'true';

line('WeConnect Backup – PHP-8.5-Hostprüfung');
line(str_repeat('=', 42));
line('PHP-Binary: '.PHP_BINARY);
line('PHP-Version: '.PHP_VERSION);
line('Betriebssystem: '.PHP_OS_FAMILY.' / '.php_uname('m'));
line('Benutzer: '.currentUser());
line('Projekt: '.$appRoot);
line('');

required(version_compare(PHP_VERSION, '8.5.0', '>='), 'PHP 8.5 oder neuer');
required(is_file($configFile) && is_readable($configFile), 'Backup-Konfiguration lesbar: '.$configFile);
required(is_dir($appRoot) && is_readable($appRoot), 'Projektverzeichnis lesbar');
required(is_file($appEnv) && is_readable($appEnv), 'Anwendungsdatei .env lesbar');

line('');
line('PHP-Erweiterungen');
foreach (
    [
        'pdo' => true,
        'pdo_mysql' => true,
        'json' => true,
        'openssl' => true,
        'mbstring' => false,
        'curl' => false,
        'zip' => false,
    ] as $extension => $isRequired
) {
    status(extension_loaded($extension), $extension, $isRequired);
}

$pdoDrivers = class_exists(PDO::class) ? PDO::getAvailableDrivers() : [];
required(in_array('mysql', $pdoDrivers, true), 'PDO-Treiber mysql verfügbar');

line('');
line('PHP-Prozessfunktionen');
$disabledFunctions = disabledFunctions();
foreach (['proc_open', 'exec', 'shell_exec'] as $function) {
    $available = function_exists($function) && !isset($disabledFunctions[$function]);
    status($available, $function, false);
}
if (!function_exists('proc_open') || isset($disabledFunctions['proc_open'])) {
    warning('proc_open ist gesperrt. Das Backup kann trotzdem direkt als Bash-Cronjob laufen.');
}

line('');
line('Externe Programme');
$executables = [];
$executables['bash'] = commandStatus('Bash', configuredCommand($config, 'BASH_BIN'), ['bash'], true);
$executables['dump'] = commandStatus(
    'MariaDB/MySQL-Dump',
    configuredCommand($config, 'MYSQL_DUMP_BIN'),
    ['mariadb-dump', 'mysqldump'],
    true
);
$executables['rclone'] = commandStatus(
    'OneDrive-Übertragung',
    configuredCommand($config, 'RCLONE_BIN'),
    ['rclone'],
    true
);

if ($passwordFile !== '') {
    required(is_file($passwordFile) && is_readable($passwordFile), 'ZIP-Kennwortdatei lesbar');
    if (is_file($passwordFile) && filesize($passwordFile) === 0) {
        failure('ZIP-Kennwortdatei ist leer.');
    }
    $executables['archive'] = commandStatus(
        'AES-256-ZIP',
        configuredCommand($config, 'SEVEN_ZIP_BIN'),
        ['7zz', '7z'],
        true
    );
} else {
    warning('ZIP-Verschlüsselung ist nicht aktiviert; das Dateiarchiv enthält die .env.');
    $executables['zip'] = commandStatus('ZIP-Erstellung', configuredCommand($config, 'ZIP_BIN'), ['zip'], true);
    $executables['unzip'] = commandStatus('ZIP-Prüfung', '', ['unzip'], true);
}

$executables['sha256'] = commandStatus(
    'SHA-256-Prüfsummen',
    configuredCommand($config, 'SHA256_BIN'),
    ['sha256sum', 'shasum'],
    true
);
foreach (['mktemp', 'grep', 'awk', 'df', 'date', 'tail'] as $utility) {
    commandStatus($utility, '', [$utility], true);
}

line('');
line('Dateisystem');
checkWritableDirectory($workDir, 'Arbeitsverzeichnis', $appRoot);
if ($keepLocal) {
    if ($localBackupDir === '') {
        failure('KEEP_LOCAL_AFTER_UPLOAD=true, aber LOCAL_BACKUP_DIR fehlt.');
    } else {
        checkWritableDirectory($localBackupDir, 'Lokales Backup-Verzeichnis', $appRoot);
    }
}

$freeBytes = @disk_free_space($workDir);
if (is_float($freeBytes)) {
    success('Freier Speicher im Arbeitsverzeichnis: '.formatBytes($freeBytes));
} else {
    warning('Freier Speicher im Arbeitsverzeichnis konnte nicht bestimmt werden.');
}

line('');
line('Backup-Skript');
$backupScript = $root.'/tools/backup-to-onedrive.sh';
required(is_file($backupScript) && is_readable($backupScript), 'Backup-Skript vorhanden und lesbar');
if (is_file($backupScript) && !is_executable($backupScript)) {
    warning('Backup-Skript ist nicht ausführbar; chmod 700 tools/backup-to-onedrive.sh ausführen.');
} elseif (is_file($backupScript)) {
    success('Backup-Skript ist ausführbar.');
}

if (($executables['bash'] ?? null) !== null && canRunProcesses()) {
    $result = runProcess([$executables['bash'], '-n', $backupScript]);
    if ($result['exit_code'] === 0) {
        success('Bash-Syntax des Backup-Skripts ist gültig.');
    } else {
        failure('Bash-Syntaxprüfung fehlgeschlagen: '.lastLine($result['stderr']));
    }
} else {
    warning('Bash-Syntaxprüfung konnte innerhalb von PHP nicht ausgeführt werden.');
}

if (($executables['rclone'] ?? null) !== null && canRunProcesses()) {
    $remote = trim($config['RCLONE_REMOTE'] ?? 'onedrive');
    $result = runProcess([$executables['rclone'], 'listremotes']);
    $remotes = preg_split('/\R/', trim($result['stdout'])) ?: [];
    if ($result['exit_code'] === 0 && in_array($remote.':', $remotes, true)) {
        success('rclone-Remote ist eingerichtet: '.$remote.':');
    } else {
        failure('rclone-Remote fehlt: '.$remote.':');
    }
} elseif (($executables['rclone'] ?? null) !== null) {
    warning('rclone ist vorhanden, kann aus PHP aber nicht testweise aufgerufen werden.');
}

line('');
line(sprintf('Ergebnis: %d Fehler, %d Warnung(en).', $errors, $warnings));
if ($errors === 0) {
    line('Der Host erfüllt die lokal prüfbaren Voraussetzungen. Als Nächstes das Backup einmal mit --local-only testen.');
}
exit($errors === 0 ? 0 : 1);

function line(string $message): void
{
    if (defined('STDOUT')) {
        fwrite(STDOUT, $message."\n");
    } else {
        echo $message."\n";
    }
}

function success(string $message): void
{
    line('[OK]      '.$message);
}

function warning(string $message): void
{
    global $warnings;
    $warnings++;
    line('[WARNUNG] '.$message);
}

function failure(string $message): void
{
    global $errors;
    $errors++;
    line('[FEHLER]  '.$message);
}

function required(bool $condition, string $message): void
{
    if ($condition) {
        success($message);
    } else {
        failure($message);
    }
}

function status(bool $available, string $name, bool $required): void
{
    if ($available) {
        success($name);
    } elseif ($required) {
        failure($name.' fehlt.');
    } else {
        warning($name.' fehlt (optional).');
    }
}

/** @return array<string, true> */
function disabledFunctions(): array
{
    $disabled = array_filter(array_map('trim', explode(',', (string)ini_get('disable_functions'))));
    return array_fill_keys($disabled, true);
}

/** @return array<string, string> */
function readEnvFile(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }
    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key)) {
            continue;
        }
        $values[$key] = trim(trim($value), "\"'");
    }
    return $values;
}

function absoluteConfiguredPath(string $configured, string $default): string
{
    $configured = trim($configured);
    return $configured !== '' ? $configured : $default;
}

function configuredCommand(array $config, string $key): string
{
    return trim((string)($config[$key] ?? ''));
}

/** @param list<string> $fallbacks */
function commandStatus(string $label, string $configured, array $fallbacks, bool $required): ?string
{
    $candidates = $configured !== '' ? [$configured] : $fallbacks;
    foreach ($candidates as $candidate) {
        $executable = findExecutable($candidate);
        if ($executable !== null) {
            success($label.': '.$executable);
            return $executable;
        }
    }
    $message = $label.' fehlt (gesucht: '.implode(', ', $candidates).').';
    if ($required) {
        failure($message);
    } else {
        warning($message);
    }
    return null;
}

function findExecutable(string $command): ?string
{
    if ($command === '') {
        return null;
    }
    if (str_contains($command, DIRECTORY_SEPARATOR)) {
        $real = realpath($command);
        return $real !== false && is_file($real) && is_executable($real) ? $real : null;
    }
    $path = getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin';
    foreach (explode(PATH_SEPARATOR, $path) as $directory) {
        $candidate = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$command;
        if (is_file($candidate) && is_executable($candidate)) {
            return realpath($candidate) ?: $candidate;
        }
    }
    return null;
}

function checkWritableDirectory(string $directory, string $label, string $appRoot): void
{
    if ($directory === '') {
        failure($label.' ist nicht konfiguriert.');
        return;
    }
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        failure($label.' kann nicht angelegt werden: '.$directory);
        return;
    }
    if (!is_writable($directory)) {
        failure($label.' ist nicht beschreibbar: '.$directory);
        return;
    }
    $testFile = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'.write-test-'.bin2hex(random_bytes(6));
    if (@file_put_contents($testFile, 'ok', LOCK_EX) === false) {
        failure($label.' besteht den Schreibtest nicht: '.$directory);
        return;
    }
    @unlink($testFile);
    success($label.' ist beschreibbar: '.$directory);
    $directoryReal = realpath($directory);
    $rootReal = realpath($appRoot);
    if ($directoryReal !== false && $rootReal !== false && pathInside($directoryReal, $rootReal)) {
        failure($label.' darf nicht innerhalb des Projektverzeichnisses liegen.');
    }
}

function pathInside(string $child, string $parent): bool
{
    $separator = DIRECTORY_SEPARATOR;
    return str_starts_with(rtrim($child, $separator).$separator, rtrim($parent, $separator).$separator);
}

function canRunProcesses(): bool
{
    $disabled = disabledFunctions();
    return function_exists('proc_open') && !isset($disabled['proc_open']);
}

/** @param list<string> $command @return array{exit_code:int, stdout:string, stderr:string} */
function runProcess(array $command): array
{
    $pipes = [];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        return ['exit_code' => 127, 'stdout' => '', 'stderr' => 'Prozess konnte nicht gestartet werden.'];
    }
    $stdout = stream_get_contents($pipes[1]) ?: '';
    $stderr = stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['exit_code' => proc_close($process), 'stdout' => $stdout, 'stderr' => $stderr];
}

function currentUser(): string
{
    if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
        $info = posix_getpwuid(posix_geteuid());
        if (is_array($info) && isset($info['name'])) {
            return (string)$info['name'];
        }
    }
    return getenv('USER') ?: 'unbekannt';
}

function formatBytes(float $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $index = 0;
    while ($bytes >= 1024 && $index < count($units) - 1) {
        $bytes /= 1024;
        $index++;
    }
    return number_format($bytes, $index === 0 ? 0 : 1, ',', '.').' '.$units[$index];
}

function lastLine(string $value): string
{
    $lines = preg_split('/\R/', trim($value)) ?: [];
    return $lines !== [] ? (string)end($lines) : 'keine Detailmeldung';
}
