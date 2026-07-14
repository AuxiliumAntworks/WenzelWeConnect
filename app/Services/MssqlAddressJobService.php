<?php
namespace App\Services;

use App\Core\Audit;
use App\External\MssqlContacts;
use PDO;
use RuntimeException;
use Throwable;

final class MssqlAddressJobService
{
    private const TYPES = ['compare','save_mapping','fill_missing','bulk_save_mappings','bulk_fill_missing'];
    private const LOCK_NAME = 'weconnect_mssql_address_queue_v1';

    public static function ensureSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS mssql_address_jobs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_type VARCHAR(40) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'queued',
            payload_json LONGTEXT NOT NULL,
            result_json LONGTEXT NULL,
            progress_current INT NOT NULL DEFAULT 0,
            progress_total INT NOT NULL DEFAULT 0,
            message VARCHAR(1000) NULL,
            error_text TEXT NULL,
            created_by BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            started_at DATETIME NULL,
            finished_at DATETIME NULL,
            locked_at DATETIME NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_mssql_address_jobs_queue (status, id),
            KEY idx_mssql_address_jobs_user (created_by, id),
            KEY idx_mssql_address_jobs_type (job_type, status, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public static function enqueue(PDO $pdo, string $type, array $payload, int $userId): int
    {
        self::ensureSchema($pdo);
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException('Unbekannter MSSQL-Queuejob.');
        }
        if ($type === 'compare' && $userId > 0) {
            $cancel = $pdo->prepare("UPDATE mssql_address_jobs SET status='cancelled',message='Durch neueren Test ersetzt',finished_at=NOW(),updated_at=NOW() WHERE job_type='compare' AND status='queued' AND created_by=:user_id");
            $cancel->execute([':user_id'=>$userId]);
        }
        $stmt = $pdo->prepare("INSERT INTO mssql_address_jobs (job_type,status,payload_json,progress_current,progress_total,message,created_by,created_at,updated_at) VALUES (:job_type,'queued',:payload,0,0,:message,:created_by,NOW(),NOW())");
        $stmt->execute([
            ':job_type'=>$type,
            ':payload'=>self::encode($payload),
            ':message'=>self::typeLabel($type).' wartet auf Verarbeitung.',
            ':created_by'=>$userId > 0 ? $userId : null,
        ]);
        $jobId = (int)$pdo->lastInsertId();
        try { $pdo->exec("DELETE FROM mssql_address_jobs WHERE status IN ('completed','failed','cancelled') AND finished_at < DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 100"); } catch (Throwable) {}
        return $jobId;
    }

    public static function find(PDO $pdo, int $jobId): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare('SELECT * FROM mssql_address_jobs WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$jobId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::hydrate($row) : null;
    }

    public static function status(PDO $pdo, int $jobId): ?array
    {
        $job = self::find($pdo, $jobId);
        return $job ? self::statusData($job) : null;
    }

    public static function latestCompletedComparison(PDO $pdo): ?array
    {
        self::ensureSchema($pdo);
        $stmt = $pdo->query("SELECT * FROM mssql_address_jobs WHERE job_type='compare' AND status='completed' ORDER BY id DESC LIMIT 1");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
        return $row ? self::hydrate($row) : null;
    }

    public static function recent(PDO $pdo, int $limit = 12): array
    {
        self::ensureSchema($pdo);
        $limit = max(1, min(50, $limit));
        $stmt = $pdo->query('SELECT id,job_type,status,progress_current,progress_total,message,error_text,created_by,created_at,started_at,finished_at,updated_at FROM mssql_address_jobs ORDER BY id DESC LIMIT '.$limit);
        return array_map([self::class, 'hydrate'], $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : []);
    }

    public static function pendingCount(PDO $pdo): int
    {
        self::ensureSchema($pdo);
        return (int)($pdo->query("SELECT COUNT(*) FROM mssql_address_jobs WHERE status IN ('queued','running')")->fetchColumn() ?: 0);
    }

