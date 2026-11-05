<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use App\Services\OfferSettingStore;

final class OfferPortalPresentationService
{
    public static function style(PDO $pdo): array { return ['colors'=>self::actionColors($pdo),'logo_height'=>self::logoHeight($pdo),'primary'=>self::primaryColor()]; }

    /** User request 05.11.2026: the portal's primary buttons use the central primary colour (design rules: no page copy). */
    public static function primaryColor(): string {
        $value = trim((string)(\App\Admin\Layout::settings()['color_primary'] ?? ''));
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : '#82BC21';
    }

    public static function contactName(array $offer): string {
        return trim((string)(($offer['contact_title'] ?? '') ? $offer['contact_title'].' ' : '') . (string)($offer['contact_first_name'] ?? '') . ' ' . (string)($offer['contact_last_name'] ?? ''));
    }

    public static function color(PDO $pdo, string $key, string $default): string {
        $value = trim((string)OfferSettingStore::get($pdo, $key, $default));
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            return strtoupper($value);
        }
        return strtoupper($default);
    }

    public static function actionColor(PDO $pdo, string $globalKey, string $legacyKey, string $default): string {
        $value = trim((string)OfferSettingStore::get($pdo, $globalKey, ''));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
            $value = trim((string)OfferSettingStore::get($pdo, $legacyKey, $default));
        }
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : strtoupper($default);
    }

    public static function actionColors(PDO $pdo): array {
        return [
            'accepted' => self::actionColor($pdo, 'project_action_color_accept', 'customer_portal_color_accept', '#82BC21'),
            'change_requested' => self::actionColor($pdo, 'project_action_color_change', 'customer_portal_color_change', '#FBBA02'),
            'rejected' => self::actionColor($pdo, 'project_action_color_reject', 'customer_portal_color_reject', '#D93025'),
        ];
    }

    public static function logoHeight(PDO $pdo): int {
        $value = (int)OfferSettingStore::get($pdo, 'customer_portal_logo_height', '76');
        if ($value < 32) { return 32; }
        if ($value > 220) { return 220; }
        return $value;
    }

    public static function cleanFooterText(?string $value): string {
        $value = trim((string)$value);
        if ($value === '') { return ''; }
    
        // Schutz gegen Editor.js-Rohdaten in der öffentlichen Fußzeile.
        // Leere Editor.js-Inhalte wie {"blocks":[]} dürfen nicht sichtbar ausgegeben werden.
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            if (function_exists('editorjs_has_visible_content') && !editorjs_has_visible_content($value)) {
                return '';
            }
            if (function_exists('editorjs_plain_text')) {
                return trim(editorjs_plain_text($value));
            }
        }
    
        // Fallback für beschädigte/abweichende JSON-Strukturen aus älteren Ständen.
        $decoded = json_decode($value, true);
        if (is_array($decoded) && array_key_exists('blocks', $decoded)) {
            $lines = [];
            foreach (($decoded['blocks'] ?? []) as $block) {
                if (!is_array($block)) { continue; }
                $data = is_array($block['data'] ?? null) ? $block['data'] : [];
                $text = trim(html_entity_decode(strip_tags((string)($data['text'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                if ($text !== '') { $lines[] = $text; }
            }
            return trim(implode("
    ", $lines));
        }
    
        return $value;
    }

    public static function footerSettings(PDO $pdo): array {
        $label = trim((string)OfferSettingStore::get($pdo, 'customer_portal_footer_label', 'Wenzel Logistics'));
        $text = self::cleanFooterText((string)OfferSettingStore::get($pdo, 'customer_portal_footer_text', ''));
        $websiteLabel = trim((string)OfferSettingStore::get($pdo, 'customer_portal_footer_website_label', 'Webseite'));
        $websiteUrl = trim((string)OfferSettingStore::get($pdo, 'customer_portal_footer_website_url', 'https://www.wenzel-logistics.com'));
        $imprintLabel = trim((string)OfferSettingStore::get($pdo, 'customer_portal_footer_imprint_label', 'Impressum'));
        $imprintUrl = trim((string)OfferSettingStore::get($pdo, 'customer_portal_footer_imprint_url', ''));
        return [
            'label' => $label !== '' ? $label : 'Wenzel Logistics',
            'text' => $text,
            'website_label' => $websiteLabel !== '' ? $websiteLabel : 'Webseite',
            'website_url' => filter_var($websiteUrl, FILTER_VALIDATE_URL) ? $websiteUrl : '',
            'imprint_label' => $imprintLabel !== '' ? $imprintLabel : 'Impressum',
            'imprint_url' => filter_var($imprintUrl, FILTER_VALIDATE_URL) ? $imprintUrl : '',
        ];
    }

    public static function statusLabel(string $status): string {
        $status = strtolower(trim($status));
        return match ($status) {
            'accepted' => 'Angenommen',
            'change_requested' => 'Änderung angefordert',
            'rejected' => 'Abgelehnt',
            'review' => 'In Prüfung',
            'sent' => 'Gesendet',
            'approved' => 'Freigegeben',
            'draft' => 'Entwurf',
            'new' => 'Neu',
            'open' => 'Offen',
            'downloaded' => 'Heruntergeladen',
            'expired' => 'Abgelaufen',
            'cancelled', 'canceled' => 'Storniert',
            '' => '—',
            default => ucfirst(str_replace(['_', '-'], ' ', $status)),
        };
    }

    public static function statusClass(string $status): string {
        $status = strtolower(trim($status));
        return match ($status) {
            'accepted' => 'w-public-status-accepted',
            'change_requested', 'review' => 'w-public-status-change',
            'rejected', 'expired', 'cancelled', 'canceled' => 'w-public-status-rejected',
            default => 'w-public-status-neutral',
        };
    }
}
