<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class SignatureFieldService
{
    /** Public placeholder name; stored field keys and Microsoft mappings stay unchanged. */
    public static function variableKey(string $field): string {
        return in_array($field, ['phone', 'mobile'], true) ? 'user.'.$field : $field;
    }

    public static function definitions(): array {
        return [
            'name' => ['label'=>'Name', 'source'=>'ad', 'ad_attribute'=>'displayName', 'editable'=>false, 'writeback'=>false, 'approval'=>false],
            'position' => ['label'=>'Position', 'source'=>'ad', 'ad_attribute'=>'jobTitle', 'editable'=>true, 'writeback'=>true, 'approval'=>true],
            'email' => ['label'=>'E-Mail', 'source'=>'ad', 'ad_attribute'=>'mail', 'editable'=>false, 'writeback'=>false, 'approval'=>false],
            'phone' => ['label'=>'Telefon', 'source'=>'ad', 'ad_attribute'=>'businessPhones', 'editable'=>true, 'writeback'=>true, 'approval'=>false],
            'mobile' => ['label'=>'Mobil', 'source'=>'ad', 'ad_attribute'=>'mobilePhone', 'editable'=>true, 'writeback'=>true, 'approval'=>false],
            'office' => ['label'=>'Standort', 'source'=>'ad', 'ad_attribute'=>'officeLocation', 'editable'=>true, 'writeback'=>true, 'approval'=>true],
            'company' => ['label'=>'Firma', 'source'=>'system', 'ad_attribute'=>'companyName', 'editable'=>false, 'writeback'=>false, 'approval'=>false],
            'website' => ['label'=>'Website', 'source'=>'system', 'ad_attribute'=>'', 'editable'=>false, 'writeback'=>false, 'approval'=>false],
            'url' => ['label'=>'Website-URL', 'source'=>'system', 'ad_attribute'=>'', 'editable'=>false, 'writeback'=>false, 'approval'=>false],
            'logo_url' => ['label'=>'Logo-URL', 'source'=>'system', 'ad_attribute'=>'', 'editable'=>false, 'writeback'=>false, 'approval'=>false],
            'extra' => ['label'=>'Zusatzzeile', 'source'=>'weconnect', 'ad_attribute'=>'', 'editable'=>true, 'writeback'=>false, 'approval'=>false],
            'photo_url' => ['label'=>'Profilbild-URL', 'source'=>'weconnect', 'ad_attribute'=>'photo', 'editable'=>true, 'writeback'=>false, 'approval'=>true],
        ];
    }

    public static function rules(PDO $pdo): array {
        $defs = \App\Services\SignatureFieldService::definitions();
        $stored = json_decode(OfferSettingStore::get($pdo, 'signature_field_rules_json', ''), true);
        if (!is_array($stored)) { $stored = []; }
        $rules = [];
        foreach ($defs as $key => $def) {
            $row = is_array($stored[$key] ?? null) ? $stored[$key] : [];
            $rules[$key] = [
                'label' => (string)$def['label'],
                'source' => (string)($row['source'] ?? $def['source']),
                'ad_attribute' => (string)($row['ad_attribute'] ?? $def['ad_attribute']),
                'editable' => !empty($row) ? !empty($row['editable']) : !empty($def['editable']),
                'writeback' => !empty($row) ? !empty($row['writeback']) : !empty($def['writeback']),
                'approval' => !empty($row) ? !empty($row['approval']) : !empty($def['approval']),
            ];
        }
        return $rules;
    }

    public static function saveRules(PDO $pdo, array $input): void {
        $defs = \App\Services\SignatureFieldService::definitions();
        $rules = [];
        foreach ($defs as $key => $def) {
            $row = is_array($input[$key] ?? null) ? $input[$key] : [];
            $rules[$key] = [
                'source' => in_array((string)($row['source'] ?? $def['source']), ['ad','weconnect','system','manual'], true) ? (string)($row['source'] ?? $def['source']) : (string)$def['source'],
                'ad_attribute' => trim((string)($row['ad_attribute'] ?? $def['ad_attribute'])),
                'editable' => !empty($row['editable']),
                'writeback' => !empty($row['writeback']),
                'approval' => !empty($row['approval']),
            ];
        }
        \App\Services\OfferSettingStore::save($pdo, 'signature_field_rules_json', json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'json', 'Signatur Feldrechte', 'Bearbeitbarkeit und AD-Writeback je Signaturfeld.');
    }

    public static function logoOptions(PDO $pdo): array {
        $options = [
            '/system/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo' => 'Design: Logo Standard',
            '/asset/mail-logo' => 'Design: Logo für Mail',
            '/system/asset?key=main_logo_dark&fallback=%2Fasset%2Fpublic-logo-dark' => 'Design: Logo dunkle Navbar',
            '/asset/portal-logo' => 'Design: Kundenportal-Logo',
            '/asset/public-logo' => 'Fallback: Public Logo',
            '/asset/public-logo-dark' => 'Fallback: Public Logo dunkel',
        ];
        $mailLogo = trim((string)OfferSettingStore::get($pdo, 'offer_mail_signature_logo_url', ''));
        if ($mailLogo !== '') {
            $options[$mailLogo] = 'Maileinstellungen: Signaturlogo';
        }
        return $options;
    }

    public static function statusLabel(string $status): string {
        return [
            'local'=>'Nur lokale Signatur',
            'pending_approval'=>'AD-Änderung wartet auf Freigabe',
            'pending_sync'=>'AD-Sync vorgemerkt',
            'ad_imported'=>'Aus AD eingelesen',
            'synced'=>'Ins AD geschrieben',
            'failed'=>'AD-Sync fehlgeschlagen',
        ][$status] ?? $status;
    }
}