    public static function processNext(PDO $pdo, int $batchSize = 5): array
    {
        self::ensureSchema($pdo);
        $lockStmt = $pdo->query("SELECT GET_LOCK('".self::LOCK_NAME."',0)");
        if (!$lockStmt || (int)$lockStmt->fetchColumn() !== 1) {
            return ['ok'=>true,'status'=>'busy','message'=>'Ein MSSQL-Queuejob wird bereits verarbeitet.','pending'=>self::pendingCount($pdo)];
        }
        try {
            $pdo->exec("UPDATE mssql_address_jobs SET status='queued',message='Nach unterbrochener Verarbeitung erneut eingereiht',locked_at=NULL,updated_at=NOW() WHERE status='running' AND locked_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)");
            $pdo->beginTransaction();
            $stmt = $pdo->query("SELECT * FROM mssql_address_jobs WHERE status='queued' ORDER BY id ASC LIMIT 1 FOR UPDATE");
            $raw = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
            if (!$raw) {
                $pdo->commit();
                return ['ok'=>true,'status'=>'idle','message'=>'Keine MSSQL-Queuejobs offen.','pending'=>0];
            }
            $jobId = (int)$raw['id'];
            $claim = $pdo->prepare("UPDATE mssql_address_jobs SET status='running',started_at=COALESCE(started_at,NOW()),locked_at=NOW(),message='Wird verarbeitet',updated_at=NOW() WHERE id=:id");
            $claim->execute([':id'=>$jobId]);
            $pdo->commit();

            $job = self::hydrate($raw);
            try {
                self::dispatch($pdo, $job, max(1, min(20, $batchSize)));
            } catch (Throwable $e) {
                self::fail($pdo, $jobId, $e->getMessage());
            }
            $current = self::find($pdo, $jobId);
            return ['ok'=>true,'status'=>(string)($current['status'] ?? 'failed'),'job'=>$current ? self::statusData($current) : null,'pending'=>self::pendingCount($pdo)];
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            try { $pdo->query("SELECT RELEASE_LOCK('".self::LOCK_NAME."')"); } catch (Throwable) {}
        }
    }

    private static function dispatch(PDO $pdo, array $job, int $batchSize): void
    {
        $type = (string)$job['job_type'];
        if ($type === 'compare') { self::processComparison($pdo, $job); return; }
        if (in_array($type, ['save_mapping','fill_missing'], true)) { self::processSingle($pdo, $job, $type === 'save_mapping'); return; }
        self::processBulk($pdo, $job, $batchSize, $type === 'bulk_save_mappings');
    }

