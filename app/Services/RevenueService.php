<?php
namespace App\Services;

use App\Core\AuditedPDO;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class RevenueService
{
    public const SOURCES = [
        'shippingnet' => 'Shipping.net',
        'translogica' => 'Translogica',
    ];

    public static function isReady(PDO $pdo): bool
    {
        foreach (['customer_external_ids','revenue_import_profiles','revenue_import_files','revenue_facts','revenue_import_errors'] as $table) {
            try {
                $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
                if (!$stmt || !$stmt->fetchColumn()) { return false; }
            } catch (Throwable) { return false; }
        }
        return true;
    }

    public static function rootDirectory(): string
    {
        $configured = trim((string)($_ENV['REVENUE_IMPORT_DIR'] ?? getenv('REVENUE_IMPORT_DIR') ?: ''));
        if ($configured !== '') { return rtrim($configured, '/\\'); }
        return dirname(__DIR__, 2) . '/import/import_sn';
    }

    public static function ensureDirectories(?string $root = null): array
    {
        $root = $root ?: self::rootDirectory();
        $paths = [
            'root' => $root,
            'processing' => $root . '/processing',
            'archive' => $root . '/archive',
            'error' => $root . '/error',
        ];
        foreach ($paths as $path) {
            if (!is_dir($path) && !@mkdir($path, 0770, true) && !is_dir($path)) {
                throw new RuntimeException('Importverzeichnis konnte nicht angelegt werden: ' . $path);
            }
        }
        return $paths;
    }

    public static function normalizeSource(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '', $value) ?: '';
        if (in_array($value, ['shippingnet','shipping','sn'], true)) { return 'shippingnet'; }
        if (in_array($value, ['translogica','translogic','tl'], true)) { return 'translogica'; }
        return '';
    }

    public static function sourceLabel(string $source): string
    {
        return self::SOURCES[$source] ?? ($source !== '' ? $source : 'Unbekannt');
    }

    public static function scanAndImport(PDO $pdo, int $userId = 0, ?string $root = null): array
    {
        $paths = self::ensureDirectories($root);
        $lockHandle = fopen($paths['root'] . '/.revenue-import.lock', 'c');
        if (!$lockHandle) { throw new RuntimeException('Importsperre konnte nicht geöffnet werden.'); }
        if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
            fclose($lockHandle);
            return [['ok'=>true,'skipped'=>true,'status'=>'locked','message'=>'Ein anderer Umsatzimport läuft bereits.']];
        }
        try {
            $minAge = max(0, (int)($_ENV['REVENUE_IMPORT_MIN_AGE_SECONDS'] ?? getenv('REVENUE_IMPORT_MIN_AGE_SECONDS') ?: 60));
            $files = [];
            $results = [];
            foreach (glob($paths['root'] . '/*.{csv,CSV}', GLOB_BRACE) ?: [] as $file) {
                if (!is_file($file) || (int)(filesize($file) ?: 0) <= 0) { continue; }
                $age = time() - (int)(filemtime($file) ?: time());
                if ($age < $minAge) {
                    $results[] = ['ok'=>true,'skipped'=>true,'status'=>'waiting','file'=>basename($file),'message'=>'Datei wird noch geschrieben oder ist jünger als die Sicherheitswartezeit.'];
                    continue;
                }
                $files[] = $file;
            }
            usort($files, static function (string $a, string $b): int {
                // OrgUnits zuerst verarbeiten, damit SN-Kundennummern und Projektadressen
                // bereits vorhanden sind, bevor Shipments derselben Lieferung importiert werden.
                $aOrgUnits = ShippingnetCompanyImportService::looksLikeOrgUnitsFile($a);
                $bOrgUnits = ShippingnetCompanyImportService::looksLikeOrgUnitsFile($b);
                if ($aOrgUnits !== $bOrgUnits) { return $aOrgUnits ? -1 : 1; }
                return strnatcasecmp(basename($a), basename($b));
            });
            foreach ($files as $file) {
                try {
                    if (ShippingnetCompanyImportService::looksLikeOrgUnitsFile($file)) {
                        $results[] = ShippingnetCompanyImportService::importFile($pdo, $file, $userId, true, $paths, false);
                    } else {
                        $results[] = self::importFile($pdo, $file, $userId, true, $paths, true);
                    }
                } catch (Throwable $e) {
                    $results[] = ['ok'=>false,'file'=>basename($file),'error'=>self::exceptionDiagnostic($e)];
                }
            }
            return $results;
        } finally {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }
    }

    public static function previewFile(PDO $pdo, string $file, ?int $profileId = null, int $limit = 10): array
    {
        if (!is_file($file)) { throw new RuntimeException('Datei wurde nicht gefunden.'); }
        [$delimiter, $encoding, $header] = self::inspectFile($file);
        $stage = 'profile_detection';
        $profile = $profileId ? self::profileById($pdo, $profileId) : self::detectProfile($pdo, basename($file), $header);
        if (!$profile) {
            return ['ok'=>false,'profile'=>null,'delimiter'=>$delimiter,'encoding'=>$encoding,'header'=>$header,'rows'=>[],'error'=>'Kein passendes Importprofil erkannt.'];
        }
        $rows = [];
        foreach (self::iterateRecords($file, $profile, $delimiter, $encoding) as $rowNo => $record) {
            try {
                $rows[] = ['row'=>$rowNo,'normalized'=>self::normalizeRecord($record, $profile),'raw'=>$record];
            } catch (Throwable $e) {
                $rows[] = ['row'=>$rowNo,'error'=>$e->getMessage(),'raw'=>$record];
            }
            if (count($rows) >= $limit) { break; }
        }
        return ['ok'=>true,'profile'=>$profile,'delimiter'=>$delimiter,'encoding'=>$encoding,'header'=>$header,'rows'=>$rows];
    }

    public static function importFile(PDO $pdo, string $file, int $userId = 0, bool $moveFile = true, ?array $paths = null, bool $retryProcessing = false): array
    {
        // Der Umsatzimport ist ein technischer, bereits eigenständig revisionssicher
        // protokollierter Prozess. Deshalb muss der gesamte Ablauf – nicht nur das
        // zeilenweise UPSERT – außerhalb des globalen Feld-Audits laufen.
        if ($pdo instanceof AuditedPDO && $pdo->auditEnabled()) {
            return $pdo->withoutAudit(static fn() => self::importFile($pdo, $file, $userId, $moveFile, $paths, $retryProcessing));
        }

        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '-1');

        $stage = 'schema_preflight';
        if (!self::isReady($pdo)) { throw new RuntimeException('Migration 164_revenue_import_and_reporting.sql wurde noch nicht vollständig ausgeführt.'); }
        self::assertImportSchema($pdo);
        if (!is_file($file)) { throw new RuntimeException('Importdatei wurde nicht gefunden.'); }
        $stage = 'file_inspection';
        $paths = $paths ?: self::ensureDirectories(dirname($file));
        $sha = hash_file('sha256', $file) ?: '';
        $size = (int)(filesize($file) ?: 0);
        $existing = $pdo->prepare('SELECT * FROM revenue_import_files WHERE sha256=:sha LIMIT 1');
        $existing->execute([':sha'=>$sha]);
        $existingRun = $existing->fetch() ?: null;
        if ($existingRun && (string)$existingRun['status'] === 'imported') {
            return ['ok'=>true,'skipped'=>true,'file'=>basename($file),'import_id'=>(int)$existingRun['id'],'status'=>'imported','message'=>'Datei wurde anhand der Prüfsumme bereits erfolgreich verarbeitet.'];
        }
        if ($existingRun && (string)$existingRun['status'] === 'processing' && !$retryProcessing) {
            return ['ok'=>true,'skipped'=>true,'file'=>basename($file),'import_id'=>(int)$existingRun['id'],'status'=>'processing','message'=>'Für diese Datei ist bereits ein Importlauf aktiv.'];
        }

        [$delimiter, $encoding, $header] = self::inspectFile($file);
        $profile = self::detectProfile($pdo, basename($file), $header);
        $now = date('Y-m-d H:i:s');
        $stage = 'import_run_registration';
        if ($existingRun) {
            $importId = (int)$existingRun['id'];
            $pdo->prepare('DELETE FROM revenue_import_errors WHERE import_file_id=:id')->execute([':id'=>$importId]);
            $pdo->prepare('UPDATE revenue_import_files SET profile_id=:profile_id,profile_version=:profile_version,detected_source=:detected_source,original_filename=:filename,stored_path=:stored_path,archive_path=NULL,file_size=:file_size,status=:status,header_json=:header_json,total_rows=0,inserted_rows=0,updated_rows=0,unchanged_rows=0,unmatched_rows=0,warning_rows=0,error_rows=0,error_reference=NULL,error_message=NULL,started_at=:started_at,finished_at=NULL,imported_by=:imported_by,updated_at=:updated_at WHERE id=:id')->execute([
                ':profile_id'=>$profile ? (int)$profile['id'] : null,
                ':profile_version'=>$profile ? (int)$profile['version_no'] : null,
                ':detected_source'=>$profile ? (string)($profile['fixed_source'] ?? '') : null,
                ':filename'=>basename($file), ':stored_path'=>$file, ':file_size'=>$size,
                ':status'=>$profile ? 'processing' : 'profile_unknown',
                ':header_json'=>json_encode($header, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ':started_at'=>$now, ':imported_by'=>$userId > 0 ? $userId : null, ':updated_at'=>$now, ':id'=>$importId,
            ]);
        } else {
            $insertFile = $pdo->prepare('INSERT INTO revenue_import_files (profile_id,profile_version,detected_source,original_filename,stored_path,file_size,sha256,status,header_json,started_at,imported_by,created_at,updated_at) VALUES (:profile_id,:profile_version,:detected_source,:filename,:stored_path,:file_size,:sha256,:status,:header_json,:started_at,:imported_by,:created_at,:updated_at)');
            $insertFile->execute([
                ':profile_id'=>$profile ? (int)$profile['id'] : null,
                ':profile_version'=>$profile ? (int)$profile['version_no'] : null,
                ':detected_source'=>$profile ? (string)($profile['fixed_source'] ?? '') : null,
                ':filename'=>basename($file),
                ':stored_path'=>$file,
                ':file_size'=>$size,
                ':sha256'=>$sha,
                ':status'=>$profile ? 'processing' : 'profile_unknown',
                ':header_json'=>json_encode($header, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ':started_at'=>$now,
                ':imported_by'=>$userId > 0 ? $userId : null,
                ':created_at'=>$now,
                ':updated_at'=>$now,
            ]);
            // Der globale Audit-Layer kann nach dem INSERT selbst einen change_logs-Datensatz
            // anlegen. Dadurch ist PDO::lastInsertId() hier nicht verlässlich. Die Import-ID
            // wird deshalb deterministisch über die eindeutige SHA-256-Prüfsumme ermittelt.
            $idStmt = $pdo->prepare('SELECT id FROM revenue_import_files WHERE sha256=:sha256_lookup LIMIT 1');
            $idStmt->execute([':sha256_lookup'=>$sha]);
            $importId = (int)($idStmt->fetchColumn() ?: 0);
            if ($importId <= 0) {
                throw new RuntimeException('Der angelegte Importlauf konnte nicht eindeutig ermittelt werden.');
            }
        }

        if (!$profile) {
            $target = self::uniqueTarget($paths['error'], basename($file));
            if ($moveFile) { @rename($file, $target); }
            $pdo->prepare('UPDATE revenue_import_files SET status="profile_unknown",stored_path=:stored_path,error_message=:message,finished_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([
                ':stored_path'=>$moveFile ? $target : $file,
                ':message'=>'Keine eindeutige Profilzuordnung möglich. Datei wurde nicht importiert.',
                ':id'=>$importId,
            ]);
            return ['ok'=>false,'file'=>basename($file),'import_id'=>$importId,'status'=>'profile_unknown','error'=>'Kein passendes Importprofil erkannt.'];
        }

        $stage = 'move_to_processing';
        $processingFile = $file;
        if ($moveFile) {
            $processingFile = self::uniqueTarget($paths['processing'], basename($file));
            if (!@rename($file, $processingFile)) {
                $processingFile = $file;
            }
            $pdo->prepare('UPDATE revenue_import_files SET stored_path=:path,updated_at=NOW() WHERE id=:id')->execute([':path'=>$processingFile,':id'=>$importId]);
        }

        $stage = 'prepare_fact_import';
        $counts = ['total'=>0,'inserted'=>0,'updated'=>0,'unchanged'=>0,'unmatched'=>0,'warnings'=>0,'errors'=>0];
        $sourceSet = [];
        $existingHashes = [];
        foreach ($pdo->query('SELECT source,external_revenue_id,row_hash FROM revenue_facts') as $fact) {
            $existingHashes[(string)$fact['source'] . "\0" . (string)$fact['external_revenue_id']] = (string)$fact['row_hash'];
        }
        $mappingCache = [];
        $customerNumberMappingCache = [];
        try {
            foreach ($pdo->query('SELECT * FROM customer_external_ids WHERE is_active=1') ?: [] as $mappingRow) {
                $mappingSource = self::normalizeSource((string)($mappingRow['source'] ?? ''));
                $mappingAddressNumber = trim((string)($mappingRow['external_address_id'] ?? ''));
                $mappingCustomerNumber = self::normalizeExternalNumber((string)($mappingRow['source_customer_number'] ?? ''));
                if ($mappingSource === '') { continue; }
                if ($mappingAddressNumber !== '') {
                    $mappingCache[$mappingSource . "\0" . $mappingAddressNumber][] = $mappingRow;
                }
                if ($mappingCustomerNumber !== '') {
                    $customerNumberMappingCache[$mappingSource . "\0" . $mappingCustomerNumber][] = $mappingRow;
                }
            }
        } catch (Throwable) {
            $mappingCache = [];
            $customerNumberMappingCache = [];
        }
        $upsert = $pdo->prepare('INSERT INTO revenue_facts (
            source,external_revenue_id,external_address_id,source_customer_number,source_customer_name,source_team,source_dispatcher,
            period_month,service_date,calendar_week,currency_code,revenue,costs,contribution_margin,
            contribution_margin_percent_imported,contribution_margin_calculated,customer_external_id,customer_id,customer_address_id,
            import_file_id,source_updated_at,row_hash,quality_flags_json,raw_json,created_at,updated_at
        ) VALUES (
            :source,:external_revenue_id,:external_address_id,:source_customer_number,:source_customer_name,:source_team,:source_dispatcher,
            :period_month,:service_date,:calendar_week,:currency_code,:revenue,:costs,:contribution_margin,
            :margin_percent,:margin_calculated,:customer_external_id,:customer_id,:customer_address_id,
            :import_file_id,:source_updated_at,:row_hash,:quality_flags_json,:raw_json,NOW(),NOW()
        ) ON DUPLICATE KEY UPDATE
            external_address_id=VALUES(external_address_id),source_customer_number=VALUES(source_customer_number),source_customer_name=VALUES(source_customer_name),
            source_team=VALUES(source_team),source_dispatcher=VALUES(source_dispatcher),period_month=VALUES(period_month),service_date=VALUES(service_date),
            calendar_week=VALUES(calendar_week),currency_code=VALUES(currency_code),revenue=VALUES(revenue),costs=VALUES(costs),
            contribution_margin=VALUES(contribution_margin),contribution_margin_percent_imported=VALUES(contribution_margin_percent_imported),
            contribution_margin_calculated=VALUES(contribution_margin_calculated),customer_external_id=VALUES(customer_external_id),customer_id=VALUES(customer_id),
            customer_address_id=VALUES(customer_address_id),import_file_id=VALUES(import_file_id),source_updated_at=VALUES(source_updated_at),
            row_hash=VALUES(row_hash),quality_flags_json=VALUES(quality_flags_json),raw_json=VALUES(raw_json),updated_at=NOW()');
        $importExists = $pdo->prepare('SELECT id FROM revenue_import_files WHERE id=:import_id LIMIT 1');
        $importExists->execute([':import_id'=>$importId]);
        if ((int)($importExists->fetchColumn() ?: 0) !== $importId) {
            throw new RuntimeException('Integritätsfehler: Der Importlauf ist vor dem Buchungsimport nicht mehr vorhanden.');
        }

        $insertError = $pdo->prepare('INSERT INTO revenue_import_errors (import_file_id,source_row_number,error_code,error_message,row_json,created_at) VALUES (:import_file_id,:source_row_number,:error_code,:error_message,:row_json,NOW())');
        $rowErrors = [];
        $firstRowError = '';
        $repeatedErrorFingerprint = '';
        $repeatedErrorCount = 0;

        try {
            $runImport = static function () use ($pdo, $processingFile, $profile, $delimiter, $encoding, &$counts, &$sourceSet, &$existingHashes, $mappingCache, $customerNumberMappingCache, $upsert, $insertError, &$rowErrors, &$firstRowError, &$repeatedErrorFingerprint, &$repeatedErrorCount, $importId): void {
                $pdo->beginTransaction();
                foreach (self::iterateRecords($processingFile, $profile, $delimiter, $encoding) as $rowNo => $record) {
                $counts['total']++;
                try {
                    $normalized = self::normalizeRecord($record, $profile);
                    $normalized = self::normalizeForStorage($normalized);
                    $sourceSet[$normalized['source']] = true;
                    $importCustomerNumber = self::normalizeExternalNumber((string)($normalized['source_customer_number'] ?? ''));
                    $mapping = null;
                    if (in_array($normalized['source'], ['shippingnet','translogica'], true)) {
                        // Shipping.net und Translogica werden ausschließlich über die jeweilige
                        // Kundennummer zugeordnet. Adressnummern bleiben Quell-/Prüfinformation.
                        if ($importCustomerNumber === '') {
                            $normalized['quality_flags'][] = 'missing_customer_number';
                        } else {
                            $candidateKey = $normalized['source'] . "\0" . $importCustomerNumber;
                            $candidates = $customerNumberMappingCache[$candidateKey] ?? [];
                            if (count($candidates) === 1) {
                                $mapping = $candidates[0];
                                $storedAddressNumber = trim((string)($mapping['external_address_id'] ?? ''));
                                $importAddressNumber = trim((string)($normalized['external_address_id'] ?? ''));
                                if ($storedAddressNumber !== '' && $importAddressNumber !== '' && self::normalizeExternalNumber($storedAddressNumber) !== self::normalizeExternalNumber($importAddressNumber)) {
                                    $normalized['quality_flags'][] = 'informational_address_number_mismatch';
                                }
                            } elseif (count($candidates) > 1) {
                                $normalized['quality_flags'][] = 'ambiguous_customer_number_mapping';
                            }
                        }
                    } else {
                        $mappingKey = $normalized['source'] . "\0" . trim((string)$normalized['external_address_id']);
                        $addressCandidates = $mappingCache[$mappingKey] ?? [];
                        if (count($addressCandidates) === 1) {
                            $mapping = $addressCandidates[0];
                        } elseif (count($addressCandidates) > 1) {
                            $normalized['quality_flags'][] = 'ambiguous_address_mapping';
                        }
                    }
                    $normalized['customer_external_id'] = $mapping['id'] ?? null;
                    $normalized['customer_id'] = $mapping['customer_id'] ?? null;
                    $normalized['customer_address_id'] = $mapping['customer_address_id'] ?? null;
                    $normalized['quality_flags'] = array_values(array_unique($normalized['quality_flags']));
                    if (!$normalized['customer_id']) { $counts['unmatched']++; }
                    if ($normalized['quality_flags']) { $counts['warnings']++; }

                    $hashPayload = $normalized;
                    unset($hashPayload['raw'], $hashPayload['customer_external_id'], $hashPayload['customer_id'], $hashPayload['customer_address_id']);
                    $rowHash = hash('sha256', json_encode($hashPayload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
                    $factKey = $normalized['source'] . "\0" . $normalized['external_revenue_id'];
                    if (isset($existingHashes[$factKey]) && hash_equals($existingHashes[$factKey], $rowHash)) {
                        $counts['unchanged']++;
                        continue;
                    }
                    $isUpdate = isset($existingHashes[$factKey]);
                    $upsert->execute([
                        ':source'=>$normalized['source'], ':external_revenue_id'=>$normalized['external_revenue_id'], ':external_address_id'=>$normalized['external_address_id'],
                        ':source_customer_number'=>$normalized['source_customer_number'] ?: null, ':source_customer_name'=>$normalized['source_customer_name'] ?: null,
                        ':source_team'=>$normalized['source_team'] ?: null, ':source_dispatcher'=>$normalized['source_dispatcher'] ?: null,
                        ':period_month'=>$normalized['period_month'], ':service_date'=>$normalized['service_date'] ?: null, ':calendar_week'=>$normalized['calendar_week'] ?: null,
                        ':currency_code'=>$normalized['currency_code'], ':revenue'=>$normalized['revenue'], ':costs'=>$normalized['costs'],
                        ':contribution_margin'=>$normalized['contribution_margin'], ':margin_percent'=>$normalized['contribution_margin_percent_imported'],
                        ':margin_calculated'=>$normalized['contribution_margin_calculated'], ':customer_external_id'=>$normalized['customer_external_id'],
                        ':customer_id'=>$normalized['customer_id'], ':customer_address_id'=>$normalized['customer_address_id'], ':import_file_id'=>$importId,
                        ':source_updated_at'=>$normalized['source_updated_at'] ?: null, ':row_hash'=>$rowHash,
                        ':quality_flags_json'=>$normalized['quality_flags'] ? json_encode($normalized['quality_flags'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null,
                        ':raw_json'=>json_encode($normalized['raw'], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE),
                    ]);
                    $existingHashes[$factKey] = $rowHash;
                    $isUpdate ? $counts['updated']++ : $counts['inserted']++;
                } catch (Throwable $rowError) {
                    $counts['errors']++;
                    $message = self::exceptionDiagnostic($rowError);
                    if ($firstRowError === '') { $firstRowError = 'Zeile ' . $rowNo . ': ' . $message; }
                    $fingerprint = hash('sha256', get_class($rowError) . "\0" . $message);
                    if ($fingerprint === $repeatedErrorFingerprint) { $repeatedErrorCount++; }
                    else { $repeatedErrorFingerprint = $fingerprint; $repeatedErrorCount = 1; }
                    if ($repeatedErrorCount >= 3 && $rowError instanceof PDOException) {
                        throw new RuntimeException('Datenbankfehler wiederholt sich ab Zeile ' . $rowNo . ': ' . $message, 0, $rowError);
                    }
                    if (count($rowErrors) < 500) {
                        $rowErrors[] = [
                            'row'=>$rowNo,
                            'code'=>'ROW_INVALID',
                            'message'=>$message,
                            'json'=>json_encode($record, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE),
                        ];
                    }
                }
            }
            if ($counts['total'] === 0) {
                throw new RuntimeException('Die Importdatei enthält keine auswertbaren Datenzeilen.');
            }
            $detection = self::decodeJson((string)($profile['detection_json'] ?? ''), []);
            $maxErrorRatio = isset($detection['max_error_ratio']) ? max(0.0, min(1.0, (float)$detection['max_error_ratio'])) : 0.05;
            if ($counts['errors'] > 0 && ($counts['errors'] / $counts['total']) > $maxErrorRatio) {
                throw new RuntimeException('Zu viele fehlerhafte Datenzeilen: ' . $counts['errors'] . ' von ' . $counts['total'] . ($firstRowError !== '' ? '. Erster Fehler: ' . $firstRowError : '.'));
            }
            if (($counts['inserted'] + $counts['updated'] + $counts['unchanged']) === 0) {
                throw new RuntimeException('Es konnte keine gültige Umsatzbuchung verarbeitet werden' . ($firstRowError !== '' ? '. Erster Fehler: ' . $firstRowError : '.'));
            }
                self::persistRowErrors($insertError, $importId, $rowErrors);
                $pdo->commit();
            };

            $stage = 'fact_import';
            $runImport();

            $stage = 'archive_file';
            $archiveDir = $paths['archive'] . '/' . date('Y') . '/' . date('m');
            if (!is_dir($archiveDir)) { @mkdir($archiveDir, 0770, true); }
            $archiveFile = self::uniqueTarget($archiveDir, basename($processingFile));
            if ($moveFile && $processingFile !== $file && is_file($processingFile)) { @rename($processingFile, $archiveFile); }
            elseif (!$moveFile) { $archiveFile = $processingFile; }
            else { $archiveFile = is_file($processingFile) ? $processingFile : $archiveFile; }
            $detected = count($sourceSet) === 1 ? (string)array_key_first($sourceSet) : (count($sourceSet) > 1 ? 'mixed' : '');
            $stage = 'finalize_import_run';
            $pdo->prepare('UPDATE revenue_import_files SET detected_source=:detected_source,status="imported",archive_path=:archive_path,total_rows=:total_rows,inserted_rows=:inserted_rows,updated_rows=:updated_rows,unchanged_rows=:unchanged_rows,unmatched_rows=:unmatched_rows,warning_rows=:warning_rows,error_rows=:error_rows,finished_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([
                ':detected_source'=>$detected ?: null, ':archive_path'=>$archiveFile, ':total_rows'=>$counts['total'], ':inserted_rows'=>$counts['inserted'],
                ':updated_rows'=>$counts['updated'], ':unchanged_rows'=>$counts['unchanged'], ':unmatched_rows'=>$counts['unmatched'],
                ':warning_rows'=>$counts['warnings'], ':error_rows'=>$counts['errors'], ':id'=>$importId,
            ]);
            return ['ok'=>true,'file'=>basename($file),'import_id'=>$importId,'profile'=>(string)$profile['name'],'counts'=>$counts,'source'=>$detected,'archive'=>$archiveFile];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            try { self::persistRowErrors($insertError, $importId, $rowErrors); } catch (Throwable) {}
            $reference = 'REV-' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)),0,8);
            $diagnostic = 'Phase ' . $stage . ': ' . self::exceptionDiagnostic($e);
            error_log($reference . ' revenue import: ' . $diagnostic);
            $errorFile = self::uniqueTarget($paths['error'], basename($processingFile));
            if ($moveFile && is_file($processingFile)) { @rename($processingFile, $errorFile); }
            $pdo->prepare('UPDATE revenue_import_files SET status="failed",stored_path=:stored_path,error_reference=:error_reference,error_message=:error_message,finished_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([
                ':stored_path'=>$moveFile ? $errorFile : $processingFile, ':error_reference'=>$reference, ':error_message'=>mb_substr($diagnostic,0,4000), ':id'=>$importId,
            ]);
            $visibleCause = mb_substr($diagnostic, 0, 1000);
            throw new RuntimeException('Import fehlgeschlagen. Fehlerreferenz: ' . $reference . ($visibleCause !== '' ? ' · ' . $visibleCause : ''), 0, $e);
        }
    }

    private static function assertImportSchema(PDO $pdo): void
    {
        $required = [
            'revenue_import_files' => ['id','profile_id','sha256','status','stored_path','error_reference','error_message'],
            'revenue_facts' => ['id','source','external_revenue_id','external_address_id','period_month','revenue','costs','contribution_margin','import_file_id','row_hash'],
            'revenue_import_errors' => ['id','import_file_id','source_row_number','error_code','error_message'],
            'revenue_import_profiles' => ['id','mapping_json','required_fields_json','detection_json','parser_mode'],
        ];
        foreach ($required as $table => $columns) {
            $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`','``',$table) . '`')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $present = array_fill_keys(array_map('strval', $rows), true);
            $missing = array_values(array_filter($columns, static fn(string $column): bool => !isset($present[$column])));
            if ($missing) {
                throw new RuntimeException('Datenbankschema unvollständig: ' . $table . ' fehlt ' . implode(', ', $missing) . '. Migration 164/165 erneut ausführen.');
            }
        }
    }

    public static function repairStoredTextEncoding(PDO $pdo): array
    {
        if ($pdo instanceof AuditedPDO && $pdo->auditEnabled()) {
            return $pdo->withoutAudit(static fn() => self::repairStoredTextEncoding($pdo));
        }
        self::assertImportSchema($pdo);

        $result = [
            'facts_scanned' => 0,
            'facts_updated' => 0,
            'mappings_scanned' => 0,
            'mappings_updated' => 0,
            'values_repaired' => 0,
        ];

        $pdo->beginTransaction();
        try {
            $factUpdate = $pdo->prepare('UPDATE revenue_facts SET source_customer_name=:source_customer_name,source_team=:source_team,source_dispatcher=:source_dispatcher,raw_json=:raw_json,updated_at=NOW() WHERE id=:id');
            $lastId = 0;
            while (true) {
                $stmt = $pdo->prepare('SELECT id,source_customer_name,source_team,source_dispatcher,raw_json FROM revenue_facts WHERE id>:last_id ORDER BY id LIMIT 1000');
                $stmt->execute([':last_id'=>$lastId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if (!$rows) { break; }
                foreach ($rows as $row) {
                    $lastId = (int)$row['id'];
                    $result['facts_scanned']++;
                    $changed = false;
                    $localRepairs = 0;
                    $name = self::repairStoredValue($row['source_customer_name'] ?? null, $changed, $localRepairs);
                    $team = self::repairStoredValue($row['source_team'] ?? null, $changed, $localRepairs);
                    $dispatcher = self::repairStoredValue($row['source_dispatcher'] ?? null, $changed, $localRepairs);
                    $rawJson = self::repairStoredJson($row['raw_json'] ?? null, $changed, $localRepairs);
                    if ($changed) {
                        $factUpdate->execute([
                            ':source_customer_name'=>$name,
                            ':source_team'=>$team,
                            ':source_dispatcher'=>$dispatcher,
                            ':raw_json'=>$rawJson,
                            ':id'=>$lastId,
                        ]);
                        $result['facts_updated']++;
                        $result['values_repaired'] += $localRepairs;
                    }
                }
            }

            $mappingUpdate = $pdo->prepare('UPDATE customer_external_ids SET source_customer_name=:source_customer_name,updated_at=NOW() WHERE id=:id');
            $lastId = 0;
            while (true) {
                $stmt = $pdo->prepare('SELECT id,source_customer_name FROM customer_external_ids WHERE id>:last_id ORDER BY id LIMIT 1000');
                $stmt->execute([':last_id'=>$lastId]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
                if (!$rows) { break; }
                foreach ($rows as $row) {
                    $lastId = (int)$row['id'];
                    $result['mappings_scanned']++;
                    $changed = false;
                    $localRepairs = 0;
                    $name = self::repairStoredValue($row['source_customer_name'] ?? null, $changed, $localRepairs);
                    if ($changed) {
                        $mappingUpdate->execute([':source_customer_name'=>$name, ':id'=>$lastId]);
                        $result['mappings_updated']++;
                        $result['values_repaired'] += $localRepairs;
                    }
                }
            }

            $pdo->commit();
            return $result;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    private static function repairStoredValue(mixed $value, bool &$changed, int &$repairs): mixed
    {
        if ($value === null || !is_string($value) || $value === '') { return $value; }
        $repaired = self::repairUtf8Mojibake($value);
        if ($repaired !== $value) { $changed = true; $repairs++; }
        return $repaired;
    }

    private static function repairStoredJson(mixed $value, bool &$changed, int &$repairs): mixed
    {
        if ($value === null || !is_string($value) || trim($value) === '') { return $value; }
        $decoded = json_decode($value, true);
        if (!is_array($decoded)) {
            $repaired = self::repairUtf8Mojibake($value);
            if ($repaired !== $value) { $changed = true; $repairs++; }
            return $repaired;
        }
        $jsonChanged = false;
        $walk = static function (mixed $item) use (&$walk, &$jsonChanged, &$repairs): mixed {
            if (is_array($item)) {
                foreach ($item as $key => $child) { $item[$key] = $walk($child); }
                return $item;
            }
            if (is_string($item)) {
                $repaired = self::repairUtf8Mojibake($item);
                if ($repaired !== $item) { $jsonChanged = true; $repairs++; }
                return $repaired;
            }
            return $item;
        };
        $decoded = $walk($decoded);
        if (!$jsonChanged) { return $value; }
        $changed = true;
        return json_encode($decoded, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function normalizeForStorage(array $normalized): array
    {
        $limits = [
            'source'=>30,
            'external_revenue_id'=>500,
            'external_address_id'=>190,
            'source_customer_number'=>100,
            'source_customer_name'=>255,
            'source_team'=>190,
            'source_dispatcher'=>190,
            'currency_code'=>3,
        ];
        foreach ($limits as $field => $limit) {
            $value = (string)($normalized[$field] ?? '');
            $value = str_replace("\0", '', $value);
            $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
            if (!self::isValidUtf8($value)) {
                $value = self::transcodeToUtf8($value, self::detectFieldEncoding($value, 'Windows-1252'));
            }
            $value = self::repairUtf8Mojibake($value);
            $normalized[$field] = function_exists('mb_substr') ? mb_substr($value, 0, $limit) : substr($value, 0, $limit);
        }
        $normalized['currency_code'] = strtoupper($normalized['currency_code'] ?: 'EUR');
        return $normalized;
    }

    private static function exceptionDiagnostic(Throwable $error): string
    {
        $parts = [];
        $seen = [];
        for ($current = $error, $depth = 0; $current && $depth < 5; $current = $current->getPrevious(), $depth++) {
            $id = spl_object_id($current);
            if (isset($seen[$id])) { break; }
            $seen[$id] = true;
            $message = trim($current->getMessage());
            $part = get_class($current) . ($current->getCode() !== 0 ? ' [' . $current->getCode() . ']' : '') . ': ' . $message;
            if ($current instanceof PDOException && is_array($current->errorInfo ?? null)) {
                $info = array_values(array_filter(array_map(static fn($value): string => trim((string)$value), $current->errorInfo), static fn(string $value): bool => $value !== ''));
                if ($info) { $part .= ' · SQL=' . implode(' / ', $info); }
            }
            $parts[] = $part;
        }
        return mb_substr(implode(' <- ', $parts), 0, 3500);
    }

    private static function persistRowErrors(\PDOStatement $statement, int $importId, array $rowErrors): void
    {
        foreach ($rowErrors as $rowError) {
            $statement->execute([
                ':import_file_id'=>$importId,
                ':source_row_number'=>(int)($rowError['row'] ?? 0),
                ':error_code'=>(string)($rowError['code'] ?? 'ROW_INVALID'),
                ':error_message'=>(string)($rowError['message'] ?? 'Unbekannter Zeilenfehler'),
                ':row_json'=>(string)($rowError['json'] ?? '{}'),
            ]);
        }
    }

    public static function profiles(PDO $pdo, bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM revenue_import_profiles' . ($activeOnly ? ' WHERE is_active=1' : '') . ' ORDER BY is_active DESC,name,version_no DESC,id DESC';
        return $pdo->query($sql)->fetchAll() ?: [];
    }

    public static function profileById(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM revenue_import_profiles WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$id]);
        return $stmt->fetch() ?: null;
    }

    public static function detectProfile(PDO $pdo, string $filename, array $header): ?array
    {
        $headerUpper = array_map(static fn($v)=>mb_strtoupper(trim((string)$v)), $header);
        $candidates = [];
        foreach (self::profiles($pdo, true) as $profile) {
            $score = 0;
            $pattern = trim((string)($profile['filename_pattern'] ?? ''));
            if ($pattern !== '') {
                $regex = '~' . str_replace('~','\\~',$pattern) . '~i';
                $match = @preg_match($regex, $filename);
                if ($match !== 1) { continue; }
                $score += 25;
            }
            $detection = self::decodeJson((string)($profile['detection_json'] ?? ''), []);
            foreach ((array)($detection['required_headers'] ?? []) as $required) {
                if (!in_array(mb_strtoupper(trim((string)$required)), $headerUpper, true)) { continue 2; }
                $score += 10;
            }
            $anyHeaders = (array)($detection['any_headers'] ?? []);
            if ($anyHeaders) {
                $foundAny = false;
                foreach ($anyHeaders as $any) {
                    if (in_array(mb_strtoupper(trim((string)$any)), $headerUpper, true)) { $foundAny = true; $score += 5; }
                }
                if (!$foundAny) { continue; }
            }
            $score += (int)($detection['priority'] ?? 0);
            $candidates[] = ['score'=>$score,'profile'=>$profile];
        }
        if (!$candidates) { return null; }
        usort($candidates, static function(array $a,array $b): int {
            $score = $b['score'] <=> $a['score'];
            if ($score !== 0) { return $score; }
            return (int)$b['profile']['version_no'] <=> (int)$a['profile']['version_no'];
        });
        $bestScore = (int)$candidates[0]['score'];
        $top = array_values(array_filter($candidates, static fn($row)=>(int)$row['score']===$bestScore));
        $names = array_values(array_unique(array_map(static fn($row)=>(string)$row['profile']['name'], $top)));
        if (count($names) > 1) { return null; }
        return $top[0]['profile'];
    }

    public static function inspectFile(string $file): array
    {
        $sample = file_get_contents($file, false, null, 0, 65536);
        if ($sample === false) { throw new RuntimeException('Datei konnte nicht gelesen werden.'); }

        // Die technischen Exportspalten können Binärdaten enthalten. Eine globale
        // Encoding-Erkennung über den gesamten Dateiblock würde dadurch korrektes
        // UTF-8 fälschlich als Windows-1252 einstufen. Der erkannte Wert dient nur
        // noch als Fallback; Kopf- und Datenfelder werden einzeln geprüft.
        $encoding = self::detectEncoding($sample);
        $firstLineRaw = strtok($sample, "\r\n") ?: '';
        $firstLine = self::convertToUtf8($firstLineRaw, 'auto', $encoding);
        $delimiter = self::detectDelimiter($firstLine);
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('Datei konnte nicht geöffnet werden.'); }
        $header = fgetcsv($handle, 0, $delimiter, '"', '\\') ?: [];
        fclose($handle);
        $header = array_map(static fn($v)=>trim(self::convertToUtf8((string)$v, 'auto', $encoding), "\xEF\xBB\xBF \t\r\n"), $header);
        return [$delimiter, $encoding, $header];
    }

    /** @return \Generator<int,array<string,string>> */
    private static function iterateRecords(string $file, array $profile, string $detectedDelimiter, string $detectedEncoding): \Generator
    {
        $delimiter = self::csvControlCharacter((string)($profile['delimiter_char'] ?? ''), $detectedDelimiter);
        $enclosure = self::csvControlCharacter((string)($profile['enclosure_char'] ?? ''), '"');
        $escape = self::csvControlCharacter((string)($profile['escape_char'] ?? ''), '\\', true);
        $encoding = trim((string)($profile['encoding_name'] ?? 'auto'));
        $encodingMode = ($encoding === '' || mb_strtolower($encoding) === 'auto') ? 'auto' : $encoding;
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('Datei konnte nicht geöffnet werden.'); }
        $header = [];
        $hasHeader = (int)($profile['has_header'] ?? 1) === 1;
        if ($hasHeader) {
            $header = fgetcsv($handle, 0, $delimiter, $enclosure, $escape) ?: [];
            $header = array_map(static fn($v)=>trim(self::convertToUtf8((string)$v, $encodingMode, $detectedEncoding), "\xEF\xBB\xBF \t\r\n"), $header);
        }
        $rowNo = $hasHeader ? 1 : 0;
        try {
            while (($row = fgetcsv($handle, 0, $delimiter, $enclosure, $escape)) !== false) {
                $rowNo++;
                if ($row === [null] || (count($row) === 1 && trim((string)$row[0]) === '')) { continue; }
                $row = array_map(static fn($v)=>self::convertToUtf8((string)$v, $encodingMode, $detectedEncoding), $row);
                $record = [];
                if ((string)($profile['parser_mode'] ?? 'header') === 'tail') {
                    $tailHeaders = self::decodeJson((string)($profile['tail_headers_json'] ?? ''), []);
                    $tailCount = (int)($profile['tail_field_count'] ?? count($tailHeaders));
                    if ($tailCount <= 0 || count($tailHeaders) !== $tailCount || count($row) < $tailCount) {
                        throw new RuntimeException('Zeile ' . $rowNo . ': Tail-Parser kann die Fachspalten nicht lesen.');
                    }
                    $tail = array_slice($row, -$tailCount);
                    foreach ($tailHeaders as $i=>$name) { $record[(string)$name] = (string)($tail[$i] ?? ''); }
                } else {
                    if (!$header) { throw new RuntimeException('Profil benötigt eine Kopfzeile.'); }
                    foreach ($header as $i=>$name) { $record[(string)$name] = (string)($row[$i] ?? ''); }
                }
                yield $rowNo => $record;
            }
        } finally { fclose($handle); }
    }

    public static function normalizeRecord(array $record, array $profile): array
    {
        $mapping = self::decodeJson((string)($profile['mapping_json'] ?? ''), []);
        $get = static function (string $target, string $default = '') use ($mapping, $record): string {
            $source = (string)($mapping[$target] ?? '');
            if ($source === '') { return $default; }
            return trim((string)($record[$source] ?? $default));
        };
        $source = (string)($profile['source_mode'] ?? 'column') === 'fixed'
            ? self::normalizeSource((string)($profile['fixed_source'] ?? ''))
            : self::normalizeSource($get('source'));
        if ($source === '') { throw new RuntimeException('Quelle Shipping.net/Translogica fehlt oder ist unbekannt.'); }
        $addressField = $source === 'shippingnet' ? 'external_address_id_shippingnet' : 'external_address_id_translogica';
        $externalAddress = $get($addressField, $get('external_address_id'));
        $sourceCustomerNumber = $get('source_customer_number');
        $externalRevenueId = $get('external_revenue_id');
        $period = self::parseDate($get('period_month'));
        if ($externalRevenueId === '') { throw new RuntimeException('Externe Umsatz-ID fehlt.'); }
        if (in_array($source, ['shippingnet','translogica'], true) && $sourceCustomerNumber === '') {
            throw new RuntimeException($source === 'shippingnet' ? 'Shipping.net-Kundennummer fehlt.' : 'Translogica-Kundennummer (S_CUSTOMERNO) fehlt.');
        }
        if ($period === '') { throw new RuntimeException('Periode ist ungültig oder fehlt.'); }
        $revenue = self::parseDecimal($get('revenue'));
        $costs = self::parseDecimal($get('costs'));
        $margin = self::parseDecimal($get('contribution_margin'));
        $marginPercentRaw = $get('contribution_margin_percent');
        $marginPercent = $marginPercentRaw !== '' ? self::parseDecimal($marginPercentRaw) : null;
        $calculated = round($revenue - $costs, 4);
        $flags = [];
        if (abs($calculated - $margin) > 0.02) { $flags[] = 'margin_mismatch'; }
        $calculatedPercent = abs($revenue) > 0.000001 ? ($margin / $revenue * 100) : null;
        if ($marginPercent !== null && $calculatedPercent !== null && abs($marginPercent - $calculatedPercent) > 0.05) { $flags[] = 'margin_percent_mismatch'; }
        $currentMonth = date('Y-m-01');
        if ($period > $currentMonth) { $flags[] = 'future_period'; }
        if ($margin < 0) { $flags[] = 'negative_margin'; }
        if ($revenue < 0) { $flags[] = 'negative_revenue'; }
        $normalized = [
            'source'=>$source,
            'external_revenue_id'=>$externalRevenueId,
            'external_address_id'=>$externalAddress,
            'source_customer_number'=>$sourceCustomerNumber,
            'source_customer_name'=>$get('source_customer_name'),
            'source_team'=>$get('source_team'),
            'source_dispatcher'=>$get('source_dispatcher'),
            'period_month'=>$period,
            'service_date'=>self::parseDate($get('service_date')),
            'calendar_week'=>($week=$get('calendar_week')) !== '' ? max(1,min(53,(int)$week)) : null,
            'currency_code'=>mb_strtoupper($get('currency_code','EUR')) ?: 'EUR',
            'revenue'=>$revenue,
            'costs'=>$costs,
            'contribution_margin'=>$margin,
            'contribution_margin_percent_imported'=>$marginPercent,
            'contribution_margin_calculated'=>$calculated,
            'source_updated_at'=>self::parseDateTime($get('source_updated_at')),
            'quality_flags'=>$flags,
            'raw'=>$record,
        ];
        foreach (self::decodeJson((string)($profile['required_fields_json'] ?? ''), []) as $requiredField) {
            $requiredField = trim((string)$requiredField);
            if ($requiredField === '') { continue; }
            // Für Shipping.net und Translogica ist die jeweilige Kundennummer der
            // Umsatzschlüssel; eine Adressnummer darf deshalb nicht Pflicht sein.
            if (in_array($source, ['shippingnet','translogica'], true) && $requiredField === 'external_address_id') { continue; }
            $value = $normalized[$requiredField] ?? null;
            if ($value === null || (is_string($value) && trim($value) === '')) {
                throw new RuntimeException('Pflichtfeld fehlt: ' . $requiredField);
            }
        }
        return $normalized;
    }

    private static function normalizeExternalNumber(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }
        return mb_strtoupper(preg_replace('/\s+/u', '', $value) ?? $value);
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table));
            return $stmt && (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Härtet ältere Datenbankstände für die aktuelle Shipping.net-Logik.
     *
     * Die SN-Kundennummer ist der Zuordnungsschlüssel. Die SN-Adressnummer ist nur
     * informativ und darf deshalb weder NOT NULL noch global eindeutig sein.
     */
    public static function ensureShippingnetAddressSchema(PDO $pdo): void
    {
        static $ensured = [];
        $cacheKey = spl_object_id($pdo);
        if (!empty($ensured[$cacheKey])) { return; }

        if (!self::tableExists($pdo, 'customer_external_ids')) {
            throw new RuntimeException('Die Tabelle customer_external_ids fehlt. Bitte die Umsatzmigrationen ab 164 ausführen.');
        }

        $columns = [];
        $stmt = $pdo->query('SHOW COLUMNS FROM customer_external_ids');
        foreach ($stmt ? ($stmt->fetchAll() ?: []) : [] as $column) {
            $field = (string)($column['Field'] ?? '');
            if ($field !== '') { $columns[$field] = $column; }
        }
        foreach (['source','external_address_id','customer_id','customer_address_id','source_customer_number','source_customer_name','is_active'] as $required) {
            if (!isset($columns[$required])) {
                throw new RuntimeException('Die Umsatz-Zuordnungstabelle ist unvollständig. Fehlende Spalte: '.$required.'.');
            }
        }

        if (strtoupper((string)($columns['external_address_id']['Null'] ?? 'NO')) !== 'YES') {
            $pdo->exec('ALTER TABLE customer_external_ids MODIFY external_address_id VARCHAR(190) NULL');
        }

        $indexes = [];
        $indexStmt = $pdo->query('SHOW INDEX FROM customer_external_ids');
        foreach ($indexStmt ? ($indexStmt->fetchAll() ?: []) : [] as $index) {
            $name = (string)($index['Key_name'] ?? '');
            if ($name !== '') { $indexes[$name] = $index; }
        }
        if (isset($indexes['uq_customer_external_source_address']) && (int)($indexes['uq_customer_external_source_address']['Non_unique'] ?? 1) === 0) {
            $pdo->exec('ALTER TABLE customer_external_ids DROP INDEX uq_customer_external_source_address');
            unset($indexes['uq_customer_external_source_address']);
        }
        if (!isset($indexes['idx_customer_external_source_address'])) {
            $pdo->exec('ALTER TABLE customer_external_ids ADD INDEX idx_customer_external_source_address (source, external_address_id)');
        }

        $ensured[$cacheKey] = true;
    }

    private static function externalAddressNumberAllowsNull(PDO $pdo): bool
    {
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM customer_external_ids LIKE 'external_address_id'");
            $column = $stmt ? $stmt->fetch() : false;
            return is_array($column) && strtoupper((string)($column['Null'] ?? 'NO')) === 'YES';
        } catch (Throwable) {
            return false;
        }
    }

    public static function findMapping(PDO $pdo, string $source, string $externalAddressId): ?array
    {
        $source = self::normalizeSource($source);
        $externalAddressId = trim($externalAddressId);
        if ($source === '' || $externalAddressId === '') { return null; }
        $stmt = $pdo->prepare('SELECT * FROM customer_external_ids WHERE source=:source AND external_address_id=:external_address_id AND is_active=1 ORDER BY id DESC LIMIT 1');
        $stmt->execute([':source'=>$source,':external_address_id'=>$externalAddressId]);
        return $stmt->fetch() ?: null;
    }

    public static function mappingsByCustomerNumber(PDO $pdo, string $source, string $externalCustomerNumber): array
    {
        $source = self::normalizeSource($source);
        $externalCustomerNumber = self::normalizeExternalNumber($externalCustomerNumber);
        if ($source === '' || $externalCustomerNumber === '') { return []; }
        $stmt = $pdo->prepare("SELECT cei.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name,ca.zip,ca.city
            FROM customer_external_ids cei
            JOIN customers c ON c.id=cei.customer_id
            LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id
            WHERE cei.source=:source AND UPPER(REPLACE(TRIM(cei.source_customer_number),' ',''))=:customer_number AND cei.is_active=1
            ORDER BY c.name,ca.is_default DESC,ca.label,ca.city,cei.id");
        $stmt->execute([':source'=>$source, ':customer_number'=>$externalCustomerNumber]);
        return $stmt->fetchAll() ?: [];
    }

    public static function mappingForRevenue(PDO $pdo, string $source, string $sourceCustomerNumber, string $externalAddressId): ?array
    {
        $source = self::normalizeSource($source);
        if (in_array($source, ['shippingnet','translogica'], true)) {
            $rows = self::mappingsByCustomerNumber($pdo, $source, $sourceCustomerNumber);
            if ($source === 'translogica' && trim($externalAddressId) !== '') {
                $addressKey = self::normalizeExternalNumber($externalAddressId);
                $exactRows = array_values(array_filter($rows, static fn(array $row): bool =>
                    self::normalizeExternalNumber((string)($row['external_address_id'] ?? '')) === $addressKey
                ));
                if (count($exactRows) === 1) { return $exactRows[0]; }
            }
            return count($rows) === 1 ? $rows[0] : null;
        }
        return self::findMapping($pdo, $source, $externalAddressId);
    }

    public static function addressMapping(PDO $pdo, string $source, int $customerId, ?int $customerAddressId): ?array
    {
        $source = self::normalizeSource($source);
        if ($source === '' || $customerId <= 0 || !self::tableExists($pdo, 'customer_external_ids')) { return null; }
        $sql = 'SELECT * FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id';
        $params = [':source'=>$source, ':customer_id'=>$customerId];
        if ($customerAddressId === null) { $sql .= ' AND customer_address_id IS NULL'; }
        else { $sql .= ' AND customer_address_id=:customer_address_id'; $params[':customer_address_id']=$customerAddressId; }
        $sql .= ' ORDER BY is_active DESC,id DESC LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch() ?: null;
    }

    public static function assertSourceCustomerNumberAvailable(PDO $pdo, string $source, string $customerNumber, int $customerId, ?int $customerAddressId, int $excludeMappingId = 0): void
    {
        self::ensureShippingnetAddressSchema($pdo);
        $source = self::normalizeSource($source);
        $normalized = self::normalizeExternalNumber($customerNumber);
        if ($source === '' || $normalized === '') { return; }
        $stmt = $pdo->prepare("SELECT cei.id,cei.customer_id,cei.customer_address_id,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name
            FROM customer_external_ids cei
            JOIN customers c ON c.id=cei.customer_id
            LEFT JOIN customer_addresses ca ON ca.id=cei.customer_address_id
            WHERE cei.source=:source AND cei.is_active=1
              AND UPPER(REPLACE(TRIM(cei.source_customer_number),' ',''))=:customer_number
              AND cei.id<>:exclude_id
            ORDER BY cei.id DESC LIMIT 1");
        $stmt->execute([':source'=>$source, ':customer_number'=>$normalized, ':exclude_id'=>$excludeMappingId]);
        $duplicate = $stmt->fetch();
        if (!$duplicate) { return; }
        $sameAddress = (int)$duplicate['customer_id'] === $customerId
            && (($customerAddressId === null && $duplicate['customer_address_id'] === null)
                || ($customerAddressId !== null && (int)$duplicate['customer_address_id'] === $customerAddressId));
        if ($sameAddress) { return; }
        $addressLabel = trim((string)($duplicate['address_label'] ?: $duplicate['address_name'] ?: 'Hauptadresse'));
        $numberLabel = $source === 'shippingnet' ? 'SN-Kundennummer' : ($source === 'translogica' ? 'TL-Kundennummer' : 'externe Kundennummer');
        throw new RuntimeException('Die '.$numberLabel.' ist bereits bei „'.(string)$duplicate['customer_name'].'“ / „'.$addressLabel.'“ hinterlegt. Als Umsatzschlüssel darf sie nur einmal aktiv vorkommen.');
    }

    public static function assertShippingnetCustomerNumberAvailable(PDO $pdo, string $customerNumber, int $customerId, ?int $customerAddressId, int $excludeMappingId = 0): void
    {
        self::assertSourceCustomerNumberAvailable($pdo, 'shippingnet', $customerNumber, $customerId, $customerAddressId, $excludeMappingId);
    }

    /**
     * Ermittelt die ID einer gerade gespeicherten externen Kundenzuordnung verlässlich.
     *
     * Der zentrale Audit-Layer legt nach einem INSERT einen change_logs-Datensatz an.
     * Deshalb kann PDO::lastInsertId() nach Statement::execute() bereits die ID des
     * Audit-Eintrags statt der ID aus customer_external_ids enthalten. Die Kandidaten-ID
     * wird daher immer gegen die fachlichen Mapping-Merkmale verifiziert und bei Bedarf
     * deterministisch über Quelle, Unternehmen, Adresse und Umsatzschlüssel ermittelt.
     */
    private static function resolveSavedMappingId(
        PDO $pdo,
        int $candidateId,
        string $source,
        int $customerId,
        ?int $customerAddressId,
        string $sourceCustomerNumber,
        string $externalAddressId
    ): int {
        $addressSql = $customerAddressId === null
            ? 'customer_address_id IS NULL'
            : 'customer_address_id=:customer_address_id';
        $keySql = '';
        $keyParams = [];
        if ($sourceCustomerNumber !== '') {
            $keySql = " AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=:customer_number";
            $keyParams[':customer_number'] = self::normalizeExternalNumber($sourceCustomerNumber);
            if ($source === 'translogica' && $externalAddressId !== '') {
                $keySql .= ' AND external_address_id=:external_address_id';
                $keyParams[':external_address_id'] = $externalAddressId;
            }
        } elseif ($externalAddressId !== '') {
            $keySql = ' AND external_address_id=:external_address_id';
            $keyParams[':external_address_id'] = $externalAddressId;
        }

        $baseParams = [
            ':source'=>$source,
            ':customer_id'=>$customerId,
        ];
        if ($customerAddressId !== null) {
            $baseParams[':customer_address_id'] = $customerAddressId;
        }

        if ($candidateId > 0) {
            $verify = $pdo->prepare('SELECT id FROM customer_external_ids WHERE id=:mapping_id AND source=:source AND customer_id=:customer_id AND '.$addressSql.' AND is_active=1'.$keySql.' LIMIT 1');
            $verify->execute([':mapping_id'=>$candidateId] + $baseParams + $keyParams);
            $verifiedId = (int)($verify->fetchColumn() ?: 0);
            if ($verifiedId > 0) { return $verifiedId; }
        }

        $lookup = $pdo->prepare('SELECT id FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id AND '.$addressSql.' AND is_active=1'.$keySql.' ORDER BY id DESC LIMIT 1');
        $lookup->execute($baseParams + $keyParams);
        $mappingId = (int)($lookup->fetchColumn() ?: 0);
        if ($mappingId <= 0) {
            throw new RuntimeException('Die gespeicherte externe Zuordnung konnte nicht eindeutig verifiziert werden.');
        }
        return $mappingId;
    }

    public static function saveMapping(PDO $pdo, string $source, string $externalAddressId, int $customerId, ?int $customerAddressId, string $sourceCustomerNumber, string $sourceCustomerName, int $userId, bool $preserveEmptyCustomerNumber = true): int
    {
        $source = self::normalizeSource($source);
        $externalAddressId = trim($externalAddressId);
        $sourceCustomerNumber = trim($sourceCustomerNumber);
        $sourceCustomerName = trim($sourceCustomerName);
        if ($source === '' || $customerId <= 0 || ($externalAddressId === '' && $sourceCustomerNumber === '')) {
            throw new RuntimeException('Mindestens eine externe Kundennummer oder Adressnummer ist erforderlich.');
        }
        if ($externalAddressId === '' && !self::externalAddressNumberAllowsNull($pdo)) {
            throw new RuntimeException('Die Datenbankmigration 166_shippingnet_customer_and_address_numbers.sql muss zuerst ausgeführt werden.');
        }
        if ($customerAddressId) {
            $check = $pdo->prepare('SELECT 1 FROM customer_addresses WHERE id=:id AND customer_id=:customer_id LIMIT 1');
            $check->execute([':id'=>$customerAddressId,':customer_id'=>$customerId]);
            if (!$check->fetchColumn()) { throw new RuntimeException('Die gewählte Adresse gehört nicht zum Unternehmen.'); }
        }

        $existingAtAddress = self::addressMapping($pdo, $source, $customerId, $customerAddressId);
        if ($source === 'translogica' && $externalAddressId !== '') {
            $pairSql = 'SELECT * FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id AND is_active=1 AND external_address_id=:external_address_id';
            $pairParams = [':source'=>$source, ':customer_id'=>$customerId, ':external_address_id'=>$externalAddressId];
            if ($customerAddressId === null) { $pairSql .= ' AND customer_address_id IS NULL'; }
            else { $pairSql .= ' AND customer_address_id=:customer_address_id'; $pairParams[':customer_address_id']=$customerAddressId; }
            $pairSql .= ' ORDER BY id DESC LIMIT 1';
            $pairStmt = $pdo->prepare($pairSql);
            $pairStmt->execute($pairParams);
            $existingAtAddress = $pairStmt->fetch() ?: null;
        }
        $existingId = (int)($existingAtAddress['id'] ?? 0);
        $oldCustomerNumber = trim((string)($existingAtAddress['source_customer_number'] ?? ''));
        $oldAddressNumber = trim((string)($existingAtAddress['external_address_id'] ?? ''));

        if (in_array($source, ['shippingnet','translogica'], true)) {
            self::ensureShippingnetAddressSchema($pdo);
            if ($sourceCustomerNumber === '') {
                throw new RuntimeException(($source === 'shippingnet' ? 'SN-' : 'TL-').'Kundennummer ist für die Umsatzzuordnung erforderlich.');
            }
            self::assertSourceCustomerNumberAvailable($pdo, $source, $sourceCustomerNumber, $customerId, $customerAddressId, $existingId);
            $existing = $existingAtAddress;
        } else {
            $existing = $externalAddressId !== '' ? self::findMapping($pdo, $source, $externalAddressId) : $existingAtAddress;
            if ($existing && (int)$existing['customer_id'] !== $customerId) {
                throw new RuntimeException('Diese externe Adressnummer ist bereits einem anderen Unternehmen zugeordnet. Die bestehende Zuordnung muss zuerst deaktiviert werden.');
            }
        }

        if ($existing) {
            $customerNumberValue = $sourceCustomerNumber !== ''
                ? $sourceCustomerNumber
                : ($preserveEmptyCustomerNumber ? ($existing['source_customer_number'] ?? null) : null);
            $customerNameValue = $sourceCustomerName !== '' ? $sourceCustomerName : ($existing['source_customer_name'] ?? null);
            $update = $pdo->prepare('UPDATE customer_external_ids SET external_address_id=:external_address_id,customer_id=:customer_id,customer_address_id=:customer_address_id,source_customer_number=:source_customer_number,source_customer_name=:source_customer_name,is_active=1,updated_by=:updated_by,updated_at=NOW() WHERE id=:mapping_id');
            $update->execute([
                ':external_address_id'=>$externalAddressId !== '' ? $externalAddressId : null,
                ':customer_id'=>$customerId,
                ':customer_address_id'=>$customerAddressId,
                ':source_customer_number'=>$customerNumberValue,
                ':source_customer_name'=>$customerNameValue,
                ':updated_by'=>$userId ?: null,
                ':mapping_id'=>(int)$existing['id'],
            ]);
            $mappingId = (int)$existing['id'];
        } else {
            $insert = $pdo->prepare('INSERT INTO customer_external_ids (source,external_address_id,customer_id,customer_address_id,source_customer_number,source_customer_name,is_active,created_by,updated_by,created_at,updated_at) VALUES (:source,:external_address_id,:customer_id,:customer_address_id,:source_customer_number,:source_customer_name,1,:created_by,:updated_by,NOW(),NOW())');
            $insert->execute([
                ':source'=>$source,
                ':external_address_id'=>$externalAddressId !== '' ? $externalAddressId : null,
                ':customer_id'=>$customerId,
                ':customer_address_id'=>$customerAddressId,
                ':source_customer_number'=>$sourceCustomerNumber !== '' ? $sourceCustomerNumber : null,
                ':source_customer_name'=>$sourceCustomerName !== '' ? $sourceCustomerName : null,
                ':created_by'=>$userId ?: null,
                ':updated_by'=>$userId ?: null,
            ]);
            // Nach dem INSERT kann der globale Audit-Layer bereits in change_logs
            // geschrieben haben. lastInsertId() ist deshalb nur ein Kandidat und muss
            // zwingend gegen customer_external_ids verifiziert werden.
            $mappingId = self::resolveSavedMappingId(
                $pdo,
                (int)$pdo->lastInsertId(),
                $source,
                $customerId,
                $customerAddressId,
                $sourceCustomerNumber,
                $externalAddressId
            );
        }

        if (in_array($source, ['shippingnet','translogica'], true)) {
            // Shipping.net bleibt je interner Adresse eindeutig. Bei Translogica
            // bilden Kundennummer und Adress-ID dagegen ein Paar; mehrere Paare
            // derselben internen Adresse bleiben aktiv.
            if ($source === 'shippingnet') {
            $duplicateSql = "SELECT id,source_customer_number FROM customer_external_ids WHERE source=:source AND customer_id=:customer_id AND is_active=1 AND id<>:mapping_id";
            $duplicateParams = [':source'=>$source, ':customer_id'=>$customerId, ':mapping_id'=>$mappingId];
            if ($customerAddressId === null) {
                $duplicateSql .= ' AND customer_address_id IS NULL';
            } else {
                $duplicateSql .= ' AND customer_address_id=:customer_address_id';
                $duplicateParams[':customer_address_id'] = $customerAddressId;
            }
            $duplicateStmt = $pdo->prepare($duplicateSql);
            $duplicateStmt->execute($duplicateParams);
            $duplicateRows = $duplicateStmt->fetchAll() ?: [];
            foreach ($duplicateRows as $duplicateRow) {
                $duplicateCustomerNumber = self::normalizeExternalNumber((string)($duplicateRow['source_customer_number'] ?? ''));
                if ($duplicateCustomerNumber !== '') {
                    $clearDuplicateFacts = $pdo->prepare("UPDATE revenue_facts SET customer_external_id=NULL,customer_id=NULL,customer_address_id=NULL,updated_at=NOW() WHERE source=:source AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=:customer_number");
                    $clearDuplicateFacts->execute([':source'=>$source, ':customer_number'=>$duplicateCustomerNumber]);
                }
            }
            if ($duplicateRows) {
                $duplicateIds = array_map(static fn(array $row): int => (int)$row['id'], $duplicateRows);
                $placeholders = implode(',', array_fill(0, count($duplicateIds), '?'));
                $deactivateDuplicates = $pdo->prepare('UPDATE customer_external_ids SET is_active=0,updated_by=?,updated_at=NOW() WHERE id IN ('.$placeholders.')');
                $deactivateDuplicates->execute(array_merge([$userId ?: null], $duplicateIds));
            }
            }

            if ($oldCustomerNumber !== '' && self::normalizeExternalNumber($oldCustomerNumber) !== self::normalizeExternalNumber($sourceCustomerNumber)) {
                $clearOldSql = "UPDATE revenue_facts SET customer_external_id=NULL,customer_id=NULL,customer_address_id=NULL,updated_at=NOW()
                    WHERE source=:source AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=:customer_number";
                $clearOldParams = [':source'=>$source, ':customer_number'=>self::normalizeExternalNumber($oldCustomerNumber)];
                if ($source === 'translogica' && $oldAddressNumber !== '') {
                    $clearOldSql .= " AND UPPER(REPLACE(TRIM(external_address_id),' ',''))=:external_address_id";
                    $clearOldParams[':external_address_id'] = self::normalizeExternalNumber($oldAddressNumber);
                }
                $clearOld = $pdo->prepare($clearOldSql);
                $clearOld->execute($clearOldParams);
            }
            if ($sourceCustomerNumber !== '') {
                $factSql = "UPDATE revenue_facts SET customer_external_id=:external_id,customer_id=:customer_id,customer_address_id=:customer_address_id,updated_at=NOW()
                    WHERE source=:source AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=:customer_number";
                $factParams = [
                    ':external_id'=>$mappingId,
                    ':customer_id'=>$customerId,
                    ':customer_address_id'=>$customerAddressId,
                    ':source'=>$source,
                    ':customer_number'=>self::normalizeExternalNumber($sourceCustomerNumber),
                ];
                if ($source === 'translogica' && $externalAddressId !== '') {
                    $factSql .= " AND UPPER(REPLACE(TRIM(external_address_id),' ',''))=:external_address_id";
                    $factParams[':external_address_id'] = self::normalizeExternalNumber($externalAddressId);
                }
                $updateFacts = $pdo->prepare($factSql);
                $updateFacts->execute($factParams);
            }
        } elseif ($externalAddressId !== '') {
            if ($oldAddressNumber !== '' && $oldAddressNumber !== $externalAddressId) {
                $clearOld = $pdo->prepare('UPDATE revenue_facts SET customer_external_id=NULL,customer_id=NULL,customer_address_id=NULL,updated_at=NOW() WHERE source=:source AND external_address_id=:external_address_id');
                $clearOld->execute([':source'=>$source, ':external_address_id'=>$oldAddressNumber]);
            }
            $updateFacts = $pdo->prepare('UPDATE revenue_facts SET customer_external_id=:external_id,customer_id=:customer_id,customer_address_id=:customer_address_id,updated_at=NOW() WHERE source=:source AND external_address_id=:external_address_id');
            $updateFacts->execute([
                ':external_id'=>$mappingId,
                ':customer_id'=>$customerId,
                ':customer_address_id'=>$customerAddressId,
                ':source'=>$source,
                ':external_address_id'=>$externalAddressId,
            ]);
        }
        return $mappingId;
    }

    public static function clearAddressMapping(PDO $pdo, string $source, int $customerId, ?int $customerAddressId, int $userId): void
    {
        if (!self::tableExists($pdo, 'customer_external_ids')) { return; }
        $mapping = self::addressMapping($pdo, $source, $customerId, $customerAddressId);
        if (!$mapping || empty($mapping['is_active'])) { return; }
        self::disableMapping($pdo, (int)$mapping['id'], $customerId, $userId);
    }

    public static function disableMapping(PDO $pdo, int $mappingId, int $customerId, int $userId): void
    {
        if ($mappingId <= 0 || $customerId <= 0) { throw new RuntimeException('Ungültige Zuordnung.'); }
        $stmt = $pdo->prepare('SELECT * FROM customer_external_ids WHERE id=:mapping_id AND customer_id=:customer_id LIMIT 1');
        $stmt->execute([':mapping_id'=>$mappingId, ':customer_id'=>$customerId]);
        $mapping = $stmt->fetch();
        if (!$mapping) { throw new RuntimeException('Zuordnung nicht gefunden.'); }
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) { $pdo->beginTransaction(); }
        try {
            $deactivate = $pdo->prepare('UPDATE customer_external_ids SET is_active=0,updated_by=:updated_by,updated_at=NOW() WHERE id=:mapping_id');
            $deactivate->execute([':updated_by'=>$userId ?: null, ':mapping_id'=>$mappingId]);
            $source = self::normalizeSource((string)($mapping['source'] ?? ''));
            if (in_array($source, ['shippingnet','translogica'], true)) {
                $customerNumber = self::normalizeExternalNumber((string)($mapping['source_customer_number'] ?? ''));
                if ($customerNumber !== '') {
                    $facts = $pdo->prepare("UPDATE revenue_facts SET customer_external_id=NULL,customer_id=NULL,customer_address_id=NULL,updated_at=NOW()
                        WHERE source=:source AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=:customer_number");
                    $facts->execute([':source'=>$source, ':customer_number'=>$customerNumber]);
                }
            } else {
                $externalAddressId = trim((string)($mapping['external_address_id'] ?? ''));
                if ($externalAddressId !== '') {
                    $facts = $pdo->prepare('UPDATE revenue_facts SET customer_external_id=NULL,customer_id=NULL,customer_address_id=NULL,updated_at=NOW() WHERE source=:source AND external_address_id=:external_address_id');
                    $facts->execute([':source'=>$source, ':external_address_id'=>$externalAddressId]);
                }
            }
            if ($ownsTransaction) { $pdo->commit(); }
        } catch (Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    public static function customerGroupIds(PDO $pdo, int $customerId): array
    {
        if ($customerId <= 0) { return []; }
        $root = $customerId;
        $seen = [];
        for ($i=0;$i<30;$i++) {
            if (isset($seen[$root])) { break; }
            $seen[$root] = true;
            $stmt = $pdo->prepare('SELECT parent_customer_id FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$root]);
            $parent = (int)($stmt->fetchColumn() ?: 0);
            if ($parent <= 0) { break; }
            $root = $parent;
        }
        $ids = [$root]; $frontier = [$root];
        for ($depth=0;$depth<30 && $frontier;$depth++) {
            $ph = implode(',', array_fill(0,count($frontier),'?'));
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE parent_customer_id IN ('.$ph.')');
            $stmt->execute(array_values($frontier));
            $next = [];
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
                $id=(int)$id; if ($id>0 && !in_array($id,$ids,true)) { $ids[]=$id; $next[]=$id; }
            }
            $frontier=$next;
        }
        return $ids;
    }

    public static function periodRange(
        string $preset,
        ?string $from = null,
        ?string $to = null,
        ?int $year = null,
        ?int $month = null,
        ?int $quarter = null,
        ?int $week = null
    ): array {
        $tz = new DateTimeZone('Europe/Vienna');
        $now = new DateTimeImmutable('now', $tz);
        $allowedPresets = ['week', 'month', 'quarter', 'halfyear', 'year', 'custom'];
        $preset = in_array(trim($preset), $allowedPresets, true) ? trim($preset) : 'year';

        $parseDate = static function (?string $value) use ($tz): ?DateTimeImmutable {
            $value = trim((string)$value);
            if ($value === '') { return null; }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            if (!$date || (is_array($errors) && ((int)$errors['warning_count'] > 0 || (int)$errors['error_count'] > 0))) { return null; }
            return $date;
        };

        $fromDate = $parseDate($from);
        $toDate = $parseDate($to);
        $anchor = $fromDate ?? $toDate ?? $now;

        $calendarYear = ($year !== null && $year >= 1900 && $year <= 2200)
            ? $year
            : (int)$anchor->format('Y');
        $isoYear = ($year !== null && $year >= 1900 && $year <= 2200)
            ? $year
            : (int)$anchor->format('o');
        $selectedMonth = ($month !== null && $month >= 1 && $month <= 12)
            ? $month
            : (int)$anchor->format('n');
        $selectedQuarter = ($quarter !== null && $quarter >= 1 && $quarter <= 4)
            ? $quarter
            : (int)ceil((int)$anchor->format('n') / 3);
        $selectedWeek = ($week !== null && $week >= 1 && $week <= 53)
            ? $week
            : (int)$anchor->format('W');

        if ($preset === 'week') {
            $maxWeek = (int)(new DateTimeImmutable($isoYear . '-12-28', $tz))->format('W');
            $selectedWeek = min(max(1, $selectedWeek), $maxWeek);
            $start = $now->setISODate($isoYear, $selectedWeek, 1)->setTime(0, 0);
            $end = $start->modify('+6 days');
            $calendarYear = $isoYear;
        } elseif ($preset === 'month') {
            $start = $now->setDate($calendarYear, $selectedMonth, 1)->setTime(0, 0);
            $end = $start->modify('last day of this month');
        } elseif ($preset === 'quarter') {
            $quarterStartMonth = (($selectedQuarter - 1) * 3) + 1;
            $start = $now->setDate($calendarYear, $quarterStartMonth, 1)->setTime(0, 0);
            $end = $start->modify('+2 months')->modify('last day of this month');
        } elseif ($preset === 'halfyear') {
            $halfyearStartMonth = (int)$anchor->format('n') <= 6 ? 1 : 7;
            $start = $anchor->setDate((int)$anchor->format('Y'), $halfyearStartMonth, 1)->setTime(0, 0);
            $end = $start->modify('+5 months')->modify('last day of this month');
            $calendarYear = (int)$start->format('Y');
        } elseif ($preset === 'custom' && $fromDate && $toDate) {
            $start = $fromDate;
            $end = $toDate;
            $calendarYear = (int)$start->format('Y');
        } elseif ($preset === 'year') {
            $start = $now->setDate($calendarYear, 1, 1)->setTime(0, 0);
            $end = $now->setDate($calendarYear, 12, 31)->setTime(0, 0);
        } else {
            $preset = 'year';
            $calendarYear = (int)$now->format('Y');
            $start = $now->setDate($calendarYear, 1, 1)->setTime(0, 0);
            $end = $now->setDate($calendarYear, 12, 31)->setTime(0, 0);
        }

        if ($end < $start) { [$start, $end] = [$end, $start]; }

        return [
            'preset' => $preset,
            'year' => $preset === 'week' ? $isoYear : $calendarYear,
            'month' => $selectedMonth,
            'quarter' => $selectedQuarter,
            'week' => $selectedWeek,
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
            'granularity' => $preset === 'week' ? 'week' : 'month',
        ];
    }

    public static function availableYears(PDO $pdo, array $filters = []): array
    {
        unset($filters['from'], $filters['to'], $filters['granularity']);
        [$where, $params] = self::buildWhere($filters);
        $stmt = $pdo->prepare(
            'SELECT DISTINCT YEAR(rf.period_month) AS revenue_year '
            . 'FROM revenue_facts rf WHERE ' . $where . ' AND rf.period_month IS NOT NULL '
            . 'ORDER BY revenue_year DESC'
        );
        $stmt->execute($params);
        $years = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $value) {
            $year = (int)$value;
            if ($year >= 1900 && $year <= 2200) { $years[] = $year; }
        }
        return array_values(array_unique($years));
    }

    /**
     * Bereitet Monatswerte abhängig von der Zeitspanne für ein sinnvolles Liniendiagramm auf.
     * Bis 18 Monate: monatlich, bis 48 Monate: quartalsweise, darüber: jährlich.
     *
     * @param array<int,array<string,mixed>> $byMonth
     * @return array{labels:array<int,string>,revenue:array<int,float>,margin:array<int,float>,granularity:string,granularity_label:string,bucket_count:int}
     */
    public static function adaptiveChartSeries(array $byMonth, string $from, string $to): array
    {
        try {
            $fromDate = new \DateTimeImmutable(substr($from, 0, 7).'-01');
            $toDate = new \DateTimeImmutable(substr($to, 0, 7).'-01');
        } catch (\Throwable) {
            $fromDate = new \DateTimeImmutable('first day of this month');
            $toDate = $fromDate;
        }
        if ($toDate < $fromDate) { [$fromDate, $toDate] = [$toDate, $fromDate]; }

        $monthCount = (((int)$toDate->format('Y') - (int)$fromDate->format('Y')) * 12)
            + (int)$toDate->format('n') - (int)$fromDate->format('n') + 1;
        $monthCount = max(1, min($monthCount, 1200));
        $granularity = $monthCount <= 18 ? 'month' : ($monthCount <= 48 ? 'quarter' : 'year');
        $granularityLabel = match ($granularity) {
            'quarter' => 'Quartalsweise',
            'year' => 'Jährliche',
            default => 'Monatliche',
        };

        $rowsByMonth = [];
        foreach ($byMonth as $row) {
            $key = substr((string)($row['group_key'] ?? ''), 0, 7);
            if (preg_match('/^\d{4}-\d{2}$/', $key)) { $rowsByMonth[$key] = $row; }
        }

        $shortMonths = [1=>'Jän',2=>'Feb',3=>'Mär',4=>'Apr',5=>'Mai',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Dez'];
        $buckets = [];
        $bucketOrder = [];
        $cursor = $fromDate;
        for ($index = 0; $index < $monthCount; $index++) {
            $year = (int)$cursor->format('Y');
            $month = (int)$cursor->format('n');
            $quarter = (int)ceil($month / 3);
            $bucketKey = match ($granularity) {
                'quarter' => sprintf('%04d-Q%d', $year, $quarter),
                'year' => (string)$year,
                default => $cursor->format('Y-m'),
            };
            if (!isset($buckets[$bucketKey])) {
                $label = match ($granularity) {
                    'quarter' => 'Q'.$quarter.' '.$year,
                    'year' => (string)$year,
                    default => $monthCount <= 12 ? $shortMonths[$month] : $shortMonths[$month].' '.substr((string)$year, -2),
                };
                $buckets[$bucketKey] = ['label'=>$label,'revenue'=>0.0,'margin'=>0.0];
                $bucketOrder[] = $bucketKey;
            }
            $row = $rowsByMonth[$cursor->format('Y-m')] ?? [];
            $buckets[$bucketKey]['revenue'] += (float)($row['revenue'] ?? 0);
            $buckets[$bucketKey]['margin'] += (float)($row['contribution_margin'] ?? 0);
            $cursor = $cursor->modify('+1 month');
        }

        $labels = [];
        $revenue = [];
        $margin = [];
        foreach ($bucketOrder as $bucketKey) {
            $labels[] = (string)$buckets[$bucketKey]['label'];
            $revenue[] = round((float)$buckets[$bucketKey]['revenue'], 2);
            $margin[] = round((float)$buckets[$bucketKey]['margin'], 2);
        }

        return [
            'labels'=>$labels,
            'revenue'=>$revenue,
            'margin'=>$margin,
            'granularity'=>$granularity,
            'granularity_label'=>$granularityLabel,
            'bucket_count'=>count($labels),
        ];
    }

    public static function aggregate(PDO $pdo, array $filters = [], string $groupBy = 'source'): array
    {
        [$where,$params] = self::buildWhere($filters);
        $groupSql = match ($groupBy) {
            'month' => 'DATE_FORMAT(rf.period_month,"%Y-%m-01")',
            'customer' => 'rf.customer_id',
            'address' => 'CONCAT(COALESCE(rf.customer_id,0),":",COALESCE(rf.customer_address_id,0),":",rf.source,":",CASE WHEN rf.source IN ("shippingnet","translogica") THEN COALESCE(rf.source_customer_number,"") ELSE COALESCE(rf.external_address_id,"") END)',
            'team' => 'COALESCE(NULLIF(rf.source_team,""),"—")',
            'dispatcher' => 'COALESCE(NULLIF(rf.source_dispatcher,""),"—")',
            default => 'rf.source',
        };
        $selectLabel = match ($groupBy) {
            'month' => $groupSql . ' AS group_key',
            'customer' => 'rf.customer_id AS group_key, MAX(c.name) AS group_label',
            'address' => $groupSql . ' AS group_key, MAX(CASE WHEN rf.customer_address_id IS NULL AND rf.customer_id IS NOT NULL THEN CONCAT("Hauptadresse · ",COALESCE(c.name,rf.source_customer_name,"Unternehmen")) ELSE COALESCE(ca.label,ca.name,c.name,rf.source_customer_name,"Nicht zugeordnet") END) AS group_label, MAX(rf.external_address_id) AS external_address_id, MAX(rf.source_customer_number) AS source_customer_number, MAX(rf.source) AS source',
            'team' => $groupSql . ' AS group_key',
            'dispatcher' => $groupSql . ' AS group_key',
            default => 'rf.source AS group_key',
        };
        $joins = ' LEFT JOIN customers c ON c.id=rf.customer_id LEFT JOIN customer_addresses ca ON ca.id=rf.customer_address_id';
        $sql = 'SELECT '.$selectLabel.', COUNT(*) AS booking_count, SUM(rf.revenue) AS revenue, SUM(rf.costs) AS costs, SUM(rf.contribution_margin) AS contribution_margin FROM revenue_facts rf'.$joins.' WHERE '.$where.' GROUP BY '.$groupSql.' ORDER BY ' . ($groupBy==='month' ? 'group_key' : 'revenue DESC');
        $stmt=$pdo->prepare($sql); $stmt->execute($params); $rows=$stmt->fetchAll() ?: [];
        foreach ($rows as &$row) {
            $rev=(float)$row['revenue']; $db=(float)$row['contribution_margin'];
            $row['contribution_margin_percent']=$rev!=0.0?$db/$rev*100:null;
        }
        unset($row);
        return $rows;
    }

    public static function totals(PDO $pdo, array $filters = []): array
    {
        [$where,$params]=self::buildWhere($filters);
        $stmt=$pdo->prepare('SELECT COUNT(*) AS booking_count,SUM(revenue) AS revenue,SUM(costs) AS costs,SUM(contribution_margin) AS contribution_margin,SUM(CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END) AS unmatched_count,SUM(CASE WHEN quality_flags_json IS NOT NULL AND quality_flags_json<>"[]" THEN 1 ELSE 0 END) AS warning_count FROM revenue_facts rf WHERE '.$where);
        $stmt->execute($params); $row=$stmt->fetch() ?: [];
        $row=array_merge(['booking_count'=>0,'revenue'=>0,'costs'=>0,'contribution_margin'=>0,'unmatched_count'=>0,'warning_count'=>0],$row);
        $row['contribution_margin_percent']=(float)$row['revenue']!==0.0?(float)$row['contribution_margin']/(float)$row['revenue']*100:null;
        return $row;
    }

    public static function bookings(PDO $pdo, array $filters, int $limit, int $offset): array
    {
        [$where,$params]=self::buildWhere($filters);
        $sql='SELECT rf.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name,rif.original_filename FROM revenue_facts rf LEFT JOIN customers c ON c.id=rf.customer_id LEFT JOIN customer_addresses ca ON ca.id=rf.customer_address_id LEFT JOIN revenue_import_files rif ON rif.id=rf.import_file_id WHERE '.$where.' ORDER BY rf.period_month DESC,rf.id DESC LIMIT '.max(1,$limit).' OFFSET '.max(0,$offset);
        $stmt=$pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll() ?: [];
    }

    public static function bookingCount(PDO $pdo, array $filters): int
    {
        [$where,$params]=self::buildWhere($filters); $stmt=$pdo->prepare('SELECT COUNT(*) FROM revenue_facts rf WHERE '.$where); $stmt->execute($params); return (int)$stmt->fetchColumn();
    }

    public static function unmatchedGroups(PDO $pdo, string $source = '', int $limit = 500): array
    {
        $params=[]; $where='rf.customer_id IS NULL';
        if ($source!=='') { $where.=' AND rf.source=:source'; $params[':source']=$source; }
        $groupKey = "CASE WHEN rf.source IN ('shippingnet','translogica') THEN UPPER(REPLACE(TRIM(rf.source_customer_number),' ','')) ELSE rf.external_address_id END";
        $stmt=$pdo->prepare('SELECT rf.source,MAX(rf.external_address_id) AS external_address_id,MAX(rf.source_customer_number) AS source_customer_number,MAX(rf.source_customer_name) AS source_customer_name,GROUP_CONCAT(DISTINCT NULLIF(rf.source_team,"") ORDER BY rf.source_team SEPARATOR ", ") AS teams,COUNT(*) AS booking_count,MIN(rf.period_month) AS first_period,MAX(rf.period_month) AS last_period,SUM(rf.revenue) AS revenue,SUM(rf.costs) AS costs,SUM(rf.contribution_margin) AS contribution_margin FROM revenue_facts rf WHERE '.$where.' GROUP BY rf.source,'.$groupKey.' ORDER BY revenue DESC LIMIT '.max(1,$limit));
        $stmt->execute($params); $rows=$stmt->fetchAll() ?: [];
        foreach($rows as &$row){$rev=(float)$row['revenue'];$db=(float)$row['contribution_margin'];$row['contribution_margin_percent']=$rev!=0.0?$db/$rev*100:null;} unset($row); return $rows;
    }

    public static function importRuns(PDO $pdo, int $limit=200): array
    {
        return $pdo->query('SELECT rif.*,rip.name AS profile_name FROM revenue_import_files rif LEFT JOIN revenue_import_profiles rip ON rip.id=rif.profile_id ORDER BY rif.id DESC LIMIT '.max(1,$limit))->fetchAll() ?: [];
    }

    private static function buildWhere(array $filters): array
    {
        $where=['1=1'];$params=[];
        $weekly = (($filters['granularity'] ?? '') === 'week');
        if ($weekly) {
            $from = (string)($filters['from'] ?? '');
            $to = (string)($filters['to'] ?? '');
            if ($from !== '' && $to !== '') {
                $fromDate = new DateTimeImmutable($from);
                $toDate = new DateTimeImmutable($to);
                $params[':from_service'] = $from;
                $params[':to_service'] = $to;
                $params[':from_yearweek'] = (int)$fromDate->format('o') * 100 + (int)$fromDate->format('W');
                $params[':to_yearweek'] = (int)$toDate->format('o') * 100 + (int)$toDate->format('W');
                $where[] = '((rf.service_date IS NOT NULL AND rf.service_date>=:from_service AND rf.service_date<=:to_service) OR (rf.service_date IS NULL AND rf.calendar_week IS NOT NULL AND (YEAR(rf.period_month)*100+rf.calendar_week)>=:from_yearweek AND (YEAR(rf.period_month)*100+rf.calendar_week)<=:to_yearweek))';
            } else {
                $where[] = '(rf.service_date IS NOT NULL OR rf.calendar_week IS NOT NULL)';
            }
        } else {
            if (!empty($filters['from'])) {$where[]='rf.period_month>=:from';$params[':from']=$filters['from'];}
            if (!empty($filters['to'])) {$where[]='rf.period_month<=:to';$params[':to']=$filters['to'];}
        }
        $source=self::normalizeSource((string)($filters['source']??'')); if($source!==''){$where[]='rf.source=:source';$params[':source']=$source;}
        if (!empty($filters['customer_id'])) {$where[]='rf.customer_id=:customer_id';$params[':customer_id']=(int)$filters['customer_id'];}
        if (!empty($filters['customer_ids']) && is_array($filters['customer_ids'])) {
            $ids=array_values(array_filter(array_map('intval',$filters['customer_ids']),static fn($id)=>$id>0));
            if($ids){$ph=[];foreach($ids as $i=>$id){$key=':cid'.$i;$ph[]=$key;$params[$key]=$id;}$where[]='rf.customer_id IN ('.implode(',',$ph).')';}
        }
        if (isset($filters['customer_address_id']) && $filters['customer_address_id']!=='') {$where[]='COALESCE(rf.customer_address_id,0)=:address_id';$params[':address_id']=(int)$filters['customer_address_id'];}
        if (!empty($filters['team'])) {$where[]='rf.source_team=:team';$params[':team']=$filters['team'];}
        if (!empty($filters['dispatcher'])) {$where[]='rf.source_dispatcher=:dispatcher';$params[':dispatcher']=$filters['dispatcher'];}
        if (!empty($filters['external_address_id'])) {$where[]='rf.external_address_id=:external_address_id';$params[':external_address_id']=$filters['external_address_id'];}
        if (!empty($filters['import_file_id'])) {$where[]='rf.import_file_id=:import_file_id';$params[':import_file_id']=(int)$filters['import_file_id'];}
        if (!empty($filters['q'])) {
            $where[]='(rf.external_revenue_id LIKE :q_revenue OR rf.external_address_id LIKE :q_address OR rf.source_customer_number LIKE :q_number OR rf.source_customer_name LIKE :q_name OR rf.source_team LIKE :q_team OR rf.source_dispatcher LIKE :q_dispatcher)';
            $like='%'.$filters['q'].'%';
            $params[':q_revenue']=$like;$params[':q_address']=$like;$params[':q_number']=$like;$params[':q_name']=$like;$params[':q_team']=$like;$params[':q_dispatcher']=$like;
        }
        if (!empty($filters['unmatched'])) {$where[]='rf.customer_id IS NULL';}
        if (!empty($filters['warnings'])) {$where[]='rf.quality_flags_json IS NOT NULL AND rf.quality_flags_json<>"[]"';}
        return [implode(' AND ',$where),$params];
    }

    private static function parseDecimal(string $value): float
    {
        $value=trim($value); if($value==='') return 0.0;
        $value=str_replace(["\xc2\xa0",' '],'',$value);
        if (str_contains($value,',') && str_contains($value,'.')) {
            if (strrpos($value,',') > strrpos($value,'.')) { $value=str_replace('.','',$value);$value=str_replace(',','.',$value); }
            else { $value=str_replace(',','',$value); }
        } elseif (str_contains($value,',')) { $value=str_replace('.','',$value);$value=str_replace(',','.',$value); }
        $value=preg_replace('/[^0-9eE+\-.]/','',$value) ?: '0';
        if(!is_numeric($value)) throw new RuntimeException('Ungültiger Zahlenwert: '.$value);
        return (float)$value;
    }

    private static function parseDate(string $value): string
    {
        $value=trim($value); if($value==='') return '';
        foreach(['Y-m-d','d.m.Y','d/m/Y','m/d/Y','Y-m','m.Y'] as $format){$d=DateTimeImmutable::createFromFormat('!'.$format,$value);if($d instanceof DateTimeImmutable){return $d->format('Y-m-d');}}
        try{return (new DateTimeImmutable($value))->format('Y-m-d');}catch(Throwable){return '';}
    }

    private static function parseDateTime(string $value): string
    {
        $value=trim($value); if($value==='') return '';
        try{return (new DateTimeImmutable($value))->format('Y-m-d H:i:s');}catch(Throwable){return '';}
    }

    private static function detectEncoding(string $sample): string
    {
        if (str_starts_with($sample, "\xEF\xBB\xBF")) { return 'UTF-8'; }
        if (function_exists('mb_check_encoding') && mb_check_encoding($sample, 'UTF-8')) { return 'UTF-8'; }
        if (function_exists('mb_detect_encoding')) {
            $enc = mb_detect_encoding($sample, ['UTF-8','Windows-1252','ISO-8859-1'], true);
            if (is_string($enc) && $enc !== '') { return $enc; }
        }
        return 'Windows-1252';
    }

    private static function convertToUtf8(string $value, string $encoding = 'auto', string $fallbackEncoding = 'Windows-1252'): string
    {
        if ($value === '') { return ''; }
        if (str_starts_with($value, "\xEF\xBB\xBF")) { $value = substr($value, 3); }

        $mode = strtoupper(trim($encoding));
        $isValidUtf8 = function_exists('mb_check_encoding')
            ? mb_check_encoding($value, 'UTF-8')
            : preg_match('//u', $value) === 1;

        // Im Auto-Modus ist jedes einzelne CSV-Feld maßgeblich. So bleiben korrekt
        // kodierte UTF-8-Fachfelder erhalten, selbst wenn andere Spalten derselben
        // Zeile binäre bzw. ungültige Bytes enthalten.
        if ($mode === '' || $mode === 'AUTO') {
            if ($isValidUtf8) { return self::repairUtf8Mojibake($value); }
            $sourceEncoding = self::detectFieldEncoding($value, $fallbackEncoding);
            return self::repairUtf8Mojibake(self::transcodeToUtf8($value, $sourceEncoding));
        }

        if ($mode === 'UTF-8' || $mode === 'UTF8') {
            if ($isValidUtf8) { return self::repairUtf8Mojibake($value); }
            return self::repairUtf8Mojibake(self::transcodeToUtf8($value, self::detectFieldEncoding($value, $fallbackEncoding)));
        }

        return self::repairUtf8Mojibake(self::transcodeToUtf8($value, $encoding));
    }

    private static function detectFieldEncoding(string $value, string $fallback): string
    {
        if (function_exists('mb_detect_encoding')) {
            $enc = mb_detect_encoding($value, ['Windows-1252','ISO-8859-1'], true);
            if (is_string($enc) && $enc !== '') { return $enc; }
        }
        $fallback = trim($fallback);
        return in_array(strtoupper($fallback), ['WINDOWS-1252','ISO-8859-1'], true) ? $fallback : 'Windows-1252';
    }

    private static function transcodeToUtf8(string $value, string $sourceEncoding): string
    {
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($value, 'UTF-8', $sourceEncoding ?: 'Windows-1252');
        }
        if (function_exists('iconv')) {
            $converted = @iconv($sourceEncoding ?: 'Windows-1252', 'UTF-8//IGNORE', $value);
            if (is_string($converted)) { return $converted; }
        }
        return preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $value) ?? $value;
    }

    private static function repairUtf8Mojibake(string $value): string
    {
        if ($value === '' || self::mojibakeScore($value) === 0) { return $value; }

        $candidates = [];
        if (function_exists('mb_convert_encoding')) {
            foreach (['Windows-1252','ISO-8859-1'] as $target) {
                try {
                    $candidate = mb_convert_encoding($value, $target, 'UTF-8');
                    if (self::isValidUtf8($candidate)) { $candidates[] = $candidate; }
                } catch (Throwable) {}
            }
        } elseif (function_exists('iconv')) {
            foreach (['Windows-1252','ISO-8859-1'] as $target) {
                $candidate = @iconv('UTF-8', $target . '//IGNORE', $value);
                if (is_string($candidate) && self::isValidUtf8($candidate)) { $candidates[] = $candidate; }
            }
        }

        $best = $value;
        $bestScore = self::mojibakeScore($value);
        foreach ($candidates as $candidate) {
            $score = self::mojibakeScore($candidate);
            if ($score < $bestScore) { $best = $candidate; $bestScore = $score; }
        }
        return $best;
    }

    private static function mojibakeScore(string $value): int
    {
        $markers = ['Ã','Â','â€','â€“','â€”','â€™','â€œ','â€ž','â€¦','ðŸ','ï¿½'];
        $score = 0;
        foreach ($markers as $marker) { $score += substr_count($value, $marker); }
        return $score;
    }

    private static function isValidUtf8(string $value): bool
    {
        return function_exists('mb_check_encoding') ? mb_check_encoding($value, 'UTF-8') : preg_match('//u', $value) === 1;
    }
    private static function detectDelimiter(string $line): string
    {
        $scores=[];foreach([',',';',"\t",'|'] as $d){$scores[$d]=substr_count($line,$d);}arsort($scores);$d=(string)array_key_first($scores);return ($scores[$d]??0)>0?$d:',';
    }
    private static function csvControlCharacter(string $value, string $fallback, bool $allowEmpty = false): string
    {
        if ($allowEmpty && $value === '') { return ''; }
        if ($value === '') { $value = $fallback; }
        return $value !== '' ? $value[0] : ($allowEmpty ? '' : $fallback[0]);
    }
    private static function decodeJson(string $json,array $default): array
    {
        if(trim($json)==='') return $default; $decoded=json_decode($json,true); return is_array($decoded)?$decoded:$default;
    }
    private static function uniqueTarget(string $directory,string $filename): string
    {
        $filename=preg_replace('/[^A-Za-z0-9._-]+/','_',basename($filename)) ?: 'import.csv';
        $target=rtrim($directory,'/\\').'/'.$filename; if(!file_exists($target)) return $target;
        $ext=pathinfo($filename,PATHINFO_EXTENSION);$base=pathinfo($filename,PATHINFO_FILENAME);return rtrim($directory,'/\\').'/'.$base.'_'.date('Ymd_His').'_'.substr(bin2hex(random_bytes(3)),0,6).($ext!==''?'.'.$ext:'');
    }
}
