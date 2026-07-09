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
            foreach (array_values(array_unique(array_filter([$partner, $debitor], static fn(string $value): bool => $value !== ''))) as $number) {
                if (!isset($byNumber[$number]) || (self::isUsefulUid($uid) && !self::isUsefulUid((string)($byNumber[$number]['uid'] ?? '')))) {
                    $byNumber[$number] = $entry;
                }
            }
        }
        $summary['unique_addresses'] = count($uniqueAddresses);

        return ['summary' => $summary, 'by_number' => $byNumber, 'warnings' => $warnings];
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
                'gross_sales' => $grossSales,
                'previous_sales' => $previousSales,
            ];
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

        return ['summary' => $summary, 'by_number' => $byNumber, 'by_address' => $byAddress, 'warnings' => $warnings];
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
