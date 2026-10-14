<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class OfferReminderScheduleService
{
    public static function deliverySql(PDO $pdo, string $offerAlias = 'o'): string {
        $a = preg_replace('/[^a-zA-Z0-9_]/', '', $offerAlias);
        if ($a === '') { $a = 'o'; }
        $parts = [];
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at')) { $parts[] = 'NULLIF('.$a.'.delivered_at,"")'; }
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'sent_at')) { $parts[] = 'NULLIF('.$a.'.sent_at,"")'; }
        // v457: Fallback auf Versandprotokoll. In bestehenden Datenständen ist das Angebot oft korrekt protokolliert,
        // aber offers.sent_at/delivered_at fehlt oder wurde durch alte Statuslogik nicht gesetzt.
        if (DatabaseSchema::tableExists($pdo, 'offer_mail_log')) {
            $parts[] = '(SELECT MIN(oml.created_at) FROM offer_mail_log oml WHERE oml.offer_id='.$a.'.id AND oml.status="sent")';
        }
        if (!$parts) { return 'NULL'; }
        return count($parts) === 1 ? $parts[0] : 'COALESCE('.implode(',', $parts).')';
    }

    public static function statusSql(PDO $pdo, string $reminderType, string $offerAlias = 'o'): string {
        $a = preg_replace('/[^a-zA-Z0-9_]/', '', $offerAlias);
        if ($a === '') { $a = 'o'; }
        $fallback = self::openStatusSql($a);
        if (!DatabaseSchema::tableExists($pdo, 'offer_statuses')) { return $fallback; }
        \App\Services\OfferStatusSchemaService::seed($pdo);
        $column = $reminderType === 'customer' ? 'reminder_customer_enabled' : 'reminder_sales_enabled';
        try {
            // v459: Statuswerte im Bestand sind nicht zwingend sauber normalisiert.
            // Deshalb werden technischer Schlüssel, Bezeichnung und normalisierte Varianten akzeptiert.
            $rows = $pdo->query('SELECT status_key, label FROM offer_statuses WHERE is_active=1 AND is_final=0 AND '.$column.'=1 ORDER BY sort_order, label')->fetchAll();
            $values = [];
            foreach ($rows as $r) {
                foreach ([(string)($r['status_key'] ?? ''), (string)($r['label'] ?? '')] as $raw) {
                    $rawLower = strtolower(trim($raw));
                    if ($rawLower !== '') { $values[$rawLower] = true; }
                    $norm = \App\Services\OfferStatusService::key($raw);
                    if ($norm !== '') { $values[$norm] = true; }
                }
            }
            if (!$values) { return $fallback; }
            $quoted = [];
            foreach (array_keys($values) as $k) { $quoted[] = $pdo->quote($k); }
            return 'LOWER(TRIM(COALESCE('.$a.'.status,""))) IN ('.implode(',', $quoted).')';
        } catch (Throwable $e) { return $fallback; }
    }

    public static function openStatusSql(string $offerAlias = 'o'): string {
        $a = preg_replace('/[^a-zA-Z0-9_]/', '', $offerAlias);
        if ($a === '') { $a = 'o'; }
        // Fallback, wenn die zentrale Statusverwaltung noch nicht migriert ist.
        return 'LOWER(COALESCE('.$a.'.status,"")) NOT IN ("accepted","angenommen","rejected","abgelehnt","expired","abgelaufen","cancelled","canceled","storniert","archived","archiviert")';
    }

    public static function dueSql(int $days): string {
        return $days > 0 ? 'DATE_ADD(NOW(), INTERVAL '.(int)$days.' DAY)' : 'NULL';
    }

    public static function sales(PDO $pdo, int $offerId, ?int $tenant = null): void {
        $scope=$tenant===null?'':' AND tenant_id='.(int)$tenant;
        if($tenant!==null&&$tenant<1)throw new \InvalidArgumentException('Ungültiger Erinnerungsmandant.');
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_days') || !DatabaseSchema::hasColumn($pdo, 'offers', 'sales_reminder_due_at')) { return; }
        if (!\App\Services\OfferReminderSettingsService::salesEnabled($pdo,$tenant)) {
            $pdo->prepare('UPDATE offers SET sales_reminder_due_at=NULL, sales_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id'.$scope)->execute([':id'=>$offerId]);
            return;
        }
        $hasDeliveredAt = DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at');
        $selectDelivered = $hasDeliveredAt ? 'COALESCE(NULLIF(delivered_at,""), sent_at)' : 'sent_at';
        $stmt = $pdo->prepare('SELECT sales_reminder_days, '.$selectDelivered.' AS delivered_at FROM offers WHERE id=:id'.$scope);
        $stmt->execute([':id'=>$offerId]);
        $row = $stmt->fetch();
        if (!$row) { return; }
        // v455: Maileinstellung ist fuer noch nicht erinnerte Angebote fuehrend.
        // Alte Angebots-Snapshots duerfen die Reminder-Pruefung nicht blockieren.
        $days = \App\Services\OfferReminderSettingsService::salesDays($pdo,$tenant);
        $deliveredAt = trim((string)($row['delivered_at'] ?? ''));
        if ($days > 0 && $deliveredAt !== '') {
            $pdo->prepare('UPDATE offers SET sales_reminder_days=:days, sales_reminder_due_at=DATE_ADD(:delivered_at, INTERVAL '.(int)$days.' DAY), sales_reminder_sent_at=NULL, sales_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id'.$scope)->execute([':days'=>$days, ':delivered_at'=>$deliveredAt, ':id'=>$offerId]);
        } else {
            $pdo->prepare('UPDATE offers SET sales_reminder_due_at=NULL, sales_reminder_sent_at=NULL, sales_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id'.$scope)->execute([':id'=>$offerId]);
        }
    }

    public static function customer(PDO $pdo, int $offerId, ?int $tenant = null): void {
        $scope=$tenant===null?'':' AND tenant_id='.(int)$tenant;
        if($tenant!==null&&$tenant<1)throw new \InvalidArgumentException('Ungültiger Erinnerungsmandant.');
        if (!DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_days') || !DatabaseSchema::hasColumn($pdo, 'offers', 'customer_reminder_due_at')) { return; }
        if (!\App\Services\OfferReminderSettingsService::customerEnabled($pdo,$tenant)) {
            $pdo->prepare('UPDATE offers SET customer_reminder_due_at=NULL, customer_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id'.$scope)->execute([':id'=>$offerId]);
            return;
        }
        $hasDeliveredAt = DatabaseSchema::hasColumn($pdo, 'offers', 'delivered_at');
        $selectDelivered = $hasDeliveredAt ? 'COALESCE(NULLIF(delivered_at,""), sent_at)' : 'sent_at';
        $stmt = $pdo->prepare('SELECT customer_reminder_days, '.$selectDelivered.' AS delivered_at FROM offers WHERE id=:id'.$scope);
        $stmt->execute([':id'=>$offerId]);
        $row = $stmt->fetch();
        if (!$row) { return; }
        // v455: Maileinstellung ist fuer noch nicht erinnerte Angebote fuehrend.
        $days = \App\Services\OfferReminderSettingsService::customerDays($pdo,$tenant);
        $deliveredAt = trim((string)($row['delivered_at'] ?? ''));
        if ($days > 0 && $deliveredAt !== '') {
            $pdo->prepare('UPDATE offers SET customer_reminder_days=:days, customer_reminder_due_at=DATE_ADD(:delivered_at, INTERVAL '.(int)$days.' DAY), customer_reminder_sent_at=NULL, customer_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id'.$scope)->execute([':days'=>$days, ':delivered_at'=>$deliveredAt, ':id'=>$offerId]);
        } else {
            $pdo->prepare('UPDATE offers SET customer_reminder_due_at=NULL, customer_reminder_sent_at=NULL, customer_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id'.$scope)->execute([':id'=>$offerId]);
        }
    }

    public static function schedule(PDO $pdo, int $offerId, ?int $tenant = null): void {
        self::sales($pdo, $offerId,$tenant);
        self::customer($pdo, $offerId,$tenant);
    }

    public static function salesContact(PDO $pdo, int $offerId): array {
        if ($offerId <= 0 || !DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) { return []; }
        if (DatabaseSchema::tableExists($pdo, 'offer_contact_assignments')) {
            // Primaer: explizit dem Angebot als Kundenbetreuer zugeordneter Ansprechpartner.
            $stmt = $pdo->prepare('SELECT wc.id, wc.name, wc.email, wc.phone, wc.mobile
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                WHERE oca.offer_id=:offer_id AND oca.assignment_role="sales" AND wc.is_active=1
                ORDER BY wc.sort_order, wc.name
                LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId]);
            $row = $stmt->fetch();
            if ($row) { return $row; }
    
            // Fallback: zugeordneter Kontakt ist als Kundenbetreuer markiert, aber assignment_role wurde nicht sauber gesetzt.
            $stmt = $pdo->prepare('SELECT wc.id, wc.name, wc.email, wc.phone, wc.mobile
                FROM offer_contact_assignments oca
                JOIN wenzel_contacts wc ON wc.id=oca.contact_id
                WHERE oca.offer_id=:offer_id AND wc.is_active=1 AND COALESCE(wc.is_sales,0)=1
                ORDER BY wc.sort_order, wc.name
                LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId]);
            $row = $stmt->fetch();
            if ($row) { return $row; }
        }
        return [];
    }

    public static function statusAllowed(PDO $pdo, string $status, string $reminderType): bool {
        $statusRaw = trim($status);
        $statusLower = strtolower($statusRaw);
        $statusNorm = class_exists(\App\Services\OfferStatusService::class) ? \App\Services\OfferStatusService::key($statusRaw) : $statusLower;
        try {
            if (DatabaseSchema::tableExists($pdo, 'offer_statuses')) {
                \App\Services\OfferStatusSchemaService::seed($pdo);
                $column = $reminderType === 'customer' ? 'reminder_customer_enabled' : 'reminder_sales_enabled';
                $stmt = $pdo->query('SELECT status_key,label,'.$column.' AS reminder_enabled,is_active,is_final FROM offer_statuses ORDER BY sort_order,label');
                foreach (($stmt ? $stmt->fetchAll() : []) as $r) {
                    $keys = [];
                    foreach ([(string)($r['status_key'] ?? ''), (string)($r['label'] ?? '')] as $raw) {
                        $rawLower = strtolower(trim($raw));
                        if ($rawLower !== '') { $keys[$rawLower] = true; }
                        $norm = class_exists(\App\Services\OfferStatusService::class) ? \App\Services\OfferStatusService::key($raw) : $rawLower;
                        if ($norm !== '') { $keys[$norm] = true; }
                    }
                    if (($statusLower !== '' && isset($keys[$statusLower])) || ($statusNorm !== '' && isset($keys[$statusNorm]))) {
                        return (int)($r['is_active'] ?? 0) === 1 && (int)($r['is_final'] ?? 0) === 0 && (int)($r['reminder_enabled'] ?? 0) === 1;
                    }
                }
            }
        } catch (Throwable $e) {}
        return !in_array($statusLower, ['accepted','angenommen','rejected','abgelehnt','expired','abgelaufen','cancelled','canceled','storniert','archived','archiviert'], true);
    }
}
