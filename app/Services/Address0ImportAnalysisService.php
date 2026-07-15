<?php
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class Address0ImportAnalysisService
{
    private const DEFAULT_LIMIT = 25;

    public static function analyze(PDO $pdo, string $file): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }

        $parsed = self::parseDump($file);
        $customersByUid = self::customersByUid($pdo);
        $mainExternal = self::mainExternalNumbers($pdo);

        $summary = $parsed['summary'];
        $summary += [
            'existing_uid_groups' => 0,
            'new_uid_groups' => 0,
            'new_company_rows' => 0,
            'contacts_for_new_companies' => 0,
            'supplement_shippingnet' => 0,
            'supplement_translogica' => 0,
            'supplement_total' => 0,
            'supplement_review' => 0,
            'supplement_rejected' => 0,
            'supplement_address_deviation' => 0,
            'manual_review_groups' => 0,
            'branch_project_groups' => 0,
            'branch_project_rows' => 0,
        ];

        $examples = [
            'supplements' => [],
            'branch_project' => [],
            'existing_skipped' => [],
            'new_companies' => [],
            'missing_uid' => $parsed['examples']['missing_uid'],
        ];

        foreach ($parsed['uid_groups'] as $uid => $group) {
            $existing = $customersByUid[$uid] ?? null;
            $shippingCandidates = self::distinctCandidates($group['external']['shippingnet'] ?? []);
            $translogicaCandidates = self::distinctCandidates($group['external']['translogica'] ?? []);
            $hasSeveralAddresses = count($group['addresses']) > 1;
            $hasSeveralExternalNumbers = count($shippingCandidates) > 1 || count($translogicaCandidates) > 1;
            $isBranchProjectCandidate = $hasSeveralAddresses || $hasSeveralExternalNumbers;

            if ($isBranchProjectCandidate) {
                $summary['branch_project_groups']++;
                $summary['branch_project_rows'] += max(0, (int)$group['rows'] - 1);
                self::pushLimited($examples['branch_project'], [
                    'uid' => $uid,
                    'name' => $group['name'],
                    'rows' => (int)$group['rows'],
                    'addresses' => count($group['addresses']),
                    'shippingnet' => implode(', ', array_keys($shippingCandidates)),
                    'translogica' => implode(', ', array_keys($translogicaCandidates)),
                    'decision' => $existing ? 'Bestehende UID: nur pruefen/ggf. externe Nummern ergaenzen' : 'Neue UID: Hauptfirma plus Niederlassung/Projektadresse pruefen',
                ]);
            }

            if ($existing) {
                $summary['existing_uid_groups']++;
                $customerId = (int)$existing['id'];
                $supplemented = false;
                foreach ([
                    'shippingnet' => $shippingCandidates,
                    'translogica' => $translogicaCandidates,
                ] as $source => $candidates) {
                    $hasMainNumber = !empty($mainExternal[$customerId][$source]);
                    if (!$hasMainNumber && count($candidates) === 1) {
                        $candidate = reset($candidates);
                        $nameCheck = self::companyNameCheck((string)($existing['name'] ?? ''), (string)$group['name']);
                        if ($nameCheck['status'] === 'ok') {
                            $summary[$source === 'shippingnet' ? 'supplement_shippingnet' : 'supplement_translogica']++;
                            $summary['supplement_total']++;
                        } elseif ($nameCheck['status'] === 'review') {
                            $summary['supplement_review']++;
                            $summary['manual_review_groups']++;
                        } else {
                            $summary['supplement_rejected']++;
                        }
                        $addressCheck = self::addressCheck($existing, $group);
                        if (($addressCheck['status'] ?? '') === 'deviation') {
                            $summary['supplement_address_deviation']++;
                        }
                        $manualControlNote = self::manualControlNote($uid, (string)($existing['name'] ?? ''), (string)$group['name'], $source, (string)($candidate['number'] ?? ''), (string)($candidate['external_address_id'] ?? ''), $nameCheck);
                        $supplemented = true;
                        self::pushLimited($examples['supplements'], [
                            'uid' => $uid,
                            'customer_id' => $customerId,
                            'customer_name' => (string)($existing['name'] ?? ''),
                            'vies_name' => (string)$group['name'],
                            'source' => $source,
                            'source_customer_number' => (string)($candidate['number'] ?? ''),
                            'external_address_id' => (string)($candidate['external_address_id'] ?? ''),
                            'source_name' => $group['name'],
                            'name_score' => (string)$nameCheck['score'],
                            'name_status' => (string)$nameCheck['status'],
                            'status_label' => (string)$nameCheck['label'],
                            'decision' => (string)$nameCheck['decision'],
                            'manual_control_note' => $manualControlNote,
                            'address_status' => (string)$addressCheck['status'],
                            'address_status_label' => (string)$addressCheck['label'],
                            'address_decision' => (string)$addressCheck['decision'],
                            'customer_address' => (string)$addressCheck['customer_address'],
                            'source_address' => (string)$addressCheck['source_address'],
                        ]);
                    } elseif (!$hasMainNumber && count($candidates) > 1) {
                        $summary['manual_review_groups']++;
                    }
                }
                if (!$supplemented) {
                    self::pushLimited($examples['existing_skipped'], [
                        'uid' => $uid,
                        'customer_id' => $customerId,
                        'customer_name' => (string)($existing['name'] ?? ''),
                        'source_name' => $group['name'],
                        'reason' => $isBranchProjectCandidate ? 'UID vorhanden, Mehrfachadresse/Nummern pruefen' : 'UID vorhanden, kein Neuimport',
                    ]);
                }
                continue;
            }

            $summary['new_uid_groups']++;
            $summary['new_company_rows'] += (int)$group['company_rows'];
            $summary['contacts_for_new_companies'] += (int)$group['contact_rows'];
            self::pushLimited($examples['new_companies'], [
                'uid' => $uid,
                'name' => $group['name'],
                'company_rows' => (int)$group['company_rows'],
                'contact_rows' => (int)$group['contact_rows'],
                'cas_note_rows' => (int)$group['cas_note_rows'],
                'addresses' => count($group['addresses']),
                'shippingnet' => implode(', ', array_keys($shippingCandidates)),
                'translogica' => implode(', ', array_keys($translogicaCandidates)),
                'decision' => 'Import moeglich; Stammdatenadresse vor Echtimport per VIES holen',
            ]);
        }

        $summary['customer_uids_loaded'] = count($customersByUid);
        $summary['file_size'] = (int)(filesize($file) ?: 0);

        return [
            'file' => [
                'path' => $file,
                'size' => $summary['file_size'],
                'sha1' => hash_file('sha1', $file) ?: '',
            ],
            'summary' => $summary,
            'examples' => $examples,
            'warnings' => array_merge($parsed['warnings'], self::databaseWarnings($pdo)),
        ];
    }

    public static function compareAddressMasterData(PDO $pdo, ?string $casFile, ?string $shippingnetFile, ?string $bmdFile): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }

        $master = self::addressMasterData($pdo);
        $summary = [
            'master_customers' => $master['summary']['customers'],
            'master_addresses' => $master['summary']['addresses'],
            'master_uids' => count($master['by_uid']),
            'master_shippingnet_numbers' => count($master['by_shippingnet_number']),
        ];
        $sources = [
            'cas' => self::emptyMasterCompareSource('CAS / ADDRESS0'),
            'shippingnet' => self::emptyMasterCompareSource('shipping.net'),
            'bmd' => self::emptyMasterCompareSource('BMD'),
        ];
        $warnings = self::databaseWarnings($pdo);

        if ($casFile && is_file($casFile) && is_readable($casFile)) {
            $parsed = self::parseDump($casFile);
            $sources['cas']['summary']['rows'] = (int)($parsed['summary']['rows'] ?? 0);
            $sources['cas']['summary']['rows_with_uid'] = (int)($parsed['summary']['rows_with_uid'] ?? 0);
            $sources['cas']['summary']['rows_without_uid'] = (int)($parsed['summary']['rows_without_uid'] ?? 0);
            $sources['cas']['summary']['unique_source_keys'] = count($parsed['uid_groups'] ?? []);
            foreach ($parsed['uid_groups'] as $uid => $group) {
                $sourceRow = [
                    'source' => 'CAS',
                    'name' => (string)($group['name'] ?? ''),
                    'uid' => (string)$uid,
                    'number' => '',
                    'debitor_number' => '',
                    'address' => self::firstAddressLabel(array_keys($group['addresses'] ?? [])),
                    'detail' => ((int)($group['rows'] ?? 0)).' Datensatz/Datensätze, '.count($group['addresses'] ?? []).' Adresse(n)',
                ];
                self::compareSourceRowWithMaster($sources['cas'], $master, $sourceRow);
            }
            foreach ($parsed['examples']['missing_uid'] ?? [] as $row) {
                self::pushLimited($sources['cas']['examples']['missing_uid'], [
                    'source' => 'CAS',
                    'name' => (string)($row['name'] ?? ''),
                    'uid' => '',
                    'number' => '',
                    'debitor_number' => '',
                    'address' => trim(implode(', ', array_filter([(string)($row['street'] ?? ''), trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? ''))]))),
                    'customer_id' => '',
                    'customer_name' => '',
                    'match' => 'keine UID',
                    'decision' => 'Keine automatische Zuordnung; UID in CAS klaeren.',
                ]);
            }
            $warnings = array_merge($warnings, $parsed['warnings'] ?? []);
        }

        if ($shippingnetFile && is_file($shippingnetFile) && is_readable($shippingnetFile)) {
            $shippingnet = self::readShippingnetCustomerList($shippingnetFile);
            $sources['shippingnet']['summary']['rows'] = (int)($shippingnet['summary']['rows'] ?? 0);
            $sources['shippingnet']['summary']['rows_with_uid'] = (int)($shippingnet['summary']['rows_with_uid'] ?? 0);
            $sources['shippingnet']['summary']['rows_without_uid'] = (int)($shippingnet['summary']['rows_without_uid'] ?? 0);
            $sources['shippingnet']['summary']['unique_source_keys'] = count($shippingnet['rows'] ?? []);
            foreach ($shippingnet['rows'] ?? [] as $row) {
                self::compareSourceRowWithMaster($sources['shippingnet'], $master, [
                    'source' => 'shipping.net',
                    'name' => (string)($row['name'] ?? ''),
                    'uid' => self::normalizeUid((string)($row['uid'] ?? '')),
                    'number' => (string)($row['number'] ?? ''),
                    'debitor_number' => (string)($row['debitor'] ?? ''),
                    'address' => (string)($row['address'] ?? ''),
                    'detail' => 'SN-Nr. '.(string)($row['number'] ?? '').' / Debitor '.(string)($row['debitor'] ?? ''),
                ]);
            }
            $warnings = array_merge($warnings, $shippingnet['warnings'] ?? []);
        }

        if ($bmdFile && is_file($bmdFile) && is_readable($bmdFile)) {
            $bmd = self::readBmdCustomerList($bmdFile);
            $sources['bmd']['summary']['rows'] = (int)($bmd['summary']['rows'] ?? 0);
            $sources['bmd']['summary']['rows_with_uid'] = (int)($bmd['summary']['rows_with_uid'] ?? 0);
            $sources['bmd']['summary']['rows_without_uid'] = (int)($bmd['summary']['rows_without_uid'] ?? 0);
            $sources['bmd']['summary']['unique_source_keys'] = count($bmd['rows'] ?? []);
            foreach ($bmd['rows'] ?? [] as $row) {
                self::compareSourceRowWithMaster($sources['bmd'], $master, [
                    'source' => 'BMD',
                    'name' => (string)($row['name'] ?? ''),
                    'uid' => self::normalizeUid((string)($row['uid'] ?? '')),
                    'number' => (string)($row['number'] ?? ''),
                    'debitor_number' => (string)($row['debitor_number'] ?? ''),
                    'address' => (string)($row['address'] ?? ''),
                    'detail' => 'BMD Kto-Nr. '.(string)($row['number'] ?? '').' / Debitor '.(string)($row['debitor_number'] ?? ''),
                ], true);
            }
            $warnings = array_merge($warnings, $bmd['warnings'] ?? []);
        }

        return [
            'summary' => $summary,
            'sources' => $sources,
            'warnings' => array_values(array_unique(array_filter($warnings))),
        ];
    }

    public static function createUidOnlyDump(string $sourceFile, string $targetFile): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($sourceFile) || !is_readable($sourceFile)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }

        $targetDirectory = dirname($targetFile);
        if (!is_dir($targetDirectory) || !is_writable($targetDirectory)) {
            throw new RuntimeException('Das Zielverzeichnis fuer die reduzierte ADDRESS0-Datei ist nicht beschreibbar.');
        }

        $sql = file_get_contents($sourceFile);
        if ($sql === false || $sql === '') {
            throw new RuntimeException('Die ADDRESS0-Datei ist leer oder konnte nicht gelesen werden.');
        }

        $out = fopen($targetFile, 'wb');
        if (!$out) {
            throw new RuntimeException('Die reduzierte ADDRESS0-Datei konnte nicht angelegt werden.');
        }

        $summary = [
            'source_file' => $sourceFile,
            'target_file' => $targetFile,
            'rows_total' => 0,
            'rows_kept' => 0,
            'rows_removed_without_uid' => 0,
            'insert_statements_total' => 0,
            'insert_statements_written' => 0,
        ];

        try {
            fwrite($out, "-- ADDRESS0 reduziert: nur Datensaetze mit UID\n");
            fwrite($out, "-- Quelle: ".basename($sourceFile)."\n");
            fwrite($out, "-- Erstellt: ".date('Y-m-d H:i:s')."\n\n");

            $length = strlen($sql);
            $searchOffset = 0;
            $foundInsert = false;
            $insertPattern = self::insertPattern('ADDRESS0');

            while (preg_match($insertPattern, $sql, $match, PREG_OFFSET_CAPTURE, $searchOffset)) {
                $foundInsert = true;
                $summary['insert_statements_total']++;
                $columns = array_map(static function (string $column): string {
                    return strtoupper(trim($column, " \t\r\n[]"));
                }, explode(',', $match[1][0]));
                $index = array_flip($columns);
                if (!isset($index['TURNOVERTAXID'])) {
                    throw new RuntimeException('Die Spalte TURNOVERTAXID fehlt in ADDRESS0.');
                }

                $offset = $match[0][1] + strlen($match[0][0]);
                $wroteStatement = false;

                while ($offset < $length) {
                    self::skipWhitespaceAndDelimiters($sql, $offset, $length);
                    if ($offset >= $length || $sql[$offset] !== '(') {
                        break;
                    }

                    $tupleStart = $offset;
                    $values = self::parseTuple($sql, $offset, $length);
                    if (!$values) { break; }
                    $tupleSql = substr($sql, $tupleStart, $offset - $tupleStart);
                    $summary['rows_total']++;

                    $uid = self::normalizeUid(self::clean($values[$index['TURNOVERTAXID']] ?? null));
                    if ($uid === '') {
                        $summary['rows_removed_without_uid']++;
                        continue;
                    }

                    if (!$wroteStatement) {
                        fwrite($out, rtrim($match[0][0])."\n");
                        $wroteStatement = true;
                        $summary['insert_statements_written']++;
                    } else {
                        fwrite($out, ",\n");
                    }
                    fwrite($out, $tupleSql);
                    $summary['rows_kept']++;
                }

                if ($wroteStatement) {
                    fwrite($out, ";\n\n");
                }
                $searchOffset = max($offset, $match[0][1] + strlen($match[0][0]));
            }

            if (!$foundInsert) {
                throw new RuntimeException('In der Datei wurde kein INSERT INTO dbo.ADDRESS0 (...) VALUES gefunden.');
            }
        } catch (Throwable $e) {
            fclose($out);
            @unlink($targetFile);
            throw $e;
        }

        fclose($out);
        $summary['target_size'] = (int)(filesize($targetFile) ?: 0);
        $summary['source_size'] = (int)(filesize($sourceFile) ?: 0);
        return $summary;
    }

    public static function importSupplementsForExistingCompanies(PDO $pdo, string $file, int $userId = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        self::ensureAddressQualitySchema($pdo);
        $candidates = self::supplementCandidatesForExistingCompanies($pdo, $file, 0);
        $summary = [
            'candidates' => count($candidates),
            'imported' => 0,
            'skipped' => 0,
            'errors' => 0,
            'address_deviations' => 0,
        ];
        $rows = [];

        foreach ($candidates as $candidate) {
            $row = $candidate;
            if (($candidate['address_status'] ?? '') === 'deviation') {
                $summary['address_deviations']++;
            }
            if (($candidate['name_status'] ?? '') !== 'ok') {
                $summary['skipped']++;
                $row['import_status'] = 'skipped';
                $row['import_message'] = 'Nicht importiert: Namensabgleich ist nicht eindeutig gruen.';
                self::pushLimited($rows, $row, 200);
                continue;
            }
            try {
                RevenueService::saveMapping(
                    $pdo,
                    (string)$candidate['source'],
                    (string)$candidate['external_address_id'],
                    (int)$candidate['customer_id'],
                    null,
                    (string)$candidate['source_customer_number'],
                    (string)$candidate['source_name'],
                    $userId
                );
                self::markAddressQualityFromCandidate($pdo, $candidate, $userId);
                $summary['imported']++;
                $row['import_status'] = 'imported';
                $row['import_message'] = (($candidate['address_status'] ?? '') === 'deviation')
                    ? 'Ergaenzung gespeichert; Hauptadresse wurde als pruefpflichtig markiert.'
                    : 'Ergaenzung gespeichert.';
            } catch (Throwable $e) {
                $summary['errors']++;
                $row['import_status'] = 'error';
                $row['import_message'] = $e->getMessage();
            }
            self::pushLimited($rows, $row, 200);
        }

        return [
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    public static function importNewCompanies(PDO $pdo, string $file, int $userId = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        $candidates = self::newCompanyCandidates($pdo, $file, 0);
        $summary = [
            'candidates' => count($candidates),
            'created' => 0,
            'mappings_created' => 0,
            'skipped' => 0,
            'errors' => 0,
        ];
        $rows = [];

        foreach ($candidates as $candidate) {
            $row = $candidate;
            if (($candidate['import_status'] ?? '') !== 'ready') {
                $summary['skipped']++;
                $row['import_status'] = 'skipped';
                $row['import_message'] = (string)($candidate['decision'] ?? 'Nicht importiert.');
                self::pushLimited($rows, $row, 200);
                continue;
            }

            try {
                $started = !$pdo->inTransaction();
                if ($started) { $pdo->beginTransaction(); }
                $customerId = self::createAddress0Customer($pdo, $candidate, $userId);
                $mappingCount = self::saveAddress0MainMappings($pdo, $customerId, $candidate, $userId);
                if ($started) { $pdo->commit(); }
                $summary['created']++;
                $summary['mappings_created'] += $mappingCount;
                $row['customer_id'] = $customerId;
                $row['import_status'] = 'created';
                $row['import_message'] = 'Firma angelegt'.($mappingCount > 0 ? '; '.$mappingCount.' Nummernzuordnung(en) gespeichert.' : '.');
            } catch (Throwable $e) {
                if (isset($started) && $started && $pdo->inTransaction()) { $pdo->rollBack(); }
                $summary['errors']++;
                $row['import_status'] = 'error';
                $row['import_message'] = $e->getMessage();
            }
            self::pushLimited($rows, $row, 200);
        }

        return [
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    public static function importBmdUidAddresses(PDO $pdo, string $address0OrBmdFile, string|int|null $bmdFileOrUserId = null, int $userId = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        $bmdFile = is_string($bmdFileOrUserId) ? $bmdFileOrUserId : $address0OrBmdFile;
        if (is_int($bmdFileOrUserId)) { $userId = $bmdFileOrUserId; }
        $run = self::startBmdUidImportRun($pdo, $bmdFile, $userId);
        do {
            $progress = self::processBmdUidImportBatch($pdo, (int)$run['run_id'], 500, $userId);
        } while (empty($progress['done']));
        $rows = self::bmdUidImportRows($pdo, (int)$run['run_id'], 200);
        $summary = [
            'candidates' => (int)($progress['total'] ?? 0),
            'created' => (int)($progress['created'] ?? 0),
            'skipped' => (int)($progress['skipped'] ?? 0),
            'errors' => (int)($progress['errors'] ?? 0),
            'run_id' => (int)$run['run_id'],
        ];
        return [
            'summary' => $summary,
            'rows' => $rows,
        ];
    }

    public static function startBmdUidImportRun(PDO $pdo, string $bmdFile, int $userId = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        self::ensureBmdUidImportSchema($pdo);
        self::ensureCustomerBmdDebitorSchema($pdo);
        if (!is_file($bmdFile) || !is_readable($bmdFile)) {
            throw new RuntimeException('Die BMD-Kundenliste wurde nicht gefunden oder ist nicht lesbar.');
        }
        $sha1 = hash_file('sha1', $bmdFile) ?: '';
        $running = $pdo->prepare("SELECT id FROM address0_bmd_uid_import_runs WHERE source_sha1=:sha1 AND status='running' ORDER BY id DESC LIMIT 1");
        $running->execute([':sha1'=>$sha1]);
        $existingId = (int)($running->fetchColumn() ?: 0);
        if ($existingId > 0) {
            return ['ok'=>true, 'run_id'=>$existingId, 'resumed'=>true] + self::bmdUidImportProgress($pdo, $existingId);
        }
        $total = count(self::bmdUidFileCandidates($bmdFile, 0));
        $stmt = $pdo->prepare('INSERT INTO address0_bmd_uid_import_runs (status,source_file,source_sha1,total_candidates,processed_candidates,created_count,skipped_count,error_count,next_offset,started_at,created_by,created_at,updated_at) VALUES ("running",:file,:sha1,:total,0,0,0,0,0,NOW(),:user_id,NOW(),NOW())');
        $stmt->execute([':file'=>$bmdFile, ':sha1'=>$sha1, ':total'=>$total, ':user_id'=>$userId ?: null]);
        $runId = (int)$pdo->lastInsertId();
        return ['ok'=>true, 'run_id'=>$runId, 'resumed'=>false] + self::bmdUidImportProgress($pdo, $runId);
    }

    public static function processBmdUidImportBatch(PDO $pdo, int $runId, int $limit = 250, int $userId = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        self::ensureBmdUidImportSchema($pdo);
        self::ensureCustomerBmdDebitorSchema($pdo);
        $limit = max(1, min(1000, $limit));
        $run = self::bmdUidImportRun($pdo, $runId);
        if (!$run) { throw new RuntimeException('BMD-Importlauf wurde nicht gefunden.'); }
        if (in_array((string)$run['status'], ['completed','completed_with_errors','failed'], true)) {
            return self::bmdUidImportProgress($pdo, $runId) + ['ok'=>true, 'done'=>true];
        }
        if ((string)$run['status'] !== 'running') {
            throw new RuntimeException('BMD-Importlauf hat einen nicht verarbeitbaren Status: '.(string)$run['status']);
        }

        $lockName = 'wz_bmd_uid_import_'.$runId;
        $lockAcquired = false;
        try {
            $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 0)');
            $lockStmt->execute([':lock_name'=>$lockName]);
            $lockAcquired = (int)$lockStmt->fetchColumn() === 1;
        } catch (Throwable) {
            $lockAcquired = true;
        }
        if (!$lockAcquired) {
            return self::bmdUidImportProgress($pdo, $runId) + ['ok'=>true, 'busy'=>true, 'done'=>false];
        }

        try {
            $candidates = self::bmdUidFileCandidates((string)$run['source_file'], 0);
            $offset = max(0, (int)$run['next_offset']);
            $processed = 0;
            $created = 0;
            $skipped = 0;
            $errors = 0;
            $existingUids = self::customersByUid($pdo);

            while ($processed < $limit && $offset < count($candidates)) {
                $candidate = $candidates[$offset];
                $result = self::importBmdUidCandidate($pdo, $candidate, $existingUids, $userId);
                $processed++;
                $offset++;
                if (($result['status'] ?? '') === 'created') { $created++; }
                elseif (($result['status'] ?? '') === 'error') { $errors++; }
                else { $skipped++; }
                self::insertBmdUidImportRow($pdo, $runId, $offset, $candidate, $result);
                $pdo->prepare('UPDATE address0_bmd_uid_import_runs SET processed_candidates=processed_candidates+1,created_count=created_count+:created,skipped_count=skipped_count+:skipped,error_count=error_count+:errors,next_offset=:next_offset,updated_at=NOW() WHERE id=:id')
                    ->execute([':created'=>(($result['status'] ?? '') === 'created' ? 1 : 0), ':skipped'=>(($result['status'] ?? '') === 'skipped' ? 1 : 0), ':errors'=>(($result['status'] ?? '') === 'error' ? 1 : 0), ':next_offset'=>$offset, ':id'=>$runId]);
                if (($result['status'] ?? '') === 'created') { $existingUids[self::normalizeUid((string)($candidate['uid'] ?? ''))] = ['id'=>(int)($result['customer_id'] ?? 0)]; }
            }

            $done = $offset >= count($candidates);
            if ($done) {
                $fresh = self::bmdUidImportRun($pdo, $runId) ?: [];
                $finalStatus = ((int)($fresh['error_count'] ?? 0) > 0) ? 'completed_with_errors' : 'completed';
                $pdo->prepare('UPDATE address0_bmd_uid_import_runs SET status=:status,finished_at=NOW(),updated_at=NOW() WHERE id=:id')
                    ->execute([':status'=>$finalStatus, ':id'=>$runId]);
            }
            return self::bmdUidImportProgress($pdo, $runId) + ['ok'=>true, 'done'=>$done, 'processed_now'=>$processed, 'created_now'=>$created, 'skipped_now'=>$skipped, 'errors_now'=>$errors];
        } catch (Throwable $e) {
            $pdo->prepare('UPDATE address0_bmd_uid_import_runs SET status="failed",error_message=:message,finished_at=NOW(),updated_at=NOW() WHERE id=:id')
                ->execute([':message'=>$e->getMessage(), ':id'=>$runId]);
            throw $e;
        } finally {
            if ($lockAcquired) {
                try {
                    $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
                    $release->execute([':lock_name'=>$lockName]);
                } catch (Throwable) {}
            }
        }
    }

    public static function bmdUidImportProgress(PDO $pdo, int $runId): array
    {
        $run = self::bmdUidImportRun($pdo, $runId);
        if (!$run) { return ['ok'=>false, 'run_id'=>$runId, 'done'=>true, 'status'=>'missing']; }
        $total = max(0, (int)($run['total_candidates'] ?? 0));
        $processed = max(0, (int)($run['processed_candidates'] ?? 0));
        $status = (string)($run['status'] ?? '');
        return [
            'ok'=>true,
            'run_id'=>$runId,
            'status'=>$status,
            'done'=>in_array($status, ['completed','completed_with_errors','failed'], true),
            'total'=>$total,
            'processed'=>$processed,
            'percent'=>$total > 0 ? min(100, (int)floor(($processed / $total) * 100)) : 100,
            'created'=>(int)($run['created_count'] ?? 0),
            'skipped'=>(int)($run['skipped_count'] ?? 0),
            'errors'=>(int)($run['error_count'] ?? 0),
            'error_message'=>(string)($run['error_message'] ?? ''),
        ];
    }

    public static function bmdUidImportRows(PDO $pdo, int $runId, int $limit = 200): array
    {
        self::ensureBmdUidImportSchema($pdo);
        $limit = max(1, min(1000, $limit));
        $stmt = $pdo->prepare('SELECT uid_number AS uid,bmd_name,bmd_debitor_number AS bmd_number,customer_id,row_status AS import_status,message AS import_message FROM address0_bmd_uid_import_rows WHERE run_id=:run_id ORDER BY id DESC LIMIT '.$limit);
        $stmt->execute([':run_id'=>$runId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function latestBmdUidImportRuns(PDO $pdo, int $limit = 5): array
    {
        self::ensureBmdUidImportSchema($pdo);
        $limit = max(1, min(20, $limit));
        $stmt = $pdo->query('SELECT * FROM address0_bmd_uid_import_runs ORDER BY id DESC LIMIT '.$limit);
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    public static function processRunningBmdUidImportRuns(PDO $pdo, int $runLimit = 3, int $batchLimit = 500, int $maxSeconds = 45, int $userId = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        self::ensureBmdUidImportSchema($pdo);
        self::ensureCustomerBmdDebitorSchema($pdo);
        $runLimit = max(1, min(10, $runLimit));
        $batchLimit = max(1, min(1000, $batchLimit));
        $deadline = microtime(true) + max(5, min(240, $maxSeconds));
        $stmt = $pdo->query('SELECT id FROM address0_bmd_uid_import_runs WHERE status="running" ORDER BY id ASC LIMIT '.$runLimit);
        $runIds = $stmt ? array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [];
        $runs = [];
        $processedNow = 0;
        $createdNow = 0;
        $skippedNow = 0;
        $errorsNow = 0;

        foreach ($runIds as $runId) {
            $last = null;
            do {
                $last = self::processBmdUidImportBatch($pdo, $runId, $batchLimit, $userId);
                $processedNow += (int)($last['processed_now'] ?? 0);
                $createdNow += (int)($last['created_now'] ?? 0);
                $skippedNow += (int)($last['skipped_now'] ?? 0);
                $errorsNow += (int)($last['errors_now'] ?? 0);
                if (!empty($last['busy']) || !empty($last['done'])) { break; }
            } while (microtime(true) < $deadline);
            $runs[] = $last ?: self::bmdUidImportProgress($pdo, $runId);
            if (microtime(true) >= $deadline) { break; }
        }

        $remainingStmt = $pdo->query('SELECT 1 FROM address0_bmd_uid_import_runs WHERE status="running" LIMIT 1');

        return [
            'ok' => true,
            'runs_found' => count($runIds),
            'runs_processed' => count($runs),
            'processed_now' => $processedNow,
            'created_now' => $createdNow,
            'skipped_now' => $skippedNow,
            'errors_now' => $errorsNow,
            'has_running' => (bool)($remainingStmt ? $remainingStmt->fetchColumn() : false),
            'runs' => $runs,
        ];
    }

    public static function supplementCandidatesForExistingCompanies(PDO $pdo, string $file, int $limit = self::DEFAULT_LIMIT): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }

        $parsed = self::parseDump($file);
        $customersByUid = self::customersByUid($pdo);
        $mainExternal = self::mainExternalNumbers($pdo);
        $rows = [];

        foreach ($parsed['uid_groups'] as $uid => $group) {
            $existing = $customersByUid[$uid] ?? null;
            if (!$existing) { continue; }
            $customerId = (int)$existing['id'];
            foreach ([
                'shippingnet' => self::distinctCandidates($group['external']['shippingnet'] ?? []),
                'translogica' => self::distinctCandidates($group['external']['translogica'] ?? []),
            ] as $source => $candidates) {
                if (!empty($mainExternal[$customerId][$source]) || count($candidates) !== 1) { continue; }
                $candidate = reset($candidates);
                $nameCheck = self::companyNameCheck((string)($existing['name'] ?? ''), (string)$group['name']);
                $addressCheck = self::addressCheck($existing, $group);
                $manualControlNote = self::manualControlNote($uid, (string)($existing['name'] ?? ''), (string)$group['name'], $source, (string)($candidate['number'] ?? ''), (string)($candidate['external_address_id'] ?? ''), $nameCheck);
                $row = [
                    'uid' => $uid,
                    'customer_id' => $customerId,
                    'customer_name' => (string)($existing['name'] ?? ''),
                    'vies_name' => (string)$group['name'],
                    'source' => $source,
                    'source_customer_number' => (string)($candidate['number'] ?? ''),
                    'external_address_id' => (string)($candidate['external_address_id'] ?? ''),
                    'source_name' => $group['name'],
                    'name_score' => (string)$nameCheck['score'],
                    'name_status' => (string)$nameCheck['status'],
                    'status_label' => (string)$nameCheck['label'],
                    'decision' => (string)$nameCheck['decision'],
                    'manual_control_note' => $manualControlNote,
                    'address_status' => (string)$addressCheck['status'],
                    'address_status_label' => (string)$addressCheck['label'],
                    'address_decision' => (string)$addressCheck['decision'],
                    'customer_address' => (string)$addressCheck['customer_address'],
                    'source_address' => (string)$addressCheck['source_address'],
                ];
                if ($limit > 0) {
                    self::pushLimited($rows, $row, $limit);
                } else {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    public static function bmdUidFileCandidates(string $bmdFile, int $limit = self::DEFAULT_LIMIT): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($bmdFile) || !is_readable($bmdFile)) {
            throw new RuntimeException('Die BMD-Kundenliste wurde nicht gefunden oder ist nicht lesbar.');
        }

        $bmd = self::readBmdCustomerList($bmdFile);
        $rows = [];
        foreach (($bmd['rows'] ?? []) as $entry) {
            $uid = self::normalizeUid((string)($entry['uid'] ?? ''));
            if (!self::isUsefulUid($uid)) { continue; }
            $candidateRow = [
                'type' => 'Firma',
                'address0_name' => '',
                'bmd_name' => (string)($entry['name'] ?? ''),
                'bmd_number' => (string)($entry['number'] ?? ''),
                'bmd_debitor_number' => (string)($entry['debitor_number'] ?? ''),
                'matched_number' => (string)($entry['number'] ?? ''),
                'matched_number_type' => 'BMD Kto-Nr.',
                'uid' => $uid,
                'address0_address' => '',
                'bmd_address' => (string)($entry['address'] ?? ''),
                'bmd_street' => (string)($entry['street'] ?? ''),
                'bmd_zip' => (string)($entry['zip'] ?? ''),
                'bmd_city' => (string)($entry['city'] ?? ''),
                'bmd_country_code' => (string)($entry['country_code'] ?? ''),
                'gross_sales' => number_format((float)($entry['gross_sales'] ?? 0), 2, ',', '.'),
                'previous_sales' => number_format((float)($entry['previous_sales'] ?? 0), 2, ',', '.'),
                'name_status' => 'ok',
                'status_label' => 'BMD UID vorhanden',
                'name_score' => '',
                'manual_control_note' => '',
                'import_status' => 'ready',
                'decision' => 'Import bereit: BMD-Adresse hat eine brauchbare UID.',
            ];
            if ($limit > 0) {
                self::pushLimited($rows, $candidateRow, $limit);
            } else {
                $rows[] = $candidateRow;
            }
        }

        return $rows;
    }

    public static function newCompanyCandidates(PDO $pdo, string $file, int $limit = self::DEFAULT_LIMIT): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }

        $parsed = self::parseDump($file);
        $customersByUid = self::customersByUid($pdo);
        $rows = [];

        foreach ($parsed['uid_groups'] as $uid => $group) {
            if (isset($customersByUid[$uid])) { continue; }
            $shippingCandidates = self::distinctCandidates($group['external']['shippingnet'] ?? []);
            $translogicaCandidates = self::distinctCandidates($group['external']['translogica'] ?? []);
            $addresses = array_keys($group['addresses'] ?? []);
            $hasSeveralAddresses = count($addresses) > 1;
            $hasSeveralExternalNumbers = count($shippingCandidates) > 1 || count($translogicaCandidates) > 1;
            $sourceAddress = count($addresses) === 1 ? self::addressPartsFromKey((string)$addresses[0]) : ['street'=>'','zip'=>'','city'=>'','country_code'=>self::uidCountryCode($uid)];
            $ready = !$hasSeveralAddresses && !$hasSeveralExternalNumbers && trim((string)$group['name']) !== '';
            $row = [
                'uid' => $uid,
                'name' => (string)$group['name'],
                'company_rows' => (int)$group['company_rows'],
                'contact_rows' => (int)$group['contact_rows'],
                'cas_note_rows' => (int)$group['cas_note_rows'],
                'addresses' => count($addresses),
                'shippingnet' => implode(', ', array_keys($shippingCandidates)),
                'translogica' => implode(', ', array_keys($translogicaCandidates)),
                'street' => (string)$sourceAddress['street'],
                'zip' => (string)$sourceAddress['zip'],
                'city' => (string)$sourceAddress['city'],
                'country_code' => (string)$sourceAddress['country_code'],
                'source_address' => self::formatAddressParts($sourceAddress),
                'import_status' => $ready ? 'ready' : 'review',
                'decision' => $ready
                    ? 'Import bereit: neue Firma mit eindeutiger Hauptadresse.'
                    : 'Nicht automatisch importiert: Mehrfachadresse, mehrere externe Nummern oder Name fehlt.',
                '_shippingnet_candidates' => $shippingCandidates,
                '_translogica_candidates' => $translogicaCandidates,
            ];
            if ($limit > 0) {
                self::pushLimited($rows, $row, $limit);
            } else {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public static function compareMissingUidWithShippingnet(string $address0File, string $shippingnetFile): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($address0File) || !is_readable($address0File)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }
        if (!is_file($shippingnetFile) || !is_readable($shippingnetFile)) {
            throw new RuntimeException('Die Shippingnet-Kundenliste wurde nicht gefunden oder ist nicht lesbar.');
        }

        $shippingnet = self::readShippingnetCustomerList($shippingnetFile);
        $address0 = self::missingUidShippingnetRows($address0File);
        $summary = [
            'address0_rows_without_uid' => $address0['summary']['rows_without_uid'],
            'address0_rows_without_uid_with_shippingnet_key' => $address0['summary']['rows_without_uid_with_shippingnet_key'],
            'shippingnet_rows' => $shippingnet['summary']['rows'],
            'shippingnet_rows_with_uid' => $shippingnet['summary']['rows_with_uid'],
            'shippingnet_address_rows' => $shippingnet['summary']['address_rows'] ?? 0,
            'shippingnet_unique_addresses' => $shippingnet['summary']['unique_addresses'] ?? 0,
            'shippingnet_numbers_loaded' => count($shippingnet['by_number']),
            'matches' => 0,
            'matches_with_uid' => 0,
            'matches_without_uid' => 0,
            'unique_companies_with_uid' => 0,
            'contacts_for_uid_clarification' => 0,
        ];
        $examples = [
            'uid_candidates' => [],
            'matched_without_uid' => [],
            'missing_shippingnet_match' => [],
        ];
        $uniqueCompanyKeys = [];

        foreach ($address0['rows'] as $row) {
            $matches = [];
            foreach ($row['shippingnet_keys'] as $key) {
                if (isset($shippingnet['by_number'][$key])) {
                    $matches[$key] = $shippingnet['by_number'][$key];
                }
            }

            if (!$matches) {
                self::pushLimited($examples['missing_shippingnet_match'], [
                    'type' => $row['type'],
                    'name' => $row['name'],
                    'shippingnet' => implode(', ', $row['shippingnet_keys']),
                    'address' => $row['address'],
                    'decision' => 'Kein Treffer in Shippingnet-Liste',
                ]);
                continue;
            }

            $summary['matches']++;
            $best = reset($matches);
            $uid = self::normalizeUid((string)($best['uid'] ?? ''));
            if (self::isUsefulUid($uid)) {
                $summary['matches_with_uid']++;
                if ($row['type'] === 'Firma') {
                    $uniqueCompanyKeys[$uid !== '' ? $uid : $row['name'].'|'.$row['address']] = true;
                } else {
                    $summary['contacts_for_uid_clarification']++;
                }
                self::pushLimited($examples['uid_candidates'], [
                    'type' => $row['type'],
                    'address0_name' => $row['name'],
                    'shippingnet_name' => (string)($best['name'] ?? ''),
                    'shippingnet_number' => (string)($best['number'] ?? ''),
                    'shippingnet_debitor' => (string)($best['debitor'] ?? ''),
                    'uid' => $uid,
                    'address0_address' => $row['address'],
                    'shippingnet_address' => (string)($best['address'] ?? ''),
                    'decision' => 'UID aus Shippingnet pruefen und in Zwischentabelle uebernehmen',
                ], 50);
            } else {
                $summary['matches_without_uid']++;
                self::pushLimited($examples['matched_without_uid'], [
                    'type' => $row['type'],
                    'address0_name' => $row['name'],
                    'shippingnet_name' => (string)($best['name'] ?? ''),
                    'shippingnet_number' => (string)($best['number'] ?? ''),
                    'shippingnet_debitor' => (string)($best['debitor'] ?? ''),
                    'uid' => (string)($best['uid'] ?? ''),
                    'decision' => 'Shippingnet-Treffer ohne brauchbare UID; manuell klaeren',
                ]);
            }
        }

        $summary['unique_companies_with_uid'] = count($uniqueCompanyKeys);

        return [
            'file' => [
                'path' => $shippingnetFile,
                'size' => (int)(filesize($shippingnetFile) ?: 0),
                'sha1' => hash_file('sha1', $shippingnetFile) ?: '',
            ],
            'summary' => $summary,
            'examples' => $examples,
            'warnings' => array_merge($address0['warnings'], $shippingnet['warnings']),
        ];
    }

    public static function compareMissingUidWithRevenue(string $address0File, string $revenueFile): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($address0File) || !is_readable($address0File)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }
        if (!is_file($revenueFile) || !is_readable($revenueFile)) {
            throw new RuntimeException('Die Umsatzdatei wurde nicht gefunden oder ist nicht lesbar.');
        }

        $address0 = self::missingUidExternalRows($address0File);
        $revenue = self::readRevenueDump($revenueFile);
        $summary = [
            'address0_rows_without_uid' => $address0['summary']['rows_without_uid'],
            'revenue_rows' => $revenue['summary']['rows'],
            'revenue_total_sales' => $revenue['summary']['total_sales'],
            'revenue_customers' => $revenue['summary']['customers'],
            'matches' => 0,
            'matched_total_sales' => 0.0,
            'matched_revenue_rows' => 0,
            'unique_companies_for_uid_clarification' => 0,
        ];
        $examples = [
            'revenue_candidates' => [],
        ];
        $uniqueCompanies = [];
        $globalSeenRevenueBuckets = [];

        foreach ($address0['rows'] as $row) {
            $matches = [];
            foreach ($row['shippingnet_keys'] as $key) {
                if (isset($revenue['shippingnet'][$key])) { $matches['shippingnet:'.$key] = $revenue['shippingnet'][$key]; }
            }
            foreach ($row['translogica_keys'] as $key) {
                if (isset($revenue['translogica'][$key])) { $matches['translogica:'.$key] = $revenue['translogica'][$key]; }
            }
            if (!$matches) { continue; }

            $summary['matches']++;
            $sales = 0.0;
            $revenueRows = 0;
            $sources = [];
            $revenueNames = [];
            $seenRevenueBuckets = [];
            foreach ($matches as $sourceKey => $match) {
                $bucketKey = (string)($match['name'] ?? '') . '|' . (string)($match['rows'] ?? 0) . '|' . number_format((float)($match['total_sales'] ?? 0), 2, '.', '');
                $sources[] = $sourceKey;
                if (isset($seenRevenueBuckets[$bucketKey])) { continue; }
                $seenRevenueBuckets[$bucketKey] = true;
                $sales += (float)($match['total_sales'] ?? 0);
                $revenueRows += (int)($match['rows'] ?? 0);
                if (!empty($match['name'])) { $revenueNames[] = (string)$match['name']; }
            }
            foreach ($seenRevenueBuckets as $bucketKey => $_) {
                if (isset($globalSeenRevenueBuckets[$bucketKey])) { continue; }
                $globalSeenRevenueBuckets[$bucketKey] = true;
            }
            $summary['matched_total_sales'] = 0.0;
            $summary['matched_revenue_rows'] = 0;
            foreach (array_keys($globalSeenRevenueBuckets) as $bucketKey) {
                $parts = explode('|', $bucketKey);
                $summary['matched_revenue_rows'] += (int)($parts[1] ?? 0);
                $summary['matched_total_sales'] += (float)($parts[2] ?? 0);
            }
            if ($row['type'] === 'Firma') {
                $uniqueCompanies[$row['name'].'|'.$row['address']] = true;
            }
            self::pushLimited($examples['revenue_candidates'], [
                'type' => $row['type'],
                'address0_name' => $row['name'],
                'revenue_name' => implode(' / ', array_values(array_unique($revenueNames))),
                'match_keys' => implode(', ', $sources),
                'revenue_rows' => (string)$revenueRows,
                'total_sales' => number_format($sales, 2, ',', '.'),
                'address' => $row['address'],
                'decision' => 'Umsatz vorhanden; in UID-Klaerung/Zwischentabelle aufnehmen',
            ], 50);
        }
        $summary['unique_companies_for_uid_clarification'] = count($uniqueCompanies);

        return [
            'file' => [
                'path' => $revenueFile,
                'size' => (int)(filesize($revenueFile) ?: 0),
                'sha1' => hash_file('sha1', $revenueFile) ?: '',
            ],
            'summary' => $summary,
            'examples' => $examples,
            'warnings' => array_merge($address0['warnings'], $revenue['warnings']),
        ];
    }

    public static function compareMissingUidWithBmd(string $address0File, string $bmdFile): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($address0File) || !is_readable($address0File)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }
        if (!is_file($bmdFile) || !is_readable($bmdFile)) {
            throw new RuntimeException('Die BMD-Kundenliste wurde nicht gefunden oder ist nicht lesbar.');
        }

        $address0 = self::missingUidExternalRows($address0File);
        $bmd = self::readBmdCustomerList($bmdFile);
        $summary = [
            'address0_rows_without_uid' => $address0['summary']['rows_without_uid'],
            'bmd_rows' => $bmd['summary']['rows'],
            'bmd_rows_with_uid' => $bmd['summary']['rows_with_uid'],
            'bmd_address_rows' => $bmd['summary']['address_rows'],
            'bmd_unique_addresses' => $bmd['summary']['unique_addresses'],
            'bmd_numbers_loaded' => count($bmd['by_number']),
            'bmd_debitor_numbers_loaded' => $bmd['summary']['debitor_numbers_loaded'],
            'matches' => 0,
            'matches_by_number' => 0,
            'matches_by_address' => 0,
            'matches_with_uid' => 0,
            'matches_with_uid_name_ok' => 0,
            'matches_with_uid_name_review' => 0,
            'matches_with_uid_name_rejected' => 0,
            'matches_without_uid' => 0,
            'unique_companies_with_uid' => 0,
        ];
        $examples = [
            'uid_candidates' => [],
            'address_candidates' => [],
            'matched_without_uid' => [],
        ];
        $uniqueCompanyKeys = [];

        foreach ($address0['rows'] as $row) {
            $matches = [];
            foreach ($row['shippingnet_customer_keys'] ?? $row['shippingnet_keys'] as $key) {
                if (isset($bmd['by_number'][$key])) {
                    $candidate = $bmd['by_number'][$key];
                    $candidate['matched_number'] = $key;
                    $candidate['matched_number_type'] = ((string)($candidate['number'] ?? '') === $key)
                        ? 'BMD Kto-Nr. = Shippingnet-Debitor'
                        : 'BMD Gegenverrechnungskonto/Debitor';
                    $matches['shippingnet-number:'.$key] = $candidate;
                }
            }
            $matchedByAddress = false;
            if (!$matches) {
                $addressKey = self::referenceAddressKey($row['name'], $row['address']);
                if ($addressKey !== '|' && isset($bmd['by_address'][$addressKey])) {
                    $matches['address'] = $bmd['by_address'][$addressKey];
                    $matchedByAddress = true;
                }
            }
            if (!$matches) { continue; }

            $summary['matches']++;
            if ($matchedByAddress) { $summary['matches_by_address']++; } else { $summary['matches_by_number']++; }
            $best = reset($matches);
            $uid = self::normalizeUid((string)($best['uid'] ?? ''));
            if (self::isUsefulUid($uid)) {
                $summary['matches_with_uid']++;
                $nameCheck = self::companyNameCheck((string)$row['name'], (string)($best['name'] ?? ''));
                if (($nameCheck['status'] ?? '') === 'ok') {
                    $summary['matches_with_uid_name_ok']++;
                } elseif (($nameCheck['status'] ?? '') === 'review') {
                    $summary['matches_with_uid_name_review']++;
                } else {
                    $summary['matches_with_uid_name_rejected']++;
                }
                if ($row['type'] === 'Firma' && ($nameCheck['status'] ?? '') === 'ok') {
                    $uniqueCompanyKeys[$uid !== '' ? $uid : $row['name'].'|'.$row['address']] = true;
                }
                $example = [
                    'type' => $row['type'],
                    'address0_name' => $row['name'],
                    'bmd_name' => (string)($best['name'] ?? ''),
                    'bmd_number' => (string)($best['number'] ?? ''),
                    'bmd_debitor_number' => (string)($best['debitor_number'] ?? ''),
                    'matched_number' => (string)($best['matched_number'] ?? ''),
                    'matched_number_type' => (string)($best['matched_number_type'] ?? ''),
                    'uid' => $uid,
                    'address0_address' => $row['address'],
                    'bmd_address' => (string)($best['address'] ?? ''),
                    'gross_sales' => number_format((float)($best['gross_sales'] ?? 0), 2, ',', '.'),
                    'previous_sales' => number_format((float)($best['previous_sales'] ?? 0), 2, ',', '.'),
                    'name_status' => (string)($nameCheck['status'] ?? ''),
                    'status_label' => (string)($nameCheck['label'] ?? ''),
                    'name_score' => (string)((int)($nameCheck['score'] ?? 0)),
                    'manual_control_note' => self::manualControlNote($uid, (string)$row['name'], (string)($best['name'] ?? ''), 'BMD', (string)($best['matched_number'] ?? $best['number'] ?? ''), '', $nameCheck),
                    'decision' => ($matchedByAddress ? 'Adressmatch' : 'Shippingnet-Debitorenmatch').' aus BMD; '.((string)($nameCheck['status'] ?? '') === 'ok' ? 'UID pruefen und in Zwischentabelle uebernehmen' : 'Name weicht ab, manuell kontrollieren'),
                ];
                if ($matchedByAddress) {
                    self::pushLimited($examples['address_candidates'], $example, 50);
                } else {
                    self::pushLimited($examples['uid_candidates'], $example, 50);
                }
            } else {
                $summary['matches_without_uid']++;
                self::pushLimited($examples['matched_without_uid'], [
                    'type' => $row['type'],
                    'address0_name' => $row['name'],
                    'bmd_name' => (string)($best['name'] ?? ''),
                    'bmd_number' => (string)($best['number'] ?? ''),
                    'bmd_debitor_number' => (string)($best['debitor_number'] ?? ''),
                    'matched_number' => (string)($best['matched_number'] ?? ''),
                    'matched_number_type' => (string)($best['matched_number_type'] ?? ''),
                    'address0_address' => $row['address'],
                    'bmd_address' => (string)($best['address'] ?? ''),
                    'decision' => 'BMD-Treffer ohne brauchbare UID; manuell klaeren',
                ]);
            }
        }
        $summary['unique_companies_with_uid'] = count($uniqueCompanyKeys);

        return [
            'file' => [
                'path' => $bmdFile,
                'size' => (int)(filesize($bmdFile) ?: 0),
                'sha1' => hash_file('sha1', $bmdFile) ?: '',
            ],
            'summary' => $summary,
            'examples' => $examples,
            'warnings' => array_merge($address0['warnings'], $bmd['warnings']),
        ];
    }

    public static function bmdUidAddressCandidates(string $address0File, string $bmdFile, int $limit = self::DEFAULT_LIMIT): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!is_file($address0File) || !is_readable($address0File)) {
            throw new RuntimeException('Die ADDRESS0-Datei wurde nicht gefunden oder ist nicht lesbar.');
        }
        if (!is_file($bmdFile) || !is_readable($bmdFile)) {
            throw new RuntimeException('Die BMD-Kundenliste wurde nicht gefunden oder ist nicht lesbar.');
        }

        $address0 = self::missingUidExternalRows($address0File);
        $bmd = self::readBmdCustomerList($bmdFile);
        $rows = [];

        foreach ($address0['rows'] as $row) {
            $matches = [];
            foreach ($row['shippingnet_customer_keys'] ?? $row['shippingnet_keys'] as $key) {
                if (isset($bmd['by_number'][$key])) {
                    $candidate = $bmd['by_number'][$key];
                    $candidate['matched_number'] = $key;
                    $candidate['matched_number_type'] = ((string)($candidate['number'] ?? '') === $key)
                        ? 'BMD Kto-Nr. = Shippingnet-Debitor'
                        : 'BMD Gegenverrechnungskonto/Debitor';
                    $matches['shippingnet-number:'.$key] = $candidate;
                }
            }
            $matchedByAddress = false;
            if (!$matches) {
                $addressKey = self::referenceAddressKey($row['name'], $row['address']);
                if ($addressKey !== '|' && isset($bmd['by_address'][$addressKey])) {
                    $matches['address'] = $bmd['by_address'][$addressKey];
                    $matchedByAddress = true;
                }
            }
            if (!$matches) { continue; }

            $best = reset($matches);
            $uid = self::normalizeUid((string)($best['uid'] ?? ''));
            if (!self::isUsefulUid($uid)) { continue; }

            $nameCheck = self::companyNameCheck((string)$row['name'], (string)($best['name'] ?? ''));
            $ready = $row['type'] === 'Firma' && ($nameCheck['status'] ?? '') === 'ok';
            $candidateRow = [
                'type' => $row['type'],
                'address0_name' => $row['name'],
                'bmd_name' => (string)($best['name'] ?? ''),
                'bmd_number' => (string)($best['number'] ?? ''),
                'bmd_debitor_number' => (string)($best['debitor_number'] ?? ''),
                'matched_number' => (string)($best['matched_number'] ?? ''),
                'matched_number_type' => (string)($best['matched_number_type'] ?? ($matchedByAddress ? 'Adressmatch' : '')),
                'uid' => $uid,
                'address0_address' => $row['address'],
                'bmd_address' => (string)($best['address'] ?? ''),
                'bmd_street' => (string)($best['street'] ?? ''),
                'bmd_zip' => (string)($best['zip'] ?? ''),
                'bmd_city' => (string)($best['city'] ?? ''),
                'bmd_country_code' => (string)($best['country_code'] ?? ''),
                'gross_sales' => number_format((float)($best['gross_sales'] ?? 0), 2, ',', '.'),
                'previous_sales' => number_format((float)($best['previous_sales'] ?? 0), 2, ',', '.'),
                'name_status' => (string)($nameCheck['status'] ?? ''),
                'status_label' => (string)($nameCheck['label'] ?? ''),
                'name_score' => (string)((int)($nameCheck['score'] ?? 0)),
                'manual_control_note' => self::manualControlNote($uid, (string)$row['name'], (string)($best['name'] ?? ''), 'BMD', (string)($best['matched_number'] ?? $best['number'] ?? ''), '', $nameCheck),
                'import_status' => $ready ? 'ready' : 'review',
                'decision' => $ready
                    ? 'Import bereit: BMD-Adresse mit UID und eindeutigem Namensabgleich.'
                    : 'Nicht automatisch importiert: kein Firmensatz oder Namensabgleich nicht eindeutig gruen.',
            ];
            if ($limit > 0) {
                self::pushLimited($rows, $candidateRow, $limit);
            } else {
                $rows[] = $candidateRow;
            }
        }

        return $rows;
    }

    private static function parseDump(string $file): array
    {
        $sql = file_get_contents($file);
        if ($sql === false || $sql === '') {
            throw new RuntimeException('Die ADDRESS0-Datei ist leer oder konnte nicht gelesen werden.');
        }
        $required = ['GWISCOMPANY','GWISCONTACT','COMPNAME','NAME','CHRISTIANNAME','TURNOVERTAXID','STREET1','COUNTRY1','ZIP1','TOWN1','MAILFIELDSTR1','PHONEFIELDSTR1','S_ID_SHIPPINGNET','S_ID_TRANSLOGICA','S_SHIPPINGNET_KDNR','S_TRANSLOG_KDNR'];

        $summary = [
            'rows' => 0,
            'companies' => 0,
            'contacts' => 0,
            'contacts_with_email' => 0,
            'rows_with_uid' => 0,
            'rows_without_uid' => 0,
            'company_rows_without_uid' => 0,
            'contact_rows_without_uid' => 0,
            'unique_companies_without_uid' => 0,
            'uid_groups' => 0,
            'duplicate_uid_groups' => 0,
            'cas_note_rows' => 0,
            'cas_note_company_rows' => 0,
            'cas_note_contact_rows' => 0,
        ];
        $uidGroups = [];
        $missingUid = [];
        $uniqueCompaniesWithoutUid = [];
        $warnings = [];
        $length = strlen($sql);
        $searchOffset = 0;
        $foundInsert = false;
        $insertPattern = self::insertPattern('ADDRESS0');

        while (preg_match($insertPattern, $sql, $match, PREG_OFFSET_CAPTURE, $searchOffset)) {
            $foundInsert = true;
            $columns = array_map(static function (string $column): string {
                return strtoupper(trim($column, " \t\r\n[]"));
            }, explode(',', $match[1][0]));
            $index = array_flip($columns);
            foreach ($required as $column) {
                if (!isset($index[$column])) {
                    throw new RuntimeException('Die Spalte '.$column.' fehlt in ADDRESS0.');
                }
            }
            $offset = $match[0][1] + strlen($match[0][0]);

            while ($offset < $length) {
                self::skipWhitespaceAndDelimiters($sql, $offset, $length);
                if ($offset >= $length || $sql[$offset] !== '(') {
                    break;
                }
                $values = self::parseTuple($sql, $offset, $length);
                if (!$values) { break; }

                $summary['rows']++;
                $isCompany = self::boolish($values[$index['GWISCOMPANY']] ?? null);
                $isContact = self::boolish($values[$index['GWISCONTACT']] ?? null);
                if ($isCompany) { $summary['companies']++; }
                if ($isContact) { $summary['contacts']++; }

                $companyName = self::clean($values[$index['COMPNAME']] ?? null);
                $lastName = self::clean($values[$index['NAME']] ?? null);
                $firstName = self::clean($values[$index['CHRISTIANNAME']] ?? null);
                $displayName = $companyName !== '' ? $companyName : trim($firstName.' '.$lastName);
                $uid = self::normalizeUid(self::clean($values[$index['TURNOVERTAXID']] ?? null));
                $email = self::clean($values[$index['MAILFIELDSTR1']] ?? null);
                if ($isContact && $email !== '') { $summary['contacts_with_email']++; }
                $casNote = isset($index['NOTES2']) ? self::cleanNote($values[$index['NOTES2']] ?? null) : '';
                if ($casNote !== '') {
                    $summary['cas_note_rows']++;
                    if ($isCompany) { $summary['cas_note_company_rows']++; }
                    if ($isContact) { $summary['cas_note_contact_rows']++; }
                }

                if ($uid === '') {
                    $summary['rows_without_uid']++;
                    if ($isCompany) { $summary['company_rows_without_uid']++; }
                    if ($isContact) { $summary['contact_rows_without_uid']++; }
                    if ($isCompany) {
                        $companyKey = self::normalizeCompanyName($displayName).'|'.self::normalizeCompanyName(implode(' ', [
                            self::clean($values[$index['STREET1']] ?? null),
                            self::clean($values[$index['COUNTRY1']] ?? null),
                            self::clean($values[$index['ZIP1']] ?? null),
                            self::clean($values[$index['TOWN1']] ?? null),
                        ]));
                        $uniqueCompaniesWithoutUid[$companyKey] = true;
                    }
                    self::pushLimited($missingUid, [
                        'name' => $displayName,
                        'street' => self::clean($values[$index['STREET1']] ?? null),
                        'zip' => self::clean($values[$index['ZIP1']] ?? null),
                        'city' => self::clean($values[$index['TOWN1']] ?? null),
                        'type' => $isContact ? 'Ansprechpartner' : 'Firma',
                        'decision' => 'Kein Import ohne UID',
                    ]);
                    continue;
                }

                $summary['rows_with_uid']++;
                if (!isset($uidGroups[$uid])) {
                    $uidGroups[$uid] = [
                        'uid' => $uid,
                        'name' => $displayName,
                        'rows' => 0,
                        'company_rows' => 0,
                        'contact_rows' => 0,
                        'cas_note_rows' => 0,
                        'addresses' => [],
                        'external' => ['shippingnet' => [], 'translogica' => []],
                    ];
                }

                $group =& $uidGroups[$uid];
                $group['rows']++;
                if ($group['name'] === '' && $displayName !== '') { $group['name'] = $displayName; }
                if ($isCompany) { $group['company_rows']++; }
                if ($isContact) { $group['contact_rows']++; }
                if ($casNote !== '') { $group['cas_note_rows']++; }

                $addressKey = implode('|', [
                    self::clean($values[$index['STREET1']] ?? null),
                    self::clean($values[$index['ZIP1']] ?? null),
                    self::clean($values[$index['TOWN1']] ?? null),
                    self::clean($values[$index['COUNTRY1']] ?? null),
                ]);
                if (trim(str_replace('|', '', $addressKey)) !== '') {
                    $group['addresses'][$addressKey] = true;
                }
                self::addExternalCandidate($group['external']['shippingnet'], $values, $index, 'S_SHIPPINGNET_KDNR', 'S_ID_SHIPPINGNET', $displayName);
                self::addExternalCandidate($group['external']['translogica'], $values, $index, 'S_TRANSLOG_KDNR', 'S_ID_TRANSLOGICA', $displayName);
                unset($group);
            }
            $searchOffset = max($offset, $match[0][1] + strlen($match[0][0]));
        }

        if (!$foundInsert) {
            throw new RuntimeException('In der Datei wurde kein INSERT INTO dbo.ADDRESS0 (...) VALUES gefunden.');
        }

        $summary['uid_groups'] = count($uidGroups);
        $summary['unique_companies_without_uid'] = count($uniqueCompaniesWithoutUid);
        foreach ($uidGroups as $group) {
            if ((int)$group['rows'] > 1) { $summary['duplicate_uid_groups']++; }
        }

        return [
            'summary' => $summary,
            'uid_groups' => $uidGroups,
            'examples' => ['missing_uid' => $missingUid],
            'warnings' => $warnings,
        ];
    }

    private static function parseTuple(string $sql, int &$offset, int $length): array
    {
        $values = [];
        $offset++;
        while ($offset < $length) {
            self::skipWhitespace($sql, $offset, $length);
            if ($offset >= $length) { break; }
            $char = $sql[$offset];
            if ($char === ')') {
                $offset++;
                return $values;
            }
            if ($char === 'N' && ($sql[$offset + 1] ?? '') === "'") {
                $offset++;
                $values[] = self::parseQuoted($sql, $offset, $length);
            } elseif ($char === "'") {
                $values[] = self::parseQuoted($sql, $offset, $length);
            } else {
                $start = $offset;
                while ($offset < $length && $sql[$offset] !== ',' && $sql[$offset] !== ')') { $offset++; }
                $token = trim(substr($sql, $start, $offset - $start));
                $values[] = strcasecmp($token, 'NULL') === 0 ? null : $token;
            }
            self::skipWhitespace($sql, $offset, $length);
            if (($sql[$offset] ?? '') === ',') {
                $offset++;
                continue;
            }
            if (($sql[$offset] ?? '') === ')') {
                $offset++;
                return $values;
            }
        }
        return $values;
    }

    private static function parseQuoted(string $sql, int &$offset, int $length): string
    {
        $offset++;
        $value = '';
        while ($offset < $length) {
            $char = $sql[$offset];
            if ($char === "'") {
                if (($sql[$offset + 1] ?? '') === "'") {
                    $value .= "'";
                    $offset += 2;
                    continue;
                }
                $offset++;
                return $value;
            }
            $value .= $char;
            $offset++;
        }
        return $value;
    }

    private static function addExternalCandidate(array &$target, array $values, array $index, string $numberColumn, string $addressColumn, string $name): void
    {
        $number = self::clean($values[$index[$numberColumn]] ?? null);
        $externalAddressId = self::clean($values[$index[$addressColumn]] ?? null);
        if ($number === '' && $externalAddressId === '') { return; }
        $number = $number !== '' ? $number : $externalAddressId;
        $key = strtoupper($number).'|'.strtoupper($externalAddressId);
        $target[$key] = [
            'number' => $number,
            'external_address_id' => $externalAddressId,
            'name' => $name,
        ];
    }

    private static function distinctCandidates(array $candidates): array
    {
        $distinct = [];
        foreach ($candidates as $candidate) {
            $number = self::clean($candidate['number'] ?? '');
            if ($number === '') { continue; }
            $distinct[$number] = $candidate;
        }
        return $distinct;
    }

    private static function customersByUid(PDO $pdo): array
    {
        if (!self::tableExists($pdo, 'customers') || !self::columnExists($pdo, 'customers', 'uid_number')) {
            return [];
        }
        $stmt = $pdo->query('SELECT id,name,uid_number,street,zip,city,country_code FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number)<>""');
        $rows = $stmt ? ($stmt->fetchAll() ?: []) : [];
        $byUid = [];
        foreach ($rows as $row) {
            $uid = self::normalizeUid((string)($row['uid_number'] ?? ''));
            if ($uid !== '' && !isset($byUid[$uid])) {
                $byUid[$uid] = $row;
            }
        }
        return $byUid;
    }

    private static function mainExternalNumbers(PDO $pdo): array
    {
        if (!self::tableExists($pdo, 'customer_external_ids')) { return []; }
        try {
            $stmt = $pdo->query("SELECT customer_id,customer_address_id,source,source_customer_number,external_address_id FROM customer_external_ids WHERE is_active=1 AND source IN ('shippingnet','translogica')");
        } catch (Throwable) {
            return [];
        }
        $result = [];
        foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
            $addressId = $row['customer_address_id'] ?? null;
            if ($addressId !== null && (int)$addressId > 0) { continue; }
            $customerId = (int)($row['customer_id'] ?? 0);
            $source = (string)($row['source'] ?? '');
            if ($customerId < 1 || !in_array($source, ['shippingnet','translogica'], true)) { continue; }
            $number = self::clean($row['source_customer_number'] ?? '') ?: self::clean($row['external_address_id'] ?? '');
            if ($number === '') { continue; }
            $result[$customerId][$source][] = $number;
        }
        return $result;
    }

    private static function addressMasterData(PDO $pdo): array
    {
        $summary = ['customers' => 0, 'addresses' => 0];
        $byUid = [];
        $byShippingnetNumber = [];

        if (!self::tableExists($pdo, 'customers')) {
            return ['summary' => $summary, 'by_uid' => $byUid, 'by_shippingnet_number' => $byShippingnetNumber];
        }

        $customerColumns = self::tableColumns($pdo, 'customers');
        $select = ['id', 'name'];
        foreach (['uid_number','street','zip','city','country_code'] as $column) {
            if (isset($customerColumns[$column])) { $select[] = $column; }
        }
        $stmt = $pdo->query('SELECT '.implode(',', array_map(static fn(string $column): string => '`'.$column.'`', $select)).' FROM customers');
        foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
            $summary['customers']++;
            $entry = self::masterEntryFromRow($row, null);
            $uid = self::normalizeUid((string)($row['uid_number'] ?? ''));
            if ($uid !== '' && !isset($byUid[$uid])) {
                $byUid[$uid] = $entry;
            }
        }

        if (self::tableExists($pdo, 'customer_addresses')) {
            $addressColumns = self::tableColumns($pdo, 'customer_addresses');
            $parts = ['ca.id AS address_id', 'ca.customer_id', 'c.name AS customer_name'];
            if (isset($customerColumns['uid_number'])) { $parts[] = 'c.uid_number'; }
            foreach (['name','label','street','zip','city','country_code'] as $column) {
                if (isset($addressColumns[$column])) { $parts[] = 'ca.`'.$column.'` AS address_'.$column; }
            }
            try {
                $stmt = $pdo->query('SELECT '.implode(',', $parts).' FROM customer_addresses ca JOIN customers c ON c.id=ca.customer_id');
                foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                    $summary['addresses']++;
                    $uid = self::normalizeUid((string)($row['uid_number'] ?? ''));
                    if ($uid === '') { continue; }
                    $entry = [
                        'customer_id' => (int)($row['customer_id'] ?? 0),
                        'customer_address_id' => (int)($row['address_id'] ?? 0),
                        'name' => (string)($row['customer_name'] ?? $row['address_name'] ?? ''),
                        'address_name' => (string)($row['address_label'] ?? $row['address_name'] ?? ''),
                        'uid' => $uid,
                        'address' => self::formatAddressParts([
                            'street' => (string)($row['address_street'] ?? ''),
                            'zip' => (string)($row['address_zip'] ?? ''),
                            'city' => (string)($row['address_city'] ?? ''),
                            'country_code' => (string)($row['address_country_code'] ?? ''),
                        ]),
                    ];
                    if (!isset($byUid[$uid])) { $byUid[$uid] = $entry; }
                }
            } catch (Throwable) {}
        }

        if (self::tableExists($pdo, 'customer_external_ids')) {
            try {
                $stmt = $pdo->query("SELECT cei.customer_id,cei.customer_address_id,cei.source_customer_number,cei.external_address_id,c.name,c.uid_number,c.street,c.zip,c.city,c.country_code
                    FROM customer_external_ids cei
                    JOIN customers c ON c.id=cei.customer_id
                    WHERE cei.is_active=1 AND cei.source='shippingnet'");
                foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                    $entry = self::masterEntryFromRow($row, $row['customer_address_id'] ?? null);
                    foreach ([(string)($row['source_customer_number'] ?? ''), (string)($row['external_address_id'] ?? '')] as $number) {
                        $number = self::normalizeNumber(self::clean($number));
                        if ($number !== '' && !isset($byShippingnetNumber[$number])) {
                            $byShippingnetNumber[$number] = $entry;
                        }
                    }
                }
            } catch (Throwable) {}
        }

        return ['summary' => $summary, 'by_uid' => $byUid, 'by_shippingnet_number' => $byShippingnetNumber];
    }

    private static function masterEntryFromRow(array $row, mixed $addressId): array
    {
        return [
            'customer_id' => (int)($row['customer_id'] ?? $row['id'] ?? 0),
            'customer_address_id' => $addressId !== null ? (int)$addressId : 0,
            'name' => (string)($row['name'] ?? $row['customer_name'] ?? ''),
            'uid' => self::normalizeUid((string)($row['uid_number'] ?? '')),
            'address' => self::formatAddressParts([
                'street' => (string)($row['street'] ?? ''),
                'zip' => (string)($row['zip'] ?? ''),
                'city' => (string)($row['city'] ?? ''),
                'country_code' => (string)($row['country_code'] ?? ''),
            ]),
        ];
    }

    private static function emptyMasterCompareSource(string $label): array
    {
        return [
            'label' => $label,
            'summary' => [
                'rows' => 0,
                'rows_with_uid' => 0,
                'rows_without_uid' => 0,
                'unique_source_keys' => 0,
                'matched_by_uid' => 0,
                'matched_by_number' => 0,
                'new_uid' => 0,
                'uid_conflict' => 0,
                'missing_uid' => 0,
                'name_or_address_review' => 0,
            ],
            'examples' => [
                'matched' => [],
                'number_matches' => [],
                'new_uid' => [],
                'uid_conflicts' => [],
                'missing_uid' => [],
                'review' => [],
            ],
        ];
    }

    private static function compareSourceRowWithMaster(array &$source, array $master, array $row, bool $numberMeansShippingnetDebitor = false): void
    {
        $uid = self::normalizeUid((string)($row['uid'] ?? ''));
        $name = (string)($row['name'] ?? '');
        $address = (string)($row['address'] ?? '');
        $numbers = [
            self::normalizeNumber((string)($row['number'] ?? '')),
            self::normalizeNumber((string)($row['debitor_number'] ?? '')),
        ];
        $numbers = array_values(array_unique(array_filter($numbers, static fn(string $value): bool => $value !== '')));

        if ($uid === '') {
            $source['summary']['missing_uid']++;
            self::pushLimited($source['examples']['missing_uid'], self::masterCompareExample($row, null, 'keine UID', 'UID in Quelldatei klaeren oder Stammdatensatz manuell pruefen.'));
            return;
        }

        $masterByUid = $master['by_uid'][$uid] ?? null;
        if ($masterByUid) {
            $source['summary']['matched_by_uid']++;
            $nameCheck = self::companyNameCheck((string)($masterByUid['name'] ?? ''), $name);
            $addressStatus = self::addressCompareStatus((string)($masterByUid['address'] ?? ''), $address);
            $decision = ($nameCheck['status'] === 'ok' && $addressStatus !== 'deviation')
                ? 'UID im Adressstamm vorhanden; Daten wirken plausibel.'
                : 'UID vorhanden, Name oder Adresse fuer Datenbereinigung pruefen.';
            $example = self::masterCompareExample($row, $masterByUid, 'UID', $decision, (string)$nameCheck['label'], $addressStatus);
            self::pushLimited($source['examples']['matched'], $example);
            if ($nameCheck['status'] !== 'ok' || $addressStatus === 'deviation') {
                $source['summary']['name_or_address_review']++;
                self::pushLimited($source['examples']['review'], $example);
            }
            return;
        }

        $numberMatch = null;
        foreach ($numbers as $number) {
            if (isset($master['by_shippingnet_number'][$number])) {
                $numberMatch = $master['by_shippingnet_number'][$number] + ['matched_number' => $number];
                break;
            }
        }
        if ($numberMatch) {
            $source['summary']['matched_by_number']++;
            if (self::normalizeUid((string)($numberMatch['uid'] ?? '')) !== '' && self::normalizeUid((string)($numberMatch['uid'] ?? '')) !== $uid) {
                $source['summary']['uid_conflict']++;
                self::pushLimited($source['examples']['uid_conflicts'], self::masterCompareExample($row, $numberMatch, $numberMeansShippingnetDebitor ? 'BMD-Debitor = shipping.net-Nummer' : 'shipping.net-Nummer', 'Nummer trifft bestehenden Stammdatensatz, aber UID weicht ab. UID vor Uebernahme validieren.'));
                return;
            }
            self::pushLimited($source['examples']['number_matches'], self::masterCompareExample($row, $numberMatch, $numberMeansShippingnetDebitor ? 'BMD-Debitor = shipping.net-Nummer' : 'shipping.net-Nummer', 'Nummer bestaetigt bestehenden Stammdatensatz; UID im Stamm ergaenzen/pruefen.'));
            return;
        }

        $source['summary']['new_uid']++;
        self::pushLimited($source['examples']['new_uid'], self::masterCompareExample($row, null, 'neue UID', 'UID ist im Adressstamm noch nicht vorhanden; Anlage oder Zusammenfuehrung pruefen.'));
    }

    private static function masterCompareExample(array $row, ?array $master, string $match, string $decision, string $nameStatus = '', string $addressStatus = ''): array
    {
        return [
            'source' => (string)($row['source'] ?? ''),
            'name' => (string)($row['name'] ?? ''),
            'uid' => (string)($row['uid'] ?? ''),
            'number' => (string)($row['number'] ?? ''),
            'debitor_number' => (string)($row['debitor_number'] ?? ''),
            'address' => (string)($row['address'] ?? ''),
            'customer_id' => $master ? (string)($master['customer_id'] ?? '') : '',
            'customer_name' => $master ? (string)($master['name'] ?? '') : '',
            'customer_uid' => $master ? (string)($master['uid'] ?? '') : '',
            'customer_address' => $master ? (string)($master['address'] ?? '') : '',
            'match' => $match,
            'name_status' => $nameStatus,
            'address_status' => $addressStatus,
            'decision' => $decision,
        ];
    }

    private static function addressCompareStatus(string $masterAddress, string $sourceAddress): string
    {
        $masterKey = self::addressCompareKey($masterAddress);
        $sourceKey = self::addressCompareKey($sourceAddress);
        if ($sourceKey === '') { return 'Quelle ohne Adresse'; }
        if ($masterKey === '') { return 'Stamm ohne Adresse'; }
        return $masterKey === $sourceKey ? 'ok' : 'deviation';
    }

    private static function firstAddressLabel(array $addressKeys): string
    {
        foreach ($addressKeys as $addressKey) {
            $parts = explode('|', (string)$addressKey);
            $label = self::formatAddressParts([
                'street' => $parts[0] ?? '',
                'zip' => $parts[1] ?? '',
                'city' => $parts[2] ?? '',
                'country_code' => $parts[3] ?? '',
            ]);
            if ($label !== '') { return $label; }
        }
        return '';
    }

    private static function databaseWarnings(PDO $pdo): array
    {
        $warnings = [];
        if (!self::tableExists($pdo, 'customers')) {
            $warnings[] = 'Die Tabelle customers wurde nicht gefunden; UID-Abgleich ist nicht moeglich.';
        } elseif (!self::columnExists($pdo, 'customers', 'uid_number')) {
            $warnings[] = 'Die Spalte customers.uid_number wurde nicht gefunden; UID-Abgleich ist nicht moeglich.';
        }
        if (!self::tableExists($pdo, 'customer_external_ids')) {
            $warnings[] = 'Die Tabelle customer_external_ids wurde nicht gefunden; externe Nummern koennen nicht verglichen werden.';
        }
        return $warnings;
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table LIMIT 1');
            $stmt->execute([':table' => $table]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function columnExists(PDO $pdo, string $table, string $column): bool
    {
        try {
            $stmt = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table AND COLUMN_NAME=:column LIMIT 1');
            $stmt->execute([':table' => $table, ':column' => $column]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function tableColumns(PDO $pdo, string $table): array
    {
        try {
            $stmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table');
            $stmt->execute([':table' => $table]);
            $columns = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $name = (string)($row['COLUMN_NAME'] ?? '');
                if ($name !== '') { $columns[$name] = true; }
            }
            return $columns;
        } catch (Throwable) {
            return [];
        }
    }

    private static function normalizeUid(string $value): string
    {
        $value = strtoupper(trim($value));
        $value = preg_replace('/[^A-Z0-9]/', '', $value) ?? $value;
        return $value;
    }

    private static function isUsefulUid(string $uid): bool
    {
        $uid = self::normalizeUid($uid);
        if ($uid === '') { return false; }
        if (preg_match('/^[A-Z]{2}0+$/', $uid)) { return false; }
        return true;
    }

    private static function clean(mixed $value): string
    {
        $value = trim((string)($value ?? ''));
        if ($value === '' || strtoupper($value) === 'NULL' || $value === '.') { return ''; }
        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    private static function cleanNote(mixed $value): string
    {
        $value = trim((string)($value ?? ''));
        if ($value === '' || strtoupper($value) === 'NULL' || $value === '.') { return ''; }
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        return preg_replace("/\n{3,}/", "\n\n", $value) ?? $value;
    }

    private static function manualControlNote(string $uid, string $customerName, string $viesName, string $source, string $number, string $externalAddressId, array $nameCheck): string
    {
        if (($nameCheck['status'] ?? '') === 'ok') { return ''; }
        $lines = [
            'Manuelle Kontrolle erforderlich: Firmenname stimmt nicht eindeutig mit dem VIES-/Importnamen ueberein.',
            'UID: '.$uid,
            'WeConnect-Name: '.($customerName !== '' ? $customerName : '-'),
            'VIES-/Importname: '.($viesName !== '' ? $viesName : '-'),
            'Namensscore: '.(int)($nameCheck['score'] ?? 0).'%',
            'Quelle: '.$source,
            'Kundennummer: '.($number !== '' ? $number : '-'),
            'Adress-ID: '.($externalAddressId !== '' ? $externalAddressId : '-'),
            'Zu pruefen: Ist der importierte Datensatz derselbe Rechtstraeger oder eine Niederlassung/Projektadresse?',
        ];
        return implode("\n", $lines);
    }

    private static function companyNameCheck(string $customerName, string $viesName): array
    {
        $score = self::nameCompareScore($customerName, $viesName);
        if ($score >= 90) {
            return [
                'status' => 'ok',
                'score' => $score,
                'label' => 'Name passt',
                'decision' => 'Automatische Ergaenzung moeglich',
            ];
        }
        if ($score >= 75) {
            return [
                'status' => 'review',
                'score' => $score,
                'label' => 'Name aehnlich',
                'decision' => 'Vor Ergaenzung gegen VIES pruefen',
            ];
        }
        return [
            'status' => 'reject',
            'score' => $score,
            'label' => 'Name passt nicht',
            'decision' => 'Keine automatische Ergaenzung',
        ];
    }

    private static function addressCheck(array $customer, array $group): array
    {
        $customerAddress = self::formatAddressParts([
            'street' => (string)($customer['street'] ?? ''),
            'zip' => (string)($customer['zip'] ?? ''),
            'city' => (string)($customer['city'] ?? ''),
            'country_code' => (string)($customer['country_code'] ?? ''),
        ]);
        $addressKeys = array_keys($group['addresses'] ?? []);
        if (!$addressKeys) {
            return [
                'status' => 'missing_source',
                'label' => 'Keine Importadresse',
                'decision' => 'Nummer eindeutig; Adresse aus ADDRESS0 fehlt.',
                'customer_address' => $customerAddress,
                'source_address' => '',
            ];
        }
        if (count($addressKeys) > 1) {
            return [
                'status' => 'deviation',
                'label' => 'Mehrere Importadressen',
                'decision' => 'Nummer eindeutig; ADDRESS0 enthaelt mehrere Adressen zur UID.',
                'customer_address' => $customerAddress,
                'source_address' => implode(' | ', array_map([self::class, 'formatAddressKey'], $addressKeys)),
            ];
        }
        $sourceAddress = self::formatAddressKey((string)$addressKeys[0]);
        if ($customerAddress === '') {
            return [
                'status' => 'missing_customer',
                'label' => 'Kundenadresse fehlt',
                'decision' => 'Nummer eindeutig; bestehende Hauptadresse ist leer.',
                'customer_address' => '',
                'source_address' => $sourceAddress,
            ];
        }
        $matches = self::addressCompareKey($customerAddress) === self::addressCompareKey($sourceAddress);
        return [
            'status' => $matches ? 'ok' : 'deviation',
            'label' => $matches ? 'Adresse passt' : 'Adresse abweichend',
            'decision' => $matches ? 'Adresse entspricht der Hauptadresse.' : 'Nummer eindeutig; Adresse vor/nach Import kontrollieren.',
            'customer_address' => $customerAddress,
            'source_address' => $sourceAddress,
        ];
    }

    private static function formatAddressKey(string $key): string
    {
        [$street, $zip, $city, $country] = array_pad(explode('|', $key), 4, '');
        return self::formatAddressParts([
            'street' => $street,
            'zip' => $zip,
            'city' => $city,
            'country_code' => $country,
        ]);
    }

    private static function addressPartsFromKey(string $key): array
    {
        [$street, $zip, $city, $country] = array_pad(explode('|', $key), 4, '');
        $country = mb_strtoupper(self::clean($country), 'UTF-8');
        $countryAliases = [
            'Ö'=>'AT','O'=>'AT','OE'=>'AT','A'=>'AT','AT'=>'AT','AUT'=>'AT',
            'ÖSTERREICH'=>'AT','OESTERREICH'=>'AT','AUSTRIA'=>'AT',
            'SLOVENSKO'=>'SK','SLOVAKIA'=>'SK','SLOWAKEI'=>'SK',
            'SLOVENIJA'=>'SI','SLOVENIA'=>'SI','SLOWENIEN'=>'SI',
        ];
        $country = $countryAliases[$country] ?? mb_substr($country, 0, 2, 'UTF-8');
        if ($country === 'EL') { $country = 'GR'; }
        return [
            'street' => self::clean($street),
            'zip' => self::clean($zip),
            'city' => self::clean($city),
            'country_code' => $country !== '' ? $country : 'AT',
        ];
    }

    private static function formatAddressParts(array $address): string
    {
        return trim(implode(', ', array_filter([
            self::clean($address['street'] ?? ''),
            trim(self::clean($address['country_code'] ?? '').' '.self::clean($address['zip'] ?? '').' '.self::clean($address['city'] ?? '')),
        ], static fn(string $value): bool => $value !== '')));
    }

    private static function addressCompareKey(string $address): string
    {
        $address = mb_strtolower($address, 'UTF-8');
        $address = str_replace(['strasse', 'straße', 'str.'], 'str', $address);
        $address = preg_replace('/[^a-z0-9]+/u', '', $address) ?? $address;
        return $address;
    }

    private static function createAddress0Customer(PDO $pdo, array $candidate, int $userId, bool $skipUidExistsCheck = false): int
    {
        if (!$skipUidExistsCheck && self::customerUidExists($pdo, (string)$candidate['uid'])) {
            throw new RuntimeException('UID ist inzwischen bereits im Kundenstamm vorhanden.');
        }
        $columns = self::tableColumns($pdo, 'customers');
        if (!isset($columns['name'])) { throw new RuntimeException('Kundentabelle ist nicht korrekt vorhanden.'); }
        $number = self::reserveCustomerNumber($pdo);
        $data = [
            'main_customer_number' => $number,
            'customer_type' => 'customer',
            'status' => 'active',
            'name' => self::cut((string)$candidate['name'], 255),
            'legal_name' => self::cut((string)$candidate['name'], 255),
            'uid_number' => self::cut((string)$candidate['uid'], 50),
            'bmd_debitor_number' => self::cut((string)($candidate['bmd_debitor_number'] ?? ''), 80),
            'street' => self::cut((string)$candidate['street'], 255),
            'zip' => self::cut((string)$candidate['zip'], 20),
            'city' => self::cut((string)$candidate['city'], 150),
            'country_code' => self::cut((string)(($candidate['country_code'] ?? '') ?: self::uidCountryCode((string)$candidate['uid'])), 2),
            'source' => 'import',
            'sync_status' => 'synced',
            'last_synced_at' => date('Y-m-d H:i:s'),
            'internal_note' => (string)($candidate['internal_note'] ?? 'Automatisch aus ADDRESS0-Import angelegt. Quelle: Neue Firmen im Trockenlauf.'),
            'created_by' => $userId ?: null,
            'updated_by' => $userId ?: null,
        ];
        $insertCols = [];
        $placeholders = [];
        $params = [];
        foreach ($data as $column => $value) {
            if (!isset($columns[$column])) { continue; }
            $insertCols[] = '`'.$column.'`';
            $placeholders[] = ':'.$column;
            $params[':'.$column] = $value;
        }
        foreach (['created_at', 'updated_at'] as $ts) {
            if (isset($columns[$ts])) {
                $insertCols[] = '`'.$ts.'`';
                $placeholders[] = 'NOW()';
            }
        }
        $pdo->prepare('INSERT INTO customers ('.implode(',', $insertCols).') VALUES ('.implode(',', $placeholders).')')->execute($params);
        $stmt = $pdo->prepare('SELECT id FROM customers WHERE main_customer_number=:number ORDER BY id DESC LIMIT 1');
        $stmt->execute([':number' => $number]);
        $id = (int)($stmt->fetchColumn() ?: 0);
        if ($id <= 0) { throw new RuntimeException('Neue Kunden-ID konnte nach dem Import nicht ermittelt werden.'); }
        return $id;
    }

    private static function bmdUidImportRun(PDO $pdo, int $runId): ?array
    {
        self::ensureBmdUidImportSchema($pdo);
        if ($runId <= 0) { return null; }
        $stmt = $pdo->prepare('SELECT * FROM address0_bmd_uid_import_runs WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$runId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function importBmdUidCandidate(PDO $pdo, array $candidate, array $existingUids, int $userId): array
    {
        $uid = self::normalizeUid((string)($candidate['uid'] ?? ''));
        if (($candidate['type'] ?? '') !== 'Firma') {
            return ['status'=>'skipped', 'message'=>'Nicht importiert: Datensatz ist kein Firmensatz.'];
        }
        if (!self::isUsefulUid($uid)) {
            return ['status'=>'skipped', 'message'=>'Nicht importiert: keine brauchbare UID vorhanden.'];
        }
        if (trim((string)($candidate['bmd_name'] ?? '')) === '') {
            return ['status'=>'skipped', 'message'=>'Nicht importiert: BMD-Name fehlt.'];
        }
        if (isset($existingUids[$uid])) {
            return ['status'=>'skipped', 'message'=>'Nicht importiert: UID ist bereits im Kundenstamm vorhanden.'];
        }

        try {
            $started = !$pdo->inTransaction();
            if ($started) { $pdo->beginTransaction(); }
            $customerId = self::createAddress0Customer($pdo, [
                'uid' => $uid,
                'name' => (string)$candidate['bmd_name'],
                'street' => (string)($candidate['bmd_street'] ?? ''),
                'zip' => (string)($candidate['bmd_zip'] ?? ''),
                'city' => (string)($candidate['bmd_city'] ?? ''),
                'country_code' => (string)(($candidate['bmd_country_code'] ?? '') ?: self::uidCountryCode($uid)),
                'bmd_debitor_number' => (string)($candidate['bmd_number'] ?: ($candidate['bmd_debitor_number'] ?? '')),
                'internal_note' => 'Automatisch aus BMD-UID-Import angelegt. Quelle: BMD-/NTCS-Kundenliste.',
            ], $userId, true);
            if ($started) { $pdo->commit(); }
            return ['status'=>'created', 'customer_id'=>$customerId, 'message'=>'Firma aus BMD-Adresse mit UID angelegt.'];
        } catch (Throwable $e) {
            if (isset($started) && $started && $pdo->inTransaction()) { $pdo->rollBack(); }
            return ['status'=>'error', 'message'=>$e->getMessage()];
        }
    }

    private static function insertBmdUidImportRow(PDO $pdo, int $runId, int $sourceRowNumber, array $candidate, array $result): void
    {
        $stmt = $pdo->prepare('INSERT INTO address0_bmd_uid_import_rows (run_id,source_row_number,uid_number,bmd_name,bmd_debitor_number,customer_id,row_status,message,created_at) VALUES (:run_id,:source_row_number,:uid,:bmd_name,:bmd_debitor_number,:customer_id,:row_status,:message,NOW())');
        $stmt->execute([
            ':run_id'=>$runId,
            ':source_row_number'=>$sourceRowNumber,
            ':uid'=>self::normalizeUid((string)($candidate['uid'] ?? '')),
            ':bmd_name'=>self::cut((string)($candidate['bmd_name'] ?? ''), 255),
            ':bmd_debitor_number'=>self::cut((string)($candidate['bmd_number'] ?: ($candidate['bmd_debitor_number'] ?? '')), 80),
            ':customer_id'=>(int)($result['customer_id'] ?? 0) ?: null,
            ':row_status'=>(string)($result['status'] ?? 'skipped'),
            ':message'=>mb_substr((string)($result['message'] ?? ''), 0, 4000, 'UTF-8'),
        ]);
    }

    private static function saveAddress0MainMappings(PDO $pdo, int $customerId, array $candidate, int $userId): int
    {
        $count = 0;
        foreach ([
            'shippingnet' => (array)($candidate['_shippingnet_candidates'] ?? []),
            'translogica' => (array)($candidate['_translogica_candidates'] ?? []),
        ] as $source => $candidates) {
            if (count($candidates) !== 1) { continue; }
            $external = reset($candidates);
            RevenueService::saveMapping(
                $pdo,
                $source,
                (string)($external['external_address_id'] ?? ''),
                $customerId,
                null,
                (string)($external['number'] ?? ''),
                (string)$candidate['name'],
                $userId
            );
            $count++;
        }
        return $count;
    }

    private static function customerUidExists(PDO $pdo, string $uid): bool
    {
        $uid = self::normalizeUid($uid);
        if ($uid === '' || !self::tableExists($pdo, 'customers') || !self::columnExists($pdo, 'customers', 'uid_number')) { return false; }
        $stmt = $pdo->query('SELECT uid_number FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number)<>""');
        foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
            if (self::normalizeUid((string)($row['uid_number'] ?? '')) === $uid) { return true; }
        }
        return false;
    }

    private static function reserveCustomerNumber(PDO $pdo): string
    {
        if (function_exists('reserve_unique_customer_number')) {
            try {
                $number = (string)\reserve_unique_customer_number($pdo);
                if ($number !== '') { return $number; }
            } catch (Throwable) {}
        }
        for ($i = 0; $i < 100; $i++) {
            $candidate = 'K'.date('ymdHis').($i > 0 ? '-'.$i : '');
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:number');
            $stmt->execute([':number'=>$candidate]);
            if ((int)$stmt->fetchColumn() === 0) { return $candidate; }
        }
        return 'K'.bin2hex(random_bytes(6));
    }

    private static function uidCountryCode(string $uid): string
    {
        $country = strtoupper(substr(self::normalizeUid($uid), 0, 2));
        if ($country === 'EL') { return 'GR'; }
        return preg_match('/^[A-Z]{2}$/', $country) ? $country : 'AT';
    }

    private static function cut(string $value, int $length): string
    {
        return mb_substr(trim($value), 0, max(1, $length), 'UTF-8');
    }

    private static function ensureAddressQualitySchema(PDO $pdo): void
    {
        foreach (['customers', 'customer_addresses'] as $table) {
            if (!self::tableExists($pdo, $table)) { continue; }
            $after = 'country_code';
            foreach ([
                'address_quality_status' => 'VARCHAR(24) NULL',
                'address_quality_reason' => 'TEXT NULL',
                'address_quality_source' => 'VARCHAR(50) NULL',
                'address_quality_checked_at' => 'DATETIME NULL',
                'address_quality_checked_by' => 'INT UNSIGNED NULL',
            ] as $column => $definition) {
                if (self::columnExists($pdo, $table, $column)) {
                    $after = $column;
                    continue;
                }
                $pdo->exec('ALTER TABLE `'.$table.'` ADD COLUMN `'.$column.'` '.$definition.' AFTER `'.$after.'`');
                $after = $column;
            }
        }
    }

    private static function ensureCustomerBmdDebitorSchema(PDO $pdo): void
    {
        if (!self::tableExists($pdo, 'customers') || self::columnExists($pdo, 'customers', 'bmd_debitor_number')) { return; }
        $after = self::columnExists($pdo, 'customers', 'zvr_number') ? ' AFTER `zvr_number`' : '';
        $pdo->exec('ALTER TABLE `customers` ADD COLUMN `bmd_debitor_number` VARCHAR(80) NULL'.$after);
        try {
            $pdo->exec('ALTER TABLE `customers` ADD INDEX `idx_customers_bmd_debitor_number` (`bmd_debitor_number`)');
        } catch (Throwable) {}
    }

    private static function ensureBmdUidImportSchema(PDO $pdo): void
    {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `address0_bmd_uid_import_runs` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `status` VARCHAR(32) NOT NULL DEFAULT 'running',
            `source_file` VARCHAR(1024) NOT NULL,
            `source_sha1` CHAR(40) NULL,
            `total_candidates` INT UNSIGNED NOT NULL DEFAULT 0,
            `processed_candidates` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `skipped_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `error_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `next_offset` INT UNSIGNED NOT NULL DEFAULT 0,
            `error_message` TEXT NULL,
            `started_at` DATETIME NOT NULL,
            `finished_at` DATETIME NULL,
            `created_by` INT UNSIGNED NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_bmd_uid_runs_status` (`status`,`created_at`),
            KEY `idx_bmd_uid_runs_sha1` (`source_sha1`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `address0_bmd_uid_import_rows` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `run_id` BIGINT UNSIGNED NOT NULL,
            `source_row_number` INT UNSIGNED NULL,
            `uid_number` VARCHAR(64) NULL,
            `bmd_name` VARCHAR(255) NULL,
            `bmd_debitor_number` VARCHAR(80) NULL,
            `customer_id` INT UNSIGNED NULL,
            `row_status` VARCHAR(32) NOT NULL,
            `message` TEXT NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_bmd_uid_rows_run` (`run_id`,`id`),
            KEY `idx_bmd_uid_rows_status` (`run_id`,`row_status`),
            KEY `idx_bmd_uid_rows_uid` (`uid_number`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private static function markAddressQualityFromCandidate(PDO $pdo, array $candidate, int $userId): void
    {
        $status = (string)($candidate['address_status'] ?? '');
        $source = 'address0_import';
        if ($status === 'deviation') {
            $reason = trim(implode("\n", array_filter([
                'ADDRESS0-Adressabweichung bei eindeutiger Nummernergaenzung.',
                'UID: '.(string)($candidate['uid'] ?? ''),
                'Quelle: '.(string)($candidate['source'] ?? ''),
                'Kundennummer: '.(string)($candidate['source_customer_number'] ?? ''),
                'Adress-ID: '.(string)($candidate['external_address_id'] ?? ''),
                'Kundenadresse: '.(string)($candidate['customer_address'] ?? ''),
                'ADDRESS0-Adresse: '.(string)($candidate['source_address'] ?? ''),
                'Grund: '.(string)($candidate['address_decision'] ?? ''),
            ], static fn(string $line): bool => trim($line) !== '')));
            self::saveAddressQualityMarker($pdo, (int)$candidate['customer_id'], null, 'review', $reason, $source, $userId);
            return;
        }
        if ($status === 'ok') {
            self::clearAddressQualityMarker($pdo, (int)$candidate['customer_id'], null, $source, $userId);
        }
    }

    private static function saveAddressQualityMarker(PDO $pdo, int $customerId, ?int $customerAddressId, string $status, string $reason, string $source, int $userId): void
    {
        if ($customerId <= 0) { return; }
        $table = $customerAddressId ? 'customer_addresses' : 'customers';
        if (!self::tableExists($pdo, $table) || !self::columnExists($pdo, $table, 'address_quality_status')) { return; }
        $reason = mb_substr($reason, 0, 4000);
        if ($customerAddressId) {
            $stmt = $pdo->prepare('UPDATE customer_addresses SET address_quality_status=:status,address_quality_reason=:reason,address_quality_source=:source,address_quality_checked_at=NOW(),address_quality_checked_by=:user_id WHERE id=:address_id AND customer_id=:customer_id');
            $stmt->execute([':status'=>$status, ':reason'=>$reason, ':source'=>$source, ':user_id'=>$userId ?: null, ':address_id'=>$customerAddressId, ':customer_id'=>$customerId]);
            return;
        }
        $stmt = $pdo->prepare('UPDATE customers SET address_quality_status=:status,address_quality_reason=:reason,address_quality_source=:source,address_quality_checked_at=NOW(),address_quality_checked_by=:user_id WHERE id=:customer_id');
        $stmt->execute([':status'=>$status, ':reason'=>$reason, ':source'=>$source, ':user_id'=>$userId ?: null, ':customer_id'=>$customerId]);
    }

    private static function clearAddressQualityMarker(PDO $pdo, int $customerId, ?int $customerAddressId, string $source, int $userId): void
    {
        if ($customerId <= 0) { return; }
        $table = $customerAddressId ? 'customer_addresses' : 'customers';
        if (!self::tableExists($pdo, $table) || !self::columnExists($pdo, $table, 'address_quality_status')) { return; }
        if ($customerAddressId) {
            $stmt = $pdo->prepare('UPDATE customer_addresses SET address_quality_status=NULL,address_quality_reason=NULL,address_quality_source=NULL,address_quality_checked_at=NOW(),address_quality_checked_by=:user_id WHERE id=:address_id AND customer_id=:customer_id AND address_quality_source=:source');
            $stmt->execute([':user_id'=>$userId ?: null, ':address_id'=>$customerAddressId, ':customer_id'=>$customerId, ':source'=>$source]);
            return;
        }
        $stmt = $pdo->prepare('UPDATE customers SET address_quality_status=NULL,address_quality_reason=NULL,address_quality_source=NULL,address_quality_checked_at=NOW(),address_quality_checked_by=:user_id WHERE id=:customer_id AND address_quality_source=:source');
        $stmt->execute([':user_id'=>$userId ?: null, ':customer_id'=>$customerId, ':source'=>$source]);
    }

    private static function nameCompareScore(string $systemValue, string $viesValue): int
    {
        $a = self::normalizeCompanyName($systemValue);
        $b = self::normalizeCompanyName($viesValue);
        if ($a === '' || $b === '') { return 0; }
        if ($a === $b) { return 100; }
        similar_text($a, $b, $percent);
        $score = (int)round($percent);
        $aParts = array_values(array_filter(explode(' ', $a), static fn(string $v): bool => strlen($v) > 1));
        $bParts = array_values(array_filter(explode(' ', $b), static fn(string $v): bool => strlen($v) > 1));
        $short = count($aParts) <= count($bParts) ? $aParts : $bParts;
        $long = count($aParts) > count($bParts) ? $aParts : $bParts;
        if ($short) {
            $hits = 0;
            foreach ($short as $part) {
                if (in_array($part, $long, true)) { $hits++; }
            }
            if ($hits === count($short)) { $score = max($score, 92); }
        }
        return min(100, max(0, $score));
    }

    private static function normalizeCompanyName(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = mb_strtoupper(trim($value), 'UTF-8');
        $value = strtr($value, [
            'Ä' => 'AE',
            'Ö' => 'OE',
            'Ü' => 'UE',
            'ẞ' => 'SS',
            'ß' => 'SS',
            '&' => ' UND ',
        ]);
        $value = preg_replace('/\b(GESELLSCHAFT\s+M\.?B\.?H\.?|GESMBH|G\.?M\.?B\.?H\.?|MBH)\b/u', 'GMBH', $value) ?: $value;
        $value = preg_replace('/\b(AKTIENGESELLSCHAFT|AG\.)\b/u', 'AG', $value) ?: $value;
        $value = preg_replace('/\b(KOMMANDITGESELLSCHAFT|KG\.)\b/u', 'KG', $value) ?: $value;
        $value = preg_replace('/\b(CO\.)\b/u', 'CO', $value) ?: $value;
        $value = preg_replace('/[^A-Z0-9]+/u', ' ', $value) ?: $value;
        return preg_replace('/\s+/u', ' ', trim($value)) ?: '';
    }

    private static function boolish(mixed $value): bool
    {
        $value = strtoupper(trim((string)($value ?? '')));
        return in_array($value, ['1','TRUE','Y','YES'], true);
    }

    private static function pushLimited(array &$rows, array $row, int $limit = self::DEFAULT_LIMIT): void
    {
        if (count($rows) < $limit) { $rows[] = $row; }
    }

    private static function missingUidShippingnetRows(string $file): array
    {
        $sql = file_get_contents($file);
        if ($sql === false || $sql === '') {
            throw new RuntimeException('Die ADDRESS0-Datei ist leer oder konnte nicht gelesen werden.');
        }
        $required = ['GWISCOMPANY','GWISCONTACT','COMPNAME','NAME','CHRISTIANNAME','TURNOVERTAXID','STREET1','COUNTRY1','ZIP1','TOWN1','S_ID_SHIPPINGNET','S_SHIPPINGNET_KDNR'];
        $summary = [
            'rows_without_uid' => 0,
            'rows_without_uid_with_shippingnet_key' => 0,
        ];
        $rows = [];
        $warnings = [];
        $length = strlen($sql);
        $searchOffset = 0;
        $foundInsert = false;
        $insertPattern = self::insertPattern('ADDRESS0');

        while (preg_match($insertPattern, $sql, $match, PREG_OFFSET_CAPTURE, $searchOffset)) {
            $foundInsert = true;
            $columns = array_map(static function (string $column): string {
                return strtoupper(trim($column, " \t\r\n[]"));
            }, explode(',', $match[1][0]));
            $index = array_flip($columns);
            foreach ($required as $column) {
                if (!isset($index[$column])) {
                    throw new RuntimeException('Die Spalte '.$column.' fehlt in ADDRESS0.');
                }
            }
            $offset = $match[0][1] + strlen($match[0][0]);

            while ($offset < $length) {
                self::skipWhitespaceAndDelimiters($sql, $offset, $length);
                if ($offset >= $length || $sql[$offset] !== '(') { break; }
                $values = self::parseTuple($sql, $offset, $length);
                if (!$values) { break; }
                $uid = self::normalizeUid(self::clean($values[$index['TURNOVERTAXID']] ?? null));
                if ($uid !== '') { continue; }

                $summary['rows_without_uid']++;
                $shippingnetKeys = array_values(array_unique(array_filter([
                    self::normalizeNumber(self::clean($values[$index['S_SHIPPINGNET_KDNR']] ?? null)),
                    self::normalizeNumber(self::clean($values[$index['S_ID_SHIPPINGNET']] ?? null)),
                ], static fn(string $value): bool => $value !== '')));
                if (!$shippingnetKeys) { continue; }

                $summary['rows_without_uid_with_shippingnet_key']++;
                $companyName = self::clean($values[$index['COMPNAME']] ?? null);
                $lastName = self::clean($values[$index['NAME']] ?? null);
                $firstName = self::clean($values[$index['CHRISTIANNAME']] ?? null);
                $displayName = $companyName !== '' ? $companyName : trim($firstName.' '.$lastName);
                $isContact = self::boolish($values[$index['GWISCONTACT']] ?? null);
                $address = trim(implode(', ', array_filter([
                    self::clean($values[$index['STREET1']] ?? null),
                    trim(self::clean($values[$index['COUNTRY1']] ?? null).' '.self::clean($values[$index['ZIP1']] ?? null).' '.self::clean($values[$index['TOWN1']] ?? null)),
                ], static fn(string $value): bool => $value !== '')));
                $rows[] = [
                    'type' => $isContact ? 'Ansprechpartner' : 'Firma',
                    'name' => $displayName,
                    'address' => $address,
                    'shippingnet_keys' => $shippingnetKeys,
                ];
            }
            $searchOffset = max($offset, $match[0][1] + strlen($match[0][0]));
        }

        if (!$foundInsert) {
            throw new RuntimeException('In der Datei wurde kein INSERT INTO dbo.ADDRESS0 (...) VALUES gefunden.');
        }

        return ['summary' => $summary, 'rows' => $rows, 'warnings' => $warnings];
    }

    private static function missingUidExternalRows(string $file): array
    {
        $sql = file_get_contents($file);
        if ($sql === false || $sql === '') {
            throw new RuntimeException('Die ADDRESS0-Datei ist leer oder konnte nicht gelesen werden.');
        }
        $required = ['GWISCONTACT','COMPNAME','NAME','CHRISTIANNAME','TURNOVERTAXID','STREET1','COUNTRY1','ZIP1','TOWN1','S_ID_SHIPPINGNET','S_SHIPPINGNET_KDNR','S_ID_TRANSLOGICA','S_TRANSLOG_KDNR'];
        $summary = ['rows_without_uid' => 0];
        $rows = [];
        $warnings = [];
        $length = strlen($sql);
        $searchOffset = 0;
        $foundInsert = false;
        $insertPattern = self::insertPattern('ADDRESS0');

        while (preg_match($insertPattern, $sql, $match, PREG_OFFSET_CAPTURE, $searchOffset)) {
            $foundInsert = true;
            $columns = array_map(static function (string $column): string {
                return strtoupper(trim($column, " \t\r\n[]"));
            }, explode(',', $match[1][0]));
            $index = array_flip($columns);
            foreach ($required as $column) {
                if (!isset($index[$column])) { throw new RuntimeException('Die Spalte '.$column.' fehlt in ADDRESS0.'); }
            }
            $offset = $match[0][1] + strlen($match[0][0]);
            while ($offset < $length) {
                self::skipWhitespaceAndDelimiters($sql, $offset, $length);
                if ($offset >= $length || $sql[$offset] !== '(') { break; }
                $values = self::parseTuple($sql, $offset, $length);
                if (!$values) { break; }
                $uid = self::normalizeUid(self::clean($values[$index['TURNOVERTAXID']] ?? null));
                if ($uid !== '') { continue; }

                $summary['rows_without_uid']++;
                $companyName = self::clean($values[$index['COMPNAME']] ?? null);
                $lastName = self::clean($values[$index['NAME']] ?? null);
                $firstName = self::clean($values[$index['CHRISTIANNAME']] ?? null);
                $displayName = $companyName !== '' ? $companyName : trim($firstName.' '.$lastName);
                $isContact = self::boolish($values[$index['GWISCONTACT']] ?? null);
                $address = trim(implode(', ', array_filter([
                    self::clean($values[$index['STREET1']] ?? null),
                    trim(self::clean($values[$index['COUNTRY1']] ?? null).' '.self::clean($values[$index['ZIP1']] ?? null).' '.self::clean($values[$index['TOWN1']] ?? null)),
                ], static fn(string $value): bool => $value !== '')));
                $rows[] = [
                    'type' => $isContact ? 'Ansprechpartner' : 'Firma',
                    'name' => $displayName,
                    'address' => $address,
                    'shippingnet_customer_keys' => array_values(array_unique(array_filter([
                        self::normalizeNumber(self::clean($values[$index['S_SHIPPINGNET_KDNR']] ?? null)),
                    ], static fn(string $value): bool => $value !== ''))),
                    'shippingnet_address_keys' => array_values(array_unique(array_filter([
                        self::normalizeNumber(self::clean($values[$index['S_ID_SHIPPINGNET']] ?? null)),
                    ], static fn(string $value): bool => $value !== ''))),
                    'shippingnet_keys' => array_values(array_unique(array_filter([
                        self::normalizeNumber(self::clean($values[$index['S_SHIPPINGNET_KDNR']] ?? null)),
                        self::normalizeNumber(self::clean($values[$index['S_ID_SHIPPINGNET']] ?? null)),
                    ], static fn(string $value): bool => $value !== ''))),
                    'translogica_keys' => array_values(array_unique(array_filter([
                        self::normalizeNumber(self::clean($values[$index['S_TRANSLOG_KDNR']] ?? null)),
                        self::normalizeNumber(self::clean($values[$index['S_ID_TRANSLOGICA']] ?? null)),
                    ], static fn(string $value): bool => $value !== ''))),
                ];
            }
            $searchOffset = max($offset, $match[0][1] + strlen($match[0][0]));
        }
        if (!$foundInsert) { throw new RuntimeException('In der Datei wurde kein INSERT INTO dbo.ADDRESS0 (...) VALUES gefunden.'); }
        return ['summary' => $summary, 'rows' => $rows, 'warnings' => $warnings];
    }

    private static function readRevenueDump(string $file): array
    {
        $sql = file_get_contents($file);
        if ($sql === false || $sql === '') { throw new RuntimeException('Die Umsatzdatei ist leer oder konnte nicht gelesen werden.'); }
        $required = ['S_TOTAL_SALES','S_CUSTOMERNO','S_KUNDE','S_ID_TRANSLOGICA_ADR','S_SOURCE','S_ID_SHIPPINGNET_ADR'];
        $summary = ['rows' => 0, 'total_sales' => 0.0, 'customers' => 0];
        $shippingnet = [];
        $translogica = [];
        $customers = [];
        $warnings = [];
        $length = strlen($sql);
        $searchOffset = 0;
        $foundInsert = false;
        $insertPattern = self::insertPattern('S_UMSATZ0');
        while (preg_match($insertPattern, $sql, $match, PREG_OFFSET_CAPTURE, $searchOffset)) {
            $foundInsert = true;
            $columns = array_map(static function (string $column): string {
                return strtoupper(trim($column, " \t\r\n[]"));
            }, explode(',', $match[1][0]));
            $index = array_flip($columns);
            foreach ($required as $column) {
                if (!isset($index[$column])) { throw new RuntimeException('Die Spalte '.$column.' fehlt in S_UMSATZ0.'); }
            }
            $offset = $match[0][1] + strlen($match[0][0]);
            while ($offset < $length) {
                self::skipWhitespaceAndDelimiters($sql, $offset, $length);
                if ($offset >= $length || $sql[$offset] !== '(') { break; }
                $values = self::parseTuple($sql, $offset, $length);
                if (!$values) { break; }
                $summary['rows']++;
                $sales = self::decimalValue($values[$index['S_TOTAL_SALES']] ?? 0);
                $summary['total_sales'] += $sales;
                $source = strtolower(self::clean($values[$index['S_SOURCE']] ?? ''));
                $customerNo = self::normalizeNumber(self::clean($values[$index['S_CUSTOMERNO']] ?? ''));
                $shippingId = self::normalizeNumber(self::clean($values[$index['S_ID_SHIPPINGNET_ADR']] ?? ''));
                $translogicaId = self::normalizeNumber(self::clean($values[$index['S_ID_TRANSLOGICA_ADR']] ?? ''));
                $name = self::clean($values[$index['S_KUNDE']] ?? '');
                if ($customerNo !== '') { $customers[$customerNo] = true; }
                $target =& $shippingnet;
                $keys = [];
                if (str_contains($source, 'shipping')) {
                    $keys = array_values(array_unique(array_filter([$customerNo, $shippingId], static fn(string $value): bool => $value !== '')));
                    $target =& $shippingnet;
                } elseif (str_contains($source, 'translog')) {
                    $keys = array_values(array_unique(array_filter([$customerNo, $translogicaId], static fn(string $value): bool => $value !== '')));
                    $target =& $translogica;
                } else {
                    $keys = array_values(array_unique(array_filter([$customerNo, $shippingId, $translogicaId], static fn(string $value): bool => $value !== '')));
                }
                foreach ($keys as $key) {
                    if (!isset($target[$key])) { $target[$key] = ['rows' => 0, 'total_sales' => 0.0, 'name' => $name]; }
                    $target[$key]['rows']++;
                    $target[$key]['total_sales'] += $sales;
                    if ($target[$key]['name'] === '' && $name !== '') { $target[$key]['name'] = $name; }
                }
                unset($target);
            }
            $searchOffset = max($offset, $match[0][1] + strlen($match[0][0]));
        }
        if (!$foundInsert) { throw new RuntimeException('In der Datei wurde kein INSERT INTO dbo.S_UMSATZ0 (...) VALUES gefunden.'); }
        $summary['customers'] = count($customers);
        return ['summary' => $summary, 'shippingnet' => $shippingnet, 'translogica' => $translogica, 'warnings' => $warnings];
    }

    private static function readShippingnetCustomerList(string $file): array
    {
        $rows = self::readXlsxRows($file);
        $warnings = [];
        if (!$rows) {
            throw new RuntimeException('Die Shippingnet-Kundenliste ist leer.');
        }
        $headerIndex = 0;
        $headers = [];
        foreach ($rows as $i => $row) {
            $nonEmpty = array_values(array_filter($row, static fn($value): bool => trim((string)$value) !== ''));
            if (count($nonEmpty) >= 3) {
                $headerIndex = $i;
                $headers = $row;
                break;
            }
        }
        $map = [];
        foreach ($headers as $index => $label) {
            $normalized = self::normalizeHeader((string)$label);
            if ($normalized !== '') { $map[$normalized] = $index; }
        }
        $nameIndex = $map['name'] ?? null;
        $partnerIndex = $map['geschaeftspartnernr'] ?? $map['geschaftspartnernr'] ?? null;
        $debitorIndex = $map['debitorennummer'] ?? null;
        $uidIndex = $map['uid'] ?? null;
        $countryIndex = $map['land'] ?? null;
        $zipIndex = $map['postleitzahl'] ?? null;
        $cityIndex = $map['ort'] ?? null;
        $streetIndex = $map['adresszeile1'] ?? null;
        if ($partnerIndex === null && $debitorIndex === null) {
            throw new RuntimeException('In der Shippingnet-Liste wurden weder Geschäftspartner Nr. noch Debitorennummer gefunden.');
        }
        if ($uidIndex === null) {
            $warnings[] = 'In der Shippingnet-Liste wurde keine UID-Spalte gefunden.';
        }

        $byNumber = [];
        $allRows = [];
        $summary = [
            'rows' => 0,
            'rows_with_uid' => 0,
            'rows_without_uid' => 0,
            'address_rows' => 0,
            'unique_addresses' => 0,
        ];
        $uniqueAddresses = [];
        for ($i = $headerIndex + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            $name = self::clean($nameIndex !== null ? ($row[$nameIndex] ?? '') : '');
            $partner = self::normalizeNumber($partnerIndex !== null ? self::clean($row[$partnerIndex] ?? '') : '');
            $debitor = self::normalizeNumber($debitorIndex !== null ? self::clean($row[$debitorIndex] ?? '') : '');
            $uid = $uidIndex !== null ? self::normalizeUid(self::clean($row[$uidIndex] ?? '')) : '';
            if ($name === '' && $partner === '' && $debitor === '' && $uid === '') { continue; }
            $summary['rows']++;
            if (self::isUsefulUid($uid)) { $summary['rows_with_uid']++; } else { $summary['rows_without_uid']++; }

            $address = trim(implode(', ', array_filter([
                self::clean($streetIndex !== null ? ($row[$streetIndex] ?? '') : ''),
                trim(self::clean($countryIndex !== null ? ($row[$countryIndex] ?? '') : '').' '.self::clean($zipIndex !== null ? ($row[$zipIndex] ?? '') : '').' '.self::clean($cityIndex !== null ? ($row[$cityIndex] ?? '') : '')),
            ], static fn(string $value): bool => $value !== '')));
            if ($address !== '') {
                $summary['address_rows']++;
                $addressKey = self::normalizeCompanyName($name).'|'.self::normalizeCompanyName($address);
                $uniqueAddresses[$addressKey] = true;
            }
            $entry = [
                'name' => $name,
                'number' => $partner,
                'debitor' => $debitor,
                'uid' => $uid,
                'address' => $address,
            ];
            $allRows[] = $entry;
            foreach (array_values(array_unique(array_filter([$partner, $debitor], static fn(string $value): bool => $value !== ''))) as $number) {
                if (!isset($byNumber[$number]) || (self::isUsefulUid($uid) && !self::isUsefulUid((string)($byNumber[$number]['uid'] ?? '')))) {
                    $byNumber[$number] = $entry;
                }
            }
        }
        $summary['unique_addresses'] = count($uniqueAddresses);

        return ['summary' => $summary, 'rows' => $allRows, 'by_number' => $byNumber, 'warnings' => $warnings];
    }

    private static function readBmdCustomerList(string $file): array
    {
        $rows = self::readXlsxRows($file);
        $warnings = [];
        if (!$rows) { throw new RuntimeException('Die BMD-Kundenliste ist leer.'); }

        $headerIndex = 0;
        $headers = [];
        foreach ($rows as $i => $row) {
            $nonEmpty = array_values(array_filter($row, static fn($value): bool => trim((string)$value) !== ''));
            if (count($nonEmpty) >= 5) {
                $headerIndex = $i;
                $headers = $row;
                break;
            }
        }
        $map = [];
        foreach ($headers as $index => $label) {
            $normalized = self::normalizeHeader((string)$label);
            if ($normalized !== '') { $map[$normalized] = $index; }
        }
        $numberIndex = $map['ktonr'] ?? null;
        $nameIndex = $map['nachname'] ?? null;
        $name2Index = $map['name2freifeld08'] ?? null;
        $countryIndex = $map['landkz'] ?? null;
        $zipIndex = $map['plz'] ?? null;
        $cityIndex = $map['ort'] ?? null;
        $streetIndex = $map['strasse'] ?? null;
        $uidIndex = $map['uidnummer'] ?? null;
        $grossSalesIndex = $map['bruttoumsatz'] ?? null;
        $previousSalesIndex = $map['umsatzvorjahr'] ?? null;
        $lockedIndex = $map['buchsperre'] ?? null;
        $debitorIndex = $map['gegenverrechnungskonto'] ?? $map['debitorennummer'] ?? null;
        if ($numberIndex === null) { throw new RuntimeException('In der BMD-Liste wurde die Spalte Kto-Nr nicht gefunden.'); }
        if ($uidIndex === null) { $warnings[] = 'In der BMD-Liste wurde keine UID-Nummer-Spalte gefunden.'; }

        $summary = [
            'rows' => 0,
            'rows_with_uid' => 0,
            'rows_without_uid' => 0,
            'address_rows' => 0,
            'unique_addresses' => 0,
            'locked_rows' => 0,
            'gross_sales' => 0.0,
            'previous_sales' => 0.0,
            'debitor_numbers_loaded' => 0,
        ];
        $byNumber = [];
        $debitorNumbers = [];
        $byAddress = [];
        $uniqueAddresses = [];
        $allRows = [];
        for ($i = $headerIndex + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            $number = self::normalizeNumber(self::clean($row[$numberIndex] ?? ''));
            $debitorNumber = self::normalizeNumber(self::clean($debitorIndex !== null ? ($row[$debitorIndex] ?? '') : ''));
            $name = self::clean($nameIndex !== null ? ($row[$nameIndex] ?? '') : '');
            $name2 = self::clean($name2Index !== null ? ($row[$name2Index] ?? '') : '');
            if ($name2 !== '' && !str_contains(self::normalizeCompanyName($name), self::normalizeCompanyName($name2))) {
                $name = trim($name.' '.$name2);
            }
            $uid = $uidIndex !== null ? self::normalizeUid(self::clean($row[$uidIndex] ?? '')) : '';
            if ($number === '' && $debitorNumber === '' && $name === '' && $uid === '') { continue; }
            $summary['rows']++;
            if (self::isUsefulUid($uid)) { $summary['rows_with_uid']++; } else { $summary['rows_without_uid']++; }
            $grossSales = self::decimalValue($grossSalesIndex !== null ? ($row[$grossSalesIndex] ?? 0) : 0);
            $previousSales = self::decimalValue($previousSalesIndex !== null ? ($row[$previousSalesIndex] ?? 0) : 0);
            $summary['gross_sales'] += $grossSales;
            $summary['previous_sales'] += $previousSales;
            if ($lockedIndex !== null && trim((string)($row[$lockedIndex] ?? '')) !== '' && trim((string)($row[$lockedIndex] ?? '')) !== '0') {
                $summary['locked_rows']++;
            }
            $address = trim(implode(', ', array_filter([
                self::clean($streetIndex !== null ? ($row[$streetIndex] ?? '') : ''),
                trim(self::clean($countryIndex !== null ? ($row[$countryIndex] ?? '') : '').' '.self::clean($zipIndex !== null ? ($row[$zipIndex] ?? '') : '').' '.self::clean($cityIndex !== null ? ($row[$cityIndex] ?? '') : '')),
            ], static fn(string $value): bool => $value !== '')));
            $entry = [
                'name' => $name,
                'number' => $number,
                'debitor_number' => $debitorNumber,
                'uid' => $uid,
                'address' => $address,
                'street' => self::clean($streetIndex !== null ? ($row[$streetIndex] ?? '') : ''),
                'zip' => self::clean($zipIndex !== null ? ($row[$zipIndex] ?? '') : ''),
                'city' => self::clean($cityIndex !== null ? ($row[$cityIndex] ?? '') : ''),
                'country_code' => strtoupper(substr(self::clean($countryIndex !== null ? ($row[$countryIndex] ?? '') : ''), 0, 2)),
                'gross_sales' => $grossSales,
                'previous_sales' => $previousSales,
            ];
            $allRows[] = $entry;
            if ($number !== '') {
                if (!isset($byNumber[$number]) || (self::isUsefulUid($uid) && !self::isUsefulUid((string)($byNumber[$number]['uid'] ?? '')))) {
                    $byNumber[$number] = $entry;
                }
            }
            if ($debitorNumber !== '') {
                $debitorNumbers[$debitorNumber] = true;
                if (!isset($byNumber[$debitorNumber]) || (self::isUsefulUid($uid) && !self::isUsefulUid((string)($byNumber[$debitorNumber]['uid'] ?? '')))) {
                    $byNumber[$debitorNumber] = $entry;
                }
            }
            if ($address !== '') {
                $summary['address_rows']++;
                $addressKey = self::referenceAddressKey($name, $address);
                $uniqueAddresses[$addressKey] = true;
                if (!isset($byAddress[$addressKey]) || (self::isUsefulUid($uid) && !self::isUsefulUid((string)($byAddress[$addressKey]['uid'] ?? '')))) {
                    $byAddress[$addressKey] = $entry;
                }
            }
        }
        $summary['unique_addresses'] = count($uniqueAddresses);
        $summary['debitor_numbers_loaded'] = count($debitorNumbers);

        return ['summary' => $summary, 'rows' => $allRows, 'by_number' => $byNumber, 'by_address' => $byAddress, 'warnings' => $warnings];
    }

    private static function readXlsxRows(string $file): array
    {
        if (!class_exists('ZipArchive') || !class_exists('DOMDocument') || !class_exists('DOMXPath')) {
            throw new RuntimeException('Excel-Abgleich benötigt die PHP-Erweiterungen ZipArchive und DOM.');
        }
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            throw new RuntimeException('Excel-Datei konnte nicht geöffnet werden.');
        }
        try {
            $shared = [];
            $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($sharedXml !== false && trim($sharedXml) !== '') {
                $sharedDoc = new \DOMDocument();
                if (@$sharedDoc->loadXML($sharedXml, LIBXML_NONET | LIBXML_COMPACT)) {
                    $sharedXpath = new \DOMXPath($sharedDoc);
                    $sharedXpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                    foreach ($sharedXpath->query('//x:si') ?: [] as $si) {
                        $parts = [];
                        foreach ($sharedXpath->query('.//x:t', $si) ?: [] as $textNode) { $parts[] = $textNode->textContent; }
                        $shared[] = implode('', $parts);
                    }
                }
            }
            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($sheetXml === false) {
                throw new RuntimeException('Im Excel-Dokument wurde kein lesbares erstes Tabellenblatt gefunden.');
            }
            $sheetDoc = new \DOMDocument();
            if (!@$sheetDoc->loadXML($sheetXml, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('Das erste Tabellenblatt konnte nicht gelesen werden.');
            }
            $xpath = new \DOMXPath($sheetDoc);
            $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $rows = [];
            foreach ($xpath->query('//x:sheetData/x:row') ?: [] as $rowNode) {
                $out = [];
                foreach ($xpath->query('./x:c', $rowNode) ?: [] as $cellNode) {
                    if (!$cellNode instanceof \DOMElement) { continue; }
                    $ref = $cellNode->getAttribute('r');
                    if (!preg_match('/^([A-Z]+)\d+$/i', $ref, $m)) { continue; }
                    $columnIndex = self::xlsxColumnIndex(strtoupper($m[1]));
                    $type = $cellNode->getAttribute('t');
                    $value = '';
                    if ($type === 'inlineStr') {
                        $parts = [];
                        foreach ($xpath->query('./x:is//x:t', $cellNode) ?: [] as $textNode) { $parts[] = $textNode->textContent; }
                        $value = implode('', $parts);
                    } else {
                        $valueNode = $xpath->query('./x:v', $cellNode)->item(0);
                        $value = $valueNode ? $valueNode->textContent : '';
                        if ($type === 's') { $value = $shared[(int)$value] ?? $value; }
                    }
                    $out[$columnIndex] = $value;
                }
                if ($out) {
                    ksort($out);
                    $rows[] = $out;
                }
            }
            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function xlsxColumnIndex(string $letters): int
    {
        $n = 0;
        for ($i = 0; $i < strlen($letters); $i++) { $n = $n * 26 + (ord($letters[$i]) - 64); }
        return max(0, $n - 1);
    }

    private static function normalizeHeader(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = strtr($value, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
    }

    private static function normalizeNumber(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }
        if (preg_match('/^\d+(\.0+)?$/', $value)) { $value = (string)(int)$value; }
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $value) ?? $value);
    }

    private static function referenceAddressKey(string $name, string $address): string
    {
        return self::normalizeCompanyName($name).'|'.self::normalizeCompanyName($address);
    }

    private static function decimalValue(mixed $value): float
    {
        $value = trim((string)($value ?? '0'));
        if ($value === '' || strtoupper($value) === 'NULL') { return 0.0; }
        return (float)str_replace(',', '.', $value);
    }

    private static function insertPattern(string $table): string
    {
        $tablePattern = preg_quote($table, '/');
        $identifier = '(?:\[[^\]]+\]|[A-Z0-9_]+)';
        return '/INSERT\s+INTO\s+(?:'.$identifier.'\s*\.\s*){0,2}\[?'.$tablePattern.'\]?\s*\((.*?)\)\s*VALUES\s*/is';
    }

    private static function skipWhitespaceAndDelimiters(string $sql, int &$offset, int $length): void
    {
        while ($offset < $length) {
            $char = $sql[$offset];
            if ($char === ',' || $char === ';' || ctype_space($char)) {
                $offset++;
                continue;
            }
            break;
        }
    }

    private static function skipWhitespace(string $sql, int &$offset, int $length): void
    {
        while ($offset < $length && ctype_space($sql[$offset])) { $offset++; }
    }
}
