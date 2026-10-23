<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Core/AuditedPDO.php';
require_once dirname(__DIR__).'/app/Core/AuditedPDOStatement.php';
require_once dirname(__DIR__).'/app/Core/DatabaseSchema.php';
require_once dirname(__DIR__).'/app/Core/Audit.php';
require_once dirname(__DIR__).'/app/Core/PublicErrorReference.php';

use App\Core\{AuditedPDO, AuditedPDOStatement, PublicErrorReference};

function expectPasswordProtection(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

// Exercise argument-bearing traces even if production disables them globally.
$oldIgnore = ini_set('zend.exception_ignore_args', '0');
$oldLength = ini_set('zend.exception_string_param_max_len', '4096');
$oldLog = ini_get('error_log');
$log = tempnam(sys_get_temp_dir(), 'pdo-secret-test-');
expectPasswordProtection(is_string($log), 'Could not allocate isolated test log');
ini_set('error_log', $log);

try {
    expectPasswordProtection(ini_get('zend.exception_ignore_args') === '0', 'Trace arguments must be enabled');
    $missingDirectory = $log.'-missing';
    // No remote server: missing driver, local SQLite path, regular file instead of a socket.
    $dsns = ['weconnect_missing_driver:test', 'sqlite:'.$missingDirectory.'/db.sqlite'];
    if (in_array('mysql', PDO::getAvailableDrivers(), true)) {
        $dsns[] = 'mysql:unix_socket='.$log.';dbname=synthetic';
    }
    foreach (['SyntheticDbPassword42', "Synthetic'\";=ä\\Pass42"] as $password) {
        foreach ($dsns as $dsn) {
            foreach ([false, true] as $named) {
                try {
                    if ($named) {
                        new AuditedPDO(dsn: $dsn, username: 'synthetic_user', password: $password);
                    } else {
                        new AuditedPDO($dsn, 'synthetic_user', $password);
                    }
                    throw new RuntimeException('Expected connection failure');
                } catch (PDOException $error) {
                    $wrapperFound = false;
                    foreach ($error->getTrace() as $frame) {
                        if (($frame['class'] ?? '') === AuditedPDO::class && $frame['function'] === '__construct') {
                            $wrapperFound = true;
                            expectPasswordProtection(($frame['args'][2] ?? null) instanceof SensitiveParameterValue, 'Wrapper exposes password in trace arguments');
                            expectPasswordProtection($frame['args'][0] === $dsn, 'Diagnostic DSN changed');
                        }
                    }
                    expectPasswordProtection($wrapperFound, 'Constructor frame missing from trace');
                    foreach ([$error->getTraceAsString(), (string)$error, print_r($error->getTrace(), true)] as $text) {
                        expectPasswordProtection(!str_contains($text, $password), 'Password leaked in exception representation');
                    }
                    $reference = PublicErrorReference::record($error, 'Synthetic database failure');
                    $logged = file_get_contents($log);
                    expectPasswordProtection(!str_contains($logged, $password), 'Password leaked through real error logger');
                    expectPasswordProtection(str_contains($logged, $reference) && str_contains($logged, $error->getMessage()), 'Error reference or diagnostic message lost');
                }
            }
        }
    }

    // A successful connection keeps options, defaults, audit state and statements.
    foreach ([null, '', 'SyntheticSuccessPassword42'] as $password) {
        $pdo = new AuditedPDO('sqlite::memory:', null, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        expectPasswordProtection($pdo->auditEnabled(), 'Audit unexpectedly disabled');
        $statement = $pdo->prepare('SELECT :value AS result');
        expectPasswordProtection($statement instanceof AuditedPDOStatement, 'Audited statement class lost');
        expectPasswordProtection($statement->execute(['value' => 'unchanged']) && $statement->fetch() === ['result' => 'unchanged'], 'Prepared query or fetch options changed');
    }
    $pdo = new AuditedPDO('sqlite::memory:');
    expectPasswordProtection((int)$pdo->query('SELECT 42')->fetchColumn() === 42, 'Default connection changed');
    echo "AuditedPDO password protection: argument-bearing traces, real error log, positional/named calls, driver failures and successful queries passed.\n";
} finally {
    ini_set('error_log', $oldLog);
    if ($oldIgnore !== false) { ini_set('zend.exception_ignore_args', $oldIgnore); }
    if ($oldLength !== false) { ini_set('zend.exception_string_param_max_len', $oldLength); }
    unlink($log);
}
