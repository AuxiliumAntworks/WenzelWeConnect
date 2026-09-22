<?php
namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class MonthlyVatCheckService
{
    private const VIES_COUNTRIES = ['AT','BE','BG','CY','CZ','DE','DK','EE','EL','ES','FI','FR','HR','HU','IE','IT','LT','LU','LV','MT','NL','PL','PT','RO','SE','SI','SK','XI'];

    public static function isReady(PDO $pdo): bool
    {
        return self::tableExists($pdo, 'monthly_vat_check_runs')
            && self::tableExists($pdo, 'monthly_vat_check_rows')
            && self::tableExists($pdo, 'customers');
    }

    public static function runs(PDO $pdo, int $limit = 24): array
    {
        if (!self::isReady($pdo)) { return []; }
        $limit = max(1, min(200, $limit));
        $stmt = $pdo->query('SELECT * FROM monthly_vat_check_runs ORDER BY id DESC LIMIT '.$limit);
        $runs = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        foreach ($runs as $index => $run) {
            $runs[$index] = self::refreshCountersAndFinalize($pdo, $run);
        }
        return $runs;
    }

    /**
     * Legt einen manuellen Prüflauf an und kehrt sofort zurück.
     * Ein bereits laufender Monatslauf wird fortgesetzt, damit abgebrochene
     * Altstände nicht weitere zwölf Stunden alle manuellen Starts blockieren.
     */
    public static function startManualRun(PDO $pdo, int $userId = 0, ?string $planKey = null): array
    {
        return MonthlyVatPlanService::withRunLock($pdo, $planKey, function() use ($pdo, $userId, $planKey): array {
            self::assertReady($pdo);
            $scoped = MonthlyVatScopeService::ready($pdo);
            if (!$scoped && $planKey !== null) throw new RuntimeException('Bitte zuerst Migration 330 für UID-Prüfpläne ausführen.');
            $plan = $planKey !== null ? MonthlyVatPlanService::find($pdo, $planKey) : null;
            $runMonth = date('Y-m');
            $filter = $scoped ? ($planKey !== null ? ' AND plan_key=:plan_key' : ' AND plan_key IS NULL') : '';
            $running = $pdo->prepare("SELECT id FROM monthly_vat_check_runs WHERE run_month=:month AND status='running'".$filter." ORDER BY id DESC LIMIT 1");
            $running->execute([':month'=>$runMonth] + ($planKey !== null ? [':plan_key'=>$planKey] : []));
            $existingId = (int)($running->fetchColumn() ?: 0);
            if ($existingId > 0) return ['ok'=>true,'run_id'=>$existingId,'resumed'=>true,'message'=>'Der bereits laufende UID-Prüfplan wird fortgesetzt.'];
            $runId = self::createRun($pdo, $runMonth, 'manual', $userId, $plan);
            return ['ok'=>true,'run_id'=>$runId,'resumed'=>false,'message'=>'UID-Prüflauf wurde angelegt.'];
        });
    }

    public static function startScheduledRun(PDO $pdo, string $planKey): int
    {
        return MonthlyVatPlanService::withRunLock($pdo, $planKey, function() use ($pdo, $planKey): int {
            self::assertReady($pdo);
            if (!MonthlyVatScopeService::ready($pdo)) throw new RuntimeException('Migration 330 fehlt.');
            $plan = MonthlyVatPlanService::find($pdo, $planKey);
            $stmt = $pdo->prepare("SELECT id FROM monthly_vat_check_runs WHERE run_month=? AND plan_key=? AND status IN ('running','completed','completed_with_warnings','cancelled') ORDER BY id DESC LIMIT 1");
            $stmt->execute([date('Y-m'), $planKey]);
            $existing = (int)$stmt->fetchColumn();
            return $existing ?: self::createRun($pdo, date('Y-m'), 'cron', 0, $plan);
        });
    }

    /**
     * Verarbeitet einen kurzen Stapel. Für Browseraufrufe ist ein Datensatz
     * je Request absichtlich der Standard, da eine einzelne VIES-Anfrage bis
     * zu 18 Sekunden dauern kann.
     */
    public static function processBatch(PDO $pdo, int $runId, int $limit = 1, int $userId = 0): array
    {
        self::assertReady($pdo);
        $limit = max(1, min(5, $limit));
        $run = self::runData($pdo, $runId);
        if (!$run) { throw new RuntimeException('UID-Prüflauf wurde nicht gefunden.'); }

        $status = (string)($run['status'] ?? '');
        if (in_array($status, ['completed','completed_with_warnings','failed','cancelled'], true)) {
            return self::progress($pdo, $runId) + ['ok'=>true,'done'=>true];
        }
        if ($status !== 'running') {
            throw new RuntimeException('UID-Prüflauf hat einen nicht verarbeitbaren Status: '.$status);
        }

        $lockName = 'wz_monthly_vat_'.$runId;
        $lockAcquired = false;
        try {
            $lockStmt = $pdo->prepare('SELECT GET_LOCK(:lock_name, 0)');
            $lockStmt->execute([':lock_name'=>$lockName]);
            $lockAcquired = (int)$lockStmt->fetchColumn() === 1;
        } catch (Throwable) {
            // Falls der Datenbankserver keine Named Locks unterstützt, bleibt
            // der UNIQUE-Key auf (run_id, customer_id) die letzte Absicherung.
            $lockAcquired = true;
        }

        if (!$lockAcquired) {
            return self::progress($pdo, $runId) + ['ok'=>true,'busy'=>true,'done'=>false,'message'=>'Ein anderer Request verarbeitet diesen Prüflauf bereits.'];
        }

        try {
            $processed = 0;
            for ($i = 0; $i < $limit; $i++) {
                if (MonthlyVatCancellationService::isCancelled($pdo, $runId)) break;
                $customer = self::nextPendingCustomer($pdo, $runId);
                $retryRowId = 0;
                if (!$customer) {
                    $customer = self::nextTechnicalRetryCustomer($pdo, $runId);
                    $retryRowId = (int)($customer['vat_row_id'] ?? 0);
                }
                if (!$customer) { break; }

                if (MonthlyVatCancellationService::isCancelled($pdo, $runId)) break;
                $uid = trim((string)($customer['uid_number'] ?? ''));
                $checked = self::checkCustomer($pdo, $customer, $uid);
                $result = $checked['result'];
                $comparison = $checked['comparison'];
                $checkStatus = $checked['status'];

                if (is_callable([\App\Services\VatCheckStore::class, 'store'])) {
                    \App\Services\VatCheckStore::store($userId ?: null,
                        $pdo,
                        (int)$customer['id'],
                        $uid,
                        $result,
                        $comparison,
                        'monthly',
                        $runId,
                        $userId > 0 ? $userId : ((int)($run['created_by'] ?? 0) ?: null)
                    );
                }
                if ($retryRowId > 0) {
                    self::updateRowAfterTechnicalRetry($pdo, $retryRowId, $customer, $uid, $result, $comparison, $checkStatus);
                } else {
                    self::insertRow($pdo, $runId, $customer, $uid, $result, $comparison, $checkStatus);
                }
                $processed++;
            }

            $counts = self::countsForRun($pdo, $runId);
            self::updateRunningCounts($pdo, $runId, $counts);
            if (MonthlyVatCancellationService::isCancelled($pdo, $runId)) {
                return self::progress($pdo, $runId) + ['processed'=>$processed,'message'=>'UID-Prüflauf abgebrochen.'];
            }
            $nextCustomer = self::nextPendingCustomer($pdo, $runId);
            $nextRetryCustomer = $nextCustomer ? null : self::nextTechnicalRetryCustomer($pdo, $runId);

            if (!$nextCustomer && !$nextRetryCustomer) {
                $finalStatus = self::finalStatusForCounts($counts);
                if (!self::finishRun($pdo, $runId, $finalStatus, $counts, null)) {
                    return self::progress($pdo, $runId) + ['processed'=>$processed];
                }
                $mail = self::sendReport($pdo, $runId, self::reportSettings($pdo));
                return self::progress($pdo, $runId) + [
                    'ok'=>true,
                    'done'=>true,
                    'processed'=>$processed,
                    'mail'=>$mail,
                    'message'=>'UID-/VAT-Prüfung abgeschlossen.',
                ];
            }

            return self::progress($pdo, $runId) + [
                'ok'=>true,
                'done'=>false,
                'processed'=>$processed,
                'message'=>'UID-/VAT-Prüfung wird fortgesetzt.',
            ];
        } catch (Throwable $e) {
            if (MonthlyVatCancellationService::isCancelled($pdo, $runId)) return self::progress($pdo, $runId);
            $counts = self::countsForRun($pdo, $runId);
            self::finishRun($pdo, $runId, 'failed', $counts, $e->getMessage());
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

    public static function progress(PDO $pdo, int $runId): array
    {
        $run = self::runData($pdo, $runId);
        if (!$run) { return ['ok'=>false,'run_id'=>$runId,'done'=>true,'status'=>'missing','message'=>'UID-Prüflauf wurde nicht gefunden.']; }
        $total = max(0, (int)($run['total_customers'] ?? 0));
        $checked = max(0, (int)($run['checked_customers'] ?? 0));
        if ($total > 0) { $checked = min($checked, $total); }
        $percent = $total > 0 ? min(100, (int)floor(($checked / $total) * 100)) : 100;
        $status = (string)($run['status'] ?? '');
        return [
            'ok'=>true,
            'run_id'=>$runId,
            'status'=>$status,
            'status_label'=>self::statusLabel($status),
            'done'=>in_array($status, ['completed','completed_with_warnings','failed','cancelled'], true),
            'total'=>$total,
            'checked'=>$checked,
            'percent'=>$percent,
            'valid'=>(int)($run['valid_count'] ?? 0),
            'invalid'=>(int)($run['invalid_count'] ?? 0),
            'unavailable'=>(int)($run['unavailable_count'] ?? 0),
            'not_supported'=>(int)($run['not_supported_count'] ?? 0),
            'warnings'=>(int)($run['warning_count'] ?? 0),
            'critical'=>(int)($run['critical_count'] ?? 0),
            'errors'=>(int)($run['error_count'] ?? 0),
            'error_message'=>(string)($run['error_message'] ?? ''),
            'report_url'=>'/system/vat-checks/report?id='.$runId,
        ];
    }

    public static function processRunningRuns(PDO $pdo, int $runLimit = 1, int $batchLimit = 1, int $maxSeconds = 45, int $userId = 0, int $maxChecks = 0): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        @ignore_user_abort(true);
        self::assertReady($pdo);
        $runLimit = max(1, min(5, $runLimit));
        $batchLimit = max(1, min(5, $batchLimit));
        $maxChecks = max(0, min(100, $maxChecks));
        $deadline = microtime(true) + max(5, min(240, $maxSeconds));
        $stmt = $pdo->query('SELECT id FROM monthly_vat_check_runs WHERE status="running" ORDER BY updated_at ASC,id ASC LIMIT '.$runLimit);
        $runIds = $stmt ? array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [];
        $runs = [];
        $processedNow = 0;

        foreach ($runIds as $runId) {
            $last = null;
            do {
                $last = self::processBatch($pdo, $runId, $batchLimit, $userId);
                $processedNow += (int)($last['processed'] ?? 0);
                if (!empty($last['busy']) || !empty($last['done'])) { break; }
                if ($maxChecks > 0 && $processedNow >= $maxChecks) { break; }
            } while (microtime(true) < $deadline);
            $runs[] = $last ?: self::progress($pdo, $runId);
            if ($maxChecks > 0 && $processedNow >= $maxChecks) { break; }
            if (microtime(true) >= $deadline) { break; }
        }

        $remainingStmt = $pdo->query('SELECT 1 FROM monthly_vat_check_runs WHERE status="running" LIMIT 1');
        return [
            'ok'=>true,
            'runs_found'=>count($runIds),
            'runs_processed'=>count($runs),
            'processed_now'=>$processedNow,
            'max_checks'=>$maxChecks,
            'has_running'=>(bool)($remainingStmt ? $remainingStmt->fetchColumn() : false),
            'runs'=>$runs,
        ];
    }

    /**
     * Vollständiger Lauf für Cron/CLI. Die Browser-Schaltfläche verwendet
     * bewusst startManualRun() + processBatch() und blockiert daher nicht.
     */
    public static function run(PDO $pdo, string $source = 'cron', int $userId = 0, bool $force = false): array
    {
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        @ignore_user_abort(true);
        self::assertReady($pdo);

        if ($source === 'cron' && MonthlyVatScopeService::ready($pdo)) {
            MonthlyVatPlanService::startDueRuns($pdo);
            return self::processRunningRuns($pdo, 3, 1, 45, $userId, self::cronBatchLimit(self::reportSettings($pdo)));
        }

        $settings = self::reportSettings($pdo);
        $runMonth = date('Y-m');
        $running = $pdo->prepare("SELECT id FROM monthly_vat_check_runs WHERE run_month=:month AND status='running' ORDER BY id DESC LIMIT 1");
        $running->execute([':month'=>$runMonth]);
        $activeId = (int)($running->fetchColumn() ?: 0);
        if ($activeId > 0) {
            $cronBatchLimit = self::cronBatchLimit($settings);
            return ['run_id'=>$activeId,'message'=>'Laufende UID-/VAT-Prüfung wurde fortgesetzt.'] + self::processRunningRuns($pdo, 1, 1, 45, $userId, $source === 'cron' ? $cronBatchLimit : 0);
        }

        if ($source === 'cron') {
            if (($settings['monthly_vat_check_enabled'] ?? '0') !== '1') {
                return ['ok'=>true,'skipped'=>true,'reason'=>'disabled','message'=>'Monatliche UID-/VAT-Prüfung ist deaktiviert.'];
            }
            $day = max(1, min(28, (int)($settings['monthly_vat_check_day'] ?? 1)));
            if ((int)date('j') < $day) {
                return ['ok'=>true,'skipped'=>true,'reason'=>'not_due','message'=>'Der konfigurierte Prüfungstag ist noch nicht erreicht.','day'=>$day];
            }
        }

        if (!$force) {
            $existing = $pdo->prepare("SELECT id,status FROM monthly_vat_check_runs WHERE run_month=:month AND status IN ('completed','completed_with_warnings','cancelled') ORDER BY id DESC LIMIT 1");
            $existing->execute([':month'=>$runMonth]);
            if ($row = $existing->fetch(PDO::FETCH_ASSOC)) {
                return ['ok'=>true,'skipped'=>true,'reason'=>$row['status']==='cancelled'?'cancelled':'already_completed','run_id'=>(int)$row['id'],'message'=>'Die UID-/VAT-Prüfung für '.$runMonth.' ist bereits beendet.'];
            }
        }

        $runId = self::createRun($pdo, $runMonth, $source, $userId);
        if ($source === 'cron') {
            return ['run_id'=>$runId,'message'=>'UID-/VAT-Prüfung wurde angelegt und im Hintergrund gestartet.'] + self::processRunningRuns($pdo, 1, 1, 45, $userId, self::cronBatchLimit($settings));
        }
        do {
            $result = self::processBatch($pdo, $runId, 1, $userId);
        } while (empty($result['done']));
        return $result;
    }

    public static function runData(PDO $pdo, int $runId): ?array
    {
        if (!self::isReady($pdo) || $runId <= 0) { return null; }
        $stmt = $pdo->prepare('SELECT * FROM monthly_vat_check_runs WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$runId]);
        $run = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        return $run ? self::refreshCountersAndFinalize($pdo, $run) : null;
    }

    public static function rows(PDO $pdo, int $runId, int $limit = 5000): array
    {
        if (!self::isReady($pdo) || $runId <= 0) { return []; }
        $limit = max(1, min(20000, $limit));
        $stmt = $pdo->prepare('SELECT * FROM monthly_vat_check_rows WHERE run_id=:run_id ORDER BY
            FIELD(check_status,"invalid","format_invalid","unavailable","hmrc_unavailable","not_supported","hmrc_not_configured","valid"),
            FIELD(comparison_status,"critical","warning","limited","ok"), customer_name, id LIMIT '.$limit);
        $stmt->execute([':run_id'=>$runId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function csvForRun(PDO $pdo, int $runId): string
    {
        return self::reportCsv(self::rows($pdo, $runId, 20000));
    }

    public static function correctionSchemaReady(PDO $pdo): bool
    {
        if (!self::tableExists($pdo, 'monthly_vat_check_rows') || !self::tableExists($pdo, 'customer_addresses')) {
            return false;
        }
        $columns = self::tableColumns($pdo, 'monthly_vat_check_rows');
        foreach (['address_correction_status','address_correction_type','address_correction_address_id','address_corrected_at','address_corrected_by','address_correction_snapshot','address_correction_error'] as $column) {
            if (!isset($columns[$column])) { return false; }
        }
        return true;
    }

    public static function rowsPage(PDO $pdo, int $runId, string $filter = 'all', int $page = 1, int $perPage = 40): array
    {
        self::assertReady($pdo);
        $page = max(1, $page);
        $perPage = max(10, min(100, $perPage));
        $filter = in_array($filter, ['all','correction','corrected','deviations','invalid','technical','ok'], true) ? $filter : 'all';
        $where = ['run_id=:run_id'];
        $params = [':run_id'=>$runId];
        $correctionReady = self::correctionSchemaReady($pdo);

        if ($filter === 'correction') {
            if (!$correctionReady) { return ['rows'=>[],'total'=>0,'page'=>$page,'pages'=>0,'per_page'=>$perPage,'filter'=>$filter]; }
            $where[] = "check_status='valid' AND is_valid=1 AND COALESCE(uid_checked,uid_input) NOT LIKE 'GB%' AND address_match_status IN ('warning','critical') AND COALESCE(TRIM(vies_address),'')<>'' AND COALESCE(address_correction_status,'')<>'completed'";
        } elseif ($filter === 'corrected') {
            if (!$correctionReady) { return ['rows'=>[],'total'=>0,'page'=>$page,'pages'=>0,'per_page'=>$perPage,'filter'=>$filter]; }
            $where[] = "address_correction_status='completed'";
        } elseif ($filter === 'deviations') {
            $where[] = "check_status='valid' AND (comparison_status IN ('warning','critical','limited') OR name_match_status IN ('warning','critical') OR address_match_status IN ('warning','critical'))";
        } elseif ($filter === 'invalid') {
            $where[] = "check_status IN ('invalid','format_invalid')";
        } elseif ($filter === 'technical') {
            $where[] = "check_status IN ('unavailable','hmrc_unavailable','not_supported','hmrc_not_configured')";
        } elseif ($filter === 'ok') {
            $where[] = "check_status='valid' AND comparison_status='ok'";
        }

        $whereSql = implode(' AND ', $where);
        $count = $pdo->prepare('SELECT COUNT(*) FROM monthly_vat_check_rows WHERE '.$whereSql);
        $count->execute($params);
        $total = (int)($count->fetchColumn() ?: 0);
        $pages = $total > 0 ? (int)ceil($total / $perPage) : 0;
        if ($pages > 0 && $page > $pages) { $page = $pages; }
        $offset = ($page - 1) * $perPage;
        $orderCorrection = $correctionReady ? 'CASE WHEN address_correction_status="completed" THEN 1 ELSE 0 END,' : '';
        $stmt = $pdo->prepare('SELECT * FROM monthly_vat_check_rows WHERE '.$whereSql.' ORDER BY '.$orderCorrection.'
            FIELD(check_status,"invalid","format_invalid","unavailable","hmrc_unavailable","not_supported","hmrc_not_configured","valid"),
            FIELD(comparison_status,"critical","warning","limited","ok"), customer_name, id LIMIT '.$perPage.' OFFSET '.$offset);
        $stmt->execute($params);
        return [
            'rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
            'total'=>$total,
            'page'=>$page,
            'pages'=>$pages,
            'per_page'=>$perPage,
            'filter'=>$filter,
        ];
    }

    public static function rowData(PDO $pdo, int $rowId): ?array
    {
        if (!self::isReady($pdo) || $rowId <= 0) { return null; }
        $stmt = $pdo->prepare('SELECT * FROM monthly_vat_check_rows WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$rowId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function parsedViesAddress(array $row): array
    {
        $rawAddress = trim((string)($row['vies_address'] ?? ''));
        if ($rawAddress === '') {
            return ['ok'=>false,'message'=>'Der Registerdienst hat keine Adresse bereitgestellt.','street'=>'','zip'=>'','city'=>'','country_code'=>''];
        }

        $raw = json_decode((string)($row['raw_json'] ?? ''), true);
        $country = strtoupper((string)($raw['result']['country_code'] ?? $raw['result']['normalized']['country_code'] ?? ''));
        if ($country === '') {
            $uid = strtoupper(trim((string)($row['uid_checked'] ?? $row['uid_input'] ?? '')));
            $country = preg_match('/^[A-Z]{2}/', $uid, $m) ? $m[0] : '';
        }
        if ($country === 'EL') { $country = 'GR'; }

        $address = preg_replace('/\r\n?|<br\s*\/?\s*>/iu', "\n", $rawAddress) ?: $rawAddress;
        $lines = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), preg_split('/\n+/', $address) ?: []), static fn(string $v): bool => $v !== ''));
        if (!$lines) { return ['ok'=>false,'message'=>'Registeradresse ist leer.','street'=>'','zip'=>'','city'=>'','country_code'=>$country]; }

        $countryTokens = array_filter([$country, $country === 'GR' ? 'EL' : '']);
        while ($lines) {
            $last = strtoupper(trim((string)end($lines)));
            if (in_array($last, $countryTokens, true)) { array_pop($lines); continue; }
            break;
        }

        // VIES liefert Postzeilen je nach Land sowohl als "8960 Öblarn" als auch
        // mit vorangestelltem Länderpräfix, z. B. "AT-8960 Öblarn". Das Präfix
        // gehört nicht zur PLZ und muss vor der länderspezifischen Erkennung
        // optional akzeptiert werden.
        $postalCores = [
            'AT'=>'\d{4}','BE'=>'\d{4}','BG'=>'\d{4}','CY'=>'\d{4}','CZ'=>'\d{3}\s?\d{2}','DE'=>'\d{5}',
            'DK'=>'\d{4}','EE'=>'\d{5}','GR'=>'\d{3}\s?\d{2}','ES'=>'\d{5}','FI'=>'\d{5}','FR'=>'\d{5}',
            'HR'=>'\d{5}','HU'=>'\d{4}','IT'=>'\d{5}','LT'=>'\d{5}','LU'=>'\d{4}','LV'=>'\d{4}',
            'MT'=>'[A-Z]{3}\s?\d{4}','NL'=>'\d{4}\s?[A-Z]{2}','PL'=>'\d{2}-\d{3}','PT'=>'\d{4}-\d{3}',
            'RO'=>'\d{6}','SE'=>'\d{3}\s?\d{2}','SI'=>'\d{4}','SK'=>'\d{3}\s?\d{2}',
            'XI'=>'BT\d{1,2}\s?\d[A-Z]{2}','GB'=>'[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}','IE'=>'[A-Z0-9]{3}\s?[A-Z0-9]{4}',
        ];
        $prefixTokens = array_values(array_unique(array_filter([
            $country,
            $country === 'GR' ? 'EL' : '',
        ], static fn(string $v): bool => $v !== '')));
        $prefixPattern = '';
        if ($prefixTokens) {
            $escapedPrefixes = array_map(static fn(string $v): string => preg_quote($v, '/'), $prefixTokens);
            $prefixPattern = '(?:(?:'.implode('|', $escapedPrefixes).')\s*[-–—]?\s*)?';
        }
        $postalCore = $postalCores[$country] ?? '[A-Z0-9][A-Z0-9 -]{2,9}';
        $pattern = '/(?:^|\s)'.$prefixPattern.'('.$postalCore.')\s+(.+)$/iu';
        $zip = '';
        $city = '';
        $postalIndex = null;
        $inlineStreet = '';
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (preg_match($pattern, $lines[$i], $m, PREG_OFFSET_CAPTURE)) {
                $zip = strtoupper(trim((string)($m[1][0] ?? '')));
                $city = trim((string)($m[2][0] ?? ''));
                $postalIndex = $i;
                $matchOffset = (int)($m[0][1] ?? 0);
                if ($matchOffset > 0) { $inlineStreet = trim(substr($lines[$i], 0, $matchOffset)); }
                break;
            }
        }
        if ($postalIndex === null || $zip === '' || $city === '') {
            return ['ok'=>false,'message'=>'Die Registeradresse kann nicht eindeutig in Straße, PLZ und Ort zerlegt werden.','street'=>'','zip'=>'','city'=>'','country_code'=>$country];
        }
        $streetLines = array_slice($lines, 0, $postalIndex);
        if ($inlineStreet !== '') { $streetLines[] = $inlineStreet; }
        $street = trim(implode(', ', $streetLines));
        if ($street === '') {
            return ['ok'=>false,'message'=>'In der Registeradresse konnte keine Straße erkannt werden.','street'=>'','zip'=>$zip,'city'=>$city,'country_code'=>$country];
        }
        return ['ok'=>true,'message'=>'','street'=>$street,'zip'=>$zip,'city'=>$city,'country_code'=>$country];
    }

    public static function correctAddress(PDO $pdo, int $rowId, string $targetType, int $userId): array
    {
        self::assertReady($pdo);
        if (!self::correctionSchemaReady($pdo)) {
            throw new RuntimeException('Migration 175_monthly_vat_address_corrections.sql muss zuerst ausgeführt werden.');
        }
        if ($rowId <= 0) { throw new RuntimeException('Prüfdatensatz fehlt.'); }
        if ($userId <= 0) { throw new RuntimeException('Benutzer konnte nicht ermittelt werden.'); }
        $targetType = strtolower(trim($targetType));
        $targetLabels = ['main'=>'Hauptadresse', 'project'=>'Projektadresse', 'branch'=>'Niederlassungsadresse'];
        if (!isset($targetLabels[$targetType])) {
            throw new RuntimeException('Bitte Hauptadresse, Projektadresse oder Niederlassungsadresse als Korrekturziel auswählen.');
        }

        $started = !$pdo->inTransaction();
        if ($started) { $pdo->beginTransaction(); }
        try {
            $stmt = $pdo->prepare('SELECT * FROM monthly_vat_check_rows WHERE id=:id FOR UPDATE');
            $stmt->execute([':id'=>$rowId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$row) { throw new RuntimeException('Prüfdatensatz wurde nicht gefunden.'); }
            if ((string)($row['address_correction_status'] ?? '') === 'completed') {
                if ($started) { $pdo->commit(); }
                return ['ok'=>true,'already_corrected'=>true,'row'=>$row,'message'=>'Diese Adresse wurde bereits korrigiert.'];
            }
            if ((string)($row['check_status'] ?? '') !== 'valid' || empty($row['is_valid'])) {
                throw new RuntimeException('Die Adresse kann nur bei einer gültigen UID übernommen werden.');
            }
            if (!in_array((string)($row['address_match_status'] ?? ''), ['warning','critical'], true)) {
                throw new RuntimeException('Für diese Adresse liegt keine relevante VIES-Abweichung vor.');
            }

            $parsed = self::parsedViesAddress($row);
            if (empty($parsed['ok'])) { throw new RuntimeException((string)($parsed['message'] ?? 'Registeradresse konnte nicht verarbeitet werden.')); }

            $customerId = (int)($row['customer_id'] ?? 0);
            $customerStmt = $pdo->prepare('SELECT * FROM customers WHERE id=:id FOR UPDATE');
            $customerStmt->execute([':id'=>$customerId]);
            $customer = $customerStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$customer) { throw new RuntimeException('Das zugehörige Unternehmen wurde nicht gefunden.'); }

            $old = [
                'name'=>(string)($customer['name'] ?? ''),
                'street'=>trim((string)($customer['street'] ?? '')),
                'zip'=>trim((string)($customer['zip'] ?? '')),
                'city'=>trim((string)($customer['city'] ?? '')),
                'country_code'=>strtoupper(trim((string)($customer['country_code'] ?? ''))),
            ];
            $new = [
                'street'=>trim((string)$parsed['street']),
                'zip'=>trim((string)$parsed['zip']),
                'city'=>trim((string)$parsed['city']),
                'country_code'=>strtoupper(trim((string)$parsed['country_code'])),
            ];
            if ($new['country_code'] === '') { $new['country_code'] = $old['country_code']; }
            if ($new['country_code'] === 'EL') { $new['country_code'] = 'GR'; }

            $normalizeAddress = static function(array $address): string {
                $value = implode('|', [
                    (string)($address['street'] ?? ''), (string)($address['zip'] ?? ''),
                    (string)($address['city'] ?? ''), (string)($address['country_code'] ?? ''),
                ]);
                if (is_callable([\App\Services\VatComparisonService::class, 'compareNormalize'])) {
                    return (string)\App\Services\VatComparisonService::compareNormalize($value);
                }
                return mb_strtoupper((string)(preg_replace('/[^\pL\pN]+/u', '', $value) ?? ''), 'UTF-8');
            };
            $sameAddress = $normalizeAddress($old) !== '' && $normalizeAddress($old) === $normalizeAddress($new);
            $hasOldAddress = $old['street'] !== '' || $old['zip'] !== '' || $old['city'] !== '';
            $effectiveType = ($sameAddress || !$hasOldAddress) ? 'none' : $targetType;

            $addressId = null;
            if (in_array($effectiveType, ['project','branch'], true)) {
                $addressColumns = self::tableColumns($pdo, 'customer_addresses');
                $typeLabel = $targetLabels[$targetType];
                $baseName = $old['name'] !== '' ? $old['name'] : 'Unternehmen';
                $addressName = mb_substr($targetType === 'project'
                    ? $baseName.' - bisherige Hauptadresse'
                    : $baseName.' - Niederlassung', 0, 255);
                $label = mb_substr($typeLabel.' · bisherige Hauptadresse · Prüfdatensatz #'.$rowId, 0, 150);
                $note = 'Automatisch aus UID-Prüfbericht #'.(int)$row['run_id'].' angelegt. Sicherung der bisherigen Hauptadresse als '.$typeLabel.' vor Übernahme der Registeradresse. Prüfergebnis #'.$rowId.'.';
                $data = [
                    'customer_id'=>$customerId,'address_type'=>$targetType,'label'=>$label,'name'=>$addressName,
                    'street'=>$old['street'],'zip'=>$old['zip'],'city'=>$old['city'],'country_code'=>$old['country_code'],
                    'is_default'=>0,'note'=>$note,'created_by'=>$userId,'updated_by'=>$userId,
                ];
                $columns=[]; $values=[]; $params=[];
                foreach ($data as $column=>$value) {
                    if (!isset($addressColumns[$column])) { continue; }
                    $columns[]='`'.$column.'`'; $values[]=':'.$column; $params[':'.$column]=$value;
                }
                foreach (['created_at','updated_at'] as $column) {
                    if (isset($addressColumns[$column])) { $columns[]='`'.$column.'`'; $values[]='NOW()'; }
                }
                if (!$columns) { throw new RuntimeException($typeLabel.' konnte technisch nicht vorbereitet werden.'); }
                $pdo->prepare('INSERT INTO customer_addresses ('.implode(',',$columns).') VALUES ('.implode(',',$values).')')->execute($params);
                // lastInsertId() ist wegen der zentralen Auditierung nicht verlässlich. Der eindeutige Labelwert löst die echte ID auf.
                $find = $pdo->prepare('SELECT id FROM customer_addresses WHERE customer_id=:customer_id AND label=:label ORDER BY id DESC LIMIT 1');
                $find->execute([':customer_id'=>$customerId,':label'=>$label]);
                $addressId = (int)($find->fetchColumn() ?: 0);
                if ($addressId <= 0) { throw new RuntimeException($typeLabel.' konnte nach dem Speichern nicht ermittelt werden.'); }
            }

            $customerColumns = self::tableColumns($pdo, 'customers');
            $sets=[]; $params=[':id'=>$customerId];
            foreach (['street','zip','city','country_code'] as $column) {
                if (!isset($customerColumns[$column])) { continue; }
                $sets[]='`'.$column.'`=:'.$column; $params[':'.$column]=$new[$column];
            }
            if (isset($customerColumns['updated_by'])) { $sets[]='updated_by=:updated_by'; $params[':updated_by']=$userId; }
            if (isset($customerColumns['updated_at'])) { $sets[]='updated_at=NOW()'; }
            if (!$sets) { throw new RuntimeException('Hauptadresse kann in der aktuellen Kundentabelle nicht aktualisiert werden.'); }
            $pdo->prepare('UPDATE customers SET '.implode(',',$sets).' WHERE id=:id')->execute($params);

            $snapshot = json_encode([
                'old_main_address'=>$old,'new_main_address'=>$new,'vies_address_raw'=>(string)$row['vies_address'],
                'target_type'=>$effectiveType,'saved_address_id'=>$addressId,'already_matching'=>$sameAddress,'old_address_available'=>$hasOldAddress,
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            $update = $pdo->prepare('UPDATE monthly_vat_check_rows SET address_correction_status="completed",
                address_correction_type=:correction_type,address_correction_address_id=:address_id,address_corrected_at=NOW(),address_corrected_by=:user_id,
                address_correction_snapshot=:snapshot,address_correction_error=NULL WHERE id=:id');
            $update->execute([
                ':correction_type'=>$effectiveType,
                ':address_id'=>$addressId ?: null,
                ':user_id'=>$userId,
                ':snapshot'=>$snapshot,
                ':id'=>$rowId,
            ]);

            if ($started) { $pdo->commit(); }
            if ($sameAddress) {
                $message = 'Die aktuelle Hauptadresse entspricht bereits der Registeradresse. Der Prüfdatensatz wurde als erledigt markiert.';
            } elseif (!$hasOldAddress) {
                $message = 'Registeradresse wurde als neue Hauptadresse übernommen. Eine bisherige Hauptadresse war nicht vorhanden und musste daher nicht gesichert werden.';
            } elseif ($targetType === 'main') {
                $message = 'Die Hauptadresse wurde direkt durch die Registeradresse ersetzt. Es wurde keine zusätzliche Projekt- oder Niederlassungsadresse angelegt.';
            } else {
                $message = 'Registeradresse wurde als neue Hauptadresse übernommen. Die bisherige Hauptadresse wurde als '.$targetLabels[$targetType].' gesichert.';
            }
            return [
                'ok'=>true,'row_id'=>$rowId,'run_id'=>(int)$row['run_id'],'customer_id'=>$customerId,
                'address_id'=>$addressId,'correction_type'=>$effectiveType,'old_address'=>$old,'new_address'=>$new,
                'message'=>$message,
            ];
        } catch (Throwable $e) {
            if ($started && $pdo->inTransaction()) { $pdo->rollBack(); }
            try {
                $error = $pdo->prepare('UPDATE monthly_vat_check_rows SET address_correction_status="failed",address_correction_error=:error WHERE id=:id');
                $error->execute([':error'=>mb_substr($e->getMessage(),0,1000),':id'=>$rowId]);
            } catch (Throwable) {}
            throw $e;
        }
    }

    public static function resendReport(PDO $pdo, int $runId): array
    {
        return self::sendReport($pdo, $runId, self::reportSettings($pdo), true);
    }

    private static function assertReady(PDO $pdo): void
    {
        if (!self::isReady($pdo)) {
            throw new RuntimeException('Migration 173_monthly_vat_check_reports.sql muss zuerst ausgeführt werden.');
        }
    }

    private static function createRun(PDO $pdo, string $runMonth, string $source, int $userId, ?array $plan = null): int
    {
        $countries = $plan['effective_countries'] ?? null;
        $total = MonthlyVatCountryPolicyService::candidateCount($pdo, null, $countries);
        $scoped = MonthlyVatScopeService::ready($pdo);
        $stmt = $pdo->prepare('INSERT INTO monthly_vat_check_runs
            (run_month,trigger_source,status,total_customers,started_at,created_by,created_at,updated_at'.($scoped ? ',plan_key,plan_name,countries_json,report_user_ids_json,report_extra_emails' : '').')
            VALUES (:month,:source,"running",:total,NOW(),:created_by,NOW(),NOW()'.($scoped ? ',:plan_key,:plan_name,:countries,:recipients,:extra_emails' : '').')');
        $stmt->execute([
            ':month'=>$runMonth, ':source'=>substr($source,0,20), ':total'=>$total, ':created_by'=>$userId > 0 ? $userId : null,
        ] + ($scoped ? [
            ':plan_key'=>$plan['key'] ?? null, ':plan_name'=>$plan['name'] ?? null,
            ':countries'=>$countries !== null ? json_encode($countries, JSON_THROW_ON_ERROR) : null,
            ':recipients'=>$plan !== null ? json_encode($plan['report_user_ids'], JSON_THROW_ON_ERROR) : null,
            ':extra_emails'=>$plan['extra_emails'] ?? null,
        ] : []));
        return (int)$pdo->lastInsertId();
    }

    private static function currentVatCandidateCount(PDO $pdo, ?int $runId = null): int
    {
        return MonthlyVatCountryPolicyService::candidateCount($pdo, $runId);
    }

    private static function nextPendingCustomer(PDO $pdo, int $runId): ?array
    {
        $sql = "SELECT c.id,c.main_customer_number,c.name,c.legal_name,c.status,c.uid_number,c.street,c.zip,c.city,c.country_code
            FROM customers c
            LEFT JOIN monthly_vat_check_rows r ON r.run_id=:run_id AND r.customer_id=c.id
            WHERE c.uid_number IS NOT NULL AND TRIM(c.uid_number)<>'' AND r.id IS NULL
              AND ".MonthlyVatCustomerPolicyService::customerCondition($pdo)."
            ORDER BY c.id";
        return MonthlyVatCountryPolicyService::firstAllowed($pdo, $sql, [':run_id'=>$runId], MonthlyVatScopeService::forRun($pdo, $runId));
    }

    private static function nextTechnicalRetryCustomer(PDO $pdo, int $runId): ?array
    {
        $sql = "SELECT r.id AS vat_row_id,c.id,c.main_customer_number,c.name,c.legal_name,c.status,c.uid_number,c.street,c.zip,c.city,c.country_code,
                r.check_status AS previous_check_status,r.message AS previous_message
            FROM monthly_vat_check_rows r
            JOIN (
                SELECT customer_id, MAX(id) AS id
                FROM monthly_vat_check_rows
                WHERE run_id=:run_id_latest
                GROUP BY customer_id
            ) latest ON latest.id=r.id
            JOIN customers c ON c.id=r.customer_id
            WHERE r.run_id=:run_id
              AND r.check_status IN ('unavailable','hmrc_unavailable')
              AND ".MonthlyVatCustomerPolicyService::customerCondition($pdo)."
              AND COALESCE(r.raw_json,'') NOT LIKE '%\"technical_retry\":true%'
            ORDER BY r.id";
        return MonthlyVatCountryPolicyService::firstAllowed($pdo, $sql, [':run_id_latest'=>$runId, ':run_id'=>$runId], MonthlyVatScopeService::forRun($pdo, $runId));
    }

    private static function checkCustomer(PDO $pdo, array $customer, string $uid): array
    {
        if (!is_callable([\App\Services\VatRegistryService::class, 'check']) || !is_callable([\App\Services\VatComparisonService::class, 'compareCustomerWithVies'])) {
            throw new RuntimeException('UID-/VAT-Prüffunktionen sind im aktuellen Ausführungskontext nicht verfügbar.');
        }

        $normalized = is_callable([\App\Services\VatNumberService::class, 'normalize'])
            ? \App\Services\VatNumberService::normalize($uid, (string)($customer['country_code'] ?? ''))
            : [];
        $countryCode = strtoupper((string)($normalized['country_code'] ?? ''));

        if ($countryCode !== '' && $countryCode !== 'GB' && !in_array($countryCode, self::VIES_COUNTRIES, true)) {
            return [
                'result'=>[
                    'ok'=>false,
                    'valid'=>false,
                    'uid'=>(string)($normalized['display'] ?? $uid),
                    'normalized'=>$normalized,
                    'registry_provider'=>'none',
                    'registry_label'=>'Kein Registerdienst',
                    'message'=>'Für das Länderkennzeichen '.$countryCode.' ist kein automatischer UID-/VAT-Prüfdienst konfiguriert.',
                ],
                'comparison'=>[],
                'status'=>'not_supported',
            ];
        }

        $result = \App\Services\VatRegistryService::check($pdo, $uid, (string)($customer['country_code'] ?? ''));
        $comparison = \App\Services\VatComparisonService::compareCustomerWithVies($customer, $result);
        $provider = strtolower((string)($result['registry_provider'] ?? 'vies'));
        $errorType = strtolower((string)($result['error_type'] ?? ''));
        if (!empty($result['ok'])) {
            $status = !empty($result['valid']) ? 'valid' : 'invalid';
        } elseif ($errorType === 'not_configured' && $provider === 'hmrc') {
            $status = 'hmrc_not_configured';
        } elseif ($provider === 'hmrc' && $errorType !== 'format') {
            $status = 'hmrc_unavailable';
        } else {
            $status = ($errorType === 'format' || self::looksLikeFormatError((string)($result['message'] ?? ''))) ? 'format_invalid' : 'unavailable';
        }

        return ['result'=>$result,'comparison'=>$comparison,'status'=>$status];
    }

    private static function hasConsecutiveTechnicalFailures(PDO $pdo, int $runId, int $threshold): bool
    {
        $threshold = max(2, min(20, $threshold));
        $stmt = $pdo->prepare('SELECT check_status FROM monthly_vat_check_rows WHERE run_id=:run_id ORDER BY id DESC LIMIT '.$threshold);
        $stmt->execute([':run_id'=>$runId]);
        $statuses = array_map(static fn(array $row): string => (string)($row['check_status'] ?? ''), $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        return count($statuses) === $threshold && count(array_filter($statuses, static fn(string $status): bool => $status === 'unavailable')) === $threshold;
    }

    private static function countsForRun(PDO $pdo, int $runId): array
    {
        $stmt = $pdo->prepare("SELECT
            COUNT(*) AS checked,
            COALESCE(SUM(check_status='valid'),0) AS valid_count,
            COALESCE(SUM(check_status IN ('invalid','format_invalid')),0) AS invalid_count,
            COALESCE(SUM(check_status IN ('unavailable','hmrc_unavailable')),0) AS unavailable_count,
            COALESCE(SUM(check_status IN ('not_supported','hmrc_not_configured')),0) AS not_supported_count,
            COALESCE(SUM(comparison_status='warning'),0) AS warning_count,
            COALESCE(SUM(comparison_status='critical'),0) AS critical_count,
            COALESCE(SUM(comparison_status='limited'),0) AS limited_count
            FROM monthly_vat_check_rows r
            JOIN (
                SELECT customer_id, MAX(id) AS id
                FROM monthly_vat_check_rows
                WHERE run_id=:run_id
                GROUP BY customer_id
            ) latest ON latest.id=r.id
            WHERE r.run_id=:run_id_outer");
        $stmt->execute([':run_id'=>$runId, ':run_id_outer'=>$runId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'checked'=>(int)($row['checked'] ?? 0),
            'valid'=>(int)($row['valid_count'] ?? 0),
            'invalid'=>(int)($row['invalid_count'] ?? 0),
            'unavailable'=>(int)($row['unavailable_count'] ?? 0),
            'not_supported'=>(int)($row['not_supported_count'] ?? 0),
            'warning'=>(int)($row['warning_count'] ?? 0),
            'critical'=>(int)($row['critical_count'] ?? 0),
            'limited'=>(int)($row['limited_count'] ?? 0),
            'errors'=>0,
        ];
    }

    private static function refreshCountersAndFinalize(PDO $pdo, array $run): array
    {
        $runId = (int)($run['id'] ?? 0);
        if ($runId <= 0) { return $run; }
        $counts = self::countsForRun($pdo, $runId);
        $status = (string)($run['status'] ?? '');
        $total = max(max(0, (int)($run['total_customers'] ?? 0)), (int)$counts['checked']);
        if ($status === 'running') {
            $total = (int)$counts['checked'] + self::currentVatCandidateCount($pdo, $runId);
        }
        $newStatus = $status;
        $finish = false;
        if ($status === 'running' && $total > 0 && (int)$counts['checked'] >= $total) {
            $hasNext = self::nextPendingCustomer($pdo, $runId) || self::nextTechnicalRetryCustomer($pdo, $runId);
            if (!$hasNext) {
                $newStatus = self::finalStatusForCounts($counts);
                $finish = true;
            }
        }

        self::updateRunCounters($pdo, $runId, $counts, $newStatus !== $status ? $newStatus : null, $finish, $total);
        $run['total_customers'] = $total;
        foreach ([
            'checked_customers'=>'checked',
            'valid_count'=>'valid',
            'invalid_count'=>'invalid',
            'unavailable_count'=>'unavailable',
            'not_supported_count'=>'not_supported',
            'warning_count'=>'warning',
            'critical_count'=>'critical',
            'limited_count'=>'limited',
            'error_count'=>'errors',
        ] as $column => $key) {
            $run[$column] = (int)($counts[$key] ?? 0);
        }
        if ($newStatus !== $status) {
            $run['status'] = $newStatus;
            $run['finished_at'] = $run['finished_at'] ?: date('Y-m-d H:i:s');
        }
        if ($status === 'running' && MonthlyVatCancellationService::isCancelled($pdo, $runId)) {
            $current = $pdo->prepare('SELECT * FROM monthly_vat_check_runs WHERE id=?');
            $current->execute([$runId]);
            return $current->fetch(PDO::FETCH_ASSOC) ?: $run;
        }
        return $run;
    }

    private static function finalStatusForCounts(array $counts): string
    {
        $hasWarnings = (int)($counts['invalid'] ?? 0) > 0
            || (int)($counts['unavailable'] ?? 0) > 0
            || (int)($counts['not_supported'] ?? 0) > 0
            || (int)($counts['warning'] ?? 0) > 0
            || (int)($counts['critical'] ?? 0) > 0
            || (int)($counts['limited'] ?? 0) > 0
            || (int)($counts['errors'] ?? 0) > 0;
        return $hasWarnings ? 'completed_with_warnings' : 'completed';
    }

    private static function updateRunCounters(PDO $pdo, int $runId, array $counts, ?string $status = null, bool $finish = false, ?int $total = null): void
    {
        $statusSql = $status !== null ? ',status=:status' : '';
        $finishSql = $finish ? ',finished_at=COALESCE(finished_at,NOW())' : '';
        $totalSql = $total !== null ? ',total_customers=:total' : '';
        $stmt = $pdo->prepare('UPDATE monthly_vat_check_runs SET checked_customers=:checked,valid_count=:valid,
            invalid_count=:invalid,unavailable_count=:unavailable,not_supported_count=:not_supported,
            warning_count=:warning,critical_count=:critical,limited_count=:limited,error_count=:errors,
            updated_at=NOW()'.$totalSql.$statusSql.$finishSql.' WHERE id=:id'.($status !== null ? ' AND status="running"' : ''));
        $params = [
            ':checked'=>(int)$counts['checked'],
            ':valid'=>(int)$counts['valid'],
            ':invalid'=>(int)$counts['invalid'],
            ':unavailable'=>(int)$counts['unavailable'],
            ':not_supported'=>(int)$counts['not_supported'],
            ':warning'=>(int)$counts['warning'],
            ':critical'=>(int)$counts['critical'],
            ':limited'=>(int)$counts['limited'],
            ':errors'=>(int)$counts['errors'],
            ':id'=>$runId,
        ];
        if ($total !== null) { $params[':total'] = max(0, $total); }
        if ($status !== null) { $params[':status'] = $status; }
        $stmt->execute($params);
    }

    private static function updateRunningCounts(PDO $pdo, int $runId, array $counts): void
    {
        $total = (int)($counts['checked'] ?? 0) + self::currentVatCandidateCount($pdo, $runId);
        $stmt = $pdo->prepare('UPDATE monthly_vat_check_runs SET checked_customers=:checked,valid_count=:valid,
            invalid_count=:invalid,unavailable_count=:unavailable,not_supported_count=:not_supported,
            warning_count=:warning,critical_count=:critical,limited_count=:limited,error_count=:errors,
            total_customers=:total,error_message=NULL,updated_at=NOW() WHERE id=:id AND status="running"');
        $stmt->execute([
            ':checked'=>(int)$counts['checked'],
            ':valid'=>(int)$counts['valid'],
            ':invalid'=>(int)$counts['invalid'],
            ':unavailable'=>(int)$counts['unavailable'],
            ':not_supported'=>(int)$counts['not_supported'],
            ':warning'=>(int)$counts['warning'],
            ':critical'=>(int)$counts['critical'],
            ':limited'=>(int)$counts['limited'],
            ':errors'=>(int)$counts['errors'],
            ':total'=>$total,
            ':id'=>$runId,
        ]);
    }

    private static function insertRow(PDO $pdo, int $runId, array $customer, string $uid, array $result, array $comparison, string $status): void
    {
        $normalized = $result['normalized'] ?? [];
        $uidChecked = (string)($result['uid'] ?? ($normalized['display'] ?? ''));
        $stmt = $pdo->prepare('INSERT INTO monthly_vat_check_rows
            (run_id,customer_id,customer_number,customer_name,customer_status,uid_input,uid_checked,check_status,is_valid,check_ok,
             comparison_status,name_match_score,address_match_score,name_match_status,address_match_status,system_name,system_address,
             vies_name,vies_address,message,checked_at,raw_json,created_at)
            VALUES
            (:run_id,:customer_id,:customer_number,:customer_name,:customer_status,:uid_input,:uid_checked,:check_status,:is_valid,:check_ok,
             :comparison_status,:name_match_score,:address_match_score,:name_match_status,:address_match_status,:system_name,:system_address,
             :vies_name,:vies_address,:message,NOW(),:raw_json,NOW())');
        $stmt->execute([
            ':run_id'=>$runId,
            ':customer_id'=>(int)$customer['id'],
            ':customer_number'=>(string)($customer['main_customer_number'] ?? '') ?: null,
            ':customer_name'=>(string)($customer['name'] ?? ('Kunde #'.(int)$customer['id'])),
            ':customer_status'=>(string)($customer['status'] ?? '') ?: null,
            ':uid_input'=>$uid,
            ':uid_checked'=>$uidChecked !== '' ? $uidChecked : null,
            ':check_status'=>$status,
            ':is_valid'=>!empty($result['valid']) ? 1 : 0,
            ':check_ok'=>!empty($result['ok']) ? 1 : 0,
            ':comparison_status'=>(string)($comparison['comparison_status'] ?? '') ?: null,
            ':name_match_score'=>array_key_exists('name_match_score',$comparison) ? (int)$comparison['name_match_score'] : null,
            ':address_match_score'=>array_key_exists('address_match_score',$comparison) ? (int)$comparison['address_match_score'] : null,
            ':name_match_status'=>(string)($comparison['name_match_status'] ?? '') ?: null,
            ':address_match_status'=>(string)($comparison['address_match_status'] ?? '') ?: null,
            ':system_name'=>(string)($comparison['system_name'] ?? '') ?: null,
            ':system_address'=>(string)($comparison['system_address'] ?? '') ?: null,
            ':vies_name'=>(string)($result['name'] ?? '') ?: null,
            ':vies_address'=>(string)($result['address'] ?? '') ?: null,
            ':message'=>mb_substr((string)($result['message'] ?? ''),0,500),
            ':raw_json'=>json_encode(['result'=>$result,'comparison'=>$comparison], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        ]);
    }

    private static function updateRowAfterTechnicalRetry(PDO $pdo, int $rowId, array $customer, string $uid, array $result, array $comparison, string $status): void
    {
        $normalized = $result['normalized'] ?? [];
        $uidChecked = (string)($result['uid'] ?? ($normalized['display'] ?? ''));
        $previousStatus = (string)($customer['previous_check_status'] ?? '');
        $previousMessage = (string)($customer['previous_message'] ?? '');
        $stmt = $pdo->prepare('UPDATE monthly_vat_check_rows SET
            uid_input=:uid_input,uid_checked=:uid_checked,check_status=:check_status,is_valid=:is_valid,check_ok=:check_ok,
            comparison_status=:comparison_status,name_match_score=:name_match_score,address_match_score=:address_match_score,
            name_match_status=:name_match_status,address_match_status=:address_match_status,system_name=:system_name,system_address=:system_address,
            vies_name=:vies_name,vies_address=:vies_address,message=:message,checked_at=NOW(),raw_json=:raw_json
            WHERE id=:id');
        $stmt->execute([
            ':uid_input'=>$uid,
            ':uid_checked'=>$uidChecked !== '' ? $uidChecked : null,
            ':check_status'=>$status,
            ':is_valid'=>!empty($result['valid']) ? 1 : 0,
            ':check_ok'=>!empty($result['ok']) ? 1 : 0,
            ':comparison_status'=>(string)($comparison['comparison_status'] ?? '') ?: null,
            ':name_match_score'=>array_key_exists('name_match_score',$comparison) ? (int)$comparison['name_match_score'] : null,
            ':address_match_score'=>array_key_exists('address_match_score',$comparison) ? (int)$comparison['address_match_score'] : null,
            ':name_match_status'=>(string)($comparison['name_match_status'] ?? '') ?: null,
            ':address_match_status'=>(string)($comparison['address_match_status'] ?? '') ?: null,
            ':system_name'=>(string)($comparison['system_name'] ?? '') ?: null,
            ':system_address'=>(string)($comparison['system_address'] ?? '') ?: null,
            ':vies_name'=>(string)($result['name'] ?? '') ?: null,
            ':vies_address'=>(string)($result['address'] ?? '') ?: null,
            ':message'=>mb_substr('Nachprüfung: '.(string)($result['message'] ?? ''),0,500),
            ':raw_json'=>json_encode([
                'result'=>$result,
                'comparison'=>$comparison,
                'technical_retry'=>true,
                'technical_retry_at'=>date('c'),
                'previous'=>['check_status'=>$previousStatus,'message'=>$previousMessage],
            ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            ':id'=>$rowId,
        ]);
    }

    private static function finishRun(PDO $pdo, int $runId, string $status, array $counts, ?string $error): bool
    {
        $stmt = $pdo->prepare('UPDATE monthly_vat_check_runs SET status=:status,checked_customers=:checked,valid_count=:valid,
            invalid_count=:invalid,unavailable_count=:unavailable,not_supported_count=:not_supported,warning_count=:warning,critical_count=:critical,
            limited_count=:limited,error_count=:errors,error_message=:error,finished_at=NOW(),updated_at=NOW() WHERE id=:id AND status="running"');
        $stmt->execute([
            ':status'=>$status,
            ':checked'=>(int)$counts['checked'],
            ':valid'=>(int)$counts['valid'],
            ':invalid'=>(int)$counts['invalid'],
            ':unavailable'=>(int)$counts['unavailable'],
            ':not_supported'=>(int)$counts['not_supported'],
            ':warning'=>(int)$counts['warning'],
            ':critical'=>(int)$counts['critical'],
            ':limited'=>(int)$counts['limited'],
            ':errors'=>(int)$counts['errors'],
            ':error'=>$error,
            ':id'=>$runId,
        ]);
        return $stmt->rowCount() > 0;
    }

    private static function reportSettings(PDO $pdo): array
    {
        return self::settings($pdo, [
            'monthly_vat_check_enabled','monthly_vat_check_day','monthly_vat_check_report_subject',
            'monthly_vat_check_cron_batch_limit',
            'monthly_vat_check_report_user_ids','monthly_vat_check_report_extra_emails',
            'offer_mail_from_email','offer_mail_from_name','offer_mail_reply_to_email','offer_mail_reply_to','offer_mail_archive_bcc',
            'app_base_url','base_url',
        ]);
    }

    private static function cronBatchLimit(array $settings): int
    {
        return max(1, min(20, (int)($settings['monthly_vat_check_cron_batch_limit'] ?? 2)));
    }

    private static function sendReport(PDO $pdo, int $runId, array $settings, bool $force = false): array
    {
        $run = self::runData($pdo, $runId);
        if (!$run) { return ['ok'=>false,'status'=>'missing','message'=>'Prüflauf wurde nicht gefunden.']; }
        if (!$force && ($run['status'] ?? '') === 'cancelled') return ['ok'=>true,'status'=>'cancelled'];
        if (!$force && (string)($run['report_mail_status'] ?? '') === 'sent') {
            return ['ok'=>true,'status'=>'already_sent'];
        }
        if (isset($run['report_user_ids_json'])) {
            $settings['monthly_vat_check_report_user_ids'] = $run['report_user_ids_json'];
            $settings['monthly_vat_check_report_extra_emails'] = $run['report_extra_emails'] ?? '';
        }
        $recipients = self::reportRecipients($pdo, $settings);
        if (!$force && $recipients) {
            $recipients=array_values(array_filter($recipients,static fn(string $email): bool=>UserNotificationPreferenceService::allowsEmail($pdo,$email,'operational_report')));
            if (!$recipients) { self::updateMailState($pdo,$runId,'disabled',[],null,'E-Mail vom Empfänger deaktiviert.'); return ['ok'=>true,'status'=>'disabled','recipients'=>[]]; }
        }
        if (!$recipients) {
            self::updateMailState($pdo, $runId, 'no_recipients', [], null, 'Keine gültigen Berichtsempfänger konfiguriert.');
            return ['ok'=>false,'status'=>'no_recipients','message'=>'Keine gültigen Berichtsempfänger konfiguriert.'];
        }
        if (!is_callable([\App\Services\MailDeliveryService::class, 'attachments'])) {
            $message = 'Die zentrale Mailfunktion ist nicht verfügbar.';
            self::updateMailState($pdo, $runId, 'failed', $recipients, null, $message);
            return ['ok'=>false,'status'=>'failed','message'=>$message];
        }

        $rows = self::rows($pdo, $runId, 20000);
        $statusLabel = self::statusLabel((string)$run['status']);
        $template = trim((string)($settings['monthly_vat_check_report_subject'] ?? '')) ?: 'Monatliche UID-/VAT-Prüfung {month}: {status}';
        $subject = strtr($template, [
            '{scope}'=>MonthlyVatScopeService::label($run),
            '{month}'=>(string)$run['run_month'],
            '{status}'=>$statusLabel,
            '{valid}'=>(string)(int)$run['valid_count'],
            '{invalid}'=>(string)(int)$run['invalid_count'],
            '{warnings}'=>(string)((int)$run['warning_count']+(int)$run['critical_count']+(int)$run['not_supported_count']),
            '{errors}'=>(string)((int)$run['unavailable_count']+(int)$run['error_count']),
        ]);
        if (!empty($run['plan_key']) && !str_contains($template, '{scope}')) $subject .= ' · '.MonthlyVatScopeService::label($run);
        $url = self::absoluteUrl($settings, '/system/vat-checks/report?id='.$runId);
        $body = self::reportHtml($run, $rows, $statusLabel, $url);
        $attachments = [[
            'name'=>'uid-pruefbericht-'.str_replace('-','',(string)$run['run_month']).'-'.$runId.'.csv',
            'mime'=>'text/csv; charset=UTF-8',
            'content'=>self::reportCsv($rows),
        ]];
        $fromEmail = trim((string)($settings['offer_mail_from_email'] ?? ''));
        if (!filter_var($fromEmail,FILTER_VALIDATE_EMAIL)) { $fromEmail='angebote@wenzel-logistics.com'; }
        $fromName = trim((string)($settings['offer_mail_from_name'] ?? '')) ?: 'Wenzel WeConnect';
        $replyTo = trim((string)($settings['offer_mail_reply_to_email'] ?? ($settings['offer_mail_reply_to'] ?? ''))) ?: $fromEmail;
        $bcc = trim((string)($settings['offer_mail_archive_bcc'] ?? ''));
        try {
            $sent = \App\Services\MailDeliveryService::attachments(implode(', ', $recipients), $subject, $body, $fromEmail, $fromName, $replyTo, $attachments, '', $bcc, true);
            if (!$sent) { throw new RuntimeException('Die Mailfunktion hat den Versand nicht bestätigt.'); }
            self::updateMailState($pdo, $runId, 'sent', $recipients, date('Y-m-d H:i:s'), null);
            return ['ok'=>true,'status'=>'sent','recipients'=>$recipients];
        } catch (Throwable $e) {
            self::updateMailState($pdo, $runId, 'failed', $recipients, null, $e->getMessage());
            return ['ok'=>false,'status'=>'failed','recipients'=>$recipients,'message'=>$e->getMessage()];
        }
    }

    private static function reportRecipients(PDO $pdo, array $settings): array
    {
        $emails=[];
        $ids=json_decode((string)($settings['monthly_vat_check_report_user_ids'] ?? '[]'),true);
        $ids=is_array($ids)?array_values(array_unique(array_filter(array_map('intval',$ids),static fn(int $id):bool=>$id>0))):[];
        if($ids&&self::tableExists($pdo,'users')){
            $ph=implode(',',array_fill(0,count($ids),'?'));
            $stmt=$pdo->prepare("SELECT email FROM users WHERE status='active' AND id IN (".$ph.')');
            $stmt->execute($ids);
            foreach($stmt->fetchAll(PDO::FETCH_ASSOC)?:[] as $row){$email=trim((string)($row['email']??''));if(filter_var($email,FILTER_VALIDATE_EMAIL))$emails[mb_strtolower($email,'UTF-8')]=$email;}
        }
        foreach(preg_split('/[;,\r\n]+/',(string)($settings['monthly_vat_check_report_extra_emails']??''))?:[] as $part){$email=trim((string)$part);if(filter_var($email,FILTER_VALIDATE_EMAIL))$emails[mb_strtolower($email,'UTF-8')]=$email;}
        return array_values($emails);
    }

    private static function reportHtml(array $run, array $rows, string $statusLabel, string $url): string
    {
        $esc=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<div style="font-family:Arial,sans-serif;color:#111429;line-height:1.5"><h2>Monatliche UID-/VAT-Prüfung '.$esc($run['run_month']).'</h2>';
        $html.='<p><strong>Prüfplan:</strong> '.$esc(MonthlyVatScopeService::label($run)).'</p>';
        $html.='<p><strong>Status:</strong> '.$esc($statusLabel).'<br><strong>Geprüfte Unternehmen:</strong> '.(int)$run['checked_customers'].' von '.(int)$run['total_customers'].'</p>';
        $html.='<table cellpadding="7" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#d9dee7"><tr><th>Gültig</th><th>Ungültig</th><th>Registerdienst nicht erreichbar</th><th>Nicht konfiguriert/unterstützt</th><th>Warnungen</th><th>Kritisch</th><th>Eingeschränkt</th></tr><tr><td>'.(int)$run['valid_count'].'</td><td>'.(int)$run['invalid_count'].'</td><td>'.(int)$run['unavailable_count'].'</td><td>'.(int)$run['not_supported_count'].'</td><td>'.(int)$run['warning_count'].'</td><td>'.(int)$run['critical_count'].'</td><td>'.(int)$run['limited_count'].'</td></tr></table>';
        $issues=array_values(array_filter($rows,static fn(array $r):bool=>(string)$r['check_status']!=='valid'||!in_array((string)($r['comparison_status']??''),['ok',''],true)));
        if($issues){$html.='<h3>Auffälligkeiten</h3><table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#d9dee7;width:100%;max-width:1000px"><tr><th>Unternehmen</th><th>UID/VAT ID</th><th>Prüfdienst</th><th>Prüfung</th><th>Abgleich</th><th>Meldung</th></tr>';foreach(array_slice($issues,0,30) as $r){$checked=(string)($r['uid_checked']?:$r['uid_input']);$provider=str_starts_with(strtoupper($checked),'GB')?'HMRC':'VIES';$html.='<tr><td>'.$esc($r['customer_name']).'</td><td>'.$esc($checked).'</td><td>'.$esc($provider).'</td><td>'.$esc(self::checkStatusLabel((string)$r['check_status'])).'</td><td>'.$esc((string)($r['comparison_status']??'')).'</td><td>'.$esc((string)($r['message']??'')).'</td></tr>';}$html.='</table>';if(count($issues)>30)$html.='<p>Weitere '.(count($issues)-30).' Auffälligkeiten stehen im CSV-Anhang und im vollständigen Bericht.</p>';}
        if($url!=='')$html.='<p><a href="'.$esc($url).'">Prüfbericht in WeConnect öffnen</a></p>';
        return $html.'</div>';
    }

    private static function reportCsv(array $rows): string
    {
        $h=fopen('php://temp','w+b');
        fwrite($h,"\xEF\xBB\xBF");
        fputcsv($h,['Kundennummer','Unternehmen','Status Kunde','UID/VAT ID Eingabe','UID/VAT ID geprüft','Prüfdienst','Prüfstatus','Datenabgleich','Name %','Adresse %','Systemname','Register-Name','Systemadresse','Register-Adresse','Meldung','Prüfzeitpunkt','Adresskorrektur','Sicherungstyp','Korrigiert am'],';','"','',"\r\n");
        foreach($rows as $r){$checked=(string)($r['uid_checked']?:$r['uid_input']);$provider=str_starts_with(strtoupper($checked),'GB')?'HMRC':'VIES';fputcsv($h,array_map([self::class,'csvSafe'],[(string)$r['customer_number'],(string)$r['customer_name'],(string)$r['customer_status'],(string)$r['uid_input'],(string)$r['uid_checked'],$provider,self::checkStatusLabel((string)$r['check_status']),(string)$r['comparison_status'],(string)$r['name_match_score'],(string)$r['address_match_score'],(string)$r['system_name'],(string)$r['vies_name'],(string)$r['system_address'],(string)$r['vies_address'],(string)$r['message'],(string)$r['checked_at'],(string)($r['address_correction_status']??''),(string)($r['address_correction_type']??''),(string)($r['address_corrected_at']??'')]),';','"','',"\r\n");}
        rewind($h);$csv=stream_get_contents($h)?:'';fclose($h);return $csv;
    }

    private static function csvSafe(string $value): string
    {
        $value=str_replace("\0",'',$value);
        if(preg_match('/^[\s]*[=+\-@]/u',$value))$value="'".$value;
        return $value;
    }

    private static function updateMailState(PDO $pdo,int $runId,string $status,array $recipients,?string $sentAt,?string $error):void
    {
        $stmt=$pdo->prepare('UPDATE monthly_vat_check_runs SET report_mail_status=:status,report_mail_recipients=:recipients,report_mail_sent_at=:sent_at,report_mail_error=:error,updated_at=NOW() WHERE id=:id');
        $stmt->execute([':status'=>$status,':recipients'=>implode(', ',$recipients)?:null,':sent_at'=>$sentAt,':error'=>$error,':id'=>$runId]);
    }

    private static function settings(PDO $pdo,array $keys):array
    {
        $out=[];if(!$keys||!self::tableExists($pdo,'offer_settings'))return $out;
        $keys=array_values(array_unique($keys));$ph=implode(',',array_fill(0,count($keys),'?'));
        $stmt=$pdo->prepare('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key IN ('.$ph.')');$stmt->execute($keys);
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC)?:[] as $row)$out[(string)$row['setting_key']]=(string)($row['setting_value']??'');
        return $out;
    }

    private static function absoluteUrl(array $settings,string $path):string
    {
        $base=trim((string)($settings['app_base_url']??($settings['base_url']??'')));
        if($base===''){$host=trim((string)($_SERVER['HTTP_HOST']??''));if($host!=='')$base=((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.$host;}
        return $base!==''?rtrim($base,'/').$path:'';
    }

    private static function looksLikeFormatError(string $message):bool
    {
        $m=mb_strtolower($message,'UTF-8');return str_contains($m,'gültige uid')||str_contains($m,'länderkennzeichen')||str_contains($m,'format');
    }

    public static function statusLabel(string $status):string
    {
        return match($status){'completed'=>'Erfolgreich','completed_with_warnings'=>'Mit Hinweisen','failed'=>'Fehlgeschlagen','cancelled'=>'Abgebrochen','running'=>'Läuft',default=>$status?:'—'};
    }

    public static function checkStatusLabel(string $status):string
    {
        return match($status){'valid'=>'gültig','invalid'=>'ungültig','format_invalid'=>'Format ungültig','unavailable'=>'VIES nicht erreichbar','hmrc_unavailable'=>'HMRC nicht erreichbar','hmrc_not_configured'=>'HMRC nicht konfiguriert','not_supported'=>'kein Prüfdienst verfügbar',default=>$status?:'—'};
    }

    private static function tableColumns(PDO $pdo, string $table): array
    {
        try {
            $stmt = $pdo->query('SHOW COLUMNS FROM `'.str_replace('`','``',$table).'`');
            $columns = [];
            foreach ($stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [] as $row) {
                $name = (string)($row['Field'] ?? '');
                if ($name !== '') { $columns[$name] = $row; }
            }
            return $columns;
        } catch (Throwable) { return []; }
    }

    private static function tableExists(PDO $pdo,string $table):bool
    {
        try{$stmt=$pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));return (bool)($stmt&&$stmt->fetchColumn());}catch(Throwable){return false;}
    }
}
