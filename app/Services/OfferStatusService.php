<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferStatusService
{
    /** Bearbeitbare Status, solange in den Einstellungen kein Sperrwert gespeichert ist (bisheriges Verhalten). */
    public const DEFAULT_EDITABLE = ['draft','prepared','calculation','review'];

    /** @var array<int,array<string,bool>> Sperrwerte je Verbindung, einmal je Request gelesen. */
    private static array $editLocks = [];

    public static function defaults(): array {
        return [
            ['draft','Entwurf',10,1,0,0,0],
            ['prepared','Vorbereitet',11,1,0,0,0],
            ['created','Angelegt',20,1,0,0,0],
            ['review','In Prüfung',23,1,0,0,0],
            ['approval_pending','Warte auf Freigabe',25,1,0,0,0],
            ['approved','Freigegeben',28,1,0,0,0],
            ['sent','Gesendet',30,1,0,1,1],
            ['delivered','Zugestellt',40,1,0,1,1],
            ['downloaded','Heruntergeladen',50,1,0,1,1],
            ['viewed','Gesehen',60,1,0,1,1],
            ['change_requested','Änderung angefordert',70,1,0,0,1],
            ['accepted','Angenommen',80,1,1,0,0],
            ['rejected','Abgelehnt',90,1,1,0,0],
            ['expired','Abgelaufen',100,1,1,0,0],
            ['cancelled','Storniert',110,1,1,0,0],
            ['archived','Archiviert',120,1,1,0,0],
        ];
    }

    public static function key(string $value): string {
        $value = strtolower(trim($value));
        $map = [
            'angenommen'=>'accepted','accepted'=>'accepted',
            'abgelehnt'=>'rejected','rejected'=>'rejected',
            'abgelaufen'=>'expired','expired'=>'expired',
            'storniert'=>'cancelled','storno'=>'cancelled','cancelled'=>'cancelled','canceled'=>'cancelled',
            'archiviert'=>'archived','archived'=>'archived',
            'versendet'=>'sent','gesendet'=>'sent','sent'=>'sent','mail_sent'=>'sent','offer_sent'=>'sent',
            'freigegeben'=>'approved','freigabe'=>'approved','approved'=>'approved',
            'zugestellt'=>'delivered','delivered'=>'delivered',
            'heruntergeladen'=>'downloaded','downloaded'=>'downloaded',
            'gesehen'=>'viewed','viewed'=>'viewed',
            'entwurf'=>'draft','draft'=>'draft',
            'vorbereitet'=>'prepared','in vorbereitung'=>'prepared','prepared'=>'prepared',
            'kalkulation'=>'calculation','calculation'=>'calculation',
            'prüfung'=>'review','pruefung'=>'review','review'=>'review',
            'in prüfung'=>'review','in pruefung'=>'review',
            'angelegt'=>'created','created'=>'created',
            'warte auf freigabe'=>'approval_pending','warte_auf_freigabe'=>'approval_pending','approval_pending'=>'approval_pending','pending_approval'=>'approval_pending','waiting_approval'=>'approval_pending',
            'änderung_angefordert'=>'change_requested','aenderung_angefordert'=>'change_requested','change_requested'=>'change_requested',
        ];
        return $map[$value] ?? preg_replace('/[^a-z0-9_\-]+/', '_', $value);
    }

    public static function options(PDO $pdo, bool $initialize = true): array {
        $fallback = [
            'draft'=>'Entwurf',
            'calculation'=>'Kalkulation',
            'review'=>'In Prüfung',
            'approval_pending'=>'Warte auf Freigabe',
            'sent'=>'Gesendet',
            'accepted'=>'Angenommen',
            'rejected'=>'Abgelehnt',
            'expired'=>'Abgelaufen',
            'cancelled'=>'Storniert',
            'archived'=>'Archiviert',
        ];
        try {
            if (OfferStatusSchemaService::tableExists($pdo)) {
                if ($initialize) { OfferStatusSchemaService::seed($pdo); }
                $rows = $pdo->query('SELECT status_key,label FROM offer_statuses WHERE is_active=1 ORDER BY sort_order,label')->fetchAll();
                if (!$initialize && !$rows && (int)$pdo->query('SELECT COUNT(*) FROM offer_statuses')->fetchColumn() === 0) {
                    // The old first read seeds these exact defaults. Project their labels without
                    // writing in a read snapshot; unlike rejection reasons, status keys need no IDs.
                    foreach (self::defaults() as $row) {
                        if ($row[3]) { $rows[] = ['status_key'=>$row[0], 'label'=>$row[1]]; }
                    }
                }
                $out = [];
                foreach ($rows as $row) {
                    $key = trim((string)($row['status_key'] ?? ''));
                    if ($key !== '') { $out[$key] = self::label($key, [$key=>trim((string)($row['label'] ?? $key)) ?: $key]); }
                }
                if ($out) { return $out; }
            }
        } catch (Throwable $e) {}
        return $fallback;
    }

    /**
     * Sperrt der Status die Bearbeitung des Angebots? Wert aus den Einstellungen
     * (offer_statuses.is_edit_locked); ohne gespeicherten Wert oder ohne Migration 504
     * gilt das bisherige Verhalten (DEFAULT_EDITABLE). Ohne übergebene Verbindung wird
     * nur eine bereits geöffnete gemeinsame Verbindung verwendet, nie neu verbunden.
     */
    public static function isEditLocked(string $status, ?PDO $pdo = null): bool {
        $status = self::key($status);
        $locks = self::editLocks($pdo ?? Database::currentPdo());
        return $locks[$status] ?? !in_array($status, self::DEFAULT_EDITABLE, true);
    }

    /** @return array<string,bool> nur Status mit gespeichertem Sperrwert */
    public static function editLocks(?PDO $pdo): array {
        if (!$pdo) { return []; }
        $id = spl_object_id($pdo);
        if (isset(self::$editLocks[$id])) { return self::$editLocks[$id]; }
        $locks = [];
        try {
            if (DatabaseSchema::hasColumn($pdo, 'offer_statuses', 'is_edit_locked')) {
                foreach ($pdo->query('SELECT status_key,is_edit_locked FROM offer_statuses WHERE is_edit_locked IS NOT NULL')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $key = self::key((string)$row['status_key']);
                    if ($key !== '') { $locks[$key] = (int)$row['is_edit_locked'] === 1; }
                }
            }
        } catch (Throwable) { return []; }
        return self::$editLocks[$id] = $locks;
    }

    /** Wirksamer Sperrwert je Statuszeile für die Einstellungsansicht. */
    public static function rowEditLocked(array $row): bool {
        $value = $row['is_edit_locked'] ?? null;
        return $value === null || $value === '' ? !in_array(self::key((string)($row['status_key'] ?? '')), self::DEFAULT_EDITABLE, true) : (int)$value === 1;
    }

    public static function save(PDO $pdo, array $input): void
    {
        $keys = (array)($input['status_key'] ?? []);
        $labels = (array)($input['label'] ?? []);
        $sorts = (array)($input['sort_order'] ?? []);
        $active = (array)($input['is_active'] ?? []);
        $final = (array)($input['is_final'] ?? []);
        $customer = (array)($input['reminder_customer_enabled'] ?? []);
        $sales = (array)($input['reminder_sales_enabled'] ?? []);
        $locked = (array)($input['is_edit_locked'] ?? []);
        // Sperrschalter erst nach Migration 504 speichern; ohne Formularfeld (älteres offenes Formular) unverändert lassen.
        $withLock = isset($input['is_edit_locked_present']) && DatabaseSchema::hasColumn($pdo, 'offer_statuses', 'is_edit_locked');
        $statement = $pdo->prepare('INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled'.($withLock ? ',is_edit_locked' : '').',created_at,updated_at) VALUES (:key,:label,:sort,:active,:final,:customer,:sales'.($withLock ? ',:locked' : '').',NOW(),NOW()) ON DUPLICATE KEY UPDATE label=VALUES(label),sort_order=VALUES(sort_order),is_active=VALUES(is_active),is_final=VALUES(is_final),reminder_customer_enabled=VALUES(reminder_customer_enabled),reminder_sales_enabled=VALUES(reminder_sales_enabled)'.($withLock ? ',is_edit_locked=VALUES(is_edit_locked)' : '').',updated_at=NOW()');
        for ($i = 0, $max = max(count($keys), count($labels)); $i < $max; $i++) {
            $key = self::key((string)($keys[$i] ?? ''));
            $label = trim((string)($labels[$i] ?? ''));
            if ($key === '' && $label !== '') { $key = self::key($label); }
            if ($key === '' || $label === '') { continue; }
            $params = [
                ':key'=>$key, ':label'=>$label,
                ':sort'=>max(0, (int)($sorts[$i] ?? (($i + 1) * 10))),
                ':active'=>isset($active[$i]) ? 1 : 0,
                ':final'=>isset($final[$i]) ? 1 : 0,
                ':customer'=>isset($customer[$i]) ? 1 : 0,
                ':sales'=>isset($sales[$i]) ? 1 : 0,
            ];
            if ($withLock) { $params[':locked'] = isset($locked[$i]) ? 1 : 0; }
            $statement->execute($params);
        }
        unset(self::$editLocks[spl_object_id($pdo)]);
    }

    public static function rows(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM offer_statuses ORDER BY sort_order,label')->fetchAll();
    }

    public static function selection(array $options, string $raw): array
    {
        $key = self::key($raw);
        if ($key !== '' && !isset($options[$key])) {
            $options = [$key => self::label($raw)] + $options;
        }
        if (isset($options['review'])) { $options['review'] = 'In Prüfung'; }
        return ['options'=>$options, 'key'=>$key, 'label'=>self::label($raw, $options)];
    }

    public static function label(string $raw, array $options = []): string
    {
        $key = self::key($raw);
        return $key === 'review' ? 'In Prüfung' : (string)($options[$key] ?? trim($raw));
    }
}
