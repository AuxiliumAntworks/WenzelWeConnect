<?php
namespace App\Services;

use App\Core\AuditedPDO;
use App\Support\CountryNormalizer;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class ShippingnetCompanyImportService
{
    private const REQUIRED_HEADERS = [
        'Name1','Name2','AddressLine1','VATID','BusinessPartnerNumber','PostalCode',
        'City','CountryID','SysDateModified','ID','IsCustomer','Active',
    ];

    private const AUTO_PROJECT_MARKER = '[AUTO-SN-ORGUNIT]';

    private const VIES_COUNTRIES = [
        'AT','BE','BG','CY','CZ','DE','DK','EE','EL','ES','FI','FR','HR','HU','IE','IT',
        'LT','LU','LV','MT','NL','PL','PT','RO','SE','SI','SK','XI',
    ];

    public static function isReady(PDO $pdo): bool
    {
        return self::tableExists($pdo, 'shippingnet_company_import_files')
            && self::tableExists($pdo, 'shippingnet_company_import_rows')
            && self::tableExists($pdo, 'customers')
            && self::tableExists($pdo, 'customer_external_ids');
    }

    public static function looksLikeOrgUnitsFile(string $file): bool
    {
        if (!is_file($file) || (int)(filesize($file) ?: 0) <= 0) { return false; }
        $handle = @fopen($file, 'rb');
        if (!$handle) { return false; }
        $line = (string)fgets($handle);
        fclose($handle);
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
        $delimiter = substr_count($line, ';') >= substr_count($line, ',') ? ';' : ',';
        $headers = str_getcsv(rtrim($line, "\r\n"), $delimiter, '"', '');
        $headers = array_map(static fn($v): string => trim((string)$v), $headers);
        return count(array_intersect(self::REQUIRED_HEADERS, $headers)) === count(self::REQUIRED_HEADERS);
    }

    public static function importRuns(PDO $pdo, int $limit = 200): array
    {
        if (!self::isReady($pdo)) { return []; }
        $limit = max(1, min(1000, $limit));
        $stmt = $pdo->query('SELECT * FROM shippingnet_company_import_files ORDER BY id DESC LIMIT '.$limit);
        return $stmt ? ($stmt->fetchAll() ?: []) : [];
    }

    public static function importRun(PDO $pdo, int $id): ?array
    {
        if ($id <= 0 || !self::isReady($pdo)) { return null; }
        $stmt = $pdo->prepare('SELECT * FROM shippingnet_company_import_files WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$id]);
        return $stmt->fetch() ?: null;
    }

    public static function importRows(PDO $pdo, int $importId, int $limit = 2000): array
    {
        if ($importId <= 0 || !self::isReady($pdo)) { return []; }
        $limit = max(1, min(10000, $limit));
        $stmt = $pdo->prepare('SELECT r.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name
            FROM shippingnet_company_import_rows r
            LEFT JOIN customers c ON c.id=r.customer_id
            LEFT JOIN customer_addresses ca ON ca.id=r.customer_address_id
            WHERE r.import_file_id=:import_id
            ORDER BY r.source_row_number,r.id LIMIT '.$limit);
        $stmt->execute([':import_id'=>$importId]);
        return $stmt->fetchAll() ?: [];
    }

    public static function importFile(PDO $pdo, string $file, int $userId = 0, bool $moveFile = true, ?array $paths = null, bool $retry = false): array
    {
        if ($pdo instanceof AuditedPDO && $pdo->auditEnabled()) {
            return $pdo->withoutAudit(static fn() => self::importFile($pdo, $file, $userId, $moveFile, $paths, $retry));
        }
        if (function_exists('set_time_limit')) { @set_time_limit(0); }
        if (!self::isReady($pdo)) {
            throw new RuntimeException('Die Migration 172_shippingnet_company_import_automation.sql muss zuerst ausgeführt werden.');
        }
        if (!is_file($file)) { throw new RuntimeException('OrgUnits-Datei wurde nicht gefunden.'); }
        if (!self::looksLikeOrgUnitsFile($file)) { throw new RuntimeException('Die Datei entspricht nicht der erwarteten Shipping.net-OrgUnits-Struktur.'); }

        $paths = $paths ?: RevenueService::ensureDirectories();
        $originalFilename = basename($file);
        $sha256 = hash_file('sha256', $file) ?: '';
        $fileSize = (int)(filesize($file) ?: 0);
        if ($sha256 === '') { throw new RuntimeException('Die Prüfsumme der OrgUnits-Datei konnte nicht berechnet werden.'); }

        if (!$retry) {
            $duplicate = $pdo->prepare("SELECT id,status,archive_path FROM shippingnet_company_import_files WHERE sha256=:sha AND status IN ('imported','imported_with_warnings') ORDER BY id DESC LIMIT 1");
            $duplicate->execute([':sha'=>$sha256]);
            $existing = $duplicate->fetch();
            if ($existing) {
                if ($moveFile) { self::archiveDuplicate($file, $paths, $originalFilename); }
                return [
                    'ok'=>true,'skipped'=>true,'type'=>'shippingnet_company','status'=>'duplicate',
                    'file'=>$originalFilename,'existing_import_id'=>(int)$existing['id'],
                    'message'=>'Diese OrgUnits-Datei wurde bereits erfolgreich verarbeitet.',
                ];
            }
        }

        $processingFile = $file;
        if ($moveFile) {
            $processingFile = self::moveToProcessing($file, $paths, $originalFilename);
        }

        $importId = self::createImportRun($pdo, $originalFilename, $processingFile, $sha256, $fileSize, $userId);
        $counters = self::emptyCounters();
        $viesState = ['consecutive_failures'=>0,'circuit_open'=>false];

        try {
            [$headers, $records] = self::readOrgUnits($processingFile);
            $counters['total_rows'] = count($records);
            $pdo->prepare('UPDATE shippingnet_company_import_files SET header_json=:header,total_rows=:total,updated_at=NOW() WHERE id=:id')
                ->execute([':header'=>json_encode($headers, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':total'=>$counters['total_rows'],':id'=>$importId]);

            $eligibleGroups = [];
            foreach ($records as $record) {
                $rowNo = (int)$record['_row_number'];
                if ($record['VATID'] === '') {
                    $counters['skipped_no_uid']++;
                    self::insertRowReport($pdo, $importId, $record, 'skipped_no_uid', 'skipped', 'not_checked', null, null, 'Keine UID vorhanden. Automatischer Import ist ausdrücklich ausgeschlossen.');
                    continue;
                }
                if ($record['IsCustomer'] !== '1') {
                    $counters['skipped_not_customer']++;
                    self::insertRowReport($pdo, $importId, $record, 'skipped_not_customer', 'skipped', 'not_checked', null, null, 'IsCustomer ist nicht 1. Datensatz wurde nicht importiert.');
                    continue;
                }
                if ($record['Active'] !== '1') {
                    $counters['skipped_inactive']++;
                    self::insertRowReport($pdo, $importId, $record, 'skipped_inactive', 'skipped', 'not_checked', null, null, 'Active ist nicht 1. Datensatz wurde nicht importiert.');
                    continue;
                }
                $normalized = self::normalizeVat((string)$record['VATID'], (string)$record['CountryID']);
                $record['_uid_normalized'] = $normalized['display'];
                $record['_uid_country'] = $normalized['country_code'];
                $record['_uid_number'] = $normalized['vat_number'];
                $counters['eligible_rows']++;
                $eligibleGroups[$normalized['display']][] = $record;
            }
            $counters['unique_uid_count'] = count($eligibleGroups);

            $customerUidMap = self::loadCustomerUidMap($pdo);
            foreach ($eligibleGroups as $uid => $groupRows) {
                self::processUidGroup($pdo, $importId, $uid, $groupRows, $customerUidMap, $counters, $viesState, $userId);
            }

            $hasTransientViesFailure = $counters['vies_unavailable_rows'] > 0;
            $status = $hasTransientViesFailure
                ? 'failed'
                : (($counters['warning_rows'] > 0 || $counters['error_rows'] > 0 || $counters['invalid_uid_rows'] > 0) ? 'imported_with_warnings' : 'imported');

            $archivePath = null;
            if ($moveFile) {
                $archivePath = $hasTransientViesFailure
                    ? self::moveToError($processingFile, $paths, $originalFilename)
                    : self::moveToArchive($processingFile, $paths, $originalFilename);
            }

            self::finishImportRun($pdo, $importId, $status, $counters, $archivePath,
                $hasTransientViesFailure ? 'VIES war für mindestens eine UID nicht erreichbar. Die Datei wurde zur erneuten Verarbeitung in den Fehlerordner verschoben.' : null,
                $hasTransientViesFailure ? self::errorReference() : null
            );
            self::sendImportReportSafely($pdo, $importId);

            return [
                'ok'=>!$hasTransientViesFailure,
                'type'=>'shippingnet_company',
                'status'=>$status,
                'file'=>$originalFilename,
                'import_id'=>$importId,
                'counts'=>$counters,
                'message'=>$hasTransientViesFailure
                    ? 'OrgUnits-Import mit temporären VIES-Fehlern abgeschlossen. Erneute Verarbeitung erforderlich.'
                    : 'OrgUnits-Firmenimport abgeschlossen.',
            ];
        } catch (Throwable $e) {
            $reference = self::errorReference();
            $errorPath = null;
            if ($moveFile && is_file($processingFile)) {
                try { $errorPath = self::moveToError($processingFile, $paths, $originalFilename); } catch (Throwable) {}
            }
            self::finishImportRun($pdo, $importId, 'failed', $counters, $errorPath, self::diagnostic($e), $reference);
            self::sendImportReportSafely($pdo, $importId);
            throw new RuntimeException($reference.' · '.self::diagnostic($e), 0, $e);
        }
    }

    public static function sendImportReport(PDO $pdo, int $importId, bool $force = false): array
    {
        $run = self::importRun($pdo, $importId);
        if (!$run) { return ['ok'=>false,'status'=>'missing','message'=>'Firmenimport wurde nicht gefunden.']; }
        if (!$force && (string)($run['report_mail_status'] ?? '') === 'sent') {
            return ['ok'=>true,'status'=>'already_sent','message'=>'Importbericht wurde bereits per E-Mail versendet.'];
        }

        $settings = self::settings($pdo, [
            'shippingnet_company_import_report_enabled',
            'shippingnet_company_import_report_user_ids',
            'shippingnet_company_import_report_extra_emails',
            'shippingnet_company_import_report_subject',
            'offer_mail_from_email','offer_mail_from_name','offer_mail_reply_to_email','offer_mail_reply_to','offer_mail_archive_bcc',
            'app_url','app_base_url',
        ]);
        if (!$force && ($settings['shippingnet_company_import_report_enabled'] ?? '0') !== '1') {
            self::updateReportMailState($pdo, $importId, 'disabled', [], null, null);
            return ['ok'=>true,'status'=>'disabled','message'=>'Automatischer Mailversand ist deaktiviert.'];
        }

        $recipients = self::reportRecipients($pdo, $settings);
        if (!$recipients) {
            self::updateReportMailState($pdo, $importId, 'no_recipients', [], null, 'Keine gültigen Berichtsempfänger konfiguriert.');
            return ['ok'=>!$force,'status'=>'no_recipients','message'=>'Keine gültigen Berichtsempfänger konfiguriert.'];
        }

        $rows = self::importRows($pdo, $importId, 10000);
        $statusLabel = self::reportStatusLabel((string)($run['status'] ?? ''));
        $subjectTemplate = trim((string)($settings['shippingnet_company_import_report_subject'] ?? ''));
        if ($subjectTemplate === '') { $subjectTemplate = 'Shipping.net-Firmenimport {status}: {file}'; }
        $subject = strtr($subjectTemplate, [
            '{status}'=>$statusLabel,
            '{file}'=>(string)($run['original_filename'] ?? ''),
            '{import.id}'=>(string)$importId,
            '{errors}'=>(string)((int)($run['error_rows'] ?? 0)),
            '{warnings}'=>(string)((int)($run['warning_rows'] ?? 0)),
        ]);
        $reportUrl = self::absoluteUrl($settings, '/admin/revenue/company-imports/show?id='.$importId);
        $body = self::reportHtml($run, $rows, $statusLabel, $reportUrl);
        $attachments = [[
            'name'=>'shippingnet-firmenimport-'.$importId.'.csv',
            'mime'=>'text/csv; charset=UTF-8',
            'content'=>self::reportCsv($rows),
        ]];

        $fromEmail = trim((string)($settings['offer_mail_from_email'] ?? ''));
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { $fromEmail = 'angebote@wenzel-logistics.com'; }
        $fromName = trim((string)($settings['offer_mail_from_name'] ?? '')) ?: 'Wenzel WeConnect';
        $replyTo = trim((string)($settings['offer_mail_reply_to_email'] ?? ($settings['offer_mail_reply_to'] ?? '')));
        if ($replyTo === '') { $replyTo = $fromEmail; }
        $bcc = trim((string)($settings['offer_mail_archive_bcc'] ?? ''));
        if (!$force) {
            $recipients=array_values(array_filter($recipients,static fn(string $email): bool=>UserNotificationPreferenceService::allowsEmail($pdo,$email,'operational_report')));
            if (!$recipients) { self::updateReportMailState($pdo,$importId,'disabled',[],null,'E-Mail vom Empfänger deaktiviert.'); return ['ok'=>true,'status'=>'disabled','recipients'=>[]]; }
        }
        $to = implode(', ', $recipients);

        if (!is_callable([\App\Services\MailDeliveryService::class, 'attachments'])) {
            $message = 'Die zentrale Mailfunktion ist im aktuellen Ausführungskontext nicht verfügbar.';
            self::updateReportMailState($pdo, $importId, 'failed', $recipients, null, $message);
            return ['ok'=>false,'status'=>'failed','message'=>$message];
        }

        try {
            $sent = \App\Services\MailDeliveryService::attachments($to, $subject, $body, $fromEmail, $fromName, $replyTo, $attachments, '', $bcc, true);
            if (!$sent) { throw new RuntimeException('Die Mailfunktion hat den Versand nicht bestätigt.'); }
            self::updateReportMailState($pdo, $importId, 'sent', $recipients, date('Y-m-d H:i:s'), null);
            return ['ok'=>true,'status'=>'sent','recipients'=>$recipients,'message'=>'Importbericht wurde per E-Mail versendet.'];
        } catch (Throwable $e) {
            $message = self::diagnostic($e);
            self::updateReportMailState($pdo, $importId, 'failed', $recipients, null, $message);
            return ['ok'=>false,'status'=>'failed','recipients'=>$recipients,'message'=>$message];
        }
    }

    private static function sendImportReportSafely(PDO $pdo, int $importId): void
    {
        try {
            $result = self::sendImportReport($pdo, $importId);
            if (empty($result['ok']) && (string)($result['status'] ?? '') === 'failed') {
                error_log('Shipping.net Firmenimport-Bericht konnte nicht versendet werden: '.(string)($result['message'] ?? 'Unbekannter Fehler'));
            }
        } catch (Throwable $e) {
            error_log('Shipping.net Firmenimport-Bericht Ausnahme: '.$e->getMessage());
        }
    }

    private static function settings(PDO $pdo, array $keys): array
    {
        $out = [];
        if (!$keys || !self::tableExists($pdo, 'offer_settings')) { return $out; }
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), static fn(string $v): bool => $v !== '')));
        if (!$keys) { return $out; }
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $pdo->prepare('SELECT setting_key,setting_value FROM offer_settings WHERE is_active=1 AND setting_key IN ('.$placeholders.')');
        $stmt->execute($keys);
        foreach ($stmt->fetchAll() ?: [] as $row) { $out[(string)$row['setting_key']] = (string)($row['setting_value'] ?? ''); }
        return $out;
    }

    private static function reportRecipients(PDO $pdo, array $settings): array
    {
        $emails = [];
        $ids = json_decode((string)($settings['shippingnet_company_import_report_user_ids'] ?? '[]'), true);
        $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0))) : [];
        if ($ids && self::tableExists($pdo, 'users')) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT email FROM users WHERE status='active' AND id IN (".$placeholders.') ORDER BY name,email');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $email = trim((string)($row['email'] ?? ''));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $emails[strtolower($email)] = $email; }
            }
        }
        $extra = preg_split('/[;,\r\n]+/', (string)($settings['shippingnet_company_import_report_extra_emails'] ?? '')) ?: [];
        foreach ($extra as $value) {
            $email = trim((string)$value);
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $emails[strtolower($email)] = $email; }
        }
        return array_values($emails);
    }

    private static function updateReportMailState(PDO $pdo, int $importId, string $status, array $recipients, ?string $sentAt, ?string $error): void
    {
        $columns = self::tableColumns($pdo, 'shippingnet_company_import_files');
        $sets = []; $params = [':id'=>$importId];
        $values = [
            'report_mail_status'=>$status,
            'report_mail_recipients'=>$recipients ? implode(', ', $recipients) : null,
            'report_mail_sent_at'=>$sentAt,
            'report_mail_error'=>$error,
        ];
        foreach ($values as $column=>$value) {
            if (!isset($columns[$column])) { continue; }
            $sets[]='`'.$column.'`=:'.$column;
            $params[':'.$column]=$value;
        }
        if (isset($columns['updated_at'])) { $sets[]='updated_at=NOW()'; }
        if ($sets) { $pdo->prepare('UPDATE shippingnet_company_import_files SET '.implode(',',$sets).' WHERE id=:id')->execute($params); }
    }

    private static function reportHtml(array $run, array $rows, string $statusLabel, string $reportUrl): string
    {
        $h = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8');
        $counts = [
            'Quelldatensätze'=>(int)($run['total_rows'] ?? 0),
            'Importfähig'=>(int)($run['eligible_rows'] ?? 0),
            'Eindeutige UIDs'=>(int)($run['unique_uid_count'] ?? 0),
            'Firmen neu'=>(int)($run['companies_created'] ?? 0),
            'Firmen aktualisiert'=>(int)($run['companies_updated'] ?? 0),
            'Projektadressen neu'=>(int)($run['project_addresses_created'] ?? 0),
            'SN-Zuordnungen neu'=>(int)($run['mappings_created'] ?? 0),
            'Ohne UID übersprungen'=>(int)($run['skipped_no_uid'] ?? 0),
            'Kein Kunde übersprungen'=>(int)($run['skipped_not_customer'] ?? 0),
            'Inaktiv übersprungen'=>(int)($run['skipped_inactive'] ?? 0),
            'Ungültige UID-Zeilen'=>(int)($run['invalid_uid_rows'] ?? 0),
            'VIES nicht erreichbar'=>(int)($run['vies_unavailable_rows'] ?? 0),
            'Warnungen'=>(int)($run['warning_rows'] ?? 0),
            'Fehler'=>(int)($run['error_rows'] ?? 0),
        ];
        $html='<div style="font-family:Arial,Helvetica,sans-serif;color:#111429;font-size:14px;line-height:1.5">';
        $html.='<h2 style="margin:0 0 8px">Shipping.net-Firmenimport #'.(int)($run['id'] ?? 0).'</h2>';
        $html.='<p style="margin:0 0 18px"><strong>Status:</strong> '.$h($statusLabel).'<br><strong>Datei:</strong> '.$h($run['original_filename'] ?? '').'<br><strong>Beginn:</strong> '.$h($run['started_at'] ?? $run['created_at'] ?? '').'<br><strong>Ende:</strong> '.$h($run['finished_at'] ?? '').'</p>';
        $html.='<table cellpadding="7" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#d9dee7;width:100%;max-width:760px"><tbody>';
        foreach($counts as $label=>$value){$html.='<tr><td>'.$h($label).'</td><td style="text-align:right"><strong>'.number_format($value,0,',','.').'</strong></td></tr>';}
        $html.='</tbody></table>';
        if (!empty($run['error_message'])) { $html.='<p style="margin-top:18px;padding:12px;background:#fff3f3;border:1px solid #e5b8b8"><strong>Importhinweis:</strong><br>'.$h(($run['error_reference'] ?? '').' '.$run['error_message']).'</p>'; }
        $problemRows = array_values(array_filter($rows, static fn(array $row): bool => in_array((string)($row['row_status'] ?? ''), ['warning','error'], true)));
        if ($problemRows) {
            $html.='<h3 style="margin-top:22px">Erste Hinweise und Fehler</h3><table cellpadding="6" cellspacing="0" border="1" style="border-collapse:collapse;border-color:#d9dee7;width:100%;max-width:900px"><thead><tr><th>Zeile</th><th>UID</th><th>SN-Nummer</th><th>Ergebnis</th></tr></thead><tbody>';
            foreach(array_slice($problemRows,0,25) as $row){$html.='<tr><td>'.(int)($row['source_row_number']??0).'</td><td>'.$h($row['uid_normalized']??$row['uid_input']??'').'</td><td>'.$h($row['business_partner_number']??'').'</td><td>'.$h($row['message']??'').'</td></tr>';}
            $html.='</tbody></table>';
            if(count($problemRows)>25){$html.='<p>Weitere '.(count($problemRows)-25).' Hinweise oder Fehler befinden sich im vollständigen Bericht.</p>';}
        }
        $html.='<p style="margin-top:22px"><a href="'.$h($reportUrl).'" style="display:inline-block;padding:10px 16px;background:#82BC21;color:#111429;text-decoration:none;font-weight:bold">Importbericht in WeConnect öffnen</a></p>';
        $html.='<p style="color:#667085;font-size:12px">Der vollständige Zeilenbericht ist zusätzlich als CSV-Datei angehängt.</p></div>';
        return $html;
    }

    private static function reportCsv(array $rows): string
    {
        $handle = fopen('php://temp', 'w+b');
        if (!$handle) { return ''; }
        $safe = static function (mixed $value): string {
            $value = (string)$value;
            // Schutz vor CSV-/Excel-Formelinjektion bei extern gelieferten Stammdaten.
            return preg_match('/^[=+\-@\t\r]/u', $value) ? "'".$value : $value;
        };
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, ['Zeile','Status','Aktion','Unternehmen','UID Eingabe','UID normalisiert','UID-Prüfung','SN-Kundennummer','OrgUnit-ID','WeConnect-Kunde','Projektadresse','Meldung'], ';', '"', '', "\r\n");
        foreach ($rows as $row) {
            fputcsv($handle, [
                (int)($row['source_row_number'] ?? 0),$safe($row['row_status'] ?? ''),$safe($row['action_code'] ?? ''),
                $safe($row['source_name'] ?? ''),$safe($row['uid_input'] ?? ''),$safe($row['uid_normalized'] ?? ''),
                $safe($row['vies_status'] ?? ''),$safe($row['business_partner_number'] ?? ''),$safe($row['orgunit_id'] ?? ''),
                $safe($row['customer_name'] ?? ''),$safe($row['address_name'] ?? $row['address_label'] ?? ''),$safe($row['message'] ?? ''),
            ], ';', '"', '', "\r\n");
        }
        rewind($handle); $content=(string)stream_get_contents($handle); fclose($handle); return $content;
    }

    private static function absoluteUrl(array $settings, string $path): string
    {
        $base = trim((string)($settings['app_url'] ?? $settings['app_base_url'] ?? ''));
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
            if ($host !== '') { $base = $scheme.'://'.$host; }
        }
        if ($base === '') { $base = 'https://weconnect.wenzel-logistics.com'; }
        return rtrim($base, '/').'/'.ltrim($path, '/');
    }

    private static function reportStatusLabel(string $status): string
    {
        return match($status){'imported'=>'Importiert','imported_with_warnings'=>'Importiert mit Hinweisen','failed'=>'Fehlgeschlagen','processing'=>'Wird verarbeitet',default=>$status!==''?$status:'Unbekannt'};
    }

    private static function processUidGroup(PDO $pdo, int $importId, string $uid, array $rows, array &$customerUidMap, array &$counters, array &$viesState, int $userId): void
    {
        $first = $rows[0];
        $syntax = self::validateVatSyntax($uid);
        if (!$syntax['valid']) {
            foreach ($rows as $row) {
                $counters['invalid_uid_rows']++;
                $counters['error_rows']++;
                self::insertRowReport($pdo, $importId, $row, 'rejected_uid_format', 'error', 'format_invalid', null, null, $syntax['message']);
            }
            self::storeVatCheck($pdo, $importId, null, $uid, [
                'ok'=>false,'valid'=>false,'uid'=>$uid,'country_code'=>$first['_uid_country'] ?? '',
                'vat_number'=>$first['_uid_number'] ?? '','message'=>$syntax['message'],
            ], self::sourceComparisonInput($rows[0]), $userId);
            return;
        }

        $country = (string)($first['_uid_country'] ?? substr($uid, 0, 2));
        $viesSupported = in_array($country, self::VIES_COUNTRIES, true);
        if ($viesSupported) {
            if (!empty($viesState['circuit_open'])) {
                $vatResult = ['ok'=>false,'valid'=>false,'uid'=>$uid,'country_code'=>$country,'vat_number'=>(string)($first['_uid_number'] ?? ''),'message'=>'VIES-Prüfung wurde nach mehreren technischen Fehlern für diesen Importlauf abgebrochen.'];
            } else {
                $vatResult = self::checkVatCached($pdo, $uid, $country);
                if (empty($vatResult['ok'])) {
                    $viesState['consecutive_failures'] = (int)$viesState['consecutive_failures'] + 1;
                    if ($viesState['consecutive_failures'] >= 3) { $viesState['circuit_open'] = true; }
                } else {
                    $viesState['consecutive_failures'] = 0;
                }
            }
            if (empty($vatResult['ok'])) {
                foreach ($rows as $row) {
                    $counters['vies_unavailable_rows']++;
                    $counters['error_rows']++;
                    self::insertRowReport($pdo, $importId, $row, 'rejected_vies_unavailable', 'error', 'unavailable', null, null, (string)($vatResult['message'] ?? 'VIES nicht erreichbar.'));
                }
                self::storeVatCheck($pdo, $importId, null, $uid, $vatResult, self::sourceComparisonInput($rows[0]), $userId);
                return;
            }
            if (empty($vatResult['valid'])) {
                foreach ($rows as $row) {
                    $counters['invalid_uid_rows']++;
                    $counters['error_rows']++;
                    self::insertRowReport($pdo, $importId, $row, 'rejected_uid_invalid', 'error', !empty($vatResult['cached']) ? 'cached_invalid' : 'invalid', null, null, (string)($vatResult['message'] ?? 'UID ist laut VIES ungültig.'));
                }
                self::storeVatCheck($pdo, $importId, null, $uid, $vatResult, self::sourceComparisonInput($rows[0]), $userId);
                return;
            }
        } else {
            $vatResult = [
                'ok'=>true,'valid'=>true,'uid'=>$uid,'country_code'=>$country,'vat_number'=>(string)($first['_uid_number'] ?? ''),
                'name'=>'','address'=>'','request_date'=>null,'format_only'=>true,
                'message'=>'Das Länderkennzeichen wird von EU-VIES nicht unterstützt; die UID wurde formal geprüft.',
            ];
        }

        $representative = self::chooseRepresentative($rows, (string)($vatResult['name'] ?? ''));
        $existingCustomers = $customerUidMap[$uid] ?? [];
        if (count($existingCustomers) > 1) {
            foreach ($rows as $row) {
                $counters['error_rows']++;
                self::insertRowReport($pdo, $importId, $row, 'rejected_existing_uid_duplicate', 'error', self::viesStatus($vatResult), null, null, 'Die UID ist im WeConnect-Datenbestand mehrfach vorhanden. Eine automatische Zuordnung ist nicht sicher möglich.');
            }
            self::storeVatCheck($pdo, $importId, null, $uid, $vatResult, self::sourceComparisonInput($representative), $userId);
            return;
        }

        $customerAction = 'existing';
        if (!$existingCustomers) {
            $customerId = self::createCustomer($pdo, $uid, $representative, $vatResult, $userId);
            $customerAction = 'created';
            $counters['companies_created']++;
            $customerUidMap[$uid] = [$customerId];
        } else {
            $customerId = (int)$existingCustomers[0];
            $customer = self::customerById($pdo, $customerId);
            if (!$customer) {
                foreach ($rows as $row) {
                    $counters['error_rows']++;
                    self::insertRowReport($pdo, $importId, $row, 'rejected_customer_missing', 'error', self::viesStatus($vatResult), null, null, 'Der über die UID gefundene Kunde existiert nicht mehr.');
                }
                return;
            }
            if (in_array((string)($customer['source'] ?? ''), ['import','external'], true)) {
                self::updateImportedCustomer($pdo, $customerId, $uid, $representative, $vatResult, $userId);
                $customerAction = 'updated';
                $counters['companies_updated']++;
            } else {
                $counters['companies_existing']++;
            }
        }

        $customer = self::customerById($pdo, $customerId);
        if (!$customer) { throw new RuntimeException('Der importierte Kunde konnte nicht geladen werden.'); }
        self::storeVatCheck($pdo, $importId, $customerId, $uid, $vatResult, $customer, $userId);

        $mainMapping = RevenueService::addressMapping($pdo, 'shippingnet', $customerId, null);
        $preferredMainNumber = trim((string)$representative['BusinessPartnerNumber']);
        foreach ($rows as $row) {
            $snNumber = trim((string)$row['BusinessPartnerNumber']);
            $orgUnitId = trim((string)$row['ID']);
            $sourceName = self::cut(self::sourceName($row), 255);
            $viesStatus = self::viesStatus($vatResult);
            $countryWarning = self::countryMismatchMessage($row);
            if ($snNumber === '') {
                $counters['warning_rows']++;
                self::insertRowReport($pdo, $importId, $row, 'missing_sn_customer_number', 'warning', $viesStatus, $customerId, null, trim('Unternehmen wurde verarbeitet, aber BusinessPartnerNumber fehlt. '.$countryWarning));
                continue;
            }

            $existingMappings = RevenueService::mappingsByCustomerNumber($pdo, 'shippingnet', $snNumber);
            if (count($existingMappings) > 1) {
                $counters['error_rows']++;
                self::insertRowReport($pdo, $importId, $row, 'mapping_conflict_multiple', 'error', $viesStatus, $customerId, null, 'Die SN-Kundennummer ist mehrfach aktiv hinterlegt und kann nicht automatisch zugeordnet werden.');
                continue;
            }
            if ($existingMappings && (int)$existingMappings[0]['customer_id'] !== $customerId) {
                $counters['error_rows']++;
                self::insertRowReport($pdo, $importId, $row, 'mapping_conflict_other_customer', 'error', $viesStatus, $customerId, null, 'Die SN-Kundennummer ist bereits einem anderen Unternehmen zugeordnet. Es wurde nichts überschrieben.');
                continue;
            }

            $addressId = null;
            $action = 'mapping_updated';
            $message = 'SN-Zuordnung aktualisiert.';
            $createdProject = false;
            $wasNewMapping = !$existingMappings;

            if ($existingMappings) {
                $addressId = !empty($existingMappings[0]['customer_address_id']) ? (int)$existingMappings[0]['customer_address_id'] : null;
                if ($addressId) { self::syncAutoProjectAddress($pdo, $addressId, $customer, $snNumber); }
            } else {
                $canUseMain = !$mainMapping && $snNumber === $preferredMainNumber;
                if ($canUseMain) {
                    $addressId = null;
                    $action = 'main_mapping_created';
                    $message = 'SN-Kundennummer wurde der Hauptadresse zugeordnet.';
                } else {
                    $addressId = self::createProjectAddress($pdo, $customer, $snNumber, $orgUnitId, $userId);
                    $createdProject = true;
                    $action = 'project_address_created';
                    $message = 'Projektadresse mit den Daten der Hauptadresse und eigener SN-Kundennummer wurde angelegt.';
                }
            }

            try {
                RevenueService::saveMapping($pdo, 'shippingnet', $orgUnitId, $customerId, $addressId, $snNumber, $sourceName, $userId);
                if ($wasNewMapping) { $counters['mappings_created']++; } else { $counters['mappings_updated']++; }
                if ($createdProject) { $counters['project_addresses_created']++; }
                if ($addressId === null) { $mainMapping = RevenueService::addressMapping($pdo, 'shippingnet', $customerId, null); }
                if (!empty($vatResult['format_only']) || $countryWarning !== '') { $counters['warning_rows']++; }
                $status = (!empty($vatResult['format_only']) || $countryWarning !== '') ? 'warning' : 'success';
                $prefix = match ($customerAction) {
                    'created'=>'Unternehmen neu angelegt. ',
                    'updated'=>'Importiertes Unternehmen aktualisiert. ',
                    default=>'Bestehendes manuelles Unternehmen über UID verwendet; Stammdaten wurden nicht überschrieben. ',
                };
                self::insertRowReport($pdo, $importId, $row, $action, $status, $viesStatus, $customerId, $addressId, trim($prefix.$message.' '.$countryWarning.' '.(!empty($vatResult['format_only']) ? (string)$vatResult['message'] : '')));
            } catch (Throwable $e) {
                if ($createdProject && $addressId) { self::deleteEmptyProjectAddress($pdo, $addressId); }
                $counters['error_rows']++;
                self::insertRowReport($pdo, $importId, $row, 'mapping_save_failed', 'error', $viesStatus, $customerId, $addressId, $e->getMessage());
            }
        }
    }

    private static function readOrgUnits(string $file): array
    {
        $handle = fopen($file, 'rb');
        if (!$handle) { throw new RuntimeException('OrgUnits-Datei konnte nicht geöffnet werden.'); }
        $firstLine = (string)fgets($handle);
        if ($firstLine === '') { fclose($handle); throw new RuntimeException('OrgUnits-Datei ist leer.'); }
        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $firstLine) ?? $firstLine;
        $delimiter = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';
        $headers = str_getcsv(rtrim($firstLine, "\r\n"), $delimiter, '"', '');
        $headers = array_map(static fn($v): string => trim((string)$v), $headers);
        $missing = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
        if ($missing) { fclose($handle); throw new RuntimeException('Pflichtspalten fehlen: '.implode(', ', $missing)); }

        $records = [];
        $rowNo = 1;
        while (($values = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $rowNo++;
            if ($values === [null] || (count($values) === 1 && trim((string)$values[0]) === '')) { continue; }
            if (count($values) < count($headers)) { $values = array_pad($values, count($headers), ''); }
            if (count($values) > count($headers)) { $values = array_slice($values, 0, count($headers)); }
            $record = [];
            foreach ($headers as $i => $header) { $record[$header] = self::cleanCsvValue((string)($values[$i] ?? '')); }
            $record['_row_number'] = $rowNo;
            $records[] = $record;
        }
        fclose($handle);
        return [$headers, $records];
    }

    private static function cleanCsvValue(string $value): string
    {
        $value = trim($value);
        if (strcasecmp($value, 'NULL') === 0) { return ''; }
        if (!mb_check_encoding($value, 'UTF-8')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
            if (is_string($converted)) { $value = $converted; }
        }
        return $value;
    }

    private static function normalizeVat(string $uid, string $fallbackCountry = ''): array
    {
        $raw = mb_strtoupper(trim($uid), 'UTF-8');
        $raw = preg_replace('/[^A-Z0-9]/u', '', $raw) ?: '';
        $country = substr($raw, 0, 2);
        $number = substr($raw, 2);
        if (!preg_match('/^[A-Z]{2}$/', $country)) {
            $country = substr(preg_replace('/[^A-Z]/', '', mb_strtoupper($fallbackCountry, 'UTF-8')) ?: '', 0, 2);
            $number = $raw;
        }
        // EU-VIES verwendet für Griechenland zwingend EL; Anschriften führen meist GR.
        if ($country === 'GR') { $country = 'EL'; }
        return ['country_code'=>$country,'vat_number'=>$number,'display'=>$country.$number];
    }

    private static function validateVatSyntax(string $uid): array
    {
        $uid = preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($uid, 'UTF-8')) ?: '';
        if (!preg_match('/^([A-Z]{2})([A-Z0-9]{2,14})$/', $uid, $m)) {
            return ['valid'=>false,'message'=>'UID-Format ist ungültig oder enthält kein Länderkennzeichen.'];
        }
        $patterns = [
            'AT'=>'^ATU\d{8}$','BE'=>'^BE0?\d{9}$','BG'=>'^BG\d{9,10}$','CY'=>'^CY\d{8}[A-Z]$',
            'CZ'=>'^CZ\d{8,10}$','DE'=>'^DE\d{9}$','DK'=>'^DK\d{8}$','EE'=>'^EE\d{9}$',
            'ES'=>'^ES[A-Z0-9]\d{7}[A-Z0-9]$','FI'=>'^FI\d{8}$','FR'=>'^FR[A-Z0-9]{2}\d{9}$',
            'EL'=>'^EL\d{9}$','HR'=>'^HR\d{11}$','HU'=>'^HU\d{8}$','IE'=>'^IE[A-Z0-9]{7,9}$',
            'IT'=>'^IT\d{11}$','LT'=>'^LT(?:\d{9}|\d{12})$','LU'=>'^LU\d{8}$','LV'=>'^LV\d{11}$',
            'MT'=>'^MT\d{8}$','NL'=>'^NL\d{9}B\d{2}$','PL'=>'^PL\d{10}$','PT'=>'^PT\d{9}$',
            'RO'=>'^RO\d{2,10}$','SE'=>'^SE\d{12}$','SI'=>'^SI\d{8}$','SK'=>'^SK\d{10}$',
            'GB'=>'^GB(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})$','XI'=>'^XI(?:\d{9}|\d{12})$',
            'CH'=>'^CHE\d{9}(?:MWST|TVA|IVA)?$',
        ];
        $country = substr($uid, 0, 2);
        if (isset($patterns[$country]) && !preg_match('/'.$patterns[$country].'/', $uid)) {
            return ['valid'=>false,'message'=>'UID entspricht nicht dem erwarteten Format für '.$country.'.'];
        }
        return ['valid'=>true,'message'=>'UID-Format ist plausibel.'];
    }

    private static function checkVatCached(PDO $pdo, string $uid, string $country): array
    {
        $cacheDays = max(0, min(365, (int)($_ENV['SHIPPINGNET_UID_CACHE_DAYS'] ?? getenv('SHIPPINGNET_UID_CACHE_DAYS') ?: 30)));
        if ($cacheDays > 0 && self::tableExists($pdo, 'customer_vat_checks')) {
            $sql = "SELECT * FROM customer_vat_checks
                WHERE checked_at>=DATE_SUB(NOW(), INTERVAL ".(int)$cacheDays." DAY)
                  AND check_ok=1
                  AND UPPER(REPLACE(REPLACE(REPLACE(COALESCE(uid_checked,uid_input),' ',''),'.',''),'-',''))=:uid
                ORDER BY checked_at DESC,id DESC LIMIT 1";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':uid'=>$uid]);
            $cached = $stmt->fetch();
            if ($cached) {
                return [
                    'ok'=>(bool)$cached['check_ok'],'valid'=>(bool)$cached['is_valid'],'uid'=>$uid,
                    'country_code'=>(string)($cached['country_code'] ?? $country),'vat_number'=>(string)($cached['vat_number'] ?? substr($uid,2)),
                    'name'=>(string)($cached['vies_name'] ?? ''),'address'=>(string)($cached['vies_address'] ?? ''),
                    'request_date'=>(string)($cached['request_date'] ?? ''),'message'=>'UID-Prüfung aus dem VIES-Prüfcache verwendet.',
                    'cached'=>true,
                ];
            }
        }
        $result = self::checkVatRemote($uid, $country);
        $delay = max(0, min(2000, (int)($_ENV['SHIPPINGNET_VIES_DELAY_MS'] ?? getenv('SHIPPINGNET_VIES_DELAY_MS') ?: 150)));
        if ($delay > 0) { usleep($delay * 1000); }
        return $result;
    }

    private static function checkVatRemote(string $uid, string $fallbackCountry = ''): array
    {
        $normalized = self::normalizeVat($uid, $fallbackCountry);
        $countryCode = $normalized['country_code'];
        $vatNumber = $normalized['vat_number'];
        if (!preg_match('/^[A-Z]{2}$/', $countryCode) || $vatNumber === '') {
            return ['ok'=>false,'valid'=>false,'uid'=>$normalized['display'],'country_code'=>$countryCode,'vat_number'=>$vatNumber,'message'=>'UID konnte nicht für VIES aufbereitet werden.'];
        }
        $endpoint = 'https://ec.europa.eu/taxation_customs/vies/services/checkVatService';
        $soap = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:urn="urn:ec.europa.eu:taxud:vies:services:checkVat:types">'
            .'<soapenv:Header/><soapenv:Body><urn:checkVat><urn:countryCode>'.htmlspecialchars($countryCode, ENT_XML1, 'UTF-8').'</urn:countryCode><urn:vatNumber>'.htmlspecialchars($vatNumber, ENT_XML1, 'UTF-8').'</urn:vatNumber></urn:checkVat></soapenv:Body></soapenv:Envelope>';
        $headers = ['Content-Type: text/xml; charset=utf-8','SOAPAction: ""','Content-Length: '.strlen($soap),'User-Agent: Wenzel-WeConnect/1.0 Shippingnet-Company-Import'];
        $response = false; $httpCode = 0; $error = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$soap,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>18,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
            $response = curl_exec($ch); $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($response === false) { $error = curl_error($ch); }
        } else {
            $context = stream_context_create(['http'=>['method'=>'POST','header'=>implode("\r\n",$headers),'content'=>$soap,'timeout'=>18]]);
            $response = @file_get_contents($endpoint, false, $context);
            $responseHeaders = http_get_last_response_headers();
            if (is_array($responseHeaders)) {
                foreach ($responseHeaders as $line) { if (preg_match('/HTTP\/\S+\s+(\d+)/', $line, $m)) { $httpCode=(int)$m[1]; break; } }
            }
            if ($response === false) { $error='Keine Antwort vom VIES-Service erhalten.'; }
        }
        if ($response === false || trim((string)$response) === '') {
            return ['ok'=>false,'valid'=>false,'uid'=>$normalized['display'],'country_code'=>$countryCode,'vat_number'=>$vatNumber,'message'=>'VIES konnte nicht erreicht werden. '.trim($error),'http_code'=>$httpCode];
        }
        if ($httpCode >= 400) {
            return ['ok'=>false,'valid'=>false,'uid'=>$normalized['display'],'country_code'=>$countryCode,'vat_number'=>$vatNumber,'message'=>'VIES antwortet mit HTTP '.$httpCode.'.','http_code'=>$httpCode];
        }
        if (stripos((string)$response, '<soap:Fault') !== false || stripos((string)$response, ':Fault') !== false) {
            $fault = self::extractXmlTag((string)$response, 'faultstring');
            return ['ok'=>false,'valid'=>false,'uid'=>$normalized['display'],'country_code'=>$countryCode,'vat_number'=>$vatNumber,'message'=>'VIES-Fehler: '.($fault ?: 'Prüfung nicht möglich.')];
        }
        $validRaw = strtolower(self::extractXmlTag((string)$response, 'valid'));
        $valid = in_array($validRaw, ['true','1'], true);
        $name = self::cleanRegistryValue(self::extractXmlTag((string)$response, 'name'));
        $address = self::cleanRegistryValue(self::extractXmlTag((string)$response, 'address'), true);
        return [
            'ok'=>true,'valid'=>$valid,'uid'=>$normalized['display'],'country_code'=>$countryCode,'vat_number'=>$vatNumber,
            'name'=>$name,'address'=>$address,'request_date'=>self::extractXmlTag((string)$response, 'requestDate'),
            'message'=>$valid ? 'UID ist laut VIES gültig.' : 'UID ist laut VIES ungültig.',
        ];
    }

    private static function extractXmlTag(string $xml, string $tag): string
    {
        if (preg_match('/<(?:\w+:)?'.preg_quote($tag,'/').'\b[^>]*>(.*?)<\/(?:\w+:)?'.preg_quote($tag,'/').'>/is', $xml, $m)) {
            return html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES|ENT_XML1, 'UTF-8');
        }
        return '';
    }

    private static function cleanRegistryValue(string $value, bool $multiline = false): string
    {
        $value = html_entity_decode($value, ENT_QUOTES|ENT_XML1, 'UTF-8');
        $value = str_replace(["\r\n","\r"], "\n", $value);
        $value = preg_replace('/^[\s\-*]+|[\s\-*]+$/u', '', $value) ?? $value;
        if ($multiline) {
            $lines = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), explode("\n", $value)), static fn($v): bool => $v !== '' && $v !== '---'));
            return implode("\n", $lines);
        }
        return preg_replace('/\s+/u', ' ', trim($value)) ?: '';
    }

    private static function chooseRepresentative(array $rows, string $viesName): array
    {
        $addressCounts = [];
        foreach ($rows as $row) {
            $key = self::normalizeCompare(implode(' ', [$row['AddressLine1'],$row['PostalCode'],$row['City'],$row['CountryID']]));
            $addressCounts[$key] = ($addressCounts[$key] ?? 0) + 1;
        }
        $best = $rows[0]; $bestScore = -PHP_INT_MAX;
        foreach ($rows as $row) {
            $addressKey = self::normalizeCompare(implode(' ', [$row['AddressLine1'],$row['PostalCode'],$row['City'],$row['CountryID']]));
            $score = ($addressCounts[$addressKey] ?? 0) * 1000;
            if ($viesName !== '') { $score += self::similarityScore(self::sourceName($row), $viesName) * 10; }
            $score += min(300, mb_strlen(self::sourceName($row), 'UTF-8'));
            $modified = strtotime((string)$row['SysDateModified']) ?: 0;
            $score += (int)floor($modified / 100000000);
            if ($score > $bestScore) { $bestScore=$score; $best=$row; }
        }
        return $best;
    }

    private static function sourceName(array $row): string
    {
        return trim(preg_replace('/\s+/u', ' ', trim((string)($row['Name1'] ?? '')).' '.trim((string)($row['Name2'] ?? ''))) ?: '');
    }

    private static function createCustomer(PDO $pdo, string $uid, array $row, array $vatResult, int $userId): int
    {
        $number = self::reserveCustomerNumber($pdo);
        $officialName = trim((string)($vatResult['name'] ?? ''));
        $sourceName = self::sourceName($row);
        $name = self::cut($officialName !== '' ? $officialName : ($sourceName !== '' ? $sourceName : 'Shipping.net Unternehmen '.$uid), 255);
        $legalName = self::cut($officialName !== '' ? $officialName : $name, 255);
        $columns = self::tableColumns($pdo, 'customers');
        $data = [
            'main_customer_number'=>$number,'customer_type'=>'customer','status'=>'active','name'=>$name,
            'legal_name'=>$legalName,'uid_number'=>self::cut($uid, 50),
            'street'=>self::cut((string)$row['AddressLine1'],255),'zip'=>self::cut((string)$row['PostalCode'],20),'city'=>self::cut((string)$row['City'],150),
            'country_code'=>self::addressCountryCode((string)$row['CountryID'], substr($uid,0,2)),
            'source'=>'import','sync_status'=>'synced','last_synced_at'=>date('Y-m-d H:i:s'),
            'created_by'=>$userId ?: null,'updated_by'=>$userId ?: null,
        ];
        $insertCols=[]; $placeholders=[]; $params=[];
        foreach ($data as $column=>$value) {
            if (!isset($columns[$column])) { continue; }
            $insertCols[]='`'.$column.'`'; $placeholders[]=':'.$column; $params[':'.$column]=$value;
        }
        foreach (['created_at','updated_at'] as $ts) { if (isset($columns[$ts])) { $insertCols[]='`'.$ts.'`'; $placeholders[]='NOW()'; } }
        $pdo->prepare('INSERT INTO customers ('.implode(',',$insertCols).') VALUES ('.implode(',',$placeholders).')')->execute($params);
        $stmt = $pdo->prepare('SELECT id FROM customers WHERE main_customer_number=:number ORDER BY id DESC LIMIT 1');
        $stmt->execute([':number'=>$number]);
        $id = (int)($stmt->fetchColumn() ?: 0);
        if ($id <= 0) { throw new RuntimeException('Neue Kunden-ID konnte nach dem Import nicht ermittelt werden.'); }
        return $id;
    }

    private static function updateImportedCustomer(PDO $pdo, int $customerId, string $uid, array $row, array $vatResult, int $userId): void
    {
        $officialName = trim((string)($vatResult['name'] ?? ''));
        $sourceName = self::sourceName($row);
        $columns = self::tableColumns($pdo, 'customers');
        $data = [
            'name'=>self::cut($officialName !== '' ? $officialName : $sourceName,255),
            'legal_name'=>$officialName !== '' ? self::cut($officialName,255) : ($sourceName !== '' ? self::cut($sourceName,255) : null),
            'uid_number'=>self::cut($uid,50),'street'=>self::cut((string)$row['AddressLine1'],255),'zip'=>self::cut((string)$row['PostalCode'],20),
            'city'=>self::cut((string)$row['City'],150),'country_code'=>self::addressCountryCode((string)$row['CountryID'], substr($uid,0,2)),
            'sync_status'=>'synced','last_synced_at'=>date('Y-m-d H:i:s'),'updated_by'=>$userId ?: null,
        ];
        $sets=[]; $params=[':id'=>$customerId];
        foreach ($data as $column=>$value) {
            if (!isset($columns[$column]) || $value === null || (is_string($value) && trim($value)==='')) { continue; }
            $sets[]='`'.$column.'`=:'.$column; $params[':'.$column]=$value;
        }
        if (isset($columns['updated_at'])) { $sets[]='updated_at=NOW()'; }
        if ($sets) { $pdo->prepare('UPDATE customers SET '.implode(',',$sets).' WHERE id=:id')->execute($params); }
    }

    private static function createProjectAddress(PDO $pdo, array $customer, string $snNumber, string $orgUnitId, int $userId): int
    {
        $columns = self::tableColumns($pdo, 'customer_addresses');
        $projectName = self::projectAddressName((string)$customer['name'], $snNumber, 255);
        $label = self::projectAddressName((string)$customer['name'], $snNumber, 150);
        $note = self::AUTO_PROJECT_MARKER.' Automatisch aus Shipping.net OrgUnits angelegt. OrgUnit-ID: '.($orgUnitId !== '' ? $orgUnitId : '—');
        $data = [
            'customer_id'=>(int)$customer['id'],'address_type'=>'project','label'=>$label,'name'=>$projectName,
            'street'=>self::cut((string)($customer['street'] ?? ''),255),'zip'=>self::cut((string)($customer['zip'] ?? ''),20),'city'=>self::cut((string)($customer['city'] ?? ''),150),
            'country_code'=>(string)($customer['country_code'] ?? 'AT'),'is_default'=>0,'note'=>$note,
            'created_by'=>$userId ?: null,'updated_by'=>$userId ?: null,
        ];
        $insertCols=[];$ph=[];$params=[];
        foreach($data as $column=>$value){if(!isset($columns[$column]))continue;$insertCols[]='`'.$column.'`';$ph[]=':'.$column;$params[':'.$column]=$value;}
        foreach(['created_at','updated_at'] as $ts){if(isset($columns[$ts])){$insertCols[]='`'.$ts.'`';$ph[]='NOW()';}}
        $pdo->prepare('INSERT INTO customer_addresses ('.implode(',',$insertCols).') VALUES ('.implode(',',$ph).')')->execute($params);
        $stmt=$pdo->prepare('SELECT id FROM customer_addresses WHERE customer_id=:customer_id AND label=:label ORDER BY id DESC LIMIT 1');
        $stmt->execute([':customer_id'=>(int)$customer['id'],':label'=>$label]);
        $id=(int)($stmt->fetchColumn()?:0);
        if($id<=0){throw new RuntimeException('Projektadresse konnte nach dem Import nicht ermittelt werden.');}
        return $id;
    }

    private static function syncAutoProjectAddress(PDO $pdo, int $addressId, array $customer, string $snNumber): void
    {
        $stmt=$pdo->prepare('SELECT id,address_type,note FROM customer_addresses WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$addressId]);
        $address=$stmt->fetch();
        if(!$address || (string)$address['address_type']!=='project' || !str_contains((string)($address['note']??''), self::AUTO_PROJECT_MARKER)){return;}
        $projectName=self::projectAddressName((string)$customer['name'],$snNumber,255);
        $projectLabel=self::projectAddressName((string)$customer['name'],$snNumber,150);
        $pdo->prepare('UPDATE customer_addresses SET label=:label,name=:name,street=:street,zip=:zip,city=:city,country_code=:country_code,updated_at=NOW() WHERE id=:id')->execute([
            ':label'=>$projectLabel,':name'=>$projectName,':street'=>self::cut((string)($customer['street']??''),255),':zip'=>self::cut((string)($customer['zip']??''),20),
            ':city'=>self::cut((string)($customer['city']??''),150),':country_code'=>(string)($customer['country_code']??'AT'),':id'=>$addressId,
        ]);
    }

    private static function deleteEmptyProjectAddress(PDO $pdo, int $addressId): void
    {
        $stmt=$pdo->prepare('SELECT note,address_type FROM customer_addresses WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$addressId]);$row=$stmt->fetch();
        if($row && (string)$row['address_type']==='project' && str_contains((string)($row['note']??''),self::AUTO_PROJECT_MARKER)){
            $pdo->prepare('DELETE FROM customer_addresses WHERE id=:id AND NOT EXISTS (SELECT 1 FROM customer_external_ids WHERE customer_address_id=:id2 AND is_active=1)')->execute([':id'=>$addressId,':id2'=>$addressId]);
        }
    }

    private static function loadCustomerUidMap(PDO $pdo): array
    {
        $map=[];
        $stmt=$pdo->query("SELECT id,uid_number,country_code FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number)<>''");
        foreach($stmt?$stmt->fetchAll():[] as $row){$uid=self::normalizeVat((string)$row['uid_number'],(string)($row['country_code']??''))['display'];if($uid!==''){$map[$uid][]=(int)$row['id'];}}
        return $map;
    }

    private static function customerById(PDO $pdo, int $id): ?array
    {
        $stmt=$pdo->prepare('SELECT * FROM customers WHERE id=:id LIMIT 1');$stmt->execute([':id'=>$id]);return $stmt->fetch()?:null;
    }

    private static function reserveCustomerNumber(PDO $pdo): string
    {
        if (is_callable([\App\Services\CustomerNumberService::class, 'reserveUnique'])) {
            try { $number=(string)\App\Services\CustomerNumberService::reserveUnique($pdo); if($number!==''){return $number;} } catch(Throwable) {}
        }
        for($i=0;$i<100;$i++){
            $candidate='K'.date('ymdHis').($i?'-'.$i:'');
            $stmt=$pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:number');$stmt->execute([':number'=>$candidate]);
            if((int)$stmt->fetchColumn()===0){return $candidate;}
        }
        return 'K'.bin2hex(random_bytes(6));
    }

    private static function sourceComparisonInput(array $row): array
    {
        return ['name'=>self::sourceName($row),'legal_name'=>'','street'=>(string)($row['AddressLine1']??''),'zip'=>(string)($row['PostalCode']??''),'city'=>(string)($row['City']??''),'country_code'=>(string)($row['CountryID']??'')];
    }

    private static function storeVatCheck(PDO $pdo, int $importId, ?int $customerId, string $uid, array $result, array $system, int $userId): void
    {
        if(!self::tableExists($pdo,'customer_vat_checks')){return;}
        $columns=self::tableColumns($pdo,'customer_vat_checks');
        $systemName=trim((string)(($system['legal_name']??'')?:($system['name']??'')));
        $systemAddress=trim(implode(' ',array_filter([(string)($system['street']??''),(string)($system['zip']??''),(string)($system['city']??''),(string)($system['country_code']??'')],static fn($v)=>trim($v)!=='')));
        $viesName=trim((string)($result['name']??''));$viesAddress=trim((string)($result['address']??''));
        $nameScore=self::similarityScore($systemName,$viesName);$addressScore=self::similarityScore($systemAddress,$viesAddress);
        $nameStatus=self::scoreStatus($nameScore,$systemName!==''&&$viesName!=='');$addressStatus=self::scoreStatus($addressScore,$systemAddress!==''&&$viesAddress!=='');
        $overall=empty($result['ok'])||empty($result['valid'])?'invalid':(($viesName===''&&$viesAddress==='')?'limited':(($nameStatus==='critical'||$addressStatus==='critical')?'critical':(($nameStatus==='warning'||$addressStatus==='warning'||$nameStatus==='unknown'||$addressStatus==='unknown')?'warning':'ok')));
        $data=[
            'customer_id'=>$customerId,'uid_input'=>$uid,'uid_checked'=>(string)($result['uid']??$uid),'country_code'=>(string)($result['country_code']??substr($uid,0,2)),
            'vat_number'=>(string)($result['vat_number']??substr($uid,2)),'is_valid'=>!empty($result['valid'])?1:0,'check_ok'=>!empty($result['ok'])?1:0,
            'message'=>(string)($result['message']??''),'vies_name'=>$viesName!==''?$viesName:null,'vies_address'=>$viesAddress!==''?$viesAddress:null,
            'request_date'=>(string)($result['request_date']??''),'name_match_score'=>$nameScore,'address_match_score'=>$addressScore,
            'name_match_status'=>$nameStatus,'address_match_status'=>$addressStatus,'comparison_status'=>$overall,
            'comparison_summary'=>'Firmenname: '.$nameStatus.' ('.$nameScore.'%) · Adresse: '.$addressStatus.' ('.$addressScore.'%)',
            'system_name'=>$systemName,'system_address'=>$systemAddress,'checked_by'=>$userId?:null,
            'raw_json'=>json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'check_source'=>'shippingnet_orgunits','source_import_id'=>$importId,
        ];
        $insertCols=[];$ph=[];$params=[];
        foreach($data as $column=>$value){if(!isset($columns[$column]))continue;$insertCols[]='`'.$column.'`';$ph[]=':'.$column;$params[':'.$column]=$value;}
        foreach(['checked_at','created_at'] as $ts){if(isset($columns[$ts])){$insertCols[]='`'.$ts.'`';$ph[]='NOW()';}}
        try{$pdo->prepare('INSERT INTO customer_vat_checks ('.implode(',',$insertCols).') VALUES ('.implode(',',$ph).')')->execute($params);}catch(Throwable $e){error_log('Shipping.net company VAT report store failed: '.$e->getMessage());}
    }

    private static function normalizeCompare(string $value): string
    {
        $value=mb_strtoupper(html_entity_decode($value,ENT_QUOTES|ENT_HTML5,'UTF-8'),'UTF-8');
        $value=strtr($value,['Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS','&'=>' UND ']);
        $value=preg_replace('/\bSTR\s*\.?\s*/u','STRASSE ',$value)?:$value;
        $value=preg_replace('/\b(STR|STRASSE|STRASZE)\b/u','STRASSE',$value)?:$value;
        $value=preg_replace('/\b(GESMBH|GMBH\.|G\.M\.B\.H\.|MBH)\b/u','GMBH',$value)?:$value;
        $value=preg_replace('/[^A-Z0-9]+/u',' ',$value)?:$value;
        return preg_replace('/\s+/u',' ',trim($value))?:'';
    }

    private static function similarityScore(string $a, string $b): int
    {
        $a=self::normalizeCompare($a);$b=self::normalizeCompare($b);if($a===''||$b===''){return 0;}if($a===$b){return 100;}similar_text($a,$b,$pct);return max(0,min(100,(int)round($pct)));
    }

    private static function scoreStatus(int $score, bool $comparable): string
    {
        if(!$comparable){return 'unknown';}if($score>=92){return 'ok';}if($score>=72){return 'warning';}return 'critical';
    }

    private static function cut(string $value, int $length): string
    {
        return mb_substr(trim($value), 0, max(1, $length), 'UTF-8');
    }

    private static function projectAddressName(string $customerName, string $snNumber, int $maxLength): string
    {
        $suffix = ' - '.trim($snNumber);
        $available = max(1, $maxLength - mb_strlen($suffix, 'UTF-8'));
        return self::cut($customerName, $available).$suffix;
    }

    private static function addressCountryCode(string $sourceCountry, string $uidCountry = ''): string
    {
        $country = CountryNormalizer::normalize($sourceCountry);
        if ($country === '') { $country = CountryNormalizer::normalize($uidCountry); }
        return $country !== '' ? $country : 'AT';
    }

    private static function countryMismatchMessage(array $row): string
    {
        $source=CountryNormalizer::normalize((string)($row['CountryID']??''));$uid=CountryNormalizer::normalize((string)($row['_uid_country']??''));
        $sourceCompare=$source;
        $uidCompare=$uid;
        if($sourceCompare!==''&&$uidCompare!==''&&$sourceCompare!==$uidCompare){return 'Warnung: Land der Adresse '.$source.' weicht vom UID-Länderkennzeichen '.$uid.' ab.';}return '';
    }

    private static function viesStatus(array $result): string
    {
        if(!empty($result['format_only'])){return 'format_only';}if(empty($result['ok'])){return 'unavailable';}if(empty($result['valid'])){return !empty($result['cached'])?'cached_invalid':'invalid';}return !empty($result['cached'])?'cached_valid':'valid';
    }

    private static function createImportRun(PDO $pdo,string $filename,string $storedPath,string $sha,int $size,int $userId): int
    {
        $stmt=$pdo->prepare('INSERT INTO shippingnet_company_import_files (original_filename,stored_path,sha256,file_size,status,started_at,created_by,created_at,updated_at) VALUES (:filename,:stored_path,:sha,:size,"processing",NOW(),:created_by,NOW(),NOW())');
        $stmt->execute([':filename'=>$filename,':stored_path'=>$storedPath,':sha'=>$sha,':size'=>$size,':created_by'=>$userId?:null]);
        $lookup=$pdo->prepare('SELECT id FROM shippingnet_company_import_files WHERE sha256=:sha AND original_filename=:filename ORDER BY id DESC LIMIT 1');$lookup->execute([':sha'=>$sha,':filename'=>$filename]);
        $id=(int)($lookup->fetchColumn()?:0);if($id<=0){throw new RuntimeException('Importlauf konnte nicht angelegt werden.');}return $id;
    }

    private static function finishImportRun(PDO $pdo,int $id,string $status,array $counters,?string $archivePath,?string $errorMessage,?string $errorReference): void
    {
        $sql='UPDATE shippingnet_company_import_files SET status=:status,archive_path=:archive_path,total_rows=:total_rows,eligible_rows=:eligible_rows,unique_uid_count=:unique_uid_count,companies_created=:companies_created,companies_updated=:companies_updated,companies_existing=:companies_existing,project_addresses_created=:project_addresses_created,mappings_created=:mappings_created,mappings_updated=:mappings_updated,skipped_no_uid=:skipped_no_uid,skipped_not_customer=:skipped_not_customer,skipped_inactive=:skipped_inactive,invalid_uid_rows=:invalid_uid_rows,vies_unavailable_rows=:vies_unavailable_rows,warning_rows=:warning_rows,error_rows=:error_rows,error_reference=:error_reference,error_message=:error_message,finished_at=NOW(),updated_at=NOW() WHERE id=:id';
        $params=[':status'=>$status,':archive_path'=>$archivePath,':error_reference'=>$errorReference,':error_message'=>$errorMessage,':id'=>$id];
        foreach(self::emptyCounters() as $key=>$default){$params[':'.$key]=(int)($counters[$key]??0);} $pdo->prepare($sql)->execute($params);
    }

    private static function insertRowReport(PDO $pdo,int $importId,array $row,string $action,string $status,string $viesStatus,?int $customerId,?int $addressId,string $message): void
    {
        $stmt=$pdo->prepare('INSERT INTO shippingnet_company_import_rows (import_file_id,source_row_number,orgunit_id,business_partner_number,uid_input,uid_normalized,source_name,action_code,row_status,vies_status,vies_message,customer_id,customer_address_id,message,source_json,created_at) VALUES (:import_id,:row_no,:orgunit_id,:bp,:uid_input,:uid_normalized,:source_name,:action,:status,:vies_status,:vies_message,:customer_id,:address_id,:message,:source_json,NOW())');
        $stmt->execute([
            ':import_id'=>$importId,':row_no'=>(int)($row['_row_number']??0),':orgunit_id'=>(string)($row['ID']??''),':bp'=>(string)($row['BusinessPartnerNumber']??''),
            ':uid_input'=>(string)($row['VATID']??''),':uid_normalized'=>(string)($row['_uid_normalized']??''),':source_name'=>self::sourceName($row),
            ':action'=>$action,':status'=>$status,':vies_status'=>$viesStatus,':vies_message'=>null,':customer_id'=>$customerId,':address_id'=>$addressId,
            ':message'=>mb_substr($message,0,1000,'UTF-8'),':source_json'=>json_encode(array_filter($row,static fn($k)=>!str_starts_with((string)$k,'_'),ARRAY_FILTER_USE_KEY),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        ]);
    }

    private static function emptyCounters(): array
    {
        return ['total_rows'=>0,'eligible_rows'=>0,'unique_uid_count'=>0,'companies_created'=>0,'companies_updated'=>0,'companies_existing'=>0,'project_addresses_created'=>0,'mappings_created'=>0,'mappings_updated'=>0,'skipped_no_uid'=>0,'skipped_not_customer'=>0,'skipped_inactive'=>0,'invalid_uid_rows'=>0,'vies_unavailable_rows'=>0,'warning_rows'=>0,'error_rows'=>0];
    }

    private static function moveToProcessing(string $file,array $paths,string $original): string
    {
        $target=$paths['processing'].'/'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'_'.$original;self::moveFile($file,$target);return $target;
    }
    private static function moveToArchive(string $file,array $paths,string $original): string
    {
        $dir=$paths['archive'].'/'.date('Y').'/'.date('m');if(!is_dir($dir)&&!@mkdir($dir,0770,true)&&!is_dir($dir)){throw new RuntimeException('Archivordner konnte nicht angelegt werden.');}
        $target=$dir.'/'.date('Ymd_His').'_orgunits_'.$original;self::moveFile($file,$target);return $target;
    }
    private static function moveToError(string $file,array $paths,string $original): string
    {
        $target=$paths['error'].'/'.date('Ymd_His').'_orgunits_'.$original;self::moveFile($file,$target);return $target;
    }
    private static function archiveDuplicate(string $file,array $paths,string $original): void
    {
        $dir=$paths['archive'].'/'.date('Y').'/'.date('m');if(!is_dir($dir)){@mkdir($dir,0770,true);}self::moveFile($file,$dir.'/'.date('Ymd_His').'_duplicate_'.$original);
    }
    private static function moveFile(string $from,string $to): void
    {
        if(@rename($from,$to)){return;}if(@copy($from,$to)){@unlink($from);return;}throw new RuntimeException('Datei konnte nicht verschoben werden: '.basename($from));
    }

    private static function tableExists(PDO $pdo,string $table): bool
    {
        try{$stmt=$pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));return $stmt&&(bool)$stmt->fetchColumn();}catch(Throwable){return false;}
    }
    private static function tableColumns(PDO $pdo,string $table): array
    {
        $out=[];try{$stmt=$pdo->query('SHOW COLUMNS FROM `'.str_replace('`','``',$table).'`');foreach($stmt?$stmt->fetchAll():[] as $row){$out[(string)$row['Field']]=$row;}}catch(Throwable){}return $out;
    }
    private static function errorReference(): string{return 'SNC-'.date('Ymd-His').'-'.strtoupper(bin2hex(random_bytes(2)));}
    private static function diagnostic(Throwable $e): string{return mb_substr(get_class($e).': '.$e->getMessage(),0,1800,'UTF-8');}
}
