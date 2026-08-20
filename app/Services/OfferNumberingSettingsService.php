<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class OfferNumberingSettingsService
{
    public function handle(): void
    {
        require_login(); Auth::requirePermission('offers.templates'); require_offers_ready(); $pdo=Database::pdo();
        OfferCompanyService::ensureSchema($pdo);
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            csrf_check();
            if (($_POST['settings_action'] ?? '') === 'save_companies') {
                OfferCompanyService::saveSettings($pdo, $_POST, $_FILES);
                redirect('/admin/settings/offer-numbering?saved=1#offer-companies');
            }
            foreach(['offer_number_prefix','offer_number_format','offer_number_digits','offer_number_next','cooperation_number_format','cooperation_number_next','customer_number_prefix','customer_number_format','customer_number_digits','customer_number_next','default_validity_days','default_currency','default_wenzel_contact_id'] as $key) {
                $value = trim((string)($_POST[$key] ?? ''));
                $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
                    VALUES (:k, :v, "text", :label, "", 1, NOW(), NOW())
                    ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()');
                $stmt->execute([':v'=>$value, ':k'=>$key, ':label'=>$key]);
            }
            redirect('/admin/settings/offer-numbering?saved=1');
        }
        $settings=[]; foreach($pdo->query('SELECT * FROM offer_settings') as $r) $settings[$r['setting_key']]=$r;
        offer_numbering_ensure_defaults($pdo);
        customer_numbering_ensure_defaults($pdo);
        wenzel_cooperation_schema_ensure($pdo);
        $settings=[]; foreach($pdo->query('SELECT * FROM offer_settings') as $r) $settings[$r['setting_key']]=$r;
        $wenzelContacts=[];
        try { $wenzelContacts=$pdo->query('SELECT wc.*, d.name AS department_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id WHERE wc.is_active=1 ORDER BY COALESCE(d.sort_order,999), wc.sort_order, wc.name')->fetchAll(); } catch(Throwable) {}
        $offerCompanies=OfferCompanyService::all($pdo,false);
        echo (new \App\Views\ViewRenderer())->render('settings/offer-numbering',get_defined_vars());
        exit;
    }
}
