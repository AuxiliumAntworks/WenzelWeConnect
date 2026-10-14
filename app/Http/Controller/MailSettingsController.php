<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class MailSettingsController extends AbstractController
{
    public function runSalesReminders(): never
    {
        if (\App\Services\TenantMailConfiguration::active(Database::pdo())) (new TenantMailSettingsController())->runSalesReminders();
        $result=\App\Services\OfferReminderProcessor::process(\App\Core\Database::pdo(), 50, server: $_SERVER);
        $this->redirect('/system/settings/mail?saved=1&customer_reminders_checked='.(int)$result['customer']['checked'].'&customer_reminders_sent='.(int)$result['customer']['sent'].'&customer_reminders_failed='.(int)$result['customer']['failed'].'&sales_reminders_checked='.(int)$result['sales']['checked'].'&sales_reminders_sent='.(int)$result['sales']['sent'].'&sales_reminders_failed='.(int)$result['sales']['failed']);
    }

    public function oauthStart(): never
    {
        if (\App\Services\TenantMailConfiguration::active(Database::pdo())) (new TenantMailSettingsController())->oauthStart();
        $this->requireOAuthAdministration();
        $clientId = trim((string) \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_m365_client_id', ''));
        $clientSecret = \App\Services\M365SystemConnectionService::clientSecret(Database::pdo());
        if ($clientId === '' || $clientSecret === '') {
            $this->redirect('/system/settings/mail?oauth_error='.urlencode('Bitte zuerst Client ID und Client Secret speichern.'));
        }
        $state = bin2hex(random_bytes(16));
        $_SESSION['wenzel_m365_oauth_state'] = $state;
        $params = [
            'client_id' => $clientId,
            'response_type' => 'code',
            'redirect_uri' => \App\Services\M365SystemConnectionService::redirectUri($_SERVER),
            'response_mode' => 'query',
            'scope' => \App\Services\M365SystemConnectionService::scope(),
            'state' => $state,
            'prompt' => 'select_account',
        ];
        $this->redirect('https://login.microsoftonline.com/'.\App\Services\M365SystemConnectionService::tenant().'/oauth2/v2.0/authorize?'.http_build_query($params));
    }

    public function oauthCallback(): never
    {
        if (\App\Services\TenantMailConfiguration::active(Database::pdo())) $this->redirect('/system/settings/mail?oauth_error='.urlencode('Die Mailverwaltung wurde inzwischen umgestellt. Bitte die Verbindung beim gewünschten Mandanten erneut starten.'));
        $this->requireOAuthAdministration();
        try {
            $state = (string) ($_GET['state'] ?? '');
            if ($state === '' || !hash_equals((string) ($_SESSION['wenzel_m365_oauth_state'] ?? ''), $state)) {
                throw new RuntimeException('OAuth-State ist ungültig. Bitte Verbindung erneut starten.');
            }
            unset($_SESSION['wenzel_m365_oauth_state']);
            if (!empty($_GET['error'])) {
                throw new RuntimeException((string) ($_GET['error_description'] ?? $_GET['error']));
            }
            $code = (string) ($_GET['code'] ?? '');
            if ($code === '') {
                throw new RuntimeException('Microsoft hat keinen Autorisierungscode geliefert.');
            }
            $token = \App\Services\M365SystemConnectionService::exchangeCode($pdo, $code, $_SERVER);
            $accessToken = (string) ($token['access_token'] ?? '');
            if ($accessToken === '') {
                throw new RuntimeException('Microsoft hat kein Access Token geliefert.');
            }
            $profile = \App\Services\GraphClient::request('GET', 'https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName,displayName', $accessToken);
            $email = trim((string) ($profile['mail'] ?? $profile['userPrincipalName'] ?? ''));
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'offer_mail_m365_access_token', $accessToken, 'text', 'Microsoft Graph Access Token', 'Kurzlebiges Access Token.');
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'offer_mail_m365_refresh_token', (string) ($token['refresh_token'] ?? ''), 'text', 'Microsoft Graph Refresh Token', 'Refresh Token für Systemmail-Adresse.');
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'offer_mail_m365_token_expires_at', (string) (time() + (int) ($token['expires_in'] ?? 3600) - 120), 'number', 'Microsoft Graph Token läuft ab', 'Unix timestamp.');
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'offer_mail_m365_connected_email', $email, 'email', 'Verbundenes Microsoft-Konto', 'Systemmail-Adresse für Graph-Versand.');
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'offer_mail_transport', 'microsoft_graph_system', 'select', 'Mailversand-Art', 'Microsoft Graph OAuth / Systemmail-Adresse.');
            Audit::log('offer.mail_settings.m365_connected', current_user_id(), 'offer_settings', 'mail', ['email' => $email]);
            $this->redirect('/system/settings/mail?oauth_connected=1');
        } catch (Throwable $error) {
            Audit::log('offer.mail_settings.m365_connect_failed', current_user_id(), 'offer_settings', 'mail', ['error' => $error->getMessage()]);
            $this->redirect('/system/settings/mail?oauth_error='.urlencode($error->getMessage()));
        }
    }

    public function oauthDisconnect(): never
    {
        if (\App\Services\TenantMailConfiguration::active(Database::pdo())) (new TenantMailSettingsController())->oauthDisconnect();
        $this->requireOAuthAdministration();
        foreach (['offer_mail_m365_access_token', 'offer_mail_m365_refresh_token', 'offer_mail_m365_token_expires_at', 'offer_mail_m365_connected_email'] as $key) {
            \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), $key, '', 'text', $key, 'Zurückgesetzt.');
        }
        Audit::log('offer.mail_settings.m365_disconnected', current_user_id(), 'offer_settings', 'mail');
        $this->redirect('/system/settings/mail?saved=1&oauth_disconnected=1');
    }

    private function requireOAuthAdministration(): void
    {
        require_login();
        Auth::requirePermission('settings.mail');
        $this->requireCredentialsAdministration();
        \App\Http\OfferModuleAccess::requireReady();
    }

    public function index(): void
    {
        if (\App\Services\TenantMailConfiguration::active(Database::pdo())) { echo (new TenantMailSettingsController())->index(); return; }
            require_login(); Auth::requirePermission('settings.mail'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_settings')) {
                    page_start('Maileinstellungen nicht bereit', 'Die Datenbankstruktur für Maileinstellungen fehlt.');
                    echo '<div class="uk-alert-danger" uk-alert><strong>Maileinstellungen können nicht gespeichert werden.</strong><br>Bitte zuerst die Migration <code>050_kal014_017_mail_settings_templates.sql</code> ausführen.</div>';
                    page_end(); exit;
                }
                $legacyMailTransaction=false;
                if(\App\Core\DatabaseSchema::tableExists($pdo,'tenant_mail_configuration_binding')){
                    $pdo->beginTransaction();$legacyMailTransaction=true;
                    $active=$pdo->query('SELECT is_active FROM tenant_mail_configuration_binding WHERE id=1 FOR UPDATE')->fetchColumn();
                    if($active){$pdo->rollBack();echo (new TenantMailSettingsController())->index();return;}
                }
                $mailSettingsAction = (string)($_POST['mail_settings_action'] ?? $_POST['action'] ?? 'save_mail_settings');
                if ($mailSettingsAction === 'test_smtp_connection' || \App\Services\MailCredentialChangeService::changed($pdo, $_POST)) {
                    $this->requireCredentialsAdministration();
                }
                $save = function(string $key, string $value, string $type, string $label, string $description='') use ($pdo) {
                    $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES (:k,:v,:t,:l,:d,1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_type=VALUES(setting_type), label=VALUES(label), description=VALUES(description), is_active=1, updated_at=NOW()')
                        ->execute([':k'=>$key, ':v'=>$value, ':t'=>\App\Services\OfferSettingStore::normalizeType($type), ':l'=>$label, ':d'=>$description]);
                };
                $save('offer_mail_transport', (string)($_POST['offer_mail_transport'] ?? 'php_mail'), 'select', 'Mailversand-Art', 'php_mail, smtp oder microsoft_graph_system.');
                $save('offer_mail_from_email', trim((string)($_POST['offer_mail_from_email'] ?? '')), 'email', 'Technische Absenderadresse', 'Absenderadresse bei Systemmail-Versand.');
                $save('offer_mail_from_name', trim((string)($_POST['offer_mail_from_name'] ?? '')), 'text', 'Absendername', 'Absendername für Angebotsmails.');
                $postedMailFontSize = str_replace(',', '.', trim((string)($_POST['offer_mail_font_size_pt'] ?? '10.5')));
                $mailFontSize = is_numeric($postedMailFontSize) ? max(8.0, min(14.0, (float)$postedMailFontSize)) : 10.5;
                $save('offer_mail_font_size_pt', number_format($mailFontSize, 1, '.', ''), 'number', 'E-Mail Standardschriftgröße', 'Globale Standardschriftgröße für HTML-Mails in Punkt.');
                $systemMailPrimary = trim((string)($_POST['system_mail_template_primary'] ?? '#82BC21'));
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $systemMailPrimary)) { $systemMailPrimary = '#82BC21'; }
                $save('system_mail_template_enabled', isset($_POST['system_mail_template_enabled']) ? '1' : '0', 'boolean', 'Allgemeine Mailvorlage aktiv', 'Formatiert Systemmails automatisch im zentralen HTML-Rahmen.');
                $save('system_mail_template_logo_url', trim((string)($_POST['system_mail_template_logo_url'] ?? '')), 'text', 'Allgemeine Mailvorlage Logo-URL', 'Öffentlich erreichbare absolute Logo-URL für den Mailkopf.');
                $save('system_mail_template_logo_height', (string)max(28, min(140, (int)($_POST['system_mail_template_logo_height'] ?? 64))), 'number', 'Allgemeine Mailvorlage Logo-Höhe', 'Logo-Höhe im Mailkopf in Pixel.');
                $save('system_mail_template_primary', $systemMailPrimary, 'text', 'Allgemeine Mailvorlage Akzentfarbe', 'HEX-Farbe für Badge und Akzente.');
                $save('system_mail_template_footer', \App\Services\MailEditorService::textareaValue((string)($_POST['system_mail_template_footer'] ?? '')), 'textarea', 'Allgemeine Mailvorlage Fußzeile', 'Fußzeile im globalen Mailrahmen.');
                $save('offer_mail_reply_to_mode', (string)($_POST['offer_mail_reply_to_mode'] ?? 'user'), 'select', 'Reply-To-Vorbelegung', 'user, fixed oder empty.');
                $save('offer_mail_reply_to_email', trim((string)($_POST['offer_mail_reply_to_email'] ?? '')), 'email', 'Fixe Reply-To-Adresse', 'Wird verwendet, wenn Reply-To-Modus fixed ist.');
                $save('offer_mail_archive_bcc', trim((string)($_POST['offer_mail_archive_bcc'] ?? '')), 'email', 'Archiv-BCC-Adresse', 'Wird jeder Angebotsmail automatisch als BCC ergänzt.');
                $save('offer_mail_user_copy_enabled', isset($_POST['offer_mail_user_copy_enabled']) ? '1' : '0', 'boolean', 'User-Kopie aktiv', 'Versendender User erhält Kundenmail separat.');
                $save('offer_mail_user_copy_subject_prefix', trim((string)($_POST['offer_mail_user_copy_subject_prefix'] ?? 'Kundenmail: ')), 'text', 'Betreffpräfix User-Kopie', 'Präfix für separate User-Kopie.');
                $save('offer_mail_signature_enabled', isset($_POST['offer_mail_signature_enabled']) ? '1' : '0', 'boolean', 'Allgemeine E-Mail-Signatur aktiv', 'Hängt die globale Signatur an alle Systemmails an.');
                $save('offer_mail_signature_text', trim((string)($_POST['offer_mail_signature_text'] ?? '')), 'html', 'Allgemeine E-Mail-Signatur Text', 'Wartbarer Signaturtext für alle Mails.');
                $save('offer_mail_signature_logo_url', trim((string)($_POST['offer_mail_signature_logo_url'] ?? '')), 'text', 'Allgemeine E-Mail-Signatur Logo-URL', 'Öffentlich erreichbare absolute URL zum Signaturlogo.');
                $save('offer_mail_signature_logo_height', (string)max(20, min(180, (int)($_POST['offer_mail_signature_logo_height'] ?? 52))), 'number', 'Allgemeine E-Mail-Signatur Logohöhe', 'Logohöhe in Pixel.');
                $save('offer_customer_reminder_enabled', isset($_POST['offer_customer_reminder_enabled']) ? '1' : '0', 'boolean', 'Kunden-Reminder aktiv', 'Steuert, ob offene Angebote automatisch beim Kunden nachgefasst werden.');
                $save('offer_customer_reminder_default_days', (string)max(0, (int)($_POST['offer_customer_reminder_default_days'] ?? 5)), 'number', 'Standard-Reminder Kunde Tage', 'Wird bei neuen Angeboten als Standard übernommen. 0 deaktiviert.');
                $save('offer_customer_reminder_repeat_days', (string)max(0, (int)($_POST['offer_customer_reminder_repeat_days'] ?? 0)), 'number', 'Wiedererinnerung Kunde Tage', 'Nach einer gesendeten Kundenerinnerung wird nach dieser Anzahl Tage erneut erinnert. 0 deaktiviert.');
                $save('offer_sales_reminder_enabled', isset($_POST['offer_sales_reminder_enabled']) ? '1' : '0', 'boolean', 'Kundenbetreuer-Reminder aktiv', 'Steuert, ob offene Angebote automatisch beim Kundenbetreuer nachgefasst werden.');
                $save('offer_sales_reminder_default_days', (string)max(0, (int)($_POST['offer_sales_reminder_default_days'] ?? 7)), 'number', 'Standard-Reminder Kundenbetreuer Tage', 'Wird bei neuen Angeboten als Standard übernommen. 0 deaktiviert.');
                $save('offer_sales_reminder_repeat_days', (string)max(0, (int)($_POST['offer_sales_reminder_repeat_days'] ?? 0)), 'number', 'Wiedererinnerung Kundenbetreuer Tage', 'Nach einer gesendeten Erinnerung wird nach dieser Anzahl Tage erneut erinnert. 0 deaktiviert.');
                $save('offer_mail_m365_client_id', trim((string)($_POST['offer_mail_m365_client_id'] ?? '')), 'text', 'Microsoft 365 Client ID', 'Microsoft Entra App Registration / Application Client ID.');
                $postedM365Secret = (string)($_POST['offer_mail_m365_client_secret'] ?? '');
                if ($postedM365Secret !== '') {
                    $save('offer_mail_m365_client_secret_encrypted', \App\Services\M365TokenCipher::encrypt($pdo, $postedM365Secret), 'text', 'Microsoft 365 Client Secret (verschlüsselt)', 'AES-256-GCM-verschlüsselter Client Secret Value aus Microsoft Entra.');
                    $save('offer_mail_m365_client_secret', '', 'text', 'Microsoft 365 Client Secret (veraltet)', 'Klartextfeld nach erfolgreicher Verschlüsselung geleert.');
                } elseif (\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_m365_client_secret_encrypted', '') === ''
                    && \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_m365_client_secret', '') === '') {
                    $save('offer_mail_m365_client_secret_encrypted', '', 'text', 'Microsoft 365 Client Secret (verschlüsselt)', 'AES-256-GCM-verschlüsselter Client Secret Value aus Microsoft Entra.');
                }
                $save('offer_mail_m365_tenant_hint', trim((string)($_POST['offer_mail_m365_tenant_hint'] ?? 'common')), 'text', 'Microsoft 365 Tenant-ID', 'Tenant-ID oder common.');
                $save('offer_mail_m365_connected_email', trim((string)($_POST['offer_mail_m365_connected_email'] ?? '')), 'email', 'Verbundenes Microsoft-Konto', 'Vorbereitung für User-Login.');
                $save('offer_mail_test_mode', isset($_POST['offer_mail_test_mode']) ? '1' : '0', 'boolean', 'Mail-Testmodus', 'Kennzeichnung für Testbetrieb.');
                if (array_key_exists('offer_mail_smtp_host', $_POST)) {
                    $save('offer_mail_smtp_host', trim((string)($_POST['offer_mail_smtp_host'] ?? '')), 'text', 'SMTP-Host', 'Host des SMTP-Servers.');
                }
                if (array_key_exists('offer_mail_smtp_port', $_POST)) {
                    $save('offer_mail_smtp_port', trim((string)($_POST['offer_mail_smtp_port'] ?? '587')), 'number', 'SMTP-Port', 'Typisch: 587 für STARTTLS, 465 für SSL.');
                }
                if (array_key_exists('offer_mail_smtp_encryption', $_POST)) {
                    $save('offer_mail_smtp_encryption', (string)($_POST['offer_mail_smtp_encryption'] ?? 'tls'), 'select', 'SMTP-Verschlüsselung', 'none, tls oder ssl.');
                }
                if (array_key_exists('offer_mail_smtp_username', $_POST)) {
                    $save('offer_mail_smtp_username', trim((string)($_POST['offer_mail_smtp_username'] ?? '')), 'text', 'SMTP-Benutzername', 'Benutzername für SMTP AUTH.');
                }
                $postedSmtpPassword = (string)($_POST['offer_mail_smtp_password'] ?? '');
                if ($postedSmtpPassword !== '') {
                    $save('offer_mail_smtp_password', $postedSmtpPassword, 'password', 'SMTP-Passwort', 'Passwort/App-Passwort für SMTP AUTH.');
                } elseif (array_key_exists('offer_mail_smtp_password', $_POST) && \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_smtp_password', '') === '') {
                    $save('offer_mail_smtp_password', '', 'password', 'SMTP-Passwort', 'Passwort/App-Passwort für SMTP AUTH.');
                }
                if (array_key_exists('offer_mail_smtp_helo', $_POST)) {
                    $save('offer_mail_smtp_helo', trim((string)($_POST['offer_mail_smtp_helo'] ?? 'wenzel.auxilium.at')), 'text', 'SMTP-HELO/EHLO', 'Domain für SMTP HELO/EHLO.');
                }
                if (array_key_exists('offer_mail_smtp_timeout', $_POST)) {
                    $save('offer_mail_smtp_timeout', trim((string)($_POST['offer_mail_smtp_timeout'] ?? '20')), 'number', 'SMTP-Timeout', 'Timeout in Sekunden.');
                }
                $save('tender_final_documents_link_valid_days', (string)max(1, min(365, (int)($_POST['tender_final_documents_link_valid_days'] ?? 14))), 'number', 'Ausschreibung Ergebnisdokumente Linkgültigkeit', 'Gültigkeitsdauer der signierten Downloadlinks für Ergebnisdokumente in Tagen.');
                Audit::log('offer.mail_settings.updated', current_user_id(), 'offer_settings', 'mail');
                if($legacyMailTransaction)$pdo->commit();
                if ($mailSettingsAction === 'test_smtp_connection') {
                    try {
                        if (\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail') !== 'smtp') {
                            throw new RuntimeException('SMTP-Verbindungstest ist nur möglich, wenn als Versandart SMTP gewählt ist.');
                        }
                        $diag = \App\Services\SmtpMailTransport::connectionTest();
                        Audit::log('offer.mail_settings.smtp_connection_ok', current_user_id(), 'offer_settings', 'mail', $diag);
                        redirect('/system/settings/mail?saved=1&smtp_test_ok=1&smtp_ms='.(int)$diag['duration_ms']);
                    } catch (Throwable $e) {
                        Audit::log('offer.mail_settings.smtp_connection_failed', current_user_id(), 'offer_settings', 'mail', ['error'=>$e->getMessage()]);
                        redirect('/system/settings/mail?saved=1&smtp_test_failed='.urlencode($e->getMessage()));
                    }
                }

                if ($mailSettingsAction === 'send_test_mail') {
                    $testTo = trim((string)($_POST['offer_mail_test_to'] ?? ''));
                    $testSubject = trim((string)($_POST['offer_mail_test_subject'] ?? 'Testmail aus Wenzel Kalkulation'));
                    $testBodyRaw = (string)($_POST['offer_mail_test_body'] ?? "Dies ist eine Testmail aus den Wenzel-Maileinstellungen.\n\nWenn diese Mail angekommen ist, funktioniert der aktuell gewählte Versandweg technisch.");
                    $testBodyHtml = \App\Services\MailSignatureService::apply('<div style="'.\App\Services\MailStyleService::base().'">'.\App\Services\MailEditorService::html($testBodyRaw).'</div>', [], Auth::user() ?: []);
                    $testBody = \App\Services\MailEditorService::plainFromHtml($testBodyHtml);
                    $fromEmail = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email', 'angebote@wenzel-logistics.com'));
                    $fromName = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name', 'Wenzel Logistics'));
                    $replyTo = trim((string)($_POST['offer_mail_test_reply_to'] ?? ''));
                    if ($replyTo === '') { $replyTo = \App\Services\MailSenderService::replyTo(Auth::user() ?: []); }
                    try {
                        if ($testTo === '' || !filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
                            throw new RuntimeException('Bitte eine gültige Empfängeradresse für die Testmail angeben.');
                        }
                        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                            throw new RuntimeException('Bitte eine gültige technische Absenderadresse speichern.');
                        }
                        $ok = \App\Services\MailDeliveryService::text($testTo, $testSubject, $testBodyHtml, $fromEmail, $fromName, $replyTo);
                        if (!$ok) { throw new RuntimeException('Die Versandfunktion meldete keinen erfolgreichen Versand.'); }
                        \App\Services\MailTestLogService::record(\App\Core\Database::pdo(), current_user_id(), $testTo, $testSubject, $testBodyHtml, $replyTo, 'sent', '');
                        Audit::log('offer.mail_settings.test_sent', current_user_id(), 'offer_settings', 'mail', ['to'=>$testTo, 'transport'=>\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_transport', 'php_mail')]);
                        redirect('/system/settings/mail?saved=1&test_sent=1');
                    } catch (Throwable $e) {
                        \App\Services\MailTestLogService::record(\App\Core\Database::pdo(), current_user_id(), $testTo ?: '(ungültig)', $testSubject, $testBodyHtml ?? $testBody ?? '', $replyTo, 'failed', $e->getMessage());
                        Audit::log('offer.mail_settings.test_failed', current_user_id(), 'offer_settings', 'mail', ['to'=>$testTo, 'error'=>$e->getMessage()]);
                        redirect('/system/settings/mail?saved=1&test_failed='.urlencode($e->getMessage()));
                    }
                }
                redirect('/system/settings/mail?saved=1');
            }
        $systemMailRedirectUri = \App\Services\M365SystemConnectionService::redirectUri($_SERVER);
        $systemMailPreview = \App\Services\SystemMailTemplateService::html('Beispielmail aus WeConnect', '<p style="'.\App\Services\MailStyleService::base('1.65').';margin:0;color:#273044;">So werden allgemeine Systemmails künftig formatiert.</p>');
        $signaturePreview = \App\Services\MailSignatureService::html([], Auth::user() ?: []);
        $reminderDiagnostics = \App\Services\OfferReminderDiagnosticService::rows($pdo, 50);
        $recentTests = \App\Services\MailTestLogService::recent($pdo, 10);
        $mailHealth = \App\Services\MailConfigurationHealthService::data($pdo);
        $settingsSnapshot = \App\Services\SettingsSnapshot::offer($pdo);
        echo $this->render('settings/mail', get_defined_vars());
    }
    private function requireCredentialsAdministration(): void {
    if (current_user_is_superadmin()) { return; }
    http_response_code(403);
    exit('Keine Berechtigung für Mail-Zugangsdaten.');
}
}
