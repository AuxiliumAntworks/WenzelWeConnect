<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class LeadCatalogService
{
    public static function types(bool $includeSystem = false): array
    {
        $options = [
            'phone' => 'Telefonat',
            'appointment' => 'Termin',
            'mail' => 'Mail',
            'request' => 'Anfrage',
            'comment' => 'Kommentar',
            'introduction' => 'Vorstellung',
        ];
        if ($includeSystem) { $options['offer_sent'] = 'Angebot gesendet'; }
        return $options;
    }

    public static function typeIcon(string $code): string
    {
        return [
            'appointment' => 'users',
            'mail' => 'mail',
            'phone' => 'receiver',
            'request' => 'file-text',
            'comment' => 'comment',
            'introduction' => 'mail',
            'offer_sent' => 'forward',
        ][$code] ?? 'comments';
    }

    public static function typeLabel(string $code): string
    {
        return self::types(true)[$code] ?? ucfirst($code);
    }

    public static function defaultStatuses(): array
    {
        return [
            'open' => 'Offen',
            'planned' => 'Geplant',
            'waiting_customer' => 'Warte auf Kunde',
            'completed' => 'Erledigt',
            'cancelled' => 'Abgesagt',
            'no_response' => 'Keine Rückmeldung',
        ];
    }

    public static function statusKey(string $value): string
    {
        $key = strtolower(trim($value));
        $key = strtr($key, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
        $key = preg_replace('/_+/', '_', $key) ?? $key;
        return trim($key, '_');
    }

    public static function statuses(PDO $pdo, bool $activeOnly = true): array
    {
        $fallback = self::defaultStatuses();
        try {
            if (!DatabaseSchema::tableExists($pdo, 'lead_statuses')) { return $fallback; }
            $where = $activeOnly ? ' WHERE is_active=1' : '';
            $rows = $pdo->query('SELECT code,name FROM lead_statuses'.$where.' ORDER BY sort_order,name')->fetchAll();
            $options = [];
            foreach ($rows ?: [] as $row) {
                $code = trim((string)($row['code'] ?? ''));
                $name = trim((string)($row['name'] ?? ''));
                if ($code !== '' && $name !== '') { $options[$code] = $name; }
            }
            return $options ?: $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    public static function statusLabel(PDO $pdo, string $code): string
    {
        return self::label(self::statuses($pdo, false), $code);
    }

    public static function label(array $statuses, string $code): string
    {
        return $statuses[$code] ?? ucfirst(str_replace('_', ' ', $code));
    }

    public static function isClosed(PDO $pdo, string $code): bool
    {
        $code = trim($code);
        if ($code === '') { return false; }
        try {
            if (DatabaseSchema::tableExists($pdo, 'lead_statuses')) {
                $stmt = $pdo->prepare('SELECT is_closed FROM lead_statuses WHERE code=:code LIMIT 1');
                $stmt->execute([':code'=>$code]);
                $value = $stmt->fetchColumn();
                if ($value !== false) { return (int)$value === 1; }
            }
        } catch (Throwable) {}
        return in_array($code, ['completed','cancelled'], true);
    }

    public static function results(): array
    {
        return [
            '' => 'Kein Ergebnis',
            'no_need' => 'kein Bedarf',
            'new_appointment' => 'Neuen Termin vereinbaren',
            'offer' => 'Angebot legen',
            'ordered' => 'Auftrag erteilt',
        ];
    }

    public static function resultLabel(?string $code): string
    {
        $options=self::results();
        return $options[(string)$code] ?? 'Kein Ergebnis';
    }
}