    private static function processComparison(PDO $pdo, array $job): void
    {
        $payload = $job['payload'];
        $result = MssqlContacts::compareAddresses(
            $pdo,
            max(25, min(2500, (int)($payload['limit'] ?? 250))),
            trim((string)($payload['search'] ?? '')),
            trim((string)($payload['status'] ?? 'all')),
            !empty($payload['include_unassigned'])
        );
        $automaticRows = [];
        $safeExternalFields = [
            'Shipping.net Kundennummer',
            'Shipping.net Adress-ID',
            'Translogica Kundennummer',
            'Translogica Adress-ID',
        ];
        foreach (($result['rows'] ?? []) as $comparisonRow) {
            $fillableFields = array_values(array_unique(array_map('strval', $comparisonRow['fillable_fields'] ?? [])));
            if (($comparisonRow['status'] ?? '') !== 'exact'
                || empty($comparisonRow['mapping_saved'])
                || (int)($comparisonRow['customer_id'] ?? 0) < 1
                || !$fillableFields
                || !empty($comparisonRow['blocked_fields'])
                || array_diff($fillableFields, $safeExternalFields)) {
                continue;
            }
            $hasExternalConflict = false;
            foreach (($comparisonRow['external_comparisons'] ?? []) as $externalComparison) {
                if (!empty($externalComparison['conflicting_customers'])
                    || ($externalComparison['status'] ?? '') === 'different') {
                    $hasExternalConflict = true;
                    break;
                }
            }
            if ($hasExternalConflict) { continue; }
            $automaticRows[] = [
                'customer_id'=>(int)$comparisonRow['customer_id'],
                'source_name'=>(string)($comparisonRow['source_name'] ?? 'Firma'),
                'source_company_raw'=>(string)($comparisonRow['source_company_raw'] ?? ''),
                'source_uid_raw'=>(string)($comparisonRow['source_uid_raw'] ?? ''),
                'source_address_hash'=>(string)($comparisonRow['source_address_hash'] ?? ''),
                'source_record_key'=>(string)($comparisonRow['source_record_key'] ?? ''),
            ];
        }
        $result['summary']['automatic_fill_queued'] = count($automaticRows);
        $scanned = (int)($result['summary']['scanned'] ?? count($result['rows'] ?? []));
        $message = 'Adress-Abgleich abgeschlossen.';
        if ($automaticRows) {
            $message .= ' '.count($automaticRows).' eindeutige Datensätze werden automatisch aufgefüllt.';
        }
        self::complete($pdo, (int)$job['id'], $result, $scanned, $scanned, $message);
        if ($automaticRows) {
            self::enqueue($pdo, 'bulk_fill_missing', [
                'search'=>trim((string)($payload['search'] ?? '')),
                'status'=>trim((string)($payload['status'] ?? 'all')),
                'limit'=>max(25, min(2500, (int)($payload['limit'] ?? 250))),
                'include_unassigned'=>!empty($payload['include_unassigned']),
                'automatic'=>true,
                'rows'=>$automaticRows,
                'cursor'=>0,
                'stats'=>['processed'=>0,'mappings'=>0,'fields'=>0,'skipped'=>0,'errors'=>0],
                'errors'=>[],
            ], (int)($job['created_by'] ?? 0));
        }
    }

    private static function processSingle(PDO $pdo, array $job, bool $mappingOnly): void
    {
        $result = self::fill($pdo, $job['payload'], (int)($job['created_by'] ?? 0), $mappingOnly, false);
        self::complete($pdo, (int)$job['id'], $result, 1, 1, $mappingOnly ? 'MSSQL-Zuordnung verarbeitet.' : 'Fehlende Daten verarbeitet.');
        self::enqueueRefreshComparison($pdo, $job);
    }

