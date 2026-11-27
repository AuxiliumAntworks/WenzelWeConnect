<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class OfferBlockCategoryService
{
    public static function deriveType(string $groupCode, string $editorKind = '', string $blockCode = ''): string {
        $group = strtolower(trim($groupCode));
        $editor = strtolower(trim($editorKind));
        $code = strtolower(trim($blockCode));

        // v1058: Die technische Klasse wird primär aus Editor und eindeutigem
        // Bausteincode abgeleitet. Die fachliche Kategorie ist kein Strukturmerkmal
        // und dient nur noch als Legacy-Fallback für unspezifische Altbausteine.
        if ($editor === 'freight_spot' || str_starts_with($code, 'freight.')) {
            return 'freight';
        }
        if (str_starts_with($code, 'surcharge.')) {
            return 'surcharge';
        }
        if (str_starts_with($code, 'terms.')) {
            return 'terms';
        }
        if (in_array($editor, ['logistics_group','contact_group','contact_placeholder','warehouse_logistics','sea_freight','special_transport'], true)) {
            return 'custom';
        }
        if (in_array($editor, ['acceptance_signature','destination','service_options','free_text','table','scale','interleaf'], true)
            || in_array($code, ['cover.customer','intro.signature','route.destinations'], true)
            || str_starts_with($code, 'custom.text.')) {
            return 'content';
        }

        // Nur für ältere bzw. technisch nicht eindeutig konfigurierte Bausteine.
        if (in_array($group, ['freight_costs','freight_spot','freight','frachtkosten'], true)) {
            return 'freight';
        }
        if (in_array($group, ['costs_additional','services_additioal','services_additional','surcharges'], true)) {
            return 'surcharge';
        }
        if (in_array($group, ['terms','bedingungen','conditions'], true)) {
            return 'terms';
        }
        if (in_array($group, [
            'cover','intro','destinationen','destinations','timetable','customs',
            'booking_contact','contact_persons','company_contact','contact_corporate'
        ], true)) {
            return 'content';
        }

        return 'custom';
    }

    /**
     * Kategorien dienen ausschließlich der fachlichen Gruppierung, Filterung und Auswertung.
     * Struktur, Hierarchie und Nummerierung werden über structure_area_key und die
     * Angebotsstruktur gesteuert. Für technische Systembausteine kann eine Kategorie
     * weiterhin fest vorgegeben sein, ohne daraus eine Strukturwirkung abzuleiten.
     */
    public static function requiredGroupCode(string $editorKind = '', string $blockCode = ''): string {
        $editor = strtolower(trim($editorKind));
        $code = strtolower(trim($blockCode));

        if ($editor === 'logistics_group' || $code === 'logistics.services') { return 'logistics_services'; }
        if ($editor === 'acceptance_signature') { return 'acceptance_signature'; }
        if ($editor === 'contact_group' || $code === 'wenzel.contact_group') { return 'contact_group'; }
        if ($editor === 'freight_spot' || $code === 'freight.spot') { return 'freight_spot'; }
        if ($editor === 'sea_freight' || $code === 'sea.freight') { return 'logistics_services'; }
        if ($editor === 'special_transport' || $code === 'special.transport') { return 'logistics_services'; }
        if ($editor === 'destination' || $code === 'route.destinations') { return 'destinationen'; }
        if ($code === 'wenzel.contact_placeholder') { return 'company_contact'; }
        if ($code === 'wenzel.contact_persons_placeholder') { return 'contact_persons'; }
        if ($code === 'wenzel.booking_contact_placeholder') { return 'booking_contact'; }

        return '';
    }

    public static function normalizeGroupCode(PDO $pdo, string $requestedGroupCode, string $editorKind = '', string $blockCode = ''): string {
        $required = self::requiredGroupCode($editorKind, $blockCode);
        if ($required !== '') { return $required; }

        $requested = trim($requestedGroupCode);
        if ($requested !== '') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_groups WHERE code=:code AND is_active=1');
            $stmt->execute([':code'=>$requested]);
            if ((int)$stmt->fetchColumn() > 0) { return $requested; }
        }

        return 'terms';
    }

    public static function syncDerivedTypes(PDO $pdo): int {
        // Metadata and writes must use the same connection. Do not reuse the
        // old table-name cache or the global connection's column check.
        try {
            $table = $pdo->query('SHOW TABLES LIKE '.$pdo->quote('offer_blocks'));
            if (!$table || !$table->fetchColumn()) { return 0; }
            $column = $pdo->query('SHOW COLUMNS FROM offer_blocks LIKE '.$pdo->quote('block_type'));
            if (!$column || !$column->fetchColumn()) { return 0; }
        } catch (Throwable) {
            return 0;
        }
        $rows = $pdo->query('SELECT id, group_code, code, block_type, config_json FROM offer_blocks')->fetchAll();
        $stmt = $pdo->prepare('UPDATE offer_blocks SET block_type=:block_type, updated_at=NOW() WHERE id=:id');
        $changed = 0;
        foreach ($rows as $row) {
            $cfg = \App\Services\OfferBlockDataService::config($row);
            $editor = (string)($cfg['editor'] ?? '');
            $derived = self::deriveType((string)($row['group_code'] ?? ''), $editor, (string)($row['code'] ?? ''));
            if ((string)($row['block_type'] ?? '') === $derived) { continue; }
            $stmt->execute([':block_type'=>$derived, ':id'=>(int)$row['id']]);
            $changed++;
        }
        return $changed;
    }

    public static function typeLabel(string $type): string {
        return match ($type) {
            'content' => 'Inhalt',
            'freight' => 'Fracht',
            'surcharge' => 'Kosten/Zuschlag',
            'terms' => 'Bedingungen',
            default => 'Sonderbaustein',
        };
    }
}
