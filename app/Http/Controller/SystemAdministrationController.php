<?php

namespace App\Http\Controller;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\EuropeanHolidayService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\SystemCompatibilityService;
use App\Services\ImprovementSuggestionReplyService;
use App\Services\ImprovementReplyImageService;
use App\Services\TrustedNetworkService;
use PDO;
use RuntimeException;
use Throwable;

final class SystemAdministrationController extends AbstractController
{
    public function settings(): never { $this->redirect('/system/settings/offers'); }
    public function blockCategories(): never { $this->redirect('/system/settings/block-groups?merged=1'); }
    public function europeanHolidays(): void
    {
        require_login();
        \App\Http\OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        $ready = EuropeanHolidayService::tableReady($pdo);
        $year = (int) ($_GET['year'] ?? 0);
        $country = strtoupper(trim((string) ($_GET['country'] ?? '')));
        $query = trim((string) ($_GET['q'] ?? ''));
        $countries = [];
        $rows = [];
        $upcoming = [];
        if ($ready) {
            EuropeanHolidayService::ensureSeeded($pdo);
            $countries = EuropeanHolidayService::countries($pdo);
            $rows = EuropeanHolidayService::list($pdo, $year, $country, $query);
            $upcoming = EuropeanHolidayService::upcoming($pdo, 8);
        }
        echo $this->render('system/european-holidays', get_defined_vars());
    }
    public function oauthLoginAlias(): never { $this->redirect('/system/system/oauth-login'); }
    public function users(): void
    {
            require_login(); Auth::requirePermission('users.manage'); $pdo=Database::pdo(); \App\Services\UserSignatureSchemaService::ensureUserMail($pdo);
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'signature_text')) { try { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); } catch (Throwable) {} }
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'first_name')) { try { $pdo->exec("ALTER TABLE users ADD COLUMN first_name VARCHAR(120) NULL AFTER name"); } catch (Throwable) {} }
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && !\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'last_name')) { try { $pdo->exec("ALTER TABLE users ADD COLUMN last_name VARCHAR(120) NULL AFTER first_name"); } catch (Throwable) {} }
            $hasUserDeletedAt = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'deleted_at');
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'users') && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'first_name') && \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'last_name')) {
                try {
                    $pdo->exec("UPDATE users
                        SET first_name = CASE
                                WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING(TRIM(name), 1, LENGTH(TRIM(name)) - LENGTH(SUBSTRING_INDEX(TRIM(name), ' ', -1)) - 1))
                                ELSE TRIM(name)
                            END,
                            last_name = CASE
                                WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING_INDEX(TRIM(name), ' ', -1))
                                ELSE ''
                            END
                        WHERE COALESCE(first_name,'')='' AND COALESCE(last_name,'')='' AND TRIM(COALESCE(name,''))<>''");
                } catch (Throwable) {}
            }
            $hasContactLink = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'wenzel_contact_id') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'wenzel_contacts');
            $userOrder = [];
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'last_name')) { $userOrder[] = 'COALESCE(NULLIF(u.last_name,""), u.name)'; }
            if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'users', 'first_name')) { $userOrder[] = 'COALESCE(NULLIF(u.first_name,""), "")'; }
            $userOrder[] = 'u.name';
            $userOrderSql = implode(', ', $userOrder);
            if ($hasContactLink) {
                $linkedContactFirst = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'first_name') ? 'wc.first_name AS linked_contact_first_name' : 'NULL AS linked_contact_first_name';
                $linkedContactLast = \App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'wenzel_contacts', 'last_name') ? 'wc.last_name AS linked_contact_last_name' : 'NULL AS linked_contact_last_name';
                $users=$pdo->query('SELECT u.*, wc.name AS linked_contact_name, '.$linkedContactFirst.', '.$linkedContactLast.', wc.role_title AS linked_contact_role, wc.email AS linked_contact_email, GROUP_CONCAT(DISTINCT r.id ORDER BY r.id SEPARATOR ",") AS role_ids, GROUP_CONCAT(DISTINCT r.name ORDER BY r.name SEPARATOR ", ") AS roles, GROUP_CONCAT(DISTINCT LOWER(r.code) ORDER BY r.code SEPARATOR ",") AS role_codes FROM users u LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id GROUP BY u.id ORDER BY '.$userOrderSql)->fetchAll();
            } else {
                $users=$pdo->query('SELECT u.*, NULL AS linked_contact_name, NULL AS linked_contact_first_name, NULL AS linked_contact_last_name, NULL AS linked_contact_role, NULL AS linked_contact_email, GROUP_CONCAT(DISTINCT r.id ORDER BY r.id SEPARATOR ",") AS role_ids, GROUP_CONCAT(DISTINCT r.name ORDER BY r.name SEPARATOR ", ") AS roles, GROUP_CONCAT(DISTINCT LOWER(r.code) ORDER BY r.code SEPARATOR ",") AS role_codes FROM users u LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id GROUP BY u.id ORDER BY '.$userOrderSql)->fetchAll();
            }
            $roleOptions = [];
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'roles')) {
                try { $roleOptions = $pdo->query('SELECT id, name FROM roles ORDER BY name')->fetchAll() ?: []; } catch (Throwable) { $roleOptions = []; }
            }
            $q = trim((string)($_GET['q'] ?? ''));
            $statusFilter = trim((string)($_GET['status'] ?? ''));
            if ($statusFilter === 'deleted' && !current_user_is_superadmin()) { $statusFilter = ''; }
            $roleFilter = (int)($_GET['role'] ?? 0);
            foreach ($users as &$userRow) {
                $userStatus = strtolower(trim((string)($userRow['status'] ?? '')));
                $userRow['_is_deleted'] = ($hasUserDeletedAt && !empty($userRow['deleted_at']))
                    || in_array($userStatus, ['disabled', 'archived', 'deleted'], true);
            }
            unset($userRow);
            $allUsers = $users;
            $statusOptions = [];
            $stats = ['total'=>count($allUsers), 'active'=>0, 'inactive'=>0, 'deleted'=>0, 'without_contact'=>0, 'without_2fa'=>0, 'without_role'=>0];
            foreach ($allUsers as $row) {
                $status = (string)($row['status'] ?? '');
                if (!empty($row['_is_deleted'])) {
                    $stats['deleted']++;
                } else {
                    if ($status !== '') { $statusOptions[$status] = $status; }
                    if ($status === 'active') { $stats['active']++; } else { $stats['inactive']++; }
                }
                if (trim((string)($row['linked_contact_name'] ?? '')) === '') { $stats['without_contact']++; }
                if (empty($row['two_factor_enabled'])) { $stats['without_2fa']++; }
                if (trim((string)($row['roles'] ?? '')) === '') { $stats['without_role']++; }
            }
            if (current_user_is_superadmin()) { $statusOptions['deleted'] = 'deleted'; }
            ksort($statusOptions);
            $users = array_values(array_filter($users, static function(array $row) use ($q, $statusFilter, $roleFilter): bool {
                $isDeleted = !empty($row['_is_deleted']);
                if ($statusFilter === 'deleted') {
                    if (!$isDeleted) { return false; }
                } elseif ($isDeleted) {
                    return false;
                }
                if ($statusFilter !== '' && $statusFilter !== 'deleted' && (string)($row['status'] ?? '') !== $statusFilter) { return false; }
                if ($roleFilter > 0) {
                    $roleIds = array_filter(array_map('intval', explode(',', (string)($row['role_ids'] ?? ''))));
                    if (!in_array($roleFilter, $roleIds, true)) { return false; }
                }
                if ($q !== '') {
                    $adminName = \App\Services\PersonNameService::admin($row);
                    $linkedAdminName = \App\Services\PersonNameService::admin([
                        'first_name' => $row['linked_contact_first_name'] ?? '',
                        'last_name' => $row['linked_contact_last_name'] ?? '',
                        'name' => $row['linked_contact_name'] ?? '',
                    ]);
                    $haystack = mb_strtolower(trim(implode(' ', [
                        $adminName,
                        (string)($row['name'] ?? ''),
                        (string)($row['username'] ?? ''),
                        (string)($row['email'] ?? ''),
                        $linkedAdminName,
                        (string)($row['linked_contact_name'] ?? ''),
                        (string)($row['linked_contact_email'] ?? ''),
                        (string)($row['roles'] ?? ''),
                    ])), 'UTF-8');
                    if (!str_contains($haystack, mb_strtolower($q, 'UTF-8'))) { return false; }
                }
                return true;
            }));
            $statusLabels = ['active'=>'Aktiv','inactive'=>'Inaktiv','disabled'=>'Gelöscht / deaktiviert','locked'=>'Gesperrt','blocked'=>'Gesperrt','archived'=>'Gelöscht / archiviert','deleted'=>'Gelöscht','invited'=>'Eingeladen'];
            $statusBadge = static function(string $status) use ($statusLabels): string {
                $label = $statusLabels[$status] ?? ($status !== '' ? ucfirst($status) : 'Unbekannt');
                $variant = match ($status) {
                    'active' => 'success',
                    'locked', 'blocked', 'invited' => 'warning',
                    'disabled', 'archived' => 'danger',
                    default => 'neutral',
                };
                $icon = match ($variant) {
                    'success' => 'check',
                    'warning' => 'warning',
                    'danger' => 'ban',
                    default => 'minus',
                };
                return Ui::badge($label, $variant, $icon);
            };
        echo $this->render('system/users', get_defined_vars());
    }


    public function roles(): void
    {
            require_login(); Auth::requirePermission('users.manage'); $pdo=Database::pdo();
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
                $id=(int)($_POST['id'] ?? 0);
                $stmt=$pdo->prepare('SELECT * FROM roles WHERE id=:id LIMIT 1'); $stmt->execute([':id'=>$id]); $role=$stmt->fetch();
                if ($role && empty($role['is_system'])) {
                    $pdo->prepare('DELETE FROM user_roles WHERE role_id=:id')->execute([':id'=>$id]);
                    $pdo->prepare('DELETE FROM role_permissions WHERE role_id=:id')->execute([':id'=>$id]);
                    $pdo->prepare('DELETE FROM roles WHERE id=:id')->execute([':id'=>$id]);
                    Audit::log('role.deleted', current_user_id(), 'role', (string)$id);
                }
                redirect('/system/roles?saved=1');
            }
            $roles=$pdo->query('SELECT r.*, COUNT(DISTINCT ur.user_id) AS user_count, COUNT(DISTINCT rp.permission_id) AS permission_count FROM roles r LEFT JOIN user_roles ur ON ur.role_id=r.id LEFT JOIN role_permissions rp ON rp.role_id=r.id GROUP BY r.id ORDER BY r.is_system DESC, r.name')->fetchAll();
        echo $this->render('system/roles', get_defined_vars());
    }

    public function oauthLogin(): void
    {
            require_login(); Auth::requirePermission('system.view');
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'auth_m365_enabled', !empty($_POST['auth_m365_enabled']) ? '1' : '0', 'bool', 'Microsoft 365 Login aktiv', 'Aktiviert Microsoft OAuth als Loginmethode.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'auth_m365_client_id', trim((string)($_POST['auth_m365_client_id'] ?? '')), 'text', 'Microsoft Login Client ID', 'App-Registrierung in Microsoft Entra.');
                $secret = (string)($_POST['auth_m365_client_secret'] ?? '');
                if ($secret !== '') { \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'auth_m365_client_secret', $secret, 'text', 'Microsoft Login Client Secret', 'Secret Value, nicht Secret ID.'); }
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'auth_m365_tenant_id', trim((string)($_POST['auth_m365_tenant_id'] ?? 'common')) ?: 'common', 'text', 'Microsoft Login Tenant ID', 'Tenant ID oder common.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'auth_m365_allowed_domains', trim((string)($_POST['auth_m365_allowed_domains'] ?? '')), 'text', 'Erlaubte Microsoft Login Domains', 'Kommagetrennte Domains. Leer = alle Domains, sofern User existiert.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_sync_enabled', !empty($_POST['lead_calendar_sync_enabled']) ? '1' : '0', 'bool', 'Lead-Kalendersynchronisierung aktiv', 'Synchronisiert Termin-Leads in Wenzel WeConnect und alle anderen Leads in Wenzel WeLead.');
                $syncTypes=[]; foreach(array_keys(\App\Services\LeadCatalogService::types()) as $calendarType){ if(!empty($_POST['lead_calendar_sync_types'][$calendarType]))$syncTypes[]=$calendarType; }
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_sync_types', implode(',',$syncTypes), 'text', 'Synchronisierte Leadarten', 'Telefonat, Termin, Mail, Anfrage, Kommentar und Vorstellung.');
                foreach(['phone'=>30,'appointment'=>60,'mail'=>30] as $calendarType=>$defaultMinutes){
                    $minutes=max(5,min(480,(int)($_POST['lead_calendar_duration_'.$calendarType]??$defaultMinutes)));
                    \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_duration_'.$calendarType,(string)$minutes,'number','Kalenderdauer '.$calendarType,'Standarddauer in Minuten.');
                }
                $reminder=max(0,min(10080,(int)($_POST['lead_calendar_reminder_minutes']??15)));
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_reminder_minutes',(string)$reminder,'number','Kalender Erinnerung','Minuten vor Beginn für interne Nicht-Termin-Einträge; Kundentermine erhalten keine Outlook-Erinnerung. 0 deaktiviert.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_follow_up_sync_enabled', !empty($_POST['lead_calendar_follow_up_sync_enabled']) ? '1' : '0', 'bool', 'Wiedervorlagen in Wenzel WeLead', 'Synchronisiert Lead- und Verlaufseintrag-Wiedervorlagen als eigene Outlook-Ereignisse.');
                $followUpDuration=max(5,min(480,(int)($_POST['lead_calendar_duration_follow_up']??30)));
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_duration_follow_up',(string)$followUpDuration,'number','Kalenderdauer Wiedervorlage','Standarddauer in Minuten.');
                $categoryDefaults=[
                    'appointment'=>['Wenzel – Termin','preset0'],
                    'phone'=>['Wenzel – Telefonat','preset7'],
                    'mail'=>['Wenzel – Mail','preset3'],
                    'offer_sent'=>['Wenzel – Angebot gesendet','preset4'],
                    'request'=>['Wenzel – Anfrage','preset5'],
                    'comment'=>['Wenzel – Kommentar','preset8'],
                    'introduction'=>['Wenzel – Vorstellung','preset3'],
                    'follow_up'=>['Wenzel – Wiedervorlage','preset1'],
                ];
                $allowedCategoryColors=array_merge(['none'],array_map(static fn($i)=>'preset'.$i,range(0,24)));
                foreach($categoryDefaults as $categoryKey=>$categoryDefault){
                    $categoryName=trim((string)($_POST['lead_calendar_category_'.$categoryKey.'_name']??$categoryDefault[0]));
                    if($categoryName==='')$categoryName=$categoryDefault[0];
                    $categoryColor=(string)($_POST['lead_calendar_category_'.$categoryKey.'_color']??$categoryDefault[1]);
                    if(!in_array($categoryColor,$allowedCategoryColors,true))$categoryColor=$categoryDefault[1];
                    \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_category_'.$categoryKey.'_name',$categoryName,'text','Outlook-Kategorie '.$categoryKey,'Bezeichnung der Outlook-Kategorie.');
                    \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_category_'.$categoryKey.'_color',$categoryColor,'text','Outlook-Kategoriefarbe '.$categoryKey,'Microsoft Outlook preset-Farbe.');
                }
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_reverse_sync_enabled', !empty($_POST['lead_calendar_reverse_sync_enabled']) ? '1' : '0', 'bool', 'Outlook-Rücksynchronisierung aktiv', 'Übernimmt geänderte Termine aus Outlook zurück in Leads.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_reverse_sync_title', !empty($_POST['lead_calendar_reverse_sync_title']) ? '1' : '0', 'bool', 'Outlook-Titel rücksynchronisieren', 'Übernimmt zusätzlich den Outlook-Betreff in den Leadtitel.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_auto_sync_enabled', !empty($_POST['lead_calendar_auto_sync_enabled']) ? '1' : '0', 'bool', 'Automatische Outlook-Synchronisierung', 'Webhook und Delta-Abgleich für die persönlichen WeConnect-/WeLead-Kalender.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_delta_interval_minutes', (string)max(5,min(1440,(int)($_POST['lead_calendar_delta_interval_minutes']??10))), 'number', 'Outlook Delta-Intervall', 'Automatischer Sicherheitsabgleich in Minuten.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'lead_calendar_conflict_minutes', (string)max(0,min(1440,(int)($_POST['lead_calendar_conflict_minutes']??5))), 'number', 'Outlook Konfliktfenster', 'Zeitfenster in Minuten für parallele Änderungen.');
                Audit::log('system.oauth_login_settings_saved', current_user_id(), 'offer_settings', 'auth_m365');
                redirect('/system/system/oauth-login?saved=1');
            }
        $pdo = Database::pdo();
        $calendarConnection = \App\Services\M365LegacyCalendarConnectionService::find($pdo, (int)\current_user_id());
        $leadCalendarRedirectUri = \App\Services\M365UserOAuthConfig::redirectUri($_SERVER);
        $calendarWebhookUrl = \App\Services\LeadCalendarSubscriptionService::webhookUrl($pdo, $_SERVER);
        $settingsSnapshot = \App\Services\SettingsSnapshot::offer($pdo);
        echo $this->render('system/oauth-login', get_defined_vars());
    }

    public function viewAsRole(): void
    {
            require_login();
            if (!current_user_is_superadmin()) { http_response_code(403); exit('Nur Superadmins dürfen die Rollenansicht verwenden.'); }
            $pdo = Database::pdo();
            $viewRoleWhere = current_user_is_sysadmin() ? '' : ' WHERE LOWER(r.code) <> "sysadmin"';
            $roles = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'roles') ? ($pdo->query('SELECT r.*, COUNT(DISTINCT rp.permission_id) AS permission_count FROM roles r LEFT JOIN role_permissions rp ON rp.role_id=r.id'.$viewRoleWhere.' GROUP BY r.id ORDER BY r.is_system DESC, r.name')->fetchAll() ?: []) : [];
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                $roleId = (int)($_POST['role_id'] ?? 0);
                if ($roleId > 0) {
                    $stmt = $pdo->prepare('SELECT id, name, code FROM roles WHERE id=:id LIMIT 1');
                    $stmt->execute([':id'=>$roleId]);
                    $role = $stmt->fetch();
                    if ($role && strtolower((string)($role['code'] ?? '')) === 'sysadmin' && !current_user_is_sysadmin()) {
                        http_response_code(403);
                        exit('Die Sysadmin-Rolle kann ausschließlich von Sysadmins simuliert werden.');
                    }
                    if ($role) {
                        $_SESSION['superadmin_view_role_id'] = (int)$role['id'];
                        Audit::log('superadmin.view_as_role.enabled', current_user_id(), 'role', (string)$role['id'], ['role'=>(string)$role['name'], 'code'=>(string)$role['code']]);
                        redirect('/system?view_as_role=1');
                    }
                }
                unset($_SESSION['superadmin_view_role_id']);
                Audit::log('superadmin.view_as_role.disabled', current_user_id(), 'role', null, []);
                redirect('/system/system/view-as-role?saved=1');
            }
        echo $this->render('system/view-as-role', get_defined_vars());
    }

    public function test500(): void
    {
            require_login();
            if (!current_user_is_sysadmin()) { http_response_code(403); exit('Nur Sysadmins dürfen die 500-Fehlerseite testen.'); }

            if (isset($_GET['preview']) && (string)$_GET['preview'] === '1') {
                Audit::log('system.error_500_preview', current_user_id(), 'system', '500', ['mode' => 'preview']);
                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: text/html; charset=utf-8');
                    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
                }
                wenzel_render_static_500_page();
                exit;
            }

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                Audit::log('system.error_500_test_triggered', current_user_id(), 'system', '500', ['mode' => 'fatal_test']);
                throw new RuntimeException('Absichtlich ausgelöster HTTP-500-Test für die Wenzel-Fehlerseite.');
            }
        echo $this->render('system/test-500', get_defined_vars());
    }

    public function addressDataQuality(): void
    {
            require_login();
            if (!current_user_is_superadmin()) { http_response_code(403); exit('Diese Einstellung ist nur für Superadmins verfügbar.'); }
            \App\Http\OfferModuleAccess::requireReady();
            $pdo = Database::pdo();

            $vatRuns = [];
            $bmdRuns = [];
            $vatStatusMessage = '';
            $bmdStatusMessage = '';
            $vatRunCount = null;
            $bmdRunCount = null;
            $vatCronWindowStart = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'monthly_vat_check_cron_window_start', '00:00')) ?: '00:00';
            $vatCronWindowEnd = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'monthly_vat_check_cron_window_end', '05:00')) ?: '05:00';
            $cronStatuses = [
                'monthly_vat_check' => \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'monthly_vat_check'),
                'address0_bmd_import' => \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'address0_bmd_import'),
                'contact_data_completion' => \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'contact_data_completion'),
            ];
            try {
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'monthly_vat_check_runs')) {
                    $vatRunCount = (int)$pdo->query('SELECT COUNT(*) FROM monthly_vat_check_runs')->fetchColumn();
                }
            } catch (Throwable) {}
            try {
                if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'address0_bmd_uid_import_runs')) {
                    $bmdRunCount = (int)$pdo->query('SELECT COUNT(*) FROM address0_bmd_uid_import_runs')->fetchColumn();
                }
            } catch (Throwable) {}
            try {
                if (class_exists(MonthlyVatCheckService::class) && MonthlyVatCheckService::isReady($pdo)) {
                    $vatRuns = MonthlyVatCheckService::runs($pdo, 5);
                } else {
                    $missingVatTables = [];
                    foreach (['monthly_vat_check_runs', 'monthly_vat_check_rows', 'customers'] as $requiredVatTable) {
                        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, $requiredVatTable)) { $missingVatTables[] = $requiredVatTable; }
                    }
                    $vatStatusMessage = $missingVatTables
                        ? 'UID-/VAT-Prüfung ist noch nicht bereit. Fehlende Tabelle(n): '.implode(', ', $missingVatTables).'. Bitte Migration 173_monthly_vat_check_reports.sql ausführen.'
                        : 'UID-/VAT-Prüfung ist noch nicht bereit. Serviceklasse geladen: '.(class_exists(MonthlyVatCheckService::class) ? 'ja' : 'nein').'.';
                }
            } catch (Throwable $e) {
                $vatStatusMessage = 'UID-/VAT-Prüfung konnte nicht gelesen werden: '.$e->getMessage();
            }
            try {
                if (class_exists(Address0ImportAnalysisService::class)) {
                    $bmdRuns = Address0ImportAnalysisService::latestBmdUidImportRuns($pdo, 5);
                } else {
                    $bmdStatusMessage = 'BMD-Importservice ist nicht geladen.';
                }
            } catch (Throwable $e) {
                $bmdStatusMessage = 'BMD-Import konnte nicht gelesen werden: '.$e->getMessage();
            }

            $fmtQuality = static fn(int|float|string|null $value): string => is_numeric($value) ? number_format((float)$value, 0, ',', '.') : e((string)($value ?? ''));
            $statusClass = static function (string $status): string {
                return match ($status) {
                    'running' => 'uk-label-warning',
                    'completed', 'completed_with_warnings' => 'w-badge-active',
                    'completed_with_errors', 'failed' => 'uk-label-danger',
                    default => 'w-badge-inactive',
                };
            };
            $bmdStatusLabel = static function (string $status): string {
                return match ($status) {
                    'running' => 'läuft',
                    'completed' => 'abgeschlossen',
                    'completed_with_errors' => 'abgeschlossen mit Fehlern',
                    'failed' => 'fehlgeschlagen',
                    default => $status !== '' ? $status : 'unbekannt',
                };
            };
        echo $this->render('system/address-data-quality', get_defined_vars());
    }

    public function monthlyVatCheck(): void
    {
            require_login();
            if (!current_user_is_superadmin()) { http_response_code(403); exit('Diese Einstellung ist nur für Superadmins verfügbar.'); }
            \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
            if($_SERVER['REQUEST_METHOD']==='POST'){
                csrf_check();
                try {
                    $vatActiveOnly = \App\Services\MonthlyVatCustomerPolicyService::fromInput($_POST);
                    $vatPostedPlans = isset($_POST['vat_plans_present'])
                        ? \App\Services\MonthlyVatPlanService::normalize($_POST['vat_plans'] ?? []) : null;
                    $excludedCountries = isset($_POST['vat_country_blacklist_present'])
                        ? \App\Services\MonthlyVatCountryPolicyService::normalize($_POST['vat_excluded_countries'] ?? []) : null;
                } catch (\RuntimeException $exception) {
                    redirect('/system/settings/monthly-vat-check?error='.rawurlencode($exception->getMessage()));
                }
                $postedIds=$_POST['report_user_ids']??[];
                $postedIds=is_array($postedIds)?array_values(array_unique(array_filter(array_map('intval',$postedIds),static fn(int $id):bool=>$id>0))):[];
                $validIds=[];
                if($postedIds){$ph=implode(',',array_fill(0,count($postedIds),'?'));$stmt=$pdo->prepare("SELECT id,email FROM users WHERE status='active' AND id IN (".$ph.')');$stmt->execute($postedIds);foreach($stmt->fetchAll(PDO::FETCH_ASSOC)?:[] as $u)if(filter_var(trim((string)($u['email']??'')),FILTER_VALIDATE_EMAIL))$validIds[]=(int)$u['id'];$validIds=array_values(array_unique($validIds));sort($validIds,SORT_NUMERIC);}
                $extraRaw=trim((string)($_POST['report_extra_emails']??''));
                if(function_exists('editorjs_is_json')&&editorjs_is_json($extraRaw))$extraRaw=trim((string)\App\Services\MailEditorService::plain($extraRaw));
                $extra=[];$invalid=[];foreach(preg_split('/[;,\r
]+/',$extraRaw)?:[] as $part){$email=trim((string)$part);if($email==='')continue;if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$invalid[]=$email;continue;}$extra[mb_strtolower($email,'UTF-8')]=$email;}
                if($invalid)redirect('/system/settings/monthly-vat-check?error='.urlencode('Ungültige E-Mail-Adresse(n): '.implode(', ',$invalid)));
                $day=max(1,min(28,(int)($_POST['check_day']??1)));
                $cronBatchLimit=max(1,min(20,(int)($_POST['cron_batch_limit']??2)));
                $cronWindowStart=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',(string)($_POST['cron_window_start']??''))?(string)$_POST['cron_window_start']:'00:00';
                $cronWindowEnd=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',(string)($_POST['cron_window_end']??''))?(string)$_POST['cron_window_end']:'05:00';
                $subject=trim((string)($_POST['report_subject']??''))?:'Monatliche UID-/VAT-Prüfung {month}: {status}';
                $oldHmrcEnvironment=strtolower(trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'hmrc_vat_environment','sandbox')));
                $oldHmrcClientId=trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'hmrc_vat_client_id',''));
                $oldHmrcSecretPayload=trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'hmrc_vat_client_secret_encrypted',''));
                $hmrcEnvironment=strtolower(trim((string)($_POST['hmrc_environment']??'sandbox')));
                if(!in_array($hmrcEnvironment,['sandbox','production'],true))$hmrcEnvironment='sandbox';
                $hmrcClientId=trim((string)($_POST['hmrc_client_id']??''));
                $hmrcSecretInput=trim((string)($_POST['hmrc_client_secret']??''));
                $hmrcSecretChanged=false;
                if(isset($_POST['hmrc_client_secret_remove'])){$hmrcSecretPayload='';$hmrcSecretChanged=$oldHmrcSecretPayload!=='';}
                elseif($hmrcSecretInput!==''){$hmrcSecretPayload=\App\Services\HmrcVatCipher::encrypt(\App\Core\Database::pdo(), $hmrcSecretInput);$hmrcSecretChanged=true;}
                else{$hmrcSecretPayload=$oldHmrcSecretPayload;}

                if ($vatPostedPlans !== null) {
                    try { \App\Services\MonthlyVatPlanService::save($pdo, $vatPostedPlans); }
                    catch (\RuntimeException $exception) { redirect('/system/settings/monthly-vat-check?error='.rawurlencode($exception->getMessage())); }
                }
                if ($excludedCountries !== null) { \App\Services\MonthlyVatCountryPolicyService::save($pdo, $excludedCountries); }
                if ($vatActiveOnly !== null) { \App\Services\MonthlyVatCustomerPolicyService::save($pdo, $vatActiveOnly); }
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_enabled',isset($_POST['enabled'])?'1':'0','bool','Monatliche UID-/VAT-Prüfung aktiv','Prüft einmal pro Monat alle Unternehmen mit hinterlegter UID über EU-VIES beziehungsweise britische VAT IDs über HMRC.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_day',(string)$day,'number','Monatliche UID-/VAT-Prüfung: Tag','Kalendertag 1 bis 28, ab dem der Cronlauf ausgeführt werden darf.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_cron_batch_limit',(string)$cronBatchLimit,'number','Monatliche UID-/VAT-Prüfung: UIDs pro Cron-Aufruf','Maximale Anzahl UID-/VAT-Prüfungen pro Cron-Aufruf zur Verteilung über den Monat.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_cron_window_start',$cronWindowStart,'text','Monatliche UID-/VAT-Prüfung: Cronfenster Beginn','Uhrzeit, ab der der Cron UID-Prüfungen verarbeitet.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_cron_window_end',$cronWindowEnd,'text','Monatliche UID-/VAT-Prüfung: Cronfenster Ende','Uhrzeit, ab der der Cron keine UID-Prüfungen mehr verarbeitet.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_report_user_ids',json_encode($validIds,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?:'[]','json','Monatliche UID-/VAT-Prüfung: interne Empfänger','Benutzer-IDs der internen Berichtsempfänger.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_report_extra_emails',implode("
",array_values($extra)),'text','Monatliche UID-/VAT-Prüfung: zusätzliche Empfänger','Zusätzliche E-Mail-Adressen für den monatlichen Prüfbericht.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'monthly_vat_check_report_subject',$subject,'text','Monatliche UID-/VAT-Prüfung: Betreff','Platzhalter: {month}, {status}, {valid}, {invalid}, {warnings}, {errors}.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_check_enabled',isset($_POST['hmrc_enabled'])?'1':'0','bool','HMRC VAT-Prüfung aktiv','Prüft britische VAT IDs mit Länderkennzeichen GB über die HMRC Check a UK VAT number API v2.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_environment',$hmrcEnvironment,'text','HMRC VAT Umgebung','Sandbox oder Produktion.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_client_id',$hmrcClientId,'text','HMRC VAT Client ID','Client ID der registrierten HMRC-Anwendung.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_client_secret_encrypted',$hmrcSecretPayload,'text','HMRC VAT Client Secret','AES-256-GCM-verschlüsseltes Client Secret der HMRC-Anwendung.');
                if($oldHmrcEnvironment!==$hmrcEnvironment||$oldHmrcClientId!==$hmrcClientId||$hmrcSecretChanged){\App\Services\HmrcVatTokenService::clearCachedToken(\App\Core\Database::pdo());}
                Audit::log('monthly_vat_check.settings.updated',current_user_id(),'offer_settings','monthly_vat_check',['plans'=>$vatPostedPlans,'excluded_countries'=>$excludedCountries,'active_only'=>$vatActiveOnly,'enabled'=>isset($_POST['enabled']),'day'=>$day,'cron_batch_limit'=>$cronBatchLimit,'cron_window_start'=>$cronWindowStart,'cron_window_end'=>$cronWindowEnd,'user_ids'=>$validIds,'extra_emails'=>array_values($extra),'hmrc_enabled'=>isset($_POST['hmrc_enabled']),'hmrc_environment'=>$hmrcEnvironment,'hmrc_client_id_configured'=>$hmrcClientId!=='','hmrc_client_secret_configured'=>$hmrcSecretPayload!=='']);
                redirect('/system/settings/monthly-vat-check?saved=1');
            }
        $vatPlans = \App\Services\MonthlyVatPlanService::resolved(\App\Services\MonthlyVatPlanService::load($pdo));
        $vatPlansReady = \App\Services\MonthlyVatScopeService::ready($pdo);
        $vatCountryPolicy = \App\Services\MonthlyVatCountryPolicyService::pageData($pdo);
        echo $this->render('system/monthly-vat-check', \App\Services\MonthlyVatSettingsPageService::data($pdo, $_GET) + get_defined_vars());
    }

    public function vatChecks(): void
    {
            require_login();
            if (!current_user_is_superadmin()) { http_response_code(403); exit('Nicht berechtigt.'); }
            $pdo=Database::pdo();
            $runs=MonthlyVatCheckService::runs($pdo,120);
        $vatPlans = \App\Services\MonthlyVatPlanService::resolved(\App\Services\MonthlyVatPlanService::load($pdo));
        $vatPlansReady = \App\Services\MonthlyVatScopeService::ready($pdo);
        $vatChecksReady = MonthlyVatCheckService::isReady($pdo);
        echo $this->render('system/vat-checks', get_defined_vars());
    }

    public function mssqlContacts(): void
    {
            require_login(); Auth::requirePermission('settings.view');
            $mssqlPostAction = (string)($_POST['action'] ?? '');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $mssqlPostAction === 'create_child_company_relationship') {
                Auth::requirePermission('customers.edit');
                csrf_check();
                $childCustomerId = (int)($_POST['child_customer_id'] ?? 0);
                $parentCustomerId = (int)($_POST['parent_customer_id'] ?? 0);
                $childAddressId = (int)($_POST['child_customer_address_id'] ?? 0);
                $shippingnetCustomerNumber = trim((string)($_POST['shippingnet_customer_number'] ?? ''));
                $shippingnetAddressId = trim((string)($_POST['shippingnet_address_id'] ?? ''));
                $returnParams = [
                    'address_test'=>'1',
                    'address_q'=>trim((string)($_POST['return_q'] ?? '')),
                    'address_status'=>trim((string)($_POST['return_status'] ?? 'all')),
                    'address_limit'=>(string)max(25, min(2500, (int)($_POST['return_limit'] ?? 250))),
                ];
                if (!empty($_POST['return_show_unassigned'])) { $returnParams['show_unassigned'] = '1'; }
                try {
                    if ($childCustomerId < 1 || $parentCustomerId < 1 || $childCustomerId === $parentCustomerId) {
                        throw new RuntimeException('Mutter- oder Tochterunternehmen ist ungültig.');
                    }
                    $pdo = Database::pdo();
                    \App\Services\CustomerHierarchySchemaService::ensure($pdo);
                    $childStmt = $pdo->prepare('SELECT id,name,parent_customer_id FROM customers WHERE id=:id LIMIT 1');
                    $childStmt->execute([':id'=>$childCustomerId]);
                    $childCompany = $childStmt->fetch();
                    $parentStmt = $pdo->prepare('SELECT id,name FROM customers WHERE id=:id LIMIT 1');
                    $parentStmt->execute([':id'=>$parentCustomerId]);
                    $parentCompany = $parentStmt->fetch();
                    if (!$childCompany || !$parentCompany) { throw new RuntimeException('Mutter- oder Tochterunternehmen wurde nicht gefunden.'); }
                    if ($childAddressId > 0) {
                        $addressStmt = $pdo->prepare('SELECT id FROM customer_addresses WHERE id=:id AND customer_id=:customer_id LIMIT 1');
                        $addressStmt->execute([':id'=>$childAddressId, ':customer_id'=>$childCustomerId]);
                        if (!$addressStmt->fetchColumn()) { throw new RuntimeException('Die Zieladresse gehört nicht zum Tochterunternehmen.'); }
                    }
                    $existingParentId = (int)($childCompany['parent_customer_id'] ?? 0);
                    if ($existingParentId > 0 && $existingParentId !== $parentCustomerId) {
                        throw new RuntimeException('Das Unternehmen besitzt bereits eine andere Muttergesellschaft. Bitte die Beziehung in der Kundenakte prüfen.');
                    }
                    $validationError = \App\Services\CustomerHierarchyService::parentError($pdo, $childCustomerId, $parentCustomerId);
                    if ($validationError !== null) { throw new RuntimeException($validationError); }
                    $pdo->beginTransaction();
                    if ($existingParentId !== $parentCustomerId) {
                        $update = $pdo->prepare('UPDATE customers SET parent_customer_id=:parent_customer_id,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
                        $update->execute([':parent_customer_id'=>$parentCustomerId, ':updated_by'=>current_user_id() ?: null, ':id'=>$childCustomerId]);
                    }
                    $shippingnetMappingId = 0;
                    if ($shippingnetCustomerNumber !== '' || $shippingnetAddressId !== '') {
                        $mappingSql = "SELECT id,customer_id,customer_address_id,source_customer_number,external_address_id FROM customer_external_ids WHERE source='shippingnet' AND is_active=1 AND customer_id IN (:parent_customer_id,:child_customer_id)";
                        $mappingParams = [':parent_customer_id'=>$parentCustomerId, ':child_customer_id'=>$childCustomerId];
                        if ($shippingnetCustomerNumber !== '') {
                            $mappingSql .= " AND UPPER(REPLACE(TRIM(source_customer_number),' ',''))=UPPER(REPLACE(TRIM(:source_customer_number),' ',''))";
                            $mappingParams[':source_customer_number'] = $shippingnetCustomerNumber;
                        }
                        if ($shippingnetAddressId !== '') {
                            $mappingSql .= " AND UPPER(REPLACE(TRIM(external_address_id),' ',''))=UPPER(REPLACE(TRIM(:external_address_id),' ',''))";
                            $mappingParams[':external_address_id'] = $shippingnetAddressId;
                        }
                        $mappingSql .= ' ORDER BY (customer_id=:preferred_parent_id) DESC,id DESC LIMIT 2 FOR UPDATE';
                        $mappingParams[':preferred_parent_id'] = $parentCustomerId;
                        $mappingStmt = $pdo->prepare($mappingSql);
                        $mappingStmt->execute($mappingParams);
                        $matchingMappings = $mappingStmt->fetchAll() ?: [];
                        if (count($matchingMappings) !== 1) {
                            throw new RuntimeException(count($matchingMappings) > 1
                                ? 'Die Shipping.net-Nummern sind nicht mehr eindeutig zugeordnet. Bitte den Adress-Abgleich erneut ausführen.'
                                : 'Die Shipping.net-Zuordnung wurde zwischenzeitlich geändert. Bitte den Adress-Abgleich erneut ausführen.');
                        }
                        $shippingnetMapping = $matchingMappings[0];
                        $shippingnetMappingId = (int)$shippingnetMapping['id'];
                        $existingAtTargetSql = "SELECT id FROM customer_external_ids WHERE source='shippingnet' AND customer_id=:customer_id AND is_active=1 AND id<>:mapping_id";
                        $existingAtTargetParams = [':customer_id'=>$childCustomerId, ':mapping_id'=>$shippingnetMappingId];
                        if ($childAddressId > 0) { $existingAtTargetSql .= ' AND customer_address_id=:customer_address_id'; $existingAtTargetParams[':customer_address_id']=$childAddressId; }
                        else { $existingAtTargetSql .= ' AND customer_address_id IS NULL'; }
                        $existingAtTargetSql .= ' LIMIT 1 FOR UPDATE';
                        $existingAtTargetStmt = $pdo->prepare($existingAtTargetSql);
                        $existingAtTargetStmt->execute($existingAtTargetParams);
                        if ($existingAtTargetStmt->fetchColumn()) {
                            throw new RuntimeException('Beim Tochterunternehmen ist an dieser Adresse bereits eine andere Shipping.net-Zuordnung vorhanden.');
                        }
                        if ((int)$shippingnetMapping['customer_id'] !== $childCustomerId
                            || ($childAddressId > 0 ? (int)($shippingnetMapping['customer_address_id'] ?? 0) !== $childAddressId : $shippingnetMapping['customer_address_id'] !== null)) {
                            $moveMapping = $pdo->prepare('UPDATE customer_external_ids SET customer_id=:customer_id,customer_address_id=:customer_address_id,updated_by=:updated_by,updated_at=NOW() WHERE id=:id');
                            $moveMapping->execute([
                                ':customer_id'=>$childCustomerId,
                                ':customer_address_id'=>$childAddressId > 0 ? $childAddressId : null,
                                ':updated_by'=>current_user_id() ?: null,
                                ':id'=>$shippingnetMappingId,
                            ]);
                            $moveFacts = $pdo->prepare('UPDATE revenue_facts SET customer_id=:customer_id,customer_address_id=:customer_address_id,updated_at=NOW() WHERE customer_external_id=:mapping_id');
                            $moveFacts->execute([
                                ':customer_id'=>$childCustomerId,
                                ':customer_address_id'=>$childAddressId > 0 ? $childAddressId : null,
                                ':mapping_id'=>$shippingnetMappingId,
                            ]);
                        }
                    }
                    $pdo->commit();
                    Audit::log('customer.parent_assigned_from_mssql_conflict', current_user_id(), 'customer', (string)$childCustomerId, [
                        'parent_customer_id'=>$parentCustomerId,
                        'parent_customer_name'=>(string)$parentCompany['name'],
                        'shippingnet_mapping_id'=>$shippingnetMappingId ?: null,
                        'shippingnet_customer_number'=>$shippingnetCustomerNumber ?: null,
                        'shippingnet_address_id'=>$shippingnetAddressId ?: null,
                        'source'=>'mssql_address_comparison',
                    ]);
                    $returnParams['relationship_saved'] = '1';
                    $returnParams['relationship_child'] = (string)$childCompany['name'];
                    $returnParams['relationship_parent'] = (string)$parentCompany['name'];
                    if ($shippingnetMappingId > 0) { $returnParams['shippingnet_moved'] = '1'; }
                    $refreshJobId = MssqlAddressJobService::enqueue($pdo, 'compare', [
                        'search'=>(string)$returnParams['address_q'],
                        'status'=>(string)$returnParams['address_status'],
                        'limit'=>(int)$returnParams['address_limit'],
                        'include_unassigned'=>!empty($returnParams['show_unassigned']),
                    ], current_user_id());
                    $returnParams['job_id'] = (string)$refreshJobId;
                    $returnParams['queued'] = '1';
                } catch (Throwable $e) {
                    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
                    $returnParams['relationship_error'] = $e->getMessage();
                }
                redirect('/system/system/mssql-contacts?'.http_build_query($returnParams));
            }
            $mssqlQueueActions = ['queue_address_test','fill_missing_address_data','save_address0_mapping','bulk_save_address0_mappings','bulk_fill_missing_data'];
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && in_array($mssqlPostAction, $mssqlQueueActions, true)) {
                if ($mssqlPostAction !== 'queue_address_test') { Auth::requirePermission('customers.edit'); }
                csrf_check();
                $returnParams = [
                    'address_test' => '1',
                    'address_q' => trim((string)($_POST['return_q'] ?? '')),
                    'address_status' => trim((string)($_POST['return_status'] ?? 'all')),
                    'address_limit' => (string)max(25, min(2500, (int)($_POST['return_limit'] ?? 250))),
                ];
                if (!empty($_POST['return_show_unassigned'])) { $returnParams['show_unassigned'] = '1'; }
                try {
                    $queueType = match ($mssqlPostAction) {
                        'queue_address_test' => 'compare',
                        'save_address0_mapping' => 'save_mapping',
                        'fill_missing_address_data' => 'fill_missing',
                        'bulk_save_address0_mappings' => 'bulk_save_mappings',
                        'bulk_fill_missing_data' => 'bulk_fill_missing',
                    };
                    $payload = [
                        'search'=>(string)$returnParams['address_q'],
                        'status'=>(string)$returnParams['address_status'],
                        'limit'=>(int)$returnParams['address_limit'],
                        'include_unassigned'=>!empty($returnParams['show_unassigned']),
                    ];
                    if (in_array($queueType, ['save_mapping','fill_missing'], true)) {
                        $payload += [
                            'customer_id'=>(int)($_POST['customer_id'] ?? 0),
                            'source_company_raw'=>(string)($_POST['source_company_raw'] ?? ''),
                            'source_uid_raw'=>(string)($_POST['source_uid_raw'] ?? ''),
                            'source_address_hash'=>(string)($_POST['source_address_hash'] ?? ''),
                            'source_record_key'=>(string)($_POST['source_record_key'] ?? ''),
                        ];
                    }
                    $jobId = MssqlAddressJobService::enqueue(Database::pdo(), $queueType, $payload, current_user_id());
                    $returnParams['job_id'] = (string)$jobId;
                    $returnParams['queued'] = '1';
                } catch (Throwable $e) {
                    $returnParams['fill_error'] = $e->getMessage();
                }
                redirect('/system/system/mssql-contacts?'.http_build_query($returnParams));
            }
        extract(\App\Services\MssqlContactsPageService::data(Database::pdo(), $_GET), EXTR_OVERWRITE);
        echo $this->render('system/mssql-contacts', get_defined_vars());
    }

    public function mssqlDrivers(): void
    {
            require_login(); Auth::requirePermission('settings.view');
            if (!current_user_is_sysadmin()) { http_response_code(403); exit('Die technische Treiberprüfung ist nur für Sysadmins verfügbar.'); }
            $pdoDrivers = class_exists(PDO::class) ? PDO::getAvailableDrivers() : [];
            $hasPdoSqlsrv = extension_loaded('pdo_sqlsrv') && in_array('sqlsrv', $pdoDrivers, true);
            $hasSqlsrv = extension_loaded('sqlsrv');
            $hasAnySqlServerDriver = $hasPdoSqlsrv || $hasSqlsrv;
            $cfg = MssqlContacts::config();
            $rows = [
                ['PDO', 'pdo', extension_loaded('pdo'), 'Basis fuer datenbankunabhaengige Verbindungen.'],
                ['PDO SQL Server', 'pdo_sqlsrv', $hasPdoSqlsrv, 'Empfohlen fuer direkte MS-SQL-Imports per PDO.'],
                ['SQL Server API', 'sqlsrv', $hasSqlsrv, 'Alternative Microsoft-spezifische API.'],
                ['ODBC', 'odbc', extension_loaded('odbc'), 'Alternative ueber ODBC-DSN, falls bewusst so konfiguriert.'],
                ['OpenSSL', 'openssl', extension_loaded('openssl'), 'Empfohlen fuer verschluesselte Verbindungen.'],
                ['mbstring', 'mbstring', extension_loaded('mbstring'), 'Empfohlen fuer saubere UTF-8-Verarbeitung.'],
            ];
        echo $this->render('system/mssql-drivers', get_defined_vars());
    }

    public function trustedNetworks(): void
    {
            require_login(); Auth::requirePermission('networks.manage'); $pdo=Database::pdo();
            $networkBasePath = '/system/settings/trusted-networks';
            BrowserTestAccessService::ensureSchema($pdo);
            if($_SERVER['REQUEST_METHOD']==='POST'){
                csrf_check();
                $action=(string)($_POST['action'] ?? 'save');
                if ($action === 'create_browser_test_access') {
                    $userId=(int)(current_user_id() ?: 0);
                    $clientIp=TrustedNetworkService::resolveClientIp($_SERVER);
                    if ($userId <= 0 || !filter_var($clientIp, FILTER_VALIDATE_IP)) {
                        redirect($networkBasePath.'?error=test_access_ip');
                    }
                    try {
                        $created=BrowserTestAccessService::create($userId, $userId, $clientIp);
                        $testUrl=\App\Services\ApplicationUrlService::publicBase($_SERVER).'/system/browser-test-access/#token='.rawurlencode($created['token']);
                        $_SESSION['browser_test_access_created']=[
                            'id'=>(int)$created['id'],
                            'url'=>$testUrl,
                            'bound_ip'=>$clientIp,
                            'expires_at'=>(string)$created['expires_at'],
                        ];
                        Audit::log('settings.browser_test_access.created', $userId, 'browser_test_access_tokens', (string)$created['id'], [
                            'bound_ip'=>$clientIp,
                            'expires_at'=>(string)$created['expires_at'],
                        ]);
                        redirect($networkBasePath.'?test_access_created=1');
                    } catch (Throwable $e) {
                        error_log('Browser-Testzugang konnte nicht erstellt werden: '.$e->getMessage());
                        redirect($networkBasePath.'?error=test_access_create');
                    }
                }
                if ($action === 'revoke_browser_test_access') {
                    $tokenId=(int)($_POST['id'] ?? 0);
                    $userId=(int)(current_user_id() ?: 0);
                    if (BrowserTestAccessService::revoke($tokenId, $userId)) {
                        Audit::log('settings.browser_test_access.revoked', $userId, 'browser_test_access_tokens', (string)$tokenId);
                    }
                    redirect($networkBasePath.'?test_access_revoked=1');
                }
                if ($action === 'delete') {
                    $id=(int)($_POST['id'] ?? 0);
                    if ($id > 0) {
                        $stmt=$pdo->prepare('SELECT * FROM trusted_networks WHERE id=:id LIMIT 1');
                        $stmt->execute([':id'=>$id]);
                        $deletedNetwork=$stmt->fetch();
                        if ($deletedNetwork) {
                            $pdo->prepare('DELETE FROM trusted_networks WHERE id=:id LIMIT 1')->execute([':id'=>$id]);
                            Audit::log('settings.trusted_network.deleted', current_user_id(), 'trusted_networks', (string)$id, [
                                'name'=>(string)($deletedNetwork['name'] ?? ''),
                                'ip_address'=>(string)($deletedNetwork['ip_address'] ?? ''),
                                'cidr_range'=>(string)($deletedNetwork['cidr_range'] ?? ''),
                            ]);
                        }
                    }
                    redirect($networkBasePath.'?deleted=1');
                }
                $id=(int)($_POST['id'] ?? 0);
                $name=trim((string)($_POST['name'] ?? ''));
                $ipAddress=trim((string)($_POST['ip_address'] ?? ''));
                $cidrRange=trim((string)($_POST['cidr_range'] ?? ''));
                if ($name === '') { redirect($networkBasePath.'?error=name'); }
                if ($ipAddress === '' && $cidrRange === '') { redirect($networkBasePath.'?error=address'); }
                if ($ipAddress !== '' && !filter_var($ipAddress, FILTER_VALIDATE_IP)) { redirect($networkBasePath.'?error=ip'); }
                if ($cidrRange !== '') {
                    $cidrParts = explode('/', $cidrRange, 2);
                    $cidrIp = trim((string)($cidrParts[0] ?? ''));
                    $cidrBits = trim((string)($cidrParts[1] ?? ''));
                    $cidrMax = filter_var($cidrIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
                    if (count($cidrParts) !== 2 || !filter_var($cidrIp, FILTER_VALIDATE_IP) || !ctype_digit($cidrBits) || (int)$cidrBits < 0 || (int)$cidrBits > $cidrMax) {
                        redirect($networkBasePath.'?error=cidr');
                    }
                }
                $data=[':name'=>$name,':ip_address'=>$ipAddress,':cidr_range'=>$cidrRange,':location_name'=>trim($_POST['location_name'] ?? ''),':description'=>trim($_POST['description'] ?? ''),':is_active'=>isset($_POST['is_active'])?1:0];
                if($id){$data[':id']=$id;$pdo->prepare('UPDATE trusted_networks SET name=:name,ip_address=:ip_address,cidr_range=:cidr_range,location_name=:location_name,description=:description,is_active=:is_active,updated_at=NOW() WHERE id=:id')->execute($data);$savedId=$id;}
                else{$data[':uid']=current_user_id();$pdo->prepare('INSERT INTO trusted_networks (name,ip_address,cidr_range,location_name,description,is_active,created_by,created_at,updated_at) VALUES (:name,:ip_address,:cidr_range,:location_name,:description,:is_active,:uid,NOW(),NOW())')->execute($data);$savedId=(int)$pdo->lastInsertId();}
                Audit::log('settings.trusted_network.saved', current_user_id(), 'trusted_networks', (string)$savedId, ['name'=>$name, 'ip_address'=>$ipAddress, 'cidr_range'=>$cidrRange]);
                redirect($networkBasePath.'?saved=1');
            }
            $edit=null; if(isset($_GET['edit'])){$stmt=$pdo->prepare('SELECT * FROM trusted_networks WHERE id=:id');$stmt->execute([':id'=>(int)$_GET['edit']]);$edit=$stmt->fetch();}
            $rows=$pdo->query('SELECT * FROM trusted_networks ORDER BY is_active DESC, name')->fetchAll();
            $testAccessCreated=is_array($_SESSION['browser_test_access_created'] ?? null) ? $_SESSION['browser_test_access_created'] : null;
            unset($_SESSION['browser_test_access_created']);
            $testAccessStmt=$pdo->prepare('SELECT * FROM browser_test_access_tokens WHERE created_by=:created_by ORDER BY created_at DESC, id DESC LIMIT 10');
            $testAccessStmt->execute([':created_by'=>(int)(current_user_id() ?: 0)]);
            $testAccessRows=$testAccessStmt->fetchAll();
        echo $this->render('system/trusted-networks', get_defined_vars());
    }

    public function help(): void
    {
            require_login();
            if (!current_user_is_sysadmin()) {
                http_response_code(403);
                exit('Das Hilfesystem darf ausschließlich von Sysadmins konfiguriert werden.');
            }
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                csrf_check();
                $mode = strtolower(trim((string)($_POST['help_visibility_mode'] ?? '')));
                try {
                    HelpService::saveMode($mode);
                    Audit::log('settings.help_system.saved', current_user_id(), 'offer_settings', 'help_visibility_mode', ['mode'=>$mode]);
                    redirect('/system/settings/help?saved=1');
                } catch (Throwable $e) {
                    error_log('Hilfesystem-Einstellung konnte nicht gespeichert werden: '.$e->getMessage());
                    redirect('/system/settings/help?error=save');
                }
            }
            $helpMode = HelpService::mode();
        echo $this->render('system/help', get_defined_vars());
    }

    public function logging(): void
    {
            require_login(); Auth::requirePermission('logging.view'); $pdo = Database::pdo();
            if (($_POST['action'] ?? '') === 'revert' && $_SERVER['REQUEST_METHOD'] === 'POST') {
                Auth::requirePermission('logging.revert');
                $ok = Audit::restore((int)($_POST['log_id'] ?? 0), current_user_id());
                redirect('/system/settings/logging?' . ($ok ? 'reverted=1' : 'reverted=0'));
            }

            $q = trim((string)($_GET['q'] ?? ''));
            $entity = trim((string)($_GET['entity'] ?? ''));
            $action = trim((string)($_GET['action'] ?? ''));
            $dateFrom = trim((string)($_GET['date_from'] ?? ''));
            $dateTo = trim((string)($_GET['date_to'] ?? ''));
            $beforeId = max(0, (int)($_GET['before_id'] ?? 0));

            $where = ['1=1']; $params = [];
            if ($q !== '') {
                // Keine Suche in LONGTEXT-Snapshots: Das blockiert bei großen Audit-Tabellen.
                $where[] = '(cl.entity_id LIKE :q OR cl.record_id LIKE :q OR cl.url LIKE :q OR cl.event_type LIKE :q OR cl.table_name LIKE :q OR u.name LIKE :q OR u.email LIKE :q)';
                $params[':q'] = '%'.$q.'%';
            }
            if ($entity !== '') { $where[] = 'cl.entity_type = :entity'; $params[':entity'] = $entity; }
            if ($action !== '') { $where[] = 'cl.event_type = :action'; $params[':action'] = $action; }
            if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) { $where[] = 'cl.created_at >= :date_from'; $params[':date_from'] = $dateFrom.' 00:00:00'; }
            if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) { $where[] = 'cl.created_at <= :date_to'; $params[':date_to'] = $dateTo.' 23:59:59'; }
            if ($beforeId > 0) { $where[] = 'cl.id < :before_id'; $params[':before_id'] = $beforeId; }

            $logs = [];
            $loggingError = '';
            $perPage = (int)($_GET['per_page'] ?? 25);
            if (!in_array($perPage, [25,50,100], true)) { $perPage = 25; }
            $hasMoreLogs = false;
            $nextBeforeId = 0;
            try {
                // Die Übersicht bleibt bewusst klein: große Vorher-/Nachher-Snapshots
                // werden ausschließlich von restore() anhand einer konkreten ID gelesen.
                $sql = 'SELECT cl.id, cl.user_id, cl.event_type, cl.entity_type, cl.entity_id, cl.table_name, cl.record_id, '
                    .'cl.url, cl.method, cl.ip_address, (cl.before_data IS NOT NULL AND cl.before_data <> "") AS has_before_data, '
                    .'LEFT(cl.changed_fields, 16384) AS changed_fields, '
                    .'cl.reverted_by, cl.reverted_at, cl.created_at, u.name AS user_name, u.email AS user_email '
                    .'FROM change_logs cl LEFT JOIN users u ON u.id=cl.user_id WHERE '.implode(' AND ', $where)
                    .' ORDER BY cl.id DESC LIMIT '.(int)($perPage + 1);
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $logs = $stmt->fetchAll();
                $hasMoreLogs = count($logs) > $perPage;
                if ($hasMoreLogs) { array_pop($logs); }
                if ($logs) { $nextBeforeId = (int)($logs[array_key_last($logs)]['id'] ?? 0); }
            } catch (Throwable $e) {
                $loggingError = 'Das Änderungsprotokoll konnte nicht geladen werden. Bitte die Datenbankverbindung und den Migrationsstand prüfen.';
                error_log('Logging page query failed: '.$e->getMessage());
            }
            $entities = [];
            $actions = [];
            try {
                $recentFacets = $pdo->query('SELECT entity_type,event_type FROM change_logs ORDER BY id DESC LIMIT 1000')->fetchAll();
                foreach ($recentFacets as $facet) {
                    $facetEntity = trim((string)($facet['entity_type'] ?? ''));
                    $facetAction = trim((string)($facet['event_type'] ?? ''));
                    if ($facetEntity !== '') { $entities[$facetEntity] = true; }
                    if ($facetAction !== '') { $actions[$facetAction] = true; }
                }
                $entities = array_keys($entities); sort($entities, SORT_NATURAL|SORT_FLAG_CASE);
                $actions = array_keys($actions); sort($actions, SORT_NATURAL|SORT_FLAG_CASE);
            } catch (Throwable) { $entities = []; $actions = []; }

            $loggingUrl = static function (array $changes = []): string {
                $query = array_merge($_GET, $changes);
                foreach ($query as $key => $value) {
                    if ($value === null || $value === '') { unset($query[$key]); }
                }
                return '/system/settings/logging'.($query ? '?'.http_build_query($query) : '');
            };

            $decodeLogJson = static function ($value): array {
                if ($value === null || $value === '') { return []; }
                $decoded = json_decode((string)$value, true);
                return is_array($decoded) ? $decoded : [];
            };
            $humanArea = static function (?string $entityType, ?string $url, ?string $tableName): string {
                $haystack = strtolower((string)$entityType.' '.(string)$url.' '.(string)$tableName);
                if (str_contains($haystack, 'offer')) { return 'Angebot'; }
                if (str_contains($haystack, 'customer')) { return 'Kunde'; }
                if (str_contains($haystack, 'settings')) { return 'Einstellungen'; }
                if (str_contains($haystack, 'user')) { return 'Benutzer'; }
                if (str_contains($haystack, 'role') || str_contains($haystack, 'permission')) { return 'Berechtigung'; }
                if (str_contains($haystack, 'mail')) { return 'Mail'; }
                if (str_contains($haystack, 'price') || str_contains($haystack, 'tariff') || str_contains($haystack, 'freight')) { return 'Preise'; }
                return trim((string)$entityType) !== '' ? ucfirst((string)$entityType) : 'System';
            };
            $areaClass = static function (string $area): string {
                return match ($area) {
                    'Angebot' => 'w-log-area-offer',
                    'Kunde' => 'w-log-area-customer',
                    'Einstellungen' => 'w-log-area-settings',
                    'Benutzer' => 'w-log-area-user',
                    'Berechtigung' => 'w-log-area-permission',
                    'Mail' => 'w-log-area-mail',
                    'Preise' => 'w-log-area-price',
                    default => 'w-log-area-system',
                };
            };
            $humanAction = static function (?string $eventType): string {
                $event = strtolower((string)$eventType);
                if (str_contains($event, 'create') || str_contains($event, 'insert')) { return 'Erstellt'; }
                if (str_contains($event, 'delete')) { return 'Gelöscht'; }
                if (str_contains($event, 'restore') || str_contains($event, 'revert')) { return 'Rückgängig'; }
                if (str_contains($event, 'send')) { return 'Gesendet'; }
                if (str_contains($event, 'login')) { return 'Anmeldung'; }
                if (str_contains($event, 'post') || str_contains($event, 'update') || str_contains($event, 'change')) { return 'Bearbeitet'; }
                return trim((string)$eventType) !== '' ? (string)$eventType : 'Aktion';
            };
            $shortValue = static function ($value): string {
                if (is_bool($value)) { return $value ? 'Ja' : 'Nein'; }
                if ($value === null) { return '—'; }
                if (is_array($value)) { $value = json_encode($value, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); }
                $value = trim((string)$value);
                if ($value === '') { return '—'; }
                if (strlen($value) > 160) { $value = mb_substr($value, 0, 157).'…'; }
                return $value;
            };
            $fieldLabel = static function (string $field): string {
                $map = [
                    'title' => 'Titel', 'status' => 'Status', 'valid_until' => 'Gültig bis', 'offer_date' => 'Angebotsdatum',
                    'customer_id' => 'Kunde', 'email' => 'E-Mail', 'phone' => 'Telefon', 'name' => 'Name', 'updated_at' => 'Aktualisiert am',
                    'created_at' => 'Erstellt am', 'description' => 'Beschreibung', 'price' => 'Preis', 'runtime' => 'Laufzeit',
                    'internal_note' => 'Interne Notiz', 'customer_note' => 'Kundennotiz', 'project_name' => 'Projektname',
                    'offer_number' => 'Angebotsnummer', 'currency' => 'Währung', 'customer_contact_id' => 'Kundenkontakt'
                ];
                return $map[$field] ?? str_replace('_', ' ', $field);
            };
            $buildChanges = static function (array $log) use ($decodeLogJson, $shortValue, $fieldLabel): array {
                $fields = $decodeLogJson($log['changed_fields'] ?? '');
                $before = $decodeLogJson($log['before_data'] ?? '');
                $after = $decodeLogJson($log['after_data'] ?? '');
                $changes = [];
                if ($fields) {
                    foreach ($fields as $key => $value) {
                        $field = is_string($key) ? $key : (string)$value;
                        if ($field === '') { continue; }
                        if (is_array($value) && (array_key_exists('old', $value) || array_key_exists('new', $value) || array_key_exists('before', $value) || array_key_exists('after', $value))) {
                            $old = $value['old'] ?? ($value['before'] ?? null);
                            $new = $value['new'] ?? ($value['after'] ?? null);
                        } else {
                            $old = $before[$field] ?? null;
                            $new = $after[$field] ?? (is_string($key) && !is_array($value) ? $value : null);
                        }
                        $changes[] = ['field' => $fieldLabel($field), 'old' => $shortValue($old), 'new' => $shortValue($new)];
                    }
                } elseif ($before || $after) {
                    $keys = array_unique(array_merge(array_keys($before), array_keys($after)));
                    foreach ($keys as $field) {
                        if (in_array($field, ['updated_at', 'created_at'], true)) { continue; }
                        $old = $before[$field] ?? null; $new = $after[$field] ?? null;
                        if ($old == $new) { continue; }
                        $changes[] = ['field' => $fieldLabel((string)$field), 'old' => $shortValue($old), 'new' => $shortValue($new)];
                    }
                }
                return $changes;
            };
            $recordLabel = static function (array $log): string {
                $entityId = trim((string)($log['entity_id'] ?? ''));
                $recordId = trim((string)($log['record_id'] ?? ''));
                $table = trim((string)($log['table_name'] ?? ''));
                if ($entityId !== '') { return $entityId; }
                if ($table !== '' && $recordId !== '') { return $table.' #'.$recordId; }
                return $recordId !== '' ? '#'.$recordId : '—';
            };
            $safeAuditUrl = static fn (mixed $url): string => Audit::redactUrl((string)$url);
        echo $this->render('system/logging', get_defined_vars());
    }

    public function improvementSuggestions(): void
    {
            require_login(); Auth::requirePermission('settings.view');
            if (!current_user_is_sysadmin()) { http_response_code(403); exit('Die Verbesserungsvorschläge sind nur für Sysadmins verfügbar.'); }
            $pdo = Database::pdo();
        echo $this->render('system/improvement-suggestions', \App\Services\ImprovementSuggestionListService::data($pdo, $_GET));
    }

    public function status(): void
    {
            require_login();
            Auth::requirePermission('system.view');
            if (!current_user_is_sysadmin()) { http_response_code(403); exit('Der technische Systemstatus ist nur für Sysadmins verfügbar.'); }
            $pdo = Database::pdo();

            if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'save_pdf_debug') {
                csrf_check();
                $enabled = !empty($_POST['pdf_debug_logging_enabled']) ? '1' : '0';
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(),
                    'pdf_debug_logging_enabled',
                    $enabled,
                    'bool',
                    'PDF-Diagnoseprotokoll',
                    'Protokolliert Laufzeiten, Segmentgrößen, Seitenzahl und Angebots-ID der mPDF-Erzeugung. Keine Angebotsinhalte.'
                );
                Audit::log('system.pdf_debug_setting_updated', current_user_id(), 'offer_settings', 'pdf_debug_logging_enabled', [
                    'enabled' => $enabled === '1',
                ]);
                redirect('/system/system?pdf_debug_saved=1');
            }

            $pdfDebugEnabled = \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'pdf_debug_logging_enabled', '0') === '1';
            $auditFilter = trim((string)($_GET['audit_filter'] ?? ''));
            if ($auditFilter !== '') {
                // Praefix-Suche (ohne fuehrendes %) statt Volltextsuche, damit der
                // vorhandene Index idx_audit_event genutzt wird - eine Suche mit
                // fuehrendem % erzwingt einen Full-Table-Scan und war bei der
                // Ereignisanzahl durch die haeufigen Outlook-Syncs spuerbar langsam.
                // Passt auch zur Namenskonvention der Events (z.B. "login.", "device.").
                $logsStmt = $pdo->prepare('SELECT * FROM audit_logs WHERE event_type LIKE :filter ORDER BY created_at DESC LIMIT 50');
                $logsStmt->execute([':filter' => $auditFilter.'%']);
                $logs = $logsStmt->fetchAll();
            } else {
                $logs = $pdo->query('SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 30')->fetchAll();
            }
        echo $this->render('system/status', get_defined_vars());
    }

    public function compatibility(): void
    {
        require_login();
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            exit('Die Kompatibilitätsprüfung ist ausschließlich für Superadmins verfügbar.');
        }
        $pdo = Database::pdo();
        try {
            $report = (new SystemCompatibilityService())->run($pdo);
        } catch (Throwable $e) {
            error_log('System compatibility report failed: '.$e->getMessage());
            $report = [
                'checked_at'=>date('Y-m-d H:i:s'),
                'php_version'=>PHP_VERSION,
                'sapi'=>PHP_SAPI,
                'overall'=>'error',
                'counts'=>['ok'=>0, 'warning'=>0, 'error'=>1, 'info'=>0],
                'checks'=>[[
                    'category'=>'System',
                    'name'=>'Kompatibilitätsprüfung',
                    'status'=>'error',
                    'summary'=>'Prüfbericht konnte nicht vollständig erstellt werden',
                    'details'=>$e::class.': '.$e->getMessage(),
                ]],
            ];
        }
        echo $this->render('system/compatibility', get_defined_vars());
    }

    public function cronJobs(): void
    {
        require_login();
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            exit('Die Cronjob-Verwaltung ist ausschließlich für Superadmins verfügbar.');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            csrf_check();
            if ((string)($_POST['action'] ?? '') === 'rotate') {
                $cronKey = bin2hex(random_bytes(32));
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'system_cron_key', $cronKey, 'text', 'System-Cron-Schlüssel', 'Gemeinsamer Schlüssel für alle serverseitigen Cronjobs.');
                Audit::log('system.cron_key_rotated', current_user_id(), 'offer_settings', 'system_cron_key');
                redirect('/system/system/cron-jobs?rotated=1');
            }
        }
        $cronKey = \App\Services\CronAccessService::key(\App\Core\Database::pdo(), true);
        $addressBookCronStatus = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'customer_contact_address_book_queue');
        $newsletterCronStatus = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'newsletter_queue');
        $leadNotificationCronStatus = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'lead_notifications');
        echo $this->render('system/cron-jobs', get_defined_vars());
    }

    public function customerDefaults(): void
    {
            require_login();
            Auth::requirePermission('settings.view');
            $pdo = Database::pdo();
            \App\Services\CustomerPaymentTermsService::ensureDefaults($pdo);

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                Auth::requirePermission('settings.edit');
                csrf_check();
                $paymentTermsDays = trim((string)($_POST['customer_default_payment_terms_days'] ?? ''));
                $invoiceCycleDays = trim((string)($_POST['customer_default_invoice_cycle_days'] ?? ''));
                $errors = [];
                if (!preg_match('/^\d+$/', $paymentTermsDays) || (int)$paymentTermsDays > 3650) { $errors[] = 'Das Standard-Zahlungsziel muss zwischen 0 und 3650 Tagen liegen.'; }
                if (!preg_match('/^\d+$/', $invoiceCycleDays) || (int)$invoiceCycleDays > 3650) { $errors[] = 'Der Standard-Fakturenlauf muss zwischen 0 und 3650 Tagen liegen.'; }
                if ($errors) {
                    $_SESSION['customer_defaults_error'] = implode(' ', $errors);
                    redirect('/system/settings/customer-defaults?error=validation');
                }
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'customer_default_payment_terms_days', (string)(int)$paymentTermsDays, 'number', 'Standard-Zahlungsziel in Tagen', 'Vorbelegung des Netto-Zahlungsziels bei neuen Unternehmen.');
                \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'customer_default_invoice_cycle_days', (string)(int)$invoiceCycleDays, 'number', 'Standard-Fakturenlauf in Tagen', 'Vorbelegung des Fakturenlaufs bei neuen Unternehmen.');
                Audit::log('settings.customer_defaults.updated', current_user_id(), 'settings', 'customer_defaults', [
                    'payment_terms_days'=>(int)$paymentTermsDays,
                    'invoice_cycle_days'=>(int)$invoiceCycleDays,
                ]);
                redirect('/system/settings/customer-defaults?saved=1');
            }
        echo $this->render('system/customer-defaults', get_defined_vars());
    }

    public function uploadInfo(): void
    {
            require_login(); Auth::requirePermission('settings.design');
        echo $this->render('system/upload-info', get_defined_vars());
    }

    public function mailCssCheck(): void
    {
            require_login(); Auth::requirePermission('settings.mail'); \App\Http\OfferModuleAccess::requireReady();
        echo $this->render('system/mail-css-check', get_defined_vars());
    }

    public function mailHtmlCheck(): void
    {
            require_login(); Auth::requirePermission('settings.mail'); \App\Http\OfferModuleAccess::requireReady();
        echo $this->render('system/mail-html-check', get_defined_vars());
    }

    public function improvementSuggestionShow(): void
    {
            require_login(); Auth::requirePermission('settings.view');
            if (!current_user_is_sysadmin()) { http_response_code(403); exit('Die Verbesserungsvorschläge sind nur für Sysadmins verfügbar.'); }
            $pdo = Database::pdo();
            $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
            if ($id <= 0 || !\App\Core\DatabaseSchema::cachedTableExists($pdo, 'improvement_suggestions')) { http_response_code(404); exit('Verbesserungsvorschlag nicht gefunden.'); }
            $stmt = $pdo->prepare('SELECT * FROM improvement_suggestions WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$id]);
            $suggestion = $stmt->fetch();
            if (!$suggestion) { http_response_code(404); exit('Verbesserungsvorschlag nicht gefunden.'); }
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                csrf_check();
                $action = (string)($_POST['action'] ?? 'status');
                if ($action === 'resend') {
                    $result = \App\Services\ImprovementSuggestionNotificationService::sysadmins($pdo, $suggestion, context:['host'=>(string)($_SERVER['HTTP_HOST'] ?? ''),'actor_id'=>current_user_id()]);
                    redirect('/system/settings/improvement-suggestions/show?id='.$id.($result['sent'] ? '&resent=1' : '&mail_failed=1'));
                }
                if ($action === 'resend_confirmation') {
                    $result = \App\Services\ImprovementSuggestionNotificationService::submitter($pdo, $suggestion, context:['actor_id'=>current_user_id()]);
                    redirect('/system/settings/improvement-suggestions/show?id='.$id.($result['sent'] ? '&confirmation_resent=1' : '&confirmation_failed=1'));
                }
                if ($action === 'reply') {
                    $replySubject = trim((string)($_POST['reply_subject'] ?? ''));
                    $replyMessage = trim((string)($_POST['reply_message'] ?? ''));
                    $result = ImprovementSuggestionReplyService::send($pdo, $suggestion, $replySubject, $replyMessage, $_FILES['reply_images'] ?? []);
                    if ($result['sent']) {
                        redirect('/system/settings/improvement-suggestions/show?id='.$id.'&reply_sent=1#reply-form');
                    }
                    $_SESSION['improvement_suggestion_reply_error_'.$id] = (string)($result['error'] ?? 'Die Antwort konnte nicht gesendet werden.');
                    $_SESSION['improvement_suggestion_reply_input_'.$id] = ['subject'=>$replySubject, 'message'=>$replyMessage];
                    redirect('/system/settings/improvement-suggestions/show?id='.$id.'&reply_failed=1#reply-form');
                }
                $newStatus = (string)($_POST['status'] ?? 'new');
                if (!in_array($newStatus, ['new','in_progress','done','rejected'], true)) { $newStatus = 'new'; }
                $oldStatus = (string)($suggestion['status'] ?? 'new');
                $pdo->prepare('UPDATE improvement_suggestions SET status=:status, updated_at=NOW() WHERE id=:id')->execute([':status'=>$newStatus, ':id'=>$id]);
                Audit::log('improvement_suggestion.status_changed', current_user_id(), 'improvement_suggestion', (string)$id, ['old_status'=>$oldStatus, 'new_status'=>$newStatus]);
                $statusMailQuery = '';
                if ($newStatus !== $oldStatus) {
                    $statusMailLabels = ['new'=>'Neu','in_progress'=>'In Bearbeitung','done'=>'Erledigt','rejected'=>'Abgelehnt'];
                    $statusMailSubject = '[WeConnect #'.$id.'] Status: '.($statusMailLabels[$newStatus] ?? $newStatus);
                    $statusMailMessage = 'Der Status Ihres Verbesserungsvorschlags #'.$id
                        .' „'.trim((string)($suggestion['subject'] ?? '')).'“ wurde von „'
                        .($statusMailLabels[$oldStatus] ?? $oldStatus).'“ auf „'
                        .($statusMailLabels[$newStatus] ?? $newStatus).'“ geändert.';
                    $statusMailResult = ImprovementSuggestionReplyService::send($pdo, $suggestion, $statusMailSubject, $statusMailMessage);
                    if ($statusMailResult['sent']) {
                        $statusMailQuery = '&status_notified=1';
                    } else {
                        $_SESSION['improvement_suggestion_status_mail_error_'.$id] = (string)($statusMailResult['error'] ?? 'Die Statusbenachrichtigung konnte nicht gesendet werden.');
                        $statusMailQuery = '&status_mail_failed=1';
                    }
                }
                redirect('/system/settings/improvement-suggestions/show?id='.$id.'&saved=1'.$statusMailQuery);
            }
            $categoryLabels = ['improvement'=>'Verbesserung','bug'=>'Fehler','usability'=>'Bedienung','other'=>'Sonstiges'];
            $statusLabels = ['new'=>'Neu','in_progress'=>'In Bearbeitung','done'=>'Erledigt','rejected'=>'Abgelehnt'];
            $statusClasses = ['new'=>'uk-label-warning','in_progress'=>'uk-label-primary','done'=>'uk-label-success','rejected'=>'uk-label-danger'];
            $metadata = json_decode((string)($suggestion['client_metadata_json'] ?? ''), true);
            if (!is_array($metadata)) { $metadata = []; }
            $safePageUrl = \App\Services\ImprovementSuggestionUrlService::page((string)($suggestion['page_url'] ?? ''), (string)($_SERVER['HTTP_HOST'] ?? ''));
            $safeReferrerUrl = \App\Services\ImprovementSuggestionUrlService::referrer((string)($suggestion['referrer_url'] ?? ''));
            $replySchemaError = '';
            $suggestionReplies = [];
            try {
                ImprovementSuggestionReplyService::ensureSchema($pdo);
                $replyStmt = $pdo->prepare('SELECT * FROM improvement_suggestion_replies WHERE suggestion_id=:suggestion_id ORDER BY created_at DESC,id DESC');
                $replyStmt->execute([':suggestion_id'=>$id]);
                $suggestionReplies = $replyStmt->fetchAll() ?: [];
            } catch (Throwable $replySchemaException) {
                $replySchemaError = $replySchemaException->getMessage();
            }
            $replyImagesReady = ImprovementReplyImageService::ready($pdo);
            foreach ($suggestionReplies as &$replyRow) {
                $replyRow['images'] = ImprovementReplyImageService::metadata($replyRow);
            }
            unset($replyRow);
            $replyRecipient = strtolower(trim((string)($suggestion['user_email'] ?? '')));
            $replyRecipientValid = (bool)filter_var($replyRecipient, FILTER_VALIDATE_EMAIL);
            $replySubjectDefault = mb_substr('Re: [WeConnect #'.$id.'] '.trim((string)($suggestion['subject'] ?? 'Verbesserungsvorschlag')), 0, 190, 'UTF-8');
            $replyInput = $_SESSION['improvement_suggestion_reply_input_'.$id] ?? [];
            unset($_SESSION['improvement_suggestion_reply_input_'.$id]);
            $replyFormSubject = trim((string)($replyInput['subject'] ?? $replySubjectDefault));
            $replyFormMessage = trim((string)($replyInput['message'] ?? ''));
            $replyFormError = trim((string)($_SESSION['improvement_suggestion_reply_error_'.$id] ?? ''));
            unset($_SESSION['improvement_suggestion_reply_error_'.$id]);
            $statusMailError = trim((string)($_SESSION['improvement_suggestion_status_mail_error_'.$id] ?? ''));
            unset($_SESSION['improvement_suggestion_status_mail_error_'.$id]);
        echo $this->render('system/improvement-suggestion-show', get_defined_vars());
    }

    public function tariffs(): void
    {
            require_login(); Auth::requirePermission('offers.tariffs'); \App\Http\OfferModuleAccess::requireReady(); \App\Http\OfferBlockPrerequisites::requireBlocks(); \App\Services\FreightMatrixCatalogService::requireReady(); $pdo=Database::pdo();

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $action = (string)($_POST['action'] ?? '');

                if ($action === 'save_tariff_set') {
                    $id = (int)($_POST['id'] ?? 0);
                    $countryCode = strtoupper(trim((string)($_POST['country_code'] ?? 'AT')));
                    $palletCode = trim((string)($_POST['pallet_type_code'] ?? ''));
                    $palletName = trim((string)($_POST['pallet_type_name'] ?? ''));
                    // v317: Lademittel dürfen bei Frachtkosten/Matrixen nicht mehr frei definiert werden.
                    // Die Matrix übernimmt Code, Name und Abmessungen ausschließlich aus den zentralen Einstellungen.
                    $palletType = null;
                    if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types') && $palletCode !== '') {
                        $ptStmt = $pdo->prepare('SELECT * FROM freight_pallet_types WHERE code=:code AND is_active=1 LIMIT 1');
                        $ptStmt->execute([':code' => $palletCode]);
                        $palletType = $ptStmt->fetch() ?: null;
                    }
                    if (!$palletType) {
                        redirect('/system/settings/tariffs?error=loading_unit_required'.($id>0 ? '&edit='.$id : ''));
                    }
                    $palletCode = (string)$palletType['code'];
                    $palletName = (string)$palletType['name'];
                    $postedZoneModelId = (int)($_POST['zone_model_id'] ?? 0);
                    $postedZoneModelName = trim((string)($_POST['zone_model_name'] ?? ''));
                    $postedZoneModelSender = trim((string)($_POST['zone_model_sender_location'] ?? ''));
                    if ($postedZoneModelId <= 0 && $postedZoneModelName !== '') {
                        $postedZoneModelId = \App\Services\FreightMatrixCatalogService::ensureZoneModel($pdo, $countryCode ?: 'AT', $postedZoneModelName, $postedZoneModelSender);
                    }
                    $zoneModelKey = $postedZoneModelId > 0 ? (string)$postedZoneModelId : ($postedZoneModelName !== '' ? $postedZoneModelName : trim((string)($_POST['country_scope'] ?? 'Standard')));
                    $weightFrom = ($_POST['max_weight_from_kg'] ?? '') !== '' ? (float)$_POST['max_weight_from_kg'] : 0.00;
                    $weightTo = ($_POST['max_weight_to_kg'] ?? '') !== '' ? (float)$_POST['max_weight_to_kg'] : null;
                    $data = [
                        ':name' => trim((string)($_POST['name'] ?? '')),
                        ':description' => trim((string)($_POST['description'] ?? '')),
                        ':tariff_basis' => trim((string)($_POST['tariff_basis'] ?? 'PAL')) ?: 'PAL',
                        ':country_code' => $countryCode ?: 'AT',
                        ':country_scope' => $postedZoneModelSender ?: trim((string)($_POST['country_scope'] ?? '')),
                        ':zone_model_id' => $postedZoneModelId > 0 ? $postedZoneModelId : null,
                        ':pallet_type_code' => $palletCode,
                        ':pallet_type_name' => $palletName,
                        ':pallet_length_cm' => ($palletType['length_cm'] ?? '') !== '' ? (float)$palletType['length_cm'] : null,
                        ':pallet_width_cm' => ($palletType['width_cm'] ?? '') !== '' ? (float)$palletType['width_cm'] : null,
                        ':loading_equipment_code' => $palletCode,
                        ':loading_equipment_name' => $palletName,
                        ':max_weight_kg' => $weightTo,
                        ':max_weight_from_kg' => $weightFrom,
                        ':max_weight_to_kg' => $weightTo,
                        ':matrix_key' => ($countryCode ?: 'AT') . '|' . $zoneModelKey . '|' . $palletCode . '|' . $weightFrom . '-' . ($weightTo !== null ? $weightTo : 'open'),
                        ':valid_from' => ($_POST['valid_from'] ?? '') !== '' ? $_POST['valid_from'] : null,
                        ':valid_to' => ($_POST['valid_to'] ?? '') !== '' ? $_POST['valid_to'] : null,
                        ':currency' => strtoupper(trim((string)($_POST['currency'] ?? 'EUR'))) ?: 'EUR',
                        ':is_default' => isset($_POST['is_default']) ? 1 : 0,
                        ':is_active' => isset($_POST['is_active']) ? 1 : 0,
                        ':uid' => current_user_id(),
                    ];

                    if ($data[':is_default'] === 1) {
                        if ($id > 0) {
                            $pdo->prepare('UPDATE freight_tariff_sets SET is_default=0 WHERE id<>:id')->execute([':id'=>$id]);
                        } else {
                            $pdo->prepare('UPDATE freight_tariff_sets SET is_default=0')->execute();
                        }
                    }

                    if ($id > 0) {
                        $data[':id'] = $id;
                        $pdo->prepare('UPDATE freight_tariff_sets SET name=:name, description=:description, tariff_basis=:tariff_basis, country_code=:country_code, zone_model_id=:zone_model_id, country_scope=:country_scope, pallet_type_code=:pallet_type_code, pallet_type_name=:pallet_type_name, pallet_length_cm=:pallet_length_cm, pallet_width_cm=:pallet_width_cm, loading_equipment_code=:loading_equipment_code, loading_equipment_name=:loading_equipment_name, max_weight_kg=:max_weight_kg, max_weight_from_kg=:max_weight_from_kg, max_weight_to_kg=:max_weight_to_kg, matrix_key=:matrix_key, valid_from=:valid_from, valid_to=:valid_to, currency=:currency, is_default=:is_default, is_active=:is_active, updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute($data);
                    } else {
                        $insertData = $data;
                        $insertData[':created_by'] = $data[':uid'];
                        $insertData[':updated_by'] = $data[':uid'];
                        unset($insertData[':uid']);
                        $pdo->prepare('INSERT INTO freight_tariff_sets (name, description, tariff_basis, country_code, zone_model_id, country_scope, pallet_type_code, pallet_type_name, pallet_length_cm, pallet_width_cm, pallet_height_cm, loading_equipment_code, loading_equipment_name, max_weight_kg, max_weight_from_kg, max_weight_to_kg, matrix_key, valid_from, valid_to, currency, is_default, is_active, created_by, updated_by, created_at, updated_at) VALUES (:name,:description,:tariff_basis,:country_code,:zone_model_id,:country_scope,:pallet_type_code,:pallet_type_name,:pallet_length_cm,:pallet_width_cm,:pallet_height_cm,:loading_equipment_code,:loading_equipment_name,:max_weight_kg,:max_weight_from_kg,:max_weight_to_kg,:matrix_key,:valid_from,:valid_to,:currency,:is_default,:is_active,:created_by,:updated_by,NOW(),NOW())')->execute($insertData);
                        $id = (int)$pdo->lastInsertId();
                        if ($id <= 0 || !\App\Services\ZoneModelService::rowExists($pdo, 'freight_tariff_sets', $id)) {
                            $findInsertedSet = $pdo->prepare('SELECT id FROM freight_tariff_sets WHERE matrix_key=:matrix_key ORDER BY id DESC LIMIT 1');
                            $findInsertedSet->execute([':matrix_key'=>$insertData[':matrix_key']]);
                            $id = (int)$findInsertedSet->fetchColumn();
                        }
                        if ($id <= 0) { throw new RuntimeException('Tarifmatrix wurde gespeichert, die neue ID konnte aber nicht sicher ermittelt werden.'); }

                        // Standard-Palettenzeilen 1 bis 10 anlegen, damit die Matrix sofort pflegbar ist.
                        $rowStmt = $pdo->prepare('INSERT IGNORE INTO freight_tariff_price_rows (tariff_set_id, pallet_count, row_label, sort_order, created_at, updated_at) VALUES (:set_id,:pallet_count,:row_label,:sort_order,NOW(),NOW())');
                        for ($i = 1; $i <= 10; $i++) {
                            $rowStmt->execute([':set_id'=>$id, ':pallet_count'=>$i, ':row_label'=>$i . ' PAL', ':sort_order'=>$i * 10]);
                        }
                    }
                    \App\Services\FreightMatrixCatalogService::syncCountryZonesToSet($pdo, (int)$id);
                    redirect('/system/settings/tariffs?saved=1');
                }

                if ($action === 'delete_tariff_set') {
                    $id = (int)($_POST['id'] ?? 0);
                    if ($id > 0) {
                        $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE tariff_set_id=:id');
                        $usedStmt->execute([':id'=>$id]);
                        if ((int)$usedStmt->fetchColumn() === 0) {
                            $pdo->prepare('DELETE FROM freight_tariff_sets WHERE id=:id')->execute([':id'=>$id]);
                            redirect('/system/settings/tariffs?saved=1');
                        }
                        redirect('/system/settings/tariffs?error=used');
                    }
                }
            }

            $editId = (int)($_GET['edit'] ?? 0);
            $edit = null;
            if ($editId > 0) {
                $stmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
                $stmt->execute([':id'=>$editId]);
                $edit = $stmt->fetch() ?: null;
            }

            $tariffFilterZoneModelId = (int)($_GET['zone_model_id'] ?? 0);
            $tariffFilterWhere = $tariffFilterZoneModelId > 0 ? 'WHERE s.zone_model_id = :filter_zone_model_id' : '';
            $tariffSql = 'SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location, COUNT(DISTINCT z.id) AS zone_count, COUNT(DISTINCT r.id) AS row_count
                FROM freight_tariff_sets s
                LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id
                LEFT JOIN freight_tariff_zones z ON z.tariff_set_id=s.id
                LEFT JOIN freight_tariff_price_rows r ON r.tariff_set_id=s.id
                '.$tariffFilterWhere.'
                GROUP BY s.id
                ORDER BY s.is_active DESC, s.country_code, zm.sort_order, zm.name, s.pallet_type_code, s.max_weight_from_kg, s.max_weight_to_kg, s.name';
            $setStmt = $pdo->prepare($tariffSql);
            $setStmt->execute($tariffFilterZoneModelId > 0 ? [':filter_zone_model_id'=>$tariffFilterZoneModelId] : []);
            $sets = $setStmt->fetchAll();

            $base = $edit ?: [
                'id'=>0,'name'=>'','description'=>'','tariff_basis'=>'PAL','country_code'=>'AT','zone_model_id'=>0,'zone_model_name'=>'Standard','zone_model_sender_location'=>'','country_scope'=>'','pallet_type_code'=>'','pallet_type_name'=>'','pallet_length_cm'=>'','pallet_width_cm'=>'','loading_equipment_code'=>'','loading_equipment_name'=>'','max_weight_from_kg'=>'0.00','max_weight_to_kg'=>'800.00','valid_from'=>'','valid_to'=>'','currency'=>'EUR','is_default'=>0,'is_active'=>1
            ];
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types')) { \App\Services\FreightPalletSchemaService::ensureShortLabel($pdo); }
            $palletTypeOptionsForTariffs = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types') ? $pdo->query('SELECT * FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name')->fetchAll() : [];
            // v418: Auf /system/settings/tariffs muss die Zonenmodell-Auswahl vollständig sein.
            // Die bisherige landbezogene Auswahl hat Modelle anderer Länder ausgeblendet und war bei vielen Modellen missverständlich.
            $zoneModelOptionsForTariffs = [];
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_zone_models')) {
                try {
                    $zoneModelOptionsForTariffs = $pdo->query('SELECT zm.*, COUNT(DISTINCT s.id) AS matrix_count FROM freight_zone_models zm LEFT JOIN freight_tariff_sets s ON s.zone_model_id=zm.id GROUP BY zm.id ORDER BY zm.country_code, zm.is_active DESC, zm.sort_order, zm.name, zm.id')->fetchAll();
                } catch (Throwable) {
                    $zoneModelOptionsForTariffs = [];
                }
            }
        $countryOptions = \App\Services\CountryCatalogService::options($pdo);
        echo $this->render('system/tariffs', get_defined_vars());
    }
}
