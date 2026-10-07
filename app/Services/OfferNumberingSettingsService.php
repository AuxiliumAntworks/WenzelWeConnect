<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
final class OfferNumberingSettingsService
{
    public static function save(PDO $pdo, array $input): void
    {
        if(\App\Core\DatabaseSchema::tableExists($pdo,'tenant_offer_numbering_defaults'))throw new \App\Tenancy\PermissionConflict('Bitte die mandantenbezogenen Nummernkreise neu öffnen.');
        foreach(['offer_number_prefix','offer_number_format','offer_number_digits','offer_number_next','cooperation_number_format','cooperation_number_next','customer_number_prefix','customer_number_format','customer_number_digits','customer_number_next','default_validity_days','default_currency','default_wenzel_contact_id'] as $key) {
            $value = trim((string)($input[$key] ?? ''));
            $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
                VALUES (:k, :v, "text", :label, "", 1, NOW(), NOW())
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()');
            $stmt->execute([':v'=>$value, ':k'=>$key, ':label'=>$key]);
        }
    }

    public static function pageData(PDO $pdo): array
    {
        $settings=[]; foreach($pdo->query('SELECT * FROM offer_settings') as $r) $settings[$r['setting_key']]=$r;
        \App\Services\OfferNumberService::ensureDefaults($pdo);
        \App\Services\CustomerNumberService::ensureDefaults($pdo);
        \App\Services\CooperationSchemaService::ensure($pdo);
        $settings=[]; foreach($pdo->query('SELECT * FROM offer_settings') as $r) $settings[$r['setting_key']]=$r;
        $wenzelContacts=[];
        try { $wenzelContacts=$pdo->query('SELECT wc.*, d.name AS department_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id WHERE wc.is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($pdo).' ORDER BY COALESCE(d.sort_order,999), wc.sort_order, wc.name')->fetchAll(); } catch(Throwable) {}
        $offerCompanies=OfferCompanyService::all($pdo,false);
        $numberFormat = $settings['offer_number_format']['setting_value'] ?? 'ANG-{yyyy}-{number}';
        $numberPreview = \App\Services\OfferNumberService::preview($pdo, (string)$numberFormat, (int)($settings['offer_number_next']['setting_value'] ?? 1));
        $cooperationNumberFormat = $settings['cooperation_number_format']['setting_value'] ?? 'KV{yy}-{number:5}';
        $cooperationNumberPreview = \App\Services\CooperationNumberService::format((string)$cooperationNumberFormat, (int)($settings['cooperation_number_next']['setting_value'] ?? 1));
        $customerNumberFormat = $settings['customer_number_format']['setting_value'] ?? 'K{number:5}';
        $customerNumberPreview = \App\Services\CustomerNumberService::preview($pdo, (string)$customerNumberFormat, (int)($settings['customer_number_next']['setting_value'] ?? 1));
        return get_defined_vars();
    }
}