    private static function processBulk(PDO $pdo, array $job, int $batchSize, bool $mappingOnly): void
    {
        $payload = $job['payload'];
        if (!isset($payload['rows']) || !is_array($payload['rows'])) {
            $comparison = MssqlContacts::compareAddresses(
                $pdo,
                max(25, min(2500, (int)($payload['limit'] ?? 250))),
                trim((string)($payload['search'] ?? '')),
                'all',
                !empty($payload['include_unassigned'])
            );
            $rows = [];
            $skipped = 0;
            foreach (($comparison['rows'] ?? []) as $row) {
                if ((int)($row['customer_id'] ?? 0) < 1) { $skipped++; continue; }
                if ($mappingOnly && !empty($row['mapping_saved'])) { $skipped++; continue; }
                if (!$mappingOnly && !empty($row['mapping_saved']) && empty($row['fillable_fields'])) { $skipped++; continue; }
                $rows[] = [
                    'customer_id'=>(int)$row['customer_id'],
                    'source_name'=>(string)($row['source_name'] ?? 'Firma'),
                    'source_company_raw'=>(string)($row['source_company_raw'] ?? ''),
                    'source_uid_raw'=>(string)($row['source_uid_raw'] ?? ''),
                    'source_address_hash'=>(string)($row['source_address_hash'] ?? ''),
                    'source_record_key'=>(string)($row['source_record_key'] ?? ''),
                ];
            }
            $payload['rows'] = $rows;
            $payload['cursor'] = 0;
            $payload['stats'] = ['processed'=>0,'mappings'=>0,'fields'=>0,'skipped'=>$skipped,'errors'=>0];
            $payload['errors'] = [];
            self::requeue($pdo, (int)$job['id'], $payload, 0, count($rows), count($rows).' eindeutige Datensätze vorbereitet.');
            return;
        }

        $rows = $payload['rows'];
        $cursor = max(0, (int)($payload['cursor'] ?? 0));
        $stats = is_array($payload['stats'] ?? null) ? $payload['stats'] : ['processed'=>0,'mappings'=>0,'fields'=>0,'skipped'=>0,'errors'=>0];
        $errors = is_array($payload['errors'] ?? null) ? $payload['errors'] : [];
        $end = min(count($rows), $cursor + $batchSize);
        for ($index = $cursor; $index < $end; $index++) {
            $row = is_array($rows[$index] ?? null) ? $rows[$index] : [];
            try {
                $result = self::fill($pdo, $row, (int)($job['created_by'] ?? 0), $mappingOnly, true);
                $stats['processed'] = (int)($stats['processed'] ?? 0) + 1;
                if (!empty($result['mapping_changed'])) { $stats['mappings'] = (int)($stats['mappings'] ?? 0) + 1; }
                $stats['fields'] = (int)($stats['fields'] ?? 0) + count($result['changed'] ?? []) + count($result['external_changed'] ?? []) + (!empty($result['created_branch']) ? 1 : 0);
                if (!empty($result['external_blocked'])) {
                    $stats['errors'] = (int)($stats['errors'] ?? 0) + 1;
                    if (count($errors) < 3) { $errors[] = (string)($row['source_name'] ?? 'Firma').': '.implode(' ', $result['external_blocked']); }
                }
            } catch (Throwable $e) {
                $stats['errors'] = (int)($stats['errors'] ?? 0) + 1;
                if (count($errors) < 3) { $errors[] = (string)($row['source_name'] ?? 'Firma').': '.$e->getMessage(); }
            }
        }
        $payload['cursor'] = $end;
        $payload['stats'] = $stats;
        $payload['errors'] = $errors;
        if ($end < count($rows)) {
            self::requeue($pdo, (int)$job['id'], $payload, $end, count($rows), $end.' von '.count($rows).' Datensätzen verarbeitet.');
            return;
        }
        $result = ['stats'=>$stats,'errors'=>$errors];
        $message = 'Sammelaktion abgeschlossen: Verarbeitet '.$stats['processed'].', Zuordnungen '.$stats['mappings'].', Felder '.$stats['fields'].', übersprungen '.$stats['skipped'].', Fehler '.$stats['errors'].'.';
        self::complete($pdo, (int)$job['id'], $result, count($rows), count($rows), $message);
        self::enqueueRefreshComparison($pdo, $job);
    }

    private static function enqueueRefreshComparison(PDO $pdo, array $job): void
    {
        $payload = $job['payload'];
        self::enqueue($pdo, 'compare', [
            'search'=>trim((string)($payload['search'] ?? '')),
            'status'=>trim((string)($payload['status'] ?? 'all')),
            'limit'=>max(25, min(2500, (int)($payload['limit'] ?? 250))),
            'include_unassigned'=>!empty($payload['include_unassigned']),
        ], (int)($job['created_by'] ?? 0));
    }

