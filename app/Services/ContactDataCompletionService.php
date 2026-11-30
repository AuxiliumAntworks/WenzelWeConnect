<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class ContactDataCompletionService
{
    public static function isReady(PDO $pdo): bool
    {
        $ready = self::tableExists($pdo, 'customer_contacts')
            && self::tableExists($pdo, 'contact_data_completion_runs')
            && self::tableExists($pdo, 'contact_data_completion_rows')
            && self::tableExists($pdo, 'contact_data_completion_mail_log');
        if ($ready) {
            self::ensureSchema($pdo);
        }
        return $ready;
    }

    public static function defaultUserSubject(): string
    {
        return 'Kontaktdaten vervollständigen {month}: {contact.count} Kontakt(e)';
    }

    public static function defaultUserBody(): string
    {
        return "Hallo {user.name},\n\nbitte vervollständige die von dir angelegten Ansprechpartner so vollständig wie möglich.\n\nAnrede, Nachname und E-Mail sind Pflicht.\n\nOffene Kontakte:\n{contact.list}\n\nDirekt zur Übersicht:\n{app.url}/system/customer-contacts";
    }

    public static function defaultSuperadminSubject(): string
    {
        return 'Gesamtbericht Kontaktdaten {month}: {incomplete.contacts} offene Kontakt(e)';
    }

    public static function defaultSuperadminBody(): string
    {
        return "Hallo,\n\nanbei die Zusammenfassung der monatlichen Pflichtfeld-Prüfung für Ansprechpartner.\n\nGeprüfte Kontakte: {total.contacts}\nOffene Kontakte: {incomplete.contacts}\nFehlende Anrede: {missing.salutation}\nFehlender Nachname: {missing.last_name}\nFehlende oder ungültige E-Mail: {missing.email}\nBetroffene Ersteller: {user.count}\n\nZusammenfassung nach Ersteller:\n{summary.list}\n\nAnsprechpartner:\n{contact.list}\n\nDirekt zur Übersicht:\n{app.url}/system/customer-contacts";
    }

    public static function run(PDO $pdo, string $source = 'cron', int $userId = 0, bool $force = false): array
    {
        if (!self::isReady($pdo)) {
            throw new RuntimeException('Die Tabellen für die Kontaktdaten-Prüfung fehlen. Bitte Migration 182_contact_data_completion.sql ausführen.');
        }

        $settings = self::settings();
        $month = date('Y-m');
        if ($source === 'cron') {
            if ($settings['enabled'] !== '1') {
                return ['ok' => true, 'skipped' => true, 'reason' => 'disabled'];
            }
            if ((int)date('j') < (int)$settings['day']) {
                return ['ok' => true, 'skipped' => true, 'reason' => 'too_early'];
            }
        }
        if (!$force && self::monthAlreadyCompleted($pdo, $month)) {
            return ['ok' => true, 'skipped' => true, 'reason' => 'already_completed', 'month' => $month];
        }

        $runId = self::createRun($pdo, $month, $source, $userId);
        try {
            $scan = self::collectIncompleteContacts($pdo);
            self::insertRows($pdo, $runId, $scan['rows']);
            self::updateRunScan($pdo, $runId, $scan);

            $creatorReport = self::sendCreatorReports($pdo, $runId, $scan['rows'], $settings);
            $superadminReport = self::sendSuperadminReport($pdo, $runId, $scan, $creatorReport, $settings);
            $status = $creatorReport['failed'] > 0 || $superadminReport['failed'] > 0 ? 'completed_with_errors' : 'completed';
            self::finishRun($pdo, $runId, $scan, $creatorReport, $superadminReport, $status);

            return [
                'ok' => true,
                'run_id' => $runId,
                'month' => $month,
                'status' => $status,
                'total_contacts' => $scan['total_contacts'],
                'incomplete_contacts' => count($scan['rows']),
                'missing_email_count' => $scan['missing_email_count'],
                'missing_phone_count' => $scan['missing_phone_count'],
                'missing_salutation_count' => $scan['missing_salutation_count'],
                'missing_first_name_count' => $scan['missing_first_name_count'],
                'missing_last_name_count' => $scan['missing_last_name_count'],
                'user_mail_sent_count' => $creatorReport['sent'],
                'user_mail_failed_count' => $creatorReport['failed'],
                'superadmin_mail_sent_count' => $superadminReport['sent'],
                'superadmin_mail_failed_count' => $superadminReport['failed'],
            ];
        } catch (Throwable $e) {
            try {
                $stmt = $pdo->prepare('UPDATE contact_data_completion_runs SET status="failed",error_message=:error,finished_at=NOW(),updated_at=NOW() WHERE id=:id');
                $stmt->execute([':error' => $e->getMessage(), ':id' => $runId]);
            } catch (Throwable $updateError) {
                error_log('Contact data completion failed and run status update failed: '.$updateError->getMessage());
            }
            throw $e;
        }
    }

    public static function sendTestMail(PDO $pdo, int $userId): array
    {
        $user = self::userById($pdo, $userId);
        $to = trim((string)($user['email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Der aktuelle Superadmin hat keine gültige E-Mail-Adresse.');
        }

        $settings = self::settings();
        $subject = self::applyTemplate($settings['superadmin_subject'], [
            '{month}' => date('Y-m'),
            '{total.contacts}' => '12',
            '{incomplete.contacts}' => '3',
            '{missing.email}' => '1',
            '{missing.phone}' => '0',
            '{missing.salutation}' => '1',
            '{missing.first_name}' => '0',
            '{missing.last_name}' => '1',
            '{user.count}' => '2',
        ]);
        $body = self::applyTemplate(self::emailOnlyBodyTemplate($settings['superadmin_body']), [
            '{month}' => date('Y-m'),
            '{total.contacts}' => '12',
            '{incomplete.contacts}' => '3',
            '{missing.email}' => '1',
            '{missing.phone}' => '0',
            '{missing.salutation}' => '1',
            '{missing.first_name}' => '0',
            '{missing.last_name}' => '1',
            '{user.count}' => '2',
            '{summary.list}' => "- Max Mustermann: 2 offene Kontakte\n- Erika Beispiel: 1 offener Kontakt",
            '{contact.list}' => "**Max Mustermann**\n[Mustermann, Max](".self::appUrl()."/system/customer-contact/edit?customer_id=1&id=10) · Anrede fehlt, E-Mail fehlt/ungültig\nUnternehmen: Muster GmbH\n---\n[Beispiel, Erika](".self::appUrl()."/system/customer-contact/edit?customer_id=2&id=11) · Nachname fehlt\nUnternehmen: Beispiel AG",
            '{app.url}' => self::appUrl(),
        ]);

        self::sendMail($to, $subject, $body);
        self::logMail($pdo, null, $userId, $to, 'test', $subject, $body, 'sent', '');
        return ['ok' => true, 'to' => $to];
    }

    public static function sendReportToUser(PDO $pdo, int $userId): array
    {
        if (!self::isReady($pdo)) {
            throw new RuntimeException('Die Tabellen für die Kontaktdaten-Prüfung fehlen. Bitte Migration 182_contact_data_completion.sql ausführen.');
        }

        $user = self::userById($pdo, $userId);
        $to = trim((string)($user['email'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Der aktuelle Superadmin hat keine gültige E-Mail-Adresse.');
        }

        $settings = self::settings();
        $scan = self::collectIncompleteContacts($pdo);
        if (count($scan['rows']) === 0) {
            return [
                'ok' => true,
                'skipped' => true,
                'reason' => 'no_open_contacts',
                'to' => $to,
                'total_contacts' => $scan['total_contacts'],
                'incomplete_contacts' => 0,
            ];
        }
        $map = [
            '{month}' => date('Y-m'),
            '{total.contacts}' => (string)$scan['total_contacts'],
            '{incomplete.contacts}' => (string)count($scan['rows']),
            '{missing.email}' => (string)$scan['missing_email_count'],
            '{missing.phone}' => (string)$scan['missing_phone_count'],
            '{missing.salutation}' => (string)$scan['missing_salutation_count'],
            '{missing.first_name}' => (string)$scan['missing_first_name_count'],
            '{missing.last_name}' => (string)$scan['missing_last_name_count'],
            '{user.count}' => (string)count($scan['by_user']),
            '{summary.list}' => self::summaryListText($pdo, $scan),
            '{contact.list}' => self::contactListGroupedText($pdo, $scan),
            '{app.url}' => self::appUrl(),
        ];
        $subject = self::applyTemplate($settings['superadmin_subject'], $map);
        $body = self::applyTemplate(self::reportBodyTemplate($settings['superadmin_body']), $map);

        try {
            self::sendMail($to, $subject, $body);
            self::logMail($pdo, null, $userId, $to, 'report_to_self', $subject, $body, 'sent', '');
        } catch (Throwable $e) {
            self::logMail($pdo, null, $userId, $to, 'report_to_self', $subject, $body, 'failed', $e->getMessage());
            throw $e;
        }

        return [
            'ok' => true,
            'to' => $to,
            'total_contacts' => $scan['total_contacts'],
            'incomplete_contacts' => count($scan['rows']),
        ];
    }

    public static function runs(PDO $pdo, int $limit = 24): array
    {
        if (!self::isReady($pdo)) {
            return [];
        }
        self::markStaleRunsFailed($pdo);
        $stmt = $pdo->prepare('SELECT * FROM contact_data_completion_runs ORDER BY started_at DESC, id DESC LIMIT '.max(1, min(200, $limit)));
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function statusLabel(string $status): string
    {
        return [
            'running' => 'läuft',
            'completed' => 'abgeschlossen',
            'completed_with_errors' => 'abgeschlossen mit Fehlern',
            'failed' => 'fehlgeschlagen',
        ][$status] ?? $status;
    }

    private static function createRun(PDO $pdo, string $month, string $source, int $userId): int
    {
        $stmt = $pdo->prepare('INSERT INTO contact_data_completion_runs (run_month,trigger_source,status,started_at,created_by,created_at,updated_at) VALUES (:month,:source,"running",NOW(),:user_id,NOW(),NOW())');
        $stmt->execute([':month' => $month, ':source' => $source, ':user_id' => $userId > 0 ? $userId : null]);
        return (int)$pdo->lastInsertId();
    }

    private static function monthAlreadyCompleted(PDO $pdo, string $month): bool
    {
        $stmt = $pdo->prepare("SELECT id FROM contact_data_completion_runs WHERE run_month=:month AND status IN ('completed','completed_with_errors') ORDER BY id DESC LIMIT 1");
        $stmt->execute([':month' => $month]);
        return (bool)$stmt->fetchColumn();
    }

    private static function updateRunScan(PDO $pdo, int $runId, array $scan): void
    {
        $stmt = $pdo->prepare('UPDATE contact_data_completion_runs SET total_contacts=:total,incomplete_contacts=:incomplete,missing_email_count=:missing_email,missing_phone_count=:missing_phone,missing_salutation_count=:missing_salutation,missing_first_name_count=:missing_first_name,missing_last_name_count=:missing_last_name,created_user_count=:users,updated_at=NOW() WHERE id=:id');
        $stmt->execute([
            ':total' => $scan['total_contacts'],
            ':incomplete' => count($scan['rows']),
            ':missing_email' => $scan['missing_email_count'],
            ':missing_phone' => $scan['missing_phone_count'],
            ':missing_salutation' => $scan['missing_salutation_count'],
            ':missing_first_name' => $scan['missing_first_name_count'],
            ':missing_last_name' => $scan['missing_last_name_count'],
            ':users' => count($scan['by_user']),
            ':id' => $runId,
        ]);
    }

    private static function finishRun(PDO $pdo, int $runId, array $scan, array $creatorReport, array $superadminReport, string $status): void
    {
        $stmt = $pdo->prepare('UPDATE contact_data_completion_runs SET status=:status,total_contacts=:total,incomplete_contacts=:incomplete,missing_email_count=:missing_email,missing_phone_count=:missing_phone,missing_salutation_count=:missing_salutation,missing_first_name_count=:missing_first_name,missing_last_name_count=:missing_last_name,created_user_count=:users,user_mail_status=:user_status,user_mail_sent_count=:sent,user_mail_failed_count=:failed,superadmin_mail_status=:super_status,superadmin_mail_recipients=:super_recipients,superadmin_mail_sent_at=:super_sent,finished_at=NOW(),updated_at=NOW() WHERE id=:id');
        $stmt->execute([
            ':status' => $status,
            ':total' => $scan['total_contacts'],
            ':incomplete' => count($scan['rows']),
            ':missing_email' => $scan['missing_email_count'],
            ':missing_phone' => $scan['missing_phone_count'],
            ':missing_salutation' => $scan['missing_salutation_count'],
            ':missing_first_name' => $scan['missing_first_name_count'],
            ':missing_last_name' => $scan['missing_last_name_count'],
            ':users' => count($scan['by_user']),
            ':user_status' => $creatorReport['status'],
            ':sent' => $creatorReport['sent'],
            ':failed' => $creatorReport['failed'],
            ':super_status' => $superadminReport['status'],
            ':super_recipients' => implode(', ', $superadminReport['recipients']),
            ':super_sent' => $superadminReport['sent'] > 0 ? date('Y-m-d H:i:s') : null,
            ':id' => $runId,
        ]);
    }

    private static function markStaleRunsFailed(PDO $pdo): void
    {
        try {
            $stmt = $pdo->prepare('UPDATE contact_data_completion_runs SET status="failed",error_message=COALESCE(NULLIF(error_message,""),"Lauf wurde nicht abgeschlossen. Bitte Mailversand/Server-Log prüfen."),finished_at=NOW(),updated_at=NOW() WHERE status="running" AND started_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
            $stmt->execute();
        } catch (Throwable $e) {
            error_log('Contact data completion stale run cleanup failed: '.$e->getMessage());
        }
    }

    private static function collectIncompleteContacts(PDO $pdo): array
    {
        $sql = "SELECT cc.id,cc.customer_id,cc.created_by,cc.created_by AS owner_user_id,cc.salutation,cc.title,cc.first_name,cc.last_name,cc.email,cc.phone,cc.mobile,c.name AS customer_name,u.name AS creator_name,u.email AS creator_email
            FROM customer_contacts cc
            LEFT JOIN customers c ON c.id=cc.customer_id
            LEFT JOIN users u ON u.id=cc.created_by
            WHERE COALESCE(cc.status,'active')<>'archived'
            ORDER BY u.name,u.email,c.name,cc.last_name,cc.first_name,cc.id";
        $stmt = $pdo->query($sql);
        $items = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        $rows = [];
        $byUser = [];
        $missingEmail = 0;
        $missingPhone = 0;
        $missingSalutation = 0;
        $missingLastName = 0;

        foreach ($items as $row) {
            $salutation = trim((string)($row['salutation'] ?? ''));
            $lastName = trim((string)($row['last_name'] ?? ''));
            $email = trim((string)($row['email'] ?? ''));
            $salutationMissing = $salutation === '';
            $lastNameMissing = $lastName === '';
            $emailMissing = $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL);
            if (!$salutationMissing && !$lastNameMissing && !$emailMissing) {
                continue;
            }
            if ($salutationMissing) { $missingSalutation++; }
            if ($lastNameMissing) { $missingLastName++; }
            if ($emailMissing) { $missingEmail++; }
            $row['contact_name'] = self::contactName($row);
            $row['missing_salutation'] = $salutationMissing ? 1 : 0;
            $row['missing_first_name'] = 0; // Retain the historical schema; first name is optional.
            $row['missing_last_name'] = $lastNameMissing ? 1 : 0;
            $row['missing_email'] = $emailMissing ? 1 : 0;
            $row['missing_phone'] = 0;
            $row['message'] = implode(', ', self::missingLabels($row));
            $rows[] = $row;
            $ownerUserId = (int)($row['owner_user_id'] ?? $row['created_by'] ?? 0);
            if ($ownerUserId > 0) {
                $byUser[$ownerUserId][] = $row;
            }
        }

        return [
            'total_contacts' => count($items),
            'rows' => $rows,
            'by_user' => $byUser,
            'missing_email_count' => $missingEmail,
            'missing_phone_count' => $missingPhone,
            'missing_salutation_count' => $missingSalutation,
            'missing_first_name_count' => 0,
            'missing_last_name_count' => $missingLastName,
        ];
    }

    private static function insertRows(PDO $pdo, int $runId, array $rows): void
    {
        if (!$rows) {
            return;
        }
        $stmt = $pdo->prepare('INSERT INTO contact_data_completion_rows (run_id,contact_id,customer_id,created_by,customer_name,contact_name,email,phone,mobile,missing_email,missing_phone,missing_salutation,missing_first_name,missing_last_name,completion_status,message,created_at) VALUES (:run_id,:contact_id,:customer_id,:created_by,:customer_name,:contact_name,:email,:phone,:mobile,:missing_email,:missing_phone,:missing_salutation,:missing_first_name,:missing_last_name,"incomplete",:message,NOW())');
        foreach ($rows as $row) {
            $stmt->execute([
                ':run_id' => $runId,
                ':contact_id' => (int)$row['id'],
                ':customer_id' => (int)($row['customer_id'] ?? 0) ?: null,
                ':created_by' => (int)($row['created_by'] ?? 0) ?: null,
                ':customer_name' => (string)($row['customer_name'] ?? ''),
                ':contact_name' => (string)($row['contact_name'] ?? ''),
                ':email' => (string)($row['email'] ?? ''),
                ':phone' => (string)($row['phone'] ?? ''),
                ':mobile' => (string)($row['mobile'] ?? ''),
                ':missing_email' => (int)$row['missing_email'],
                ':missing_phone' => (int)$row['missing_phone'],
                ':missing_salutation' => (int)$row['missing_salutation'],
                ':missing_first_name' => (int)$row['missing_first_name'],
                ':missing_last_name' => (int)$row['missing_last_name'],
                ':message' => (string)$row['message'],
            ]);
        }
    }

    private static function sendCreatorReports(PDO $pdo, int $runId, array $rows, array $settings): array
    {
        $byUser = [];
        foreach ($rows as $row) {
            // Der Datensatzinhaber bleibt der ursprüngliche Ersteller. Eine spätere
            // Bearbeitung durch einen anderen Benutzer ändert die Verantwortung nicht.
            $userId = (int)($row['owner_user_id'] ?? $row['created_by'] ?? 0);
            if ($userId > 0) {
                $byUser[$userId][] = $row;
            }
        }

        $sent = 0;
        $failed = 0;
        $mailTenants = self::recipientTenants($pdo, array_keys($byUser));
        foreach ($byUser as $userId => $userRows) {
            $user = self::userById($pdo, $userId);
            $to = trim((string)($user['email'] ?? ''));
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $failed++;
                self::logMail($pdo, $runId, $userId, $to ?: '(keine E-Mail)', 'user', $settings['user_subject'], '', 'failed', 'Benutzer hat keine gültige E-Mail-Adresse.');
                continue;
            }
            if (!UserNotificationPreferenceService::allowsEmail($pdo,$to,'operational_report')) { continue; }
            $missingEmail = self::countFlag($userRows, 'missing_email');
            $map = [
                '{month}' => date('Y-m'),
                '{user.name}' => (string)($user['name'] ?? 'Benutzer'),
                '{contact.count}' => (string)count($userRows),
                '{missing.email}' => (string)$missingEmail,
                '{missing.phone}' => '0',
                '{missing.salutation}' => (string)self::countFlag($userRows, 'missing_salutation'),
                '{missing.first_name}' => (string)self::countFlag($userRows, 'missing_first_name'),
                '{missing.last_name}' => (string)self::countFlag($userRows, 'missing_last_name'),
                '{contact.list}' => self::contactListText($userRows),
                '{app.url}' => self::appUrl(),
            ];
            $subject = self::applyTemplate($settings['user_subject'], $map);
            $body = self::applyTemplate(self::emailOnlyBodyTemplate($settings['user_body']), $map);
            try {
                // GM-5 (28.11.2026, Nutzerentscheidung A9): Absender, Archiv-BCC und Rahmen des Mandanten des Empfängers.
                $mailTenant = $mailTenants[(int)$userId] ?? 0;
                if ($mailTenant > 0) { TenantMailTemplateStore::within($pdo, $mailTenant, static fn() => self::sendMail($to, $subject, $body)); }
                else { self::sendMail($to, $subject, $body); }
                $sent++;
                self::logMail($pdo, $runId, $userId, $to, 'user', $subject, $body, 'sent', '');
            } catch (Throwable $e) {
                $failed++;
                self::logMail($pdo, $runId, $userId, $to, 'user', $subject, $body, 'failed', $e->getMessage());
            }
        }

        return ['status' => $failed > 0 ? 'failed' : ($sent > 0 ? 'sent' : 'none'), 'sent' => $sent, 'failed' => $failed];
    }

    private static function sendSuperadminReport(PDO $pdo, int $runId, array $scan, array $creatorReport, array $settings): array
    {
        if (count($scan['rows'] ?? []) === 0) {
            return ['status' => 'none', 'sent' => 0, 'failed' => 0, 'recipients' => [], 'reason' => 'no_open_contacts'];
        }
        $recipients = self::superadminRecipients($pdo, (string)($settings['report_recipients'] ?? ''));
        if (!$recipients) {
            self::logMail($pdo, $runId, null, '(keine Empfänger)', 'superadmin', $settings['superadmin_subject'], '', 'failed', 'Kein gültiger Empfänger für den Kontaktdaten-Gesamtbericht gefunden.');
            return ['status' => 'failed', 'sent' => 0, 'failed' => 1, 'recipients' => []];
        }

        $map = [
            '{month}' => date('Y-m'),
            '{total.contacts}' => (string)$scan['total_contacts'],
            '{incomplete.contacts}' => (string)count($scan['rows']),
            '{missing.email}' => (string)$scan['missing_email_count'],
            '{missing.phone}' => (string)$scan['missing_phone_count'],
            '{missing.salutation}' => (string)$scan['missing_salutation_count'],
            '{missing.first_name}' => (string)$scan['missing_first_name_count'],
            '{missing.last_name}' => (string)$scan['missing_last_name_count'],
            '{user.count}' => (string)count($scan['by_user']),
            '{summary.list}' => self::summaryListText($pdo, $scan),
            '{contact.list}' => self::contactListGroupedText($pdo, $scan),
            '{app.url}' => self::appUrl(),
        ];
        $subject = self::applyTemplate($settings['superadmin_subject'], $map);
        $body = self::applyTemplate(self::reportBodyTemplate($settings['superadmin_body']), $map);

        $sent = 0;
        $failed = 0;
        foreach ($recipients as $recipient) {
            if (!UserNotificationPreferenceService::allowsEmail($pdo,(string)$recipient['email'],'operational_report')) { continue; }
            try {
                self::sendMail($recipient['email'], $subject, $body);
                $sent++;
                self::logMail($pdo, $runId, (int)($recipient['id'] ?? 0) > 0 ? (int)$recipient['id'] : null, $recipient['email'], 'superadmin', $subject, $body, 'sent', '');
            } catch (Throwable $e) {
                $failed++;
                self::logMail($pdo, $runId, (int)($recipient['id'] ?? 0) > 0 ? (int)$recipient['id'] : null, $recipient['email'], 'superadmin', $subject, $body, 'failed', $e->getMessage());
            }
        }

        return [
            'status' => $failed > 0 ? 'failed' : 'sent',
            'sent' => $sent,
            'failed' => $failed,
            'recipients' => array_map(static fn(array $r): string => $r['email'], $recipients),
        ];
    }

    private static function settings(): array
    {
        return [
            'enabled' => self::setting('contact_data_completion_enabled', '1'),
            'day' => (string)max(1, min(28, (int)self::setting('contact_data_completion_day', '1'))),
            'user_subject' => self::setting('contact_data_completion_user_subject', self::defaultUserSubject()),
            'user_body' => self::setting('contact_data_completion_user_body', self::defaultUserBody()),
            'superadmin_subject' => self::setting('contact_data_completion_superadmin_subject', self::defaultSuperadminSubject()),
            'superadmin_body' => self::setting('contact_data_completion_superadmin_body', self::defaultSuperadminBody()),
            'report_recipients' => self::setting('contact_data_completion_report_recipients', ''),
        ];
    }

    /**
     * Mail tenant per recipient (Nutzerentscheidung A9, 28.11.2026): the legacy owner if the user is an active member there,
     * otherwise the active membership with the lowest tenant id; 0 = none (previous values). One query for all recipients.
     * @param list<int> $userIds @return array<int,int>
     */
    private static function recipientTenants(PDO $pdo, array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
        if (!$userIds || !\App\Core\DatabaseSchema::tableExists($pdo, 'user_tenant_memberships')) { return []; }
        $legacy = \App\Core\DatabaseSchema::tableExists($pdo, 'tenant_operation_primary') ? \App\Tenancy\TenantLegacyOwner::id($pdo) : 0;
        $stmt = $pdo->prepare("SELECT user_id, tenant_id FROM user_tenant_memberships WHERE status='active' AND user_id IN (".implode(',', array_fill(0, count($userIds), '?')).") ORDER BY user_id, tenant_id");
        $stmt->execute($userIds);
        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $user = (int)$row['user_id']; $tenant = (int)$row['tenant_id'];
            if (!isset($result[$user]) || $tenant === $legacy) { $result[$user] = $tenant; }
        }
        return $result;
    }

    private static function setting(string $key, string $default): string
    {
        return is_callable('App\\Services\\SettingsReader::offer') ? (string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $key, $default) : $default;
    }

    private static function sendMail(string $to, string $subject, string $bodyText): void
    {
        $fromEmail = self::setting('offer_mail_from_email', 'angebote@wenzel-logistics.com');
        $fromName = self::setting('offer_mail_from_name', 'Wenzel Logistics');
        $replyTo = self::setting('offer_mail_reply_to_email', $fromEmail);
        $bcc = trim(self::setting('offer_mail_archive_bcc', ''));
        $body = '<div style="'.self::mailBaseStyle().'">'.self::mailTextToHtml($bodyText).'</div>';
        if (!is_callable([\App\Services\MailDeliveryService::class, 'text'])) {
            throw new RuntimeException('Mailfunktion \App\Services\MailDeliveryService::text ist nicht verfügbar.');
        }
        if (!\App\Services\MailDeliveryService::text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', $bcc, true)) {
            throw new RuntimeException('Mail konnte nicht übergeben werden.');
        }
    }

    private static function logMail(PDO $pdo, ?int $runId, ?int $userId, string $to, string $type, string $subject, string $body, string $status, string $error): void
    {
        if (!self::tableExists($pdo, 'contact_data_completion_mail_log')) {
            return;
        }
        $stmt = $pdo->prepare('INSERT INTO contact_data_completion_mail_log (run_id,user_id,to_email,recipient_type,subject,body,status,error_message,sent_at,created_at) VALUES (:run_id,:user_id,:to_email,:type,:subject,:body,:status,:error,:sent_at,NOW())');
        $stmt->execute([
            ':run_id' => $runId,
            ':user_id' => $userId,
            ':to_email' => $to,
            ':type' => $type,
            ':subject' => $subject,
            ':body' => $body,
            ':status' => $status,
            ':error' => $error,
            ':sent_at' => $status === 'sent' ? date('Y-m-d H:i:s') : null,
        ]);
    }

    private static function userById(PDO $pdo, int $userId): array
    {
        if ($userId <= 0 || !self::tableExists($pdo, 'users')) {
            return [];
        }
        $stmt = $pdo->prepare('SELECT id,name,email FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private static function superadminRecipients(PDO $pdo, string $configuredRecipients = ''): array
    {
        if (!self::tableExists($pdo, 'users')) {
            return self::configuredReportRecipients($configuredRecipients, []);
        }
        $configured = self::configuredReportRecipients($configuredRecipients, []);
        if ($configured) {
            $usersByEmail = [];
            try {
                $stmt = $pdo->query("SELECT id,name,email FROM users WHERE email IS NOT NULL AND TRIM(email)<>''");
                foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) ?: [] as $user) {
                    $emailKey = mb_strtolower(trim((string)($user['email'] ?? '')), 'UTF-8');
                    if ($emailKey !== '') { $usersByEmail[$emailKey] = $user; }
                }
            } catch (Throwable) {
                $usersByEmail = [];
            }
            return self::configuredReportRecipients($configuredRecipients, $usersByEmail);
        }
        try {
            if (self::tableExists($pdo, 'user_roles') && self::tableExists($pdo, 'roles')) {
                $stmt = $pdo->query("SELECT DISTINCT u.id,u.name,u.email
                    FROM users u
                    JOIN user_roles ur ON ur.user_id=u.id
                    JOIN roles r ON r.id=ur.role_id
                    WHERE COALESCE(u.status,'active')='active'
                      AND (r.code='superadmin' OR r.name='Superadmin')
                    ORDER BY u.name,u.email");
                $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
            } else {
                $rows = [];
            }
        } catch (Throwable) {
            $rows = [];
        }
        return array_values(array_filter($rows, static fn(array $row): bool => filter_var(trim((string)($row['email'] ?? '')), FILTER_VALIDATE_EMAIL) !== false));
    }

    private static function configuredReportRecipients(string $value, array $usersByEmail): array
    {
        $recipients = [];
        foreach (preg_split('/[\s,;]+/u', trim($value)) ?: [] as $email) {
            $email = trim($email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { continue; }
            $key = mb_strtolower($email, 'UTF-8');
            if (isset($recipients[$key])) { continue; }
            $user = $usersByEmail[$key] ?? [];
            $recipients[$key] = [
                'id'=>(int)($user['id'] ?? 0),
                'name'=>(string)($user['name'] ?? ''),
                'email'=>$email,
            ];
        }
        return array_values($recipients);
    }

    private static function contactName(array $row): string
    {
        $title = trim((string)($row['title'] ?? ''));
        $first = trim((string)($row['first_name'] ?? ''));
        $last = trim((string)($row['last_name'] ?? ''));
        if ($title !== '' && $last !== '') {
            $last = $title.' '.$last;
        }
        $name = trim($last.($first !== '' ? ', '.$first : ''));
        if ($name === '') {
            $name = trim($title.' '.$first);
        }
        return $name !== '' ? $name : 'Ohne Namen';
    }

    private static function contactListText(array $rows): string
    {
        $entries = [];
        foreach ($rows as $row) {
            $parts = self::missingLabels($row);
            $url = self::appUrl().'/system/customer-contact/edit?customer_id='.(int)($row['customer_id'] ?? 0).'&id='.(int)($row['id'] ?? 0);
            $contact = '['.(string)($row['contact_name'] ?? 'Ohne Namen').']('.$url.')';
            $status = $parts ? ' · '.implode(', ', $parts) : '';
            $company = trim((string)($row['customer_name'] ?? '')) ?: 'Ohne Unternehmen';
            $entries[] = $contact.$status."\nUnternehmen: ".$company;
        }
        return $entries ? implode("\n---\n", $entries) : '- Keine offenen Kontakte.';
    }

    private static function contactListGroupedText(PDO $pdo, array $scan): string
    {
        $sections = [];
        $coveredContactIds = [];
        foreach (($scan['by_user'] ?? []) as $userId => $rows) {
            $user = self::userById($pdo, (int)$userId);
            $userName = trim((string)($user['name'] ?? '')) ?: 'Benutzer #'.$userId;
            $sections[] = '**'.$userName."**\n".self::contactListText($rows);
            foreach ($rows as $row) {
                $coveredContactIds[(int)($row['id'] ?? 0)] = true;
            }
        }

        $withoutUser = [];
        foreach (($scan['rows'] ?? []) as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id > 0 && !isset($coveredContactIds[$id])) {
                $withoutUser[] = $row;
            }
        }
        if ($withoutUser) {
            $sections[] = "**Ohne zugeordneten Ersteller**\n".self::contactListText($withoutUser);
        }

        return $sections ? implode("\n\n", $sections) : '- Keine offenen Kontakte.';
    }

    private static function reportBodyTemplate(string $template): string
    {
        $template = self::emailOnlyBodyTemplate($template);
        if (str_contains($template, '{contact.list}')) {
            return $template;
        }
        return rtrim($template)."\n\nAnsprechpartner:\n{contact.list}";
    }

    /** Normalize only obsolete standard wording; preserve other custom template content. */
    public static function normalizeFirstNameRequirement(string $template): string
    {
        $template = str_replace('Anrede, Vorname, Nachname und E-Mail', 'Anrede, Nachname und E-Mail', $template);
        $template = (string)preg_replace('/^[ \t]*Fehlender Vorname: \{missing\.first_name\}[ \t]*(?:\r?\n|$)/m', '', $template);
        return $template;
    }

    private static function emailOnlyBodyTemplate(string $template): string
    {
        $template = str_replace(' Telefon ist optional, aber empfehlenswert.', '', $template);
        $template = str_replace('Telefon ist optional, aber empfehlenswert.', '', $template);
        $template = str_replace('E-Mail ist Pflicht.', 'Anrede, Nachname und E-Mail sind Pflicht.', $template);
        $template = str_replace('monatlichen E-Mail-Prüfung', 'monatlichen Pflichtfeld-Prüfung', $template);
        $template = (string)preg_replace('/^.*\{missing\.phone\}.*(?:\R|$)/mi', '', $template);
        $template = (string)preg_replace('/^.*Telefon\/Mobil fehlt.*(?:\R|$)/mi', '', $template);
        return self::normalizeFirstNameRequirement(trim($template));
    }

    private static function ensureSchema(PDO $pdo): void
    {
        $runColumns = self::tableColumns($pdo, 'contact_data_completion_runs');
        $runDefinitions = [
            'missing_salutation_count' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER missing_phone_count',
            'missing_first_name_count' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER missing_salutation_count',
            'missing_last_name_count' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER missing_first_name_count',
        ];
        self::addMissingColumns($pdo, 'contact_data_completion_runs', $runColumns, $runDefinitions);

        $rowColumns = self::tableColumns($pdo, 'contact_data_completion_rows');
        $rowDefinitions = [
            'missing_salutation' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER missing_phone',
            'missing_first_name' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER missing_salutation',
            'missing_last_name' => 'TINYINT(1) NOT NULL DEFAULT 0 AFTER missing_first_name',
        ];
        self::addMissingColumns($pdo, 'contact_data_completion_rows', $rowColumns, $rowDefinitions);
    }

    private static function addMissingColumns(PDO $pdo, string $table, array $columns, array $definitions): void
    {
        foreach ($definitions as $column => $definition) {
            if (isset($columns[$column])) {
                continue;
            }
            try {
                $pdo->exec('ALTER TABLE `'.str_replace('`', '``', $table).'` ADD COLUMN `'.str_replace('`', '``', $column).'` '.$definition);
                $columns[$column] = true;
            } catch (Throwable $e) {
                error_log('Contact data completion schema ensure failed for '.$table.'.'.$column.': '.$e->getMessage());
            }
        }
    }

    private static function mailTextToHtml(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaped = preg_replace_callback('~\[([^\]]+)\]\((https?://[^)\s<]+)\)~', static function (array $match): string {
            $label = $match[1];
            $url = $match[2];
            return '<a href="'.$url.'" target="_blank" rel="noopener">'.$label.'</a>';
        }, $escaped);
        $linked = preg_replace_callback('~(?<!href=")https?://[^\s<"]+~', static function (array $match): string {
            $url = $match[0];
            return '<a href="'.$url.'" target="_blank" rel="noopener">'.$url.'</a>';
        }, $escaped);
        $linked = (string)preg_replace('~\*\*([^*\r\n]+)\*\*~', '<strong>$1</strong>', (string)$linked);
        $linked = (string)preg_replace('~^\s*---\s*$~m', '__WENZEL_MAIL_SEPARATOR__', $linked);
        $html = nl2br((string)$linked);
        return str_replace(
            '__WENZEL_MAIL_SEPARATOR__',
            '<hr style="border:0;border-top:1px solid #d9e1ea;margin:10px 0;">',
            $html
        );
    }

    private static function mailBaseStyle(): string
    {
        $raw = str_replace(',', '.', trim(self::setting('offer_mail_font_size_pt', '10.5')));
        $size = is_numeric($raw) ? max(8.0, min(14.0, (float)$raw)) : 10.5;
        $cssSize = rtrim(rtrim(number_format($size, 1, '.', ''), '0'), '.').'pt';
        return 'font-family:Montserrat,Arial,sans-serif;font-size:'.$cssSize.';line-height:1.58;color:#111429';
    }

    private static function summaryListText(PDO $pdo, array $scan): string
    {
        $summaryRows = [];
        foreach (($scan['by_user'] ?? []) as $userId => $rows) {
            $user = self::userById($pdo, (int)$userId);
            $summaryRows[] = '- '.((string)($user['name'] ?? 'Benutzer #'.$userId)).': '.count($rows).' offene Kontakte, Anrede '.self::countFlag($rows, 'missing_salutation').', Nachname '.self::countFlag($rows, 'missing_last_name').', E-Mail '.self::countFlag($rows, 'missing_email');
        }
        if (!$summaryRows && !empty($scan['rows'])) {
            $summaryRows[] = '- Kontakte ohne gültigen Ersteller: '.count($scan['rows']).' offene Kontakte';
        }
        if (!$summaryRows) {
            $summaryRows[] = '- Keine offenen Kontakte.';
        }
        return implode("\n", $summaryRows);
    }

    private static function missingLabels(array $row): array
    {
        $labels = [];
        if ((int)($row['missing_salutation'] ?? 0) === 1) { $labels[] = 'Anrede fehlt'; }
        if ((int)($row['missing_first_name'] ?? 0) === 1) { $labels[] = 'Vorname fehlt'; }
        if ((int)($row['missing_last_name'] ?? 0) === 1) { $labels[] = 'Nachname fehlt'; }
        if ((int)($row['missing_email'] ?? 0) === 1) { $labels[] = 'E-Mail fehlt/ungültig'; }
        return $labels;
    }

    private static function countFlag(array $rows, string $flag): int
    {
        $count = 0;
        foreach ($rows as $row) {
            if ((int)($row[$flag] ?? 0) === 1) {
                $count++;
            }
        }
        return $count;
    }

    private static function applyTemplate(string $template, array $map): string
    {
        return strtr($template, $map);
    }

    private static function appUrl(): string
    {
        $base = self::setting('app_base_url', self::setting('app_url', 'https://weconnect.wenzel-logistics.com'));
        return rtrim($base !== '' ? $base : 'https://weconnect.wenzel-logistics.com', '/');
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        if (is_callable('App\\Core\\DatabaseSchema::cachedTableExists')) {
            return \App\Core\DatabaseSchema::cachedTableExists($pdo, $table);
        }
        try {
            $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
            $stmt->execute([$table]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable) {
            return false;
        }
    }

    private static function tableColumns(PDO $pdo, string $table): array
    {
        try {
            $stmt = $pdo->query('SHOW COLUMNS FROM `'.str_replace('`', '``', $table).'`');
            $rows = $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
        } catch (Throwable) {
            return [];
        }
        $columns = [];
        foreach ($rows as $row) {
            $name = (string)($row['Field'] ?? '');
            if ($name !== '') {
                $columns[$name] = true;
            }
        }
        return $columns;
    }
}
