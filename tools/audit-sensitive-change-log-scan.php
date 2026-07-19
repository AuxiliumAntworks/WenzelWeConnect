<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur fuer die CLI gedacht.\n");
}

$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;

Env::load($root.'/.env');
$remote = in_array('--remote', $argv, true);
$verbose = in_array('--verbose', $argv, true);

try {
    if ($remote) {
        $host = trim((string)Env::get('DB_HOST_REMOTE', ''));
        $port = trim((string)Env::get('DB_PORT_REMOTE', '3306')) ?: '3306';
        $database = trim((string)Env::get('DB_DATABASE_REMOTE', ''));
        $username = trim((string)Env::get('DB_USERNAME_REMOTE', ''));
        if ($host === '' || $database === '' || $username === '') {
            throw new RuntimeException('Remote-DB-Konfiguration ist unvollständig.');
        }
        $pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            $username,
            (string)Env::get('DB_PASSWORD_REMOTE', ''),
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
        );
    } else {
        $pdo = Database::pdo();
    }

    $columns = ['before_data', 'after_data', 'changed_fields', 'meta_data'];
    $lastId = 0;
    $findingCount = 0;
    $pathCounts = [];
    $pathSampleIds = [];
    do {
        $statement = $pdo->prepare('SELECT id,'.implode(',', $columns).' FROM change_logs WHERE id>:last_id ORDER BY id LIMIT 250');
        $statement->execute([':last_id'=>$lastId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $lastId = max($lastId, (int)$row['id']);
            $rowFindings = [];
            foreach ($columns as $column) {
                $decoded = json_decode((string)($row[$column] ?? ''), true);
                if (!is_array($decoded)) { continue; }
                scanSensitiveAuditValue($decoded, $column, $rowFindings, (int)$row['id']);
            }
            foreach ($rowFindings as $finding) {
                $path = (string)$finding['path'];
                $pathCounts[$path] = ($pathCounts[$path] ?? 0) + 1;
                if (count($pathSampleIds[$path] ?? []) < 10) {
                    $pathSampleIds[$path][(int)$finding['id']] = (int)$finding['id'];
                }
                if ($verbose) { fwrite(STDOUT, 'change_log #'.$finding['id'].' · '.$path."\n"); }
                $findingCount++;
            }
        }
        $batchCount = count($rows);
        unset($rows, $statement);
    } while ($lastId > 0 && $batchCount === 250);

    ksort($pathCounts);
    foreach ($pathCounts as $path => $count) {
        fwrite(STDOUT, $path.' · '.$count.' Treffer · Beispiel-IDs: '.implode(', ', $pathSampleIds[$path] ?? [])."\n");
    }
    fwrite(STDOUT, $findingCount.' sensible Fundstelle(n) erkannt; Werte wurden nicht ausgegeben oder verändert.'."\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Scan fehlgeschlagen: '.$exception->getMessage()."\n");
    exit(1);
}

function scanSensitiveAuditValue(mixed $value, string $path, array &$findings, int $logId): void
{
    if (!is_array($value)) { return; }
    $settingKey = $value['setting_key'] ?? null;
    if (is_scalar($settingKey) && Audit::isSensitiveOfferSettingKey((string)$settingKey)
        && array_key_exists('setting_value', $value)) {
        $findings[] = ['id'=>$logId, 'path'=>$path.'.setting_value'];
    }
    foreach ($value as $key => $child) {
        $keyText = (string)$key;
        $childPath = $path.'.'.$keyText;
        $sensitiveKey = preg_match('/(^|_)(password_hash|passwd_hash|secret|access_token|refresh_token|api_key|private_key|credential|csrf_token|remember_token)(_|$)/i', $keyText) === 1;
        $hashValue = is_string($child) && preg_match('/^\$(?:2[aby]|argon2(?:i|id))\$/', $child) === 1;
        $sensitiveSettingValue = $keyText === 'setting_value'
            && is_scalar($settingKey)
            && Audit::isSensitiveOfferSettingKey((string)$settingKey);
        if ($sensitiveKey || $hashValue || $sensitiveSettingValue) {
            if ($sensitiveSettingValue) { continue; }
            $findings[] = ['id'=>$logId, 'path'=>$childPath];
            continue;
        }
        if (is_array($child)) { scanSensitiveAuditValue($child, $childPath, $findings, $logId); }
    }
}
