<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderCatalogService
{
    public static function statusDefaults(): array {
        return [
            'draft'=>['name'=>'Entwurf','sort_order'=>10,'is_final'=>0],
            'review'=>['name'=>'In Prüfung','sort_order'=>20,'is_final'=>0],
            'price_requests'=>['name'=>'Preisabfrage läuft','sort_order'=>30,'is_final'=>0],
            'questions_open'=>['name'=>'Rückfragen offen','sort_order'=>40,'is_final'=>0],
            'calculation'=>['name'=>'Kalkulation läuft','sort_order'=>50,'is_final'=>0],
            'offer_creation'=>['name'=>'Angebot in Erstellung','sort_order'=>60,'is_final'=>0],
            'approval'=>['name'=>'Zur Freigabe gesendet','sort_order'=>70,'is_final'=>0],
            'done'=>['name'=>'Fertig','sort_order'=>80,'is_final'=>1],
            'submitted'=>['name'=>'Abgegeben','sort_order'=>90,'is_final'=>1],
            'won'=>['name'=>'Gewonnen','sort_order'=>100,'is_final'=>1],
            'lost'=>['name'=>'Verloren','sort_order'=>110,'is_final'=>1],
            'not_offered'=>['name'=>'Nicht angeboten','sort_order'=>130,'is_final'=>1],
            'cancelled'=>['name'=>'Abgebrochen','sort_order'=>120,'is_final'=>1],
        ];
    }

    public static function statusKey(string $value): string {
        $key = strtolower(trim($value));
        $key = strtr($key, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
        return trim(preg_replace('/_+/', '_', $key) ?? $key, '_');
    }

    public static function statuses(bool $activeOnly = true): array {
        static $cache = [];
        $cacheKey = $activeOnly ? 'active' : 'all';
        if (array_key_exists($cacheKey, $cache)) { return $cache[$cacheKey]; }
        $fallback = [];
        foreach (\App\Services\TenderCatalogService::statusDefaults() as $code=>$status) { $fallback[$code] = $status['name']; }
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'tender_statuses')) { return $fallback; }
            $rows = $pdo->query('SELECT code,name,sort_order,is_active FROM tender_statuses ORDER BY sort_order,name')->fetchAll() ?: [];
            $configured = [];
            foreach ($rows as $row) {
                $code = trim((string)($row['code'] ?? ''));
                if ($code !== '') { $configured[$code] = true; }
            }
            // Defensive Ergänzung, falls die Schemareparatur wegen eingeschränkter
            // DB-Rechte nicht schreiben konnte. Explizit deaktivierte Stati werden
            // dabei nicht wieder aktiviert, weil ihr Code bereits konfiguriert ist.
            foreach (\App\Services\TenderCatalogService::statusDefaults() as $code=>$status) {
                if (!isset($configured[$code])) {
                    $rows[] = ['code'=>$code,'name'=>$status['name'],'sort_order'=>$status['sort_order'],'is_active'=>1];
                }
            }
            usort($rows, static fn(array $a,array $b):int => [(int)($a['sort_order']??100),(string)($a['name']??'')] <=> [(int)($b['sort_order']??100),(string)($b['name']??'')]);
            $statuses = [];
            foreach ($rows as $row) {
                if ($activeOnly && (int)($row['is_active'] ?? 1) !== 1) { continue; }
                $code = trim((string)($row['code'] ?? ''));
                $name = trim((string)($row['name'] ?? ''));
                if ($code !== '' && $name !== '') { $statuses[$code] = $name; }
            }
            return $cache[$cacheKey] = ($statuses ?: $fallback);
        } catch (Throwable) { return $fallback; }
    }

    public static function statusLabel(string $code): string { $m=\App\Services\TenderCatalogService::statuses(false); return $m[$code] ?? ($code!==''?$code:'—'); }

    public static function formStatusContext(array $tender=[]): array {
        $active = \App\Services\TenderCatalogService::statuses();
        $options = \App\Services\TenderCatalogService::statuses(false);
        foreach ($options as $code=>$label) {
            if (!isset($active[$code])) { $options[$code] = $label.' (inaktiv)'; }
        }
        $current = trim((string)($tender['status_code'] ?? ''));
        $selected = isset($options[$current]) ? $current : (isset($options['draft']) ? 'draft' : (string)(array_key_first($options) ?? ''));
        return ['options'=>$options, 'selected'=>$selected];
    }

    public static function finalStatuses(): array {
        static $cache = null;
        if (is_array($cache)) { return $cache; }
        try {
            $pdo = Database::pdo();
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'tender_statuses')) {
                $rows = $pdo->query('SELECT code FROM tender_statuses WHERE is_final=1 ORDER BY sort_order,name')->fetchAll(PDO::FETCH_COLUMN) ?: [];
                return $cache = array_values(array_unique([...array_map('strval', $rows),'not_offered']));
            }
        } catch (Throwable) {}
        return $cache = array_keys(array_filter(\App\Services\TenderCatalogService::statusDefaults(), static fn($status)=>(int)$status['is_final'] === 1));
    }

    public static function priorities(): array { return ['low'=>'Niedrig','normal'=>'Normal','high'=>'Hoch','critical'=>'Kritisch']; }

    public static function priorityLabel(string $code): string { $m=\App\Services\TenderCatalogService::priorities(); return $m[$code] ?? 'Normal'; }

    public static function requestTypes(): array { return ['price_request'=>'Preisanfrage','question'=>'Rückfrage','calculation_note'=>'Kalkulationshinweis','document_review'=>'Dokumentenprüfung','feasibility'=>'Machbarkeitsprüfung','transit_time'=>'Laufzeitprüfung','customs'=>'Zollprüfung','warehouse'=>'Lagerkostenprüfung','final_approval'=>'Finale Freigabe']; }

    public static function requestTypeLabel(string $code): string { $m=\App\Services\TenderCatalogService::requestTypes(); return $m[$code] ?? ($code!==''?$code:'—'); }

    public static function requestStatuses(): array { return ['open'=>'Offen','read'=>'Gelesen','in_progress'=>'In Bearbeitung','question'=>'Rückfrage gestellt','answered'=>'Antwort erhalten','accepted'=>'Ergebnis akzeptiert','declined'=>'Vom Empfänger abgelehnt','not_usable'=>'Nicht verwendbar','done'=>'Erledigt']; }

    public static function requestStatusLabel(string $code): string { $m=\App\Services\TenderCatalogService::requestStatuses(); return $m[$code] ?? ($code!==''?$code:'—'); }
}
