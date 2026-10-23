<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\ContactDataCompletionService;
use PDO;
use Throwable;

final class CommunicationSettingsController extends AbstractController
{
    public function customerPortal(): string
    {
        if (\App\Tenancy\TenantDesignParameters::enabled() && !\App\Tenancy\TenantDesignParameterContext::active()) return (new TenantDesignParameterController())->page('customer-portal');
        \require_login();
        Auth::requirePermission('offers.templates');
        \App\Http\OfferModuleAccess::requireReady();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $height = max(32, min(220, (int)($_POST['customer_portal_logo_height'] ?? 76)));
            $settings = [
                ['customer_portal_logo_height', (string)$height, 'number', 'Kundenportal: Logogröße', 'Höhe des Logos auf der öffentlichen Kundenportal-/Angebotsseite in Pixel.'],
                ['customer_portal_footer_label', trim((string)($_POST['customer_portal_footer_label'] ?? 'Wenzel Logistics')), 'text', 'Kundenportal: Footer-Bezeichnung', 'Bezeichnung in der Fußzeile des Kundenportals.'],
                ['customer_portal_footer_text', \App\Services\OfferPortalPresentationService::cleanFooterText((string)($_POST['customer_portal_footer_text'] ?? '')), 'textarea', 'Kundenportal: Footer-Text', 'Optionaler Hinweistext in der Fußzeile des Kundenportals.'],
                ['customer_portal_footer_website_label', trim((string)($_POST['customer_portal_footer_website_label'] ?? 'Webseite')), 'text', 'Kundenportal: Website-Linktext', 'Linktext für die Website in der Kundenportal-Fußzeile.'],
                ['customer_portal_footer_website_url', trim((string)($_POST['customer_portal_footer_website_url'] ?? '')), 'url', 'Kundenportal: Website-URL', 'URL zur Website in der Kundenportal-Fußzeile.'],
                ['customer_portal_footer_imprint_label', trim((string)($_POST['customer_portal_footer_imprint_label'] ?? 'Impressum')), 'text', 'Kundenportal: Impressum-Linktext', 'Linktext für das Impressum in der Kundenportal-Fußzeile.'],
                ['customer_portal_footer_imprint_url', trim((string)($_POST['customer_portal_footer_imprint_url'] ?? '')), 'url', 'Kundenportal: Impressum-URL', 'URL zum Impressum in der Kundenportal-Fußzeile.'],
            ];
            foreach ($settings as $setting) { \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), ...$setting); }
            Audit::log('customer_portal.settings.updated', \current_user_id(), 'offer_settings', 'customer_portal');
            $this->redirect('/system/settings/customer-portal?saved=1');
        }

        $portalFooter = \App\Services\OfferPortalPresentationService::footerSettings($pdo = Database::pdo());
        if (\App\Tenancy\TenantDesignParameterContext::active()) {
            foreach ($portalFooter as $key => $value) {
                $portalFooter[$key] = \App\Tenancy\TenantDesignParameterContext::value('customer_portal_footer_'.$key, $value);
            }
        }
        return $this->render('settings/customer-portal', [
            'logoHeight' => \App\Services\OfferPortalPresentationService::logoHeight(\App\Core\Database::pdo()),
            'portalFooter' => $portalFooter,
            'colors' => \App\Services\OfferPortalPresentationService::actionColors(\App\Core\Database::pdo()),
        ]);
    }

    public function contactDataCompletion(): string
    {
        \require_login();
        if (!\current_user_is_superadmin()) { http_response_code(403); exit('Diese Einstellung ist nur für Superadmins verfügbar.'); }
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $options = $this->recipientOptions($pdo, \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_report_recipients', ''));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            $selected = [];
            foreach ((array)($_POST['report_recipients'] ?? []) as $email) {
                $email = trim((string)$email); $key = mb_strtolower($email, 'UTF-8');
                if (filter_var($email, FILTER_VALIDATE_EMAIL) && isset($options[$key])) { $selected[$key] = $options[$key]['email']; }
            }
            if (!$selected) { $this->redirect('/system/settings/contact-data-completion?recipient_error='.rawurlencode('Bitte mindestens einen Empfänger für den Kontaktdaten-Gesamtbericht auswählen.')); }
            $day = max(1, min(28, (int)($_POST['check_day'] ?? 1)));
            $values = [
                ['contact_data_completion_enabled', isset($_POST['enabled']) ? '1' : '0', 'bool', 'Kontaktdaten-Prüfung aktiv'],
                ['contact_data_completion_day', (string)$day, 'number', 'Kontaktdaten-Prüfung: Tag'],
                ['contact_data_completion_user_subject', trim((string)($_POST['user_subject'] ?? '')) ?: ContactDataCompletionService::defaultUserSubject(), 'text', 'Kontaktdaten-Prüfung: User-Betreff'],
                ['contact_data_completion_user_body', trim((string)($_POST['user_body'] ?? '')) ?: ContactDataCompletionService::defaultUserBody(), 'text', 'Kontaktdaten-Prüfung: User-Text'],
                ['contact_data_completion_superadmin_subject', trim((string)($_POST['superadmin_subject'] ?? '')) ?: ContactDataCompletionService::defaultSuperadminSubject(), 'text', 'Kontaktdaten-Prüfung: Superadmin-Betreff'],
                ['contact_data_completion_superadmin_body', trim((string)($_POST['superadmin_body'] ?? '')) ?: ContactDataCompletionService::defaultSuperadminBody(), 'text', 'Kontaktdaten-Prüfung: Superadmin-Text'],
                ['contact_data_completion_report_recipients', implode(', ', $selected), 'text', 'Kontaktdaten-Prüfung: Berichtsempfänger'],
            ];
            foreach ($values as $value) { \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), $value[0], $value[1], $value[2], $value[3]); }
            Audit::log('contact_data_completion.settings.updated', \current_user_id(), 'offer_settings', 'contact_data_completion', ['enabled'=>isset($_POST['enabled']), 'day'=>$day, 'report_recipients'=>array_values($selected)]);
            $this->redirect('/system/settings/contact-data-completion?saved=1');
        }

        $selected = [];
        foreach (preg_split('/[\s,;]+/u', \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_report_recipients', '')) ?: [] as $email) { if ($email !== '') { $selected[mb_strtolower($email, 'UTF-8')] = true; } }
        if (!$selected) { foreach ($options as $key=>$option) { if ($option['is_superadmin']) { $selected[$key] = true; } } }

        return $this->render('settings/contact-data-completion', [
            'ready'=>ContactDataCompletionService::isReady($pdo), 'runs'=>ContactDataCompletionService::runs($pdo, 24),
            'enabled'=>\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_enabled', '1') === '1',
            'day'=>max(1, min(28, (int)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_day', '1'))), 'cronKey'=>$cronKey,
            'userSubject'=>\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_user_subject', ContactDataCompletionService::defaultUserSubject()),
            'userBody'=>ContactDataCompletionService::normalizeFirstNameRequirement(\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_user_body', ContactDataCompletionService::defaultUserBody())),
            'superSubject'=>\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_superadmin_subject', ContactDataCompletionService::defaultSuperadminSubject()),
            'superBody'=>ContactDataCompletionService::normalizeFirstNameRequirement(\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'contact_data_completion_superadmin_body', ContactDataCompletionService::defaultSuperadminBody())),
            'recipientOptions'=>$options, 'selectedRecipients'=>$selected,
        ]);
    }

    public function runContactDataCompletion(): never
    {
        $this->requireContactDataCompletionAccess('Nur Superadmins dürfen die Kontaktdaten-Prüfung manuell starten.');
        try {
            $result = ContactDataCompletionService::run(Database::pdo(), 'manual', \current_user_id(), true);
            $this->redirect('/system/settings/contact-data-completion?run_ok=1&run_id='.(int)($result['run_id'] ?? 0).'&open='.(int)($result['incomplete_contacts'] ?? 0));
        } catch (Throwable $e) { $this->redirect('/system/settings/contact-data-completion?run_error='.urlencode($e->getMessage())); }
    }

    public function testContactDataCompletion(): never
    {
        $this->requireContactDataCompletionAccess('Nur Superadmins dürfen Testmails senden.');
        try {
            $result = ContactDataCompletionService::sendTestMail(Database::pdo(), \current_user_id());
            $this->redirect('/system/settings/contact-data-completion?test_sent=1&to='.urlencode((string)($result['to'] ?? '')));
        } catch (Throwable $e) { $this->redirect('/system/settings/contact-data-completion?test_error='.urlencode($e->getMessage())); }
    }

    public function reportContactDataCompletion(): never
    {
        $this->requireContactDataCompletionAccess('Nur Superadmins dürfen Prüfberichte anfordern.');
        try {
            $result = ContactDataCompletionService::sendReportToUser(Database::pdo(), \current_user_id());
            if (!empty($result['skipped'])) { $this->redirect('/system/settings/contact-data-completion?report_skipped=1&open=0'); }
            $this->redirect('/system/settings/contact-data-completion?report_sent=1&to='.urlencode((string)($result['to'] ?? '')).'&open='.(int)($result['incomplete_contacts'] ?? 0));
        } catch (Throwable $e) { $this->redirect('/system/settings/contact-data-completion?report_error='.urlencode($e->getMessage())); }
    }

    private function requireContactDataCompletionAccess(string $message): void
    {
        \require_login();
        if (!\current_user_is_superadmin()) { http_response_code(403); exit($message); }
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
    }

    private function recipientOptions(PDO $pdo, string $configured): array
    {
        $options = [];
        try {
            $rows = $pdo->query("SELECT u.id,u.name,u.email,".\App\Services\PersonNameQueryService::columns($pdo,'users','u')." ,CASE WHEN EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND (r.code='superadmin' OR r.name='Superadmin')) THEN 1 ELSE 0 END AS is_superadmin FROM users u WHERE COALESCE(u.status,'active')='active' AND u.email IS NOT NULL AND TRIM(u.email)<>'' ORDER BY u.name,u.email")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) { $email=trim((string)$row['email']); if (!filter_var($email,FILTER_VALIDATE_EMAIL)) continue; $options[mb_strtolower($email,'UTF-8')]=['email'=>$email,'name'=>\App\Services\PersonNameService::listLabel($row) ?: $email,'is_superadmin'=>!empty($row['is_superadmin']),'external'=>false]; }
        } catch (Throwable $e) { error_log('Kontaktdaten-Berichtsempfänger konnten nicht geladen werden: '.$e->getMessage()); }
        foreach (preg_split('/[\s,;]+/u', trim($configured)) ?: [] as $email) { if (!filter_var($email,FILTER_VALIDATE_EMAIL)) continue; $key=mb_strtolower($email,'UTF-8'); $options[$key] ??= ['email'=>$email,'name'=>$email,'is_superadmin'=>false,'external'=>true]; }
        return $options;
    }
}