    private static function fill(PDO $pdo, array $payload, int $userId, bool $mappingOnly, bool $bulk): array
    {
        $result = MssqlContacts::fillMissingAddressData(
            $pdo,
            (int)($payload['customer_id'] ?? 0),
            (string)($payload['source_company_raw'] ?? ''),
            (string)($payload['source_uid_raw'] ?? ''),
            (string)($payload['source_address_hash'] ?? ''),
            (string)($payload['source_record_key'] ?? ''),
            $userId,
            $mappingOnly
        );
        if (!empty($result['mapping_changed']) || !empty($result['changed']) || !empty($result['external_changed']) || !empty($result['created_branch'])) {
            Audit::change(
                'customer',
                (string)$result['customer_id'],
                $result['before'] ?? null,
                $result['after'] ?? null,
                $userId,
                $mappingOnly ? 'customer.mssql_mapping_saved' : 'customer.mssql_missing_data_filled',
                [
                    'table_name'=>'customers',
                    'record_id'=>(string)$result['customer_id'],
                    'bulk'=>$bulk,
                    'source'=>$result['source'] ?? [],
                    'changed_fields'=>array_merge($result['changed'] ?? [], $result['external_changed'] ?? [], !empty($result['created_branch']) ? ['customer_addresses.branch'] : []),
                ]
            );
        }
        return $result;
    }

    private static function requeue(PDO $pdo, int $jobId, array $payload, int $current, int $total, string $message): void
    {
        $stmt = $pdo->prepare("UPDATE mssql_address_jobs SET status='queued',payload_json=:payload,progress_current=:current,progress_total=:total,message=:message,locked_at=NULL,updated_at=NOW() WHERE id=:id");
        $stmt->execute([':payload'=>self::encode($payload),':current'=>$current,':total'=>$total,':message'=>$message,':id'=>$jobId]);
    }

    private static function complete(PDO $pdo, int $jobId, array $result, int $current, int $total, string $message): void
    {
        $stmt = $pdo->prepare("UPDATE mssql_address_jobs SET status='completed',result_json=:result,progress_current=:current,progress_total=:total,message=:message,error_text=NULL,locked_at=NULL,finished_at=NOW(),updated_at=NOW() WHERE id=:id");
        $stmt->execute([':result'=>self::encode($result),':current'=>$current,':total'=>$total,':message'=>$message,':id'=>$jobId]);
    }

    private static function fail(PDO $pdo, int $jobId, string $error): void
    {
        $stmt = $pdo->prepare("UPDATE mssql_address_jobs SET status='failed',message='Verarbeitung fehlgeschlagen',error_text=:error,locked_at=NULL,finished_at=NOW(),updated_at=NOW() WHERE id=:id");
        $stmt->execute([':error'=>mb_substr($error, 0, 60000, 'UTF-8'),':id'=>$jobId]);
    }

    private static function hydrate(array $row): array
    {
        $row['id'] = (int)($row['id'] ?? 0);
        $row['created_by'] = (int)($row['created_by'] ?? 0);
        $row['progress_current'] = (int)($row['progress_current'] ?? 0);
        $row['progress_total'] = (int)($row['progress_total'] ?? 0);
        $row['payload'] = self::decode((string)($row['payload_json'] ?? ''));
        $row['result'] = self::decode((string)($row['result_json'] ?? ''));
        return $row;
    }

    private static function statusData(array $job): array
    {
        return [
            'id'=>(int)($job['id'] ?? 0),
            'job_type'=>(string)($job['job_type'] ?? ''),
            'status'=>(string)($job['status'] ?? ''),
            'progress_current'=>(int)($job['progress_current'] ?? 0),
            'progress_total'=>(int)($job['progress_total'] ?? 0),
            'message'=>(string)($job['message'] ?? ''),
            'error_text'=>(string)($job['error_text'] ?? ''),
            'updated_at'=>(string)($job['updated_at'] ?? ''),
        ];
    }

    private static function encode(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json)) { throw new RuntimeException('MSSQL-Queuedaten konnten nicht serialisiert werden.'); }
        return $json;
    }

    private static function decode(string $json): array
    {
        if (trim($json) === '') { return []; }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'compare' => 'Adress-Abgleich',
            'save_mapping' => 'Zuordnung speichern',
            'fill_missing' => 'Fehlende Daten ergänzen',
            'bulk_save_mappings' => 'Alle Zuordnungen speichern',
            'bulk_fill_missing' => 'Alle fehlenden Daten ergänzen',
            default => $type,
        };
    }
}
