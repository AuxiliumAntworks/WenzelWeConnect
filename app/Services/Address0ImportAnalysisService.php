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
            'uid_groups' => 0,
            'duplicate_uid_groups' => 0,
        ];
        $uidGroups = [];
        $missingUid = [];
        $warnings = [];
        $length = strlen($sql);
        $searchOffset = 0;
        $foundInsert = false;
        $insertPattern = '/INSERT\s+INTO\s+(?:\[?dbo\]?\.)?\[?ADDRESS0\]?\s*\((.*?)\)\s*VALUES\s*/is';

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

                if ($uid === '') {
                    $summary['rows_without_uid']++;
                    self::pushLimited($missingUid, [
                        'name' => $displayName,
                        'street' => self::clean($values[$index['STREET1']] ?? null),
                        'zip' => self::clean($values[$index['ZIP1']] ?? null),
                        'city' => self::clean($values[$index['TOWN1']] ?? null),
                        'type' => $isContact ? 'Ansprechpartner' : 'Firma',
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
                        'addresses' => [],
                        'external' => ['shippingnet' => [], 'translogica' => []],
                    ];
                }

                $group =& $uidGroups[$uid];
                $group['rows']++;
                if ($group['name'] === '' && $displayName !== '') { $group['name'] = $displayName; }
                if ($isCompany) { $group['company_rows']++; }
                if ($isContact) { $group['contact_rows']++; }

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
        $stmt = $pdo->query('SELECT id,name,uid_number FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number)<>""');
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

    private static function clean(mixed $value): string
    {
        $value = trim((string)($value ?? ''));
        if ($value === '' || strtoupper($value) === 'NULL' || $value === '.') { return ''; }
        return preg_replace('/\s+/u', ' ', $value) ?? $value;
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
