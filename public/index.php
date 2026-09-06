<?php
// Secure default even if bootstrap/environment loading itself fails. APP_DEBUG
// is applied explicitly once Env is available below.
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

use App\Core\Env;
use App\Core\ErrorDisplay;
use App\Core\SecurityHeaders;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\RevenueModule;
use App\Admin\SuperadminDataDashboard;
use App\Pdf\SimplePdf;
use App\External\MssqlContacts;
use App\Services\RouteDistanceService;
use App\Services\RevenueService;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\ContactDataCompletionService;
use App\Services\PublicRequestTransitTimeService;
use App\Services\EuropeanHolidayService;
use App\Services\TrustedNetworkService;
use App\Services\BrowserTestAccessService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Http\Router;
use App\Views\ViewRenderer;
use App\Help\HelpService;

require __DIR__ . '/../app/bootstrap.php';
Env::load(__DIR__ . '/../.env');
ErrorDisplay::configureFromEnvironment();
SecurityHeaders::send();

// Einheitliche Anwendungszeitzone: sämtliche lokalen Geschäftszeiten werden
// unabhängig von PHP-FPM-, CLI- oder Hosting-Standardeinstellungen in Wien geführt.
$appTimezone = trim((string)Env::get('APP_TIMEZONE', 'Europe/Vienna')) ?: 'Europe/Vienna';
try {
    new DateTimeZone($appTimezone);
} catch (Throwable) {
    $appTimezone = 'Europe/Vienna';
}
date_default_timezone_set($appTimezone);
if (!defined('WENZEL_APP_TIMEZONE')) {
    define('WENZEL_APP_TIMEZONE', $appTimezone);
}

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
$__wenzel_request_started = microtime(true);
verify_csrf();

// Kompatibilitaets-Alias: einige Admin-POST-Handler pruefen CSRF explizit mit csrf_check().
// Die globale Funktion heisst in diesem Projekt verify_csrf(); ohne Alias endet ein POST
// vor der eigentlichen Speicherlogik mit Fatal Error / HTTP 500.
if (!function_exists('csrf_check')) {
    function csrf_check(): void {
        verify_csrf();
    }
}

if (!function_exists('wenzel_display_text')) {
    function wenzel_display_text(?string $value): string
    {
        return html_entity_decode((string)$value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('wenzel_truncated_tooltip_html')) {
    function wenzel_truncated_tooltip_html(?string $value, int $limit = 30, string $fallback = '—'): string
    {
        $text = trim(wenzel_display_text($value));
        if ($text === '') {
            return e($fallback);
        }

        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return e($text);
        }

        $short = mb_substr($text, 0, max(1, $limit - 1), 'UTF-8') . '…';
        return '<span title="' . e($text) . '" uk-tooltip>' . e($short) . '</span>';
    }
}

if (!function_exists('wenzel_last_response_headers')) {
    function wenzel_last_response_headers(): array
    {
        if (function_exists('http_get_last_response_headers')) {
            $headers = http_get_last_response_headers();
            return is_array($headers) ? $headers : [];
        }

        return [];
    }
}

// WENZEL_BUILD:v1414_hmrc_uk_vat_checks
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
// v1433: Admin-Routen werden intern ohne abschließenden Slash verarbeitet.
// Dadurch funktionieren z. B. /admin/offers/pdf/?id=41 und /admin/offers/pdf?id=41 identisch.
if ($path !== '/') { $path = rtrim($path, '/'); }
if (in_array($path, ['/index.php', '/public/index.php'], true)) {
    $path = '/';
} elseif (in_array($path, ['/admin/index.php', '/public/admin/index.php'], true)) {
    $path = '/admin';
}

// v1228: eindeutiger Deploy-/Build-Marker fuer Fehleranalyse auf Plesk/fcgid.
if (!defined('WENZEL_BUILD_ID')) {
    define('WENZEL_BUILD_ID', 'v1447_admin_csrf_session_recovery');
}
if (!headers_sent()) {
    header('X-Wenzel-Build: ' . WENZEL_BUILD_ID);
}

if (!function_exists('wenzel_render_static_500_page')) {
    function wenzel_render_static_500_page(): void
    {
        $candidates = [
            dirname(__DIR__, 2) . '/_error/500.html',
            dirname(__DIR__, 2) . '/_error/internal_server_error.html',
            dirname(__DIR__) . '/_error/500.html',
            dirname(__DIR__, 2) . '/error_docs/500.html',
            dirname(__DIR__, 2) . '/error_docs/internal_server_error.html',
            dirname(__DIR__) . '/error_docs/500.html',
            __DIR__ . '/errors/500.html',
        ];
        foreach ($candidates as $file) {
            if (is_file($file)) {
                readfile($file);
                return;
            }
        }
        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Fehler 500</title></head><body><h1>Fehler 500</h1><p>Diese Seite konnte nicht geladen werden.</p></body></html>';
    }
}

register_shutdown_function(static function () use ($path): void {
    $error = error_get_last();
    if (!$error || !in_array((int)($error['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true)) {
        return;
    }
    // JSON-Endpunkte sollen keine HTML-Fehlerseite erhalten.
    if (in_array($path, ['/anfrage/uid-check', '/request/uid-check'], true) || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        return;
    }
    error_log('HTTP 500 fatal: ' . ($error['message'] ?? 'Unbekannter Fehler') . ' in ' . ($error['file'] ?? '') . ':' . ($error['line'] ?? ''));
    while (ob_get_level() > 0) { @ob_end_clean(); }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
    }
    wenzel_render_static_500_page();
});

// SEO-Schutz für die geschlossene Angebotsanwendung. Standardmäßig aktiv.
$seoNoindexNofollow = true;
try {
    $seoSettings = Layout::settings();
    $seoNoindexNofollow = (($seoSettings['seo_noindex_nofollow'] ?? '1') === '1');
} catch (Throwable) {
    $seoNoindexNofollow = true;
}
if ($seoNoindexNofollow) {
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet', true);
}
// Filterzustände müssen vor dem Phase-3-Router verarbeitet werden. Gematchte
// Controller-Routen beenden die Anfrage direkt und würden die weiter unten
// stehende Legacy-Verarbeitung sonst nicht mehr erreichen.
wenzel_admin_filter_memory_handle($path);

// Phase 3: Neue Routen koennen zentral in app/Http/routes.php registriert
// werden. Nicht gematchte Pfade laufen weiter durch die Legacy-Logik darunter.
$phase3RoutesFile = dirname(__DIR__).'/app/Http/routes.php';
if (is_file($phase3RoutesFile)) {
    $phase3Router = require $phase3RoutesFile;
    if ($phase3Router instanceof Router && $phase3Router->dispatch((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path)) {
        exit;
    }
}


/** LEAD-001 bis LEAD-004: Grundschema, Stammdaten und automatische Mail-Aktivität. */
function wenzel_leads_schema_ensure(\PDO $pdo): bool
{
    static $state = null;
    if ($state !== null) { return $state; }

    $state = false;
    $errors = [];

    // Jede Tabelle separat behandeln. Eine bereits vorhandene, ältere
    // Stammdatentabelle darf den eigentlichen Lead-Bereich nicht blockieren.
    $statements = [
        "CREATE TABLE IF NOT EXISTS lead_types (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            icon VARCHAR(60) NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 100,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS lead_statuses (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(100) NOT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 100,
            is_closed TINYINT(1) NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS leads (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            customer_contact_id INT UNSIGNED NULL,
            offer_id INT UNSIGNED NULL,
            responsible_user_id INT UNSIGNED NOT NULL,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            lead_type_code VARCHAR(40) NOT NULL,
            status_code VARCHAR(40) NOT NULL DEFAULT 'open',
            subject VARCHAR(255) NOT NULL,
            location VARCHAR(255) NULL,
            description LONGTEXT NULL,
            result_text LONGTEXT NULL,
            start_at DATETIME NULL,
            end_at DATETIME NULL,
            follow_up_at DATETIME NULL,
            completed_at DATETIME NULL,
            source VARCHAR(40) NOT NULL DEFAULT 'manual',
            source_reference VARCHAR(190) NULL,
            metadata_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_leads_source_reference (source, source_reference),
            INDEX idx_leads_customer (customer_id, created_at),
            INDEX idx_leads_offer (offer_id),
            INDEX idx_leads_user (responsible_user_id, status_code, follow_up_at),
            INDEX idx_leads_type (lead_type_code),
            INDEX idx_leads_status (status_code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS lead_entries (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            entry_text LONGTEXT NOT NULL,
            result_code VARCHAR(40) NULL,
            follow_up_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_lead_entries_lead (lead_id, created_at, id),
            INDEX idx_lead_entries_user (user_id),
            CONSTRAINT fk_lead_entries_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS lead_entry_comments (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_entry_id BIGINT UNSIGNED NOT NULL,
            lead_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            comment_text LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_lead_entry_comments_entry (lead_entry_id, created_at, id),
            INDEX idx_lead_entry_comments_lead (lead_id, created_at, id),
            INDEX idx_lead_entry_comments_user (user_id),
            CONSTRAINT fk_lead_entry_comments_entry FOREIGN KEY (lead_entry_id) REFERENCES lead_entries(id) ON DELETE CASCADE,
            CONSTRAINT fk_lead_entry_comments_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS lead_documents (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id BIGINT UNSIGNED NOT NULL,
            uploaded_by INT UNSIGNED NULL,
            original_name VARCHAR(255) NOT NULL,
            stored_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(150) NOT NULL,
            file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            storage_path VARCHAR(500) NOT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_lead_documents_lead (lead_id, created_at, id),
            CONSTRAINT fk_lead_documents_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        "CREATE TABLE IF NOT EXISTS lead_mail_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            lead_id BIGINT UNSIGNED NOT NULL,
            sent_by INT UNSIGNED NULL,
            to_email TEXT NOT NULL,
            cc_email TEXT NULL,
            subject VARCHAR(255) NOT NULL,
            body LONGTEXT NULL,
            attachment_names LONGTEXT NULL,
            status VARCHAR(30) NOT NULL,
            error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            INDEX idx_lead_mail_log_lead (lead_id, created_at, id),
            CONSTRAINT fk_lead_mail_log_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    foreach ($statements as $sql) {
        try { $pdo->exec($sql); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
    }

    // Stammdaten nur dann aktualisieren, wenn die konkrete Tabelle auch die
    // erwarteten Spalten besitzt. Dadurch verursachen ältere Tabellenstände
    // keinen Fatal Error vor /admin/leads/create.
    try {
        $cols = db_table_columns($pdo, 'lead_types');
        if (isset($cols['code'], $cols['name'], $cols['icon'], $cols['sort_order'], $cols['is_active'], $cols['created_at'], $cols['updated_at'])) {
            $pdo->exec("INSERT INTO lead_types (code,name,icon,sort_order,is_active,created_at,updated_at) VALUES
                ('phone','Telefonat','receiver',10,1,NOW(),NOW()),
                ('appointment','Termin','calendar',20,1,NOW(),NOW()),
                ('mail','Mail','mail',30,1,NOW(),NOW()),
                ('request','Anfrage','file-text',40,1,NOW(),NOW()),
                ('comment','Kommentar','comment',45,1,NOW(),NOW()),
                ('introduction','Vorstellung','mail',50,1,NOW(),NOW())
                ON DUPLICATE KEY UPDATE name=VALUES(name),icon=VALUES(icon),sort_order=VALUES(sort_order),is_active=1,updated_at=NOW()");
        }
    } catch (Throwable $e) { $errors[] = $e->getMessage(); }

    try {
        $cols = db_table_columns($pdo, 'lead_statuses');
        if (isset($cols['code'], $cols['name'], $cols['sort_order'], $cols['is_closed'], $cols['is_active'], $cols['created_at'], $cols['updated_at'])) {
            $pdo->exec("INSERT INTO lead_statuses (code,name,sort_order,is_closed,is_active,created_at,updated_at) VALUES
                ('open','Offen',10,0,1,NOW(),NOW()),
                ('planned','Geplant',20,0,1,NOW(),NOW()),
                ('waiting_customer','Warte auf Kunde',25,0,1,NOW(),NOW()),
                ('completed','Erledigt',30,1,1,NOW(),NOW()),
                ('cancelled','Abgesagt',40,1,1,NOW(),NOW()),
                ('no_response','Keine Rückmeldung',50,0,1,NOW(),NOW())
                ON DUPLICATE KEY UPDATE code=code");
        }
    } catch (Throwable $e) { $errors[] = $e->getMessage(); }

    $leadCols = db_table_columns($pdo, 'leads');
    if (!isset($leadCols['location'])) {
        try { $pdo->exec("ALTER TABLE leads ADD COLUMN location VARCHAR(255) NULL AFTER subject"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
        $leadCols = db_table_columns($pdo, 'leads');
    }
    // v1198: Leads werden nicht hart gelöscht. Soft-Delete-Spalten ermöglichen
    // nachvollziehbares Löschen ohne Verlust von Verlauf, Dokumenten und Outlook-Bezug.
    if (!isset($leadCols['deleted_at'])) {
        try { $pdo->exec("ALTER TABLE leads ADD COLUMN deleted_at DATETIME NULL AFTER updated_at"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
        $leadCols = db_table_columns($pdo, 'leads');
    }
    if (!isset($leadCols['deleted_by'])) {
        try { $pdo->exec("ALTER TABLE leads ADD COLUMN deleted_by INT UNSIGNED NULL AFTER deleted_at"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
        $leadCols = db_table_columns($pdo, 'leads');
    }
    if (!isset($leadCols['delete_reason'])) {
        try { $pdo->exec("ALTER TABLE leads ADD COLUMN delete_reason VARCHAR(255) NULL AFTER deleted_by"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
        $leadCols = db_table_columns($pdo, 'leads');
    }
    $required = ['id','customer_id','responsible_user_id','lead_type_code','status_code','subject','created_at','updated_at'];
    $missing = array_values(array_filter($required, static fn(string $c): bool => !isset($leadCols[$c])));
    $entryCols = db_table_columns($pdo, 'lead_entries');
    if (!isset($entryCols['result_code'])) {
        try { $pdo->exec("ALTER TABLE lead_entries ADD COLUMN result_code VARCHAR(40) NULL AFTER entry_text"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
    }
    if (!isset($entryCols['follow_up_at'])) {
        try { $pdo->exec("ALTER TABLE lead_entries ADD COLUMN follow_up_at DATETIME NULL AFTER result_code"); }
        catch (Throwable $e) { $errors[] = $e->getMessage(); }
    }
    $entryCols = db_table_columns($pdo, 'lead_entries');
    $entryRequired = ['id','lead_id','entry_text','result_code','follow_up_at','created_at','updated_at'];
    $entryMissing = array_values(array_filter($entryRequired, static fn(string $c): bool => !isset($entryCols[$c])));
    $state = !$missing && !$entryMissing;

    if ($errors) { error_log('Lead schema warnings: '.implode(' | ', array_unique($errors))); }
    if ($missing) { error_log('Lead schema missing columns: '.implode(', ', $missing)); }
    if ($entryMissing) { error_log('Lead entry schema missing columns: '.implode(', ', $entryMissing)); }
    return $state;
}

function wenzel_lead_type_options(bool $includeSystem = false): array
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
function wenzel_lead_type_icon(string $code): string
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
function wenzel_lead_type_label(string $code): string
{
    return wenzel_lead_type_options(true)[$code] ?? ucfirst($code);
}
function wenzel_lead_status_defaults(): array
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
function wenzel_lead_status_key(string $value): string
{
    $key = strtolower(trim($value));
    $key = strtr($key, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
    $key = preg_replace('/[^a-z0-9_]+/', '_', $key) ?? '';
    $key = preg_replace('/_+/', '_', $key) ?? $key;
    return trim($key, '_');
}
function wenzel_lead_status_options(bool $activeOnly = true): array
{
    $fallback = wenzel_lead_status_defaults();
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'lead_statuses')) { return $fallback; }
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
function wenzel_lead_status_label(string $code): string
{
    return wenzel_lead_status_options(false)[$code] ?? ucfirst(str_replace('_', ' ', $code));
}
function wenzel_lead_status_is_closed(string $code): bool
{
    $code = trim($code);
    if ($code === '') { return false; }
    try {
        $pdo = Database::pdo();
        if (db_table_exists($pdo, 'lead_statuses')) {
            $stmt = $pdo->prepare('SELECT is_closed FROM lead_statuses WHERE code=:code LIMIT 1');
            $stmt->execute([':code'=>$code]);
            $value = $stmt->fetchColumn();
            if ($value !== false) { return (int)$value === 1; }
        }
    } catch (Throwable) {}
    return in_array($code, ['completed','cancelled'], true);
}
function wenzel_lead_entry_result_options(): array
{
    return [
        '' => 'Kein Ergebnis',
        'no_need' => 'kein Bedarf',
        'new_appointment' => 'Neuen Termin vereinbaren',
        'offer' => 'Angebot legen',
        'ordered' => 'Auftrag erteilt',
    ];
}
function wenzel_lead_entry_result_label(?string $code): string
{
    $options=wenzel_lead_entry_result_options();
    return $options[(string)$code] ?? 'Kein Ergebnis';
}


function wenzel_loading_schedule_days(): array {
    return ['mon'=>'Montag','tue'=>'Dienstag','wed'=>'Mittwoch','thu'=>'Donnerstag','fri'=>'Freitag'];
}
function wenzel_loading_schedule_normalize(mixed $value, string $legacyFrom = '', string $legacyTo = ''): array {
    if (is_string($value) && trim($value) !== '') {
        try { $value=json_decode($value, true, 32, JSON_THROW_ON_ERROR); }
        catch (Throwable) { $value=[]; }
    }
    if (!is_array($value)) { $value=[]; }
    $normalized=[];
    foreach (wenzel_loading_schedule_days() as $day=>$label) {
        $windows=[];
        foreach (array_slice(is_array($value[$day] ?? null) ? $value[$day] : [], 0, 8) as $window) {
            if (!is_array($window)) { continue; }
            $from=\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($window['from'] ?? ''));
            $to=\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($window['to'] ?? ''));
            if ($from === '' || $to === '' || $from >= $to) { continue; }
            $windows[$from.'-'.$to]=['from'=>$from,'to'=>$to];
        }
        if ($windows) { ksort($windows); $normalized[$day]=array_values($windows); }
    }
    if (!$normalized) {
        $from=\App\Services\PublicRequestFormatter::quarterTimeNormalize($legacyFrom);
        $to=\App\Services\PublicRequestFormatter::quarterTimeNormalize($legacyTo);
        if ($from !== '' && $to !== '' && $from < $to) {
            foreach (wenzel_loading_schedule_days() as $day=>$label) { $normalized[$day]=[['from'=>$from,'to'=>$to]]; }
        }
    }
    return $normalized;
}
function wenzel_loading_schedule_from_post(mixed $value): ?string {
    $raw=[];
    foreach (wenzel_loading_schedule_days() as $day=>$label) {
        $fromValues=is_array($value[$day]['from'] ?? null) ? $value[$day]['from'] : [];
        $toValues=is_array($value[$day]['to'] ?? null) ? $value[$day]['to'] : [];
        $count=max(count($fromValues), count($toValues));
        for ($index=0; $index<$count; $index++) {
            $raw[$day][]=['from'=>(string)($fromValues[$index] ?? ''),'to'=>(string)($toValues[$index] ?? '')];
        }
    }
    $normalized=wenzel_loading_schedule_normalize($raw);
    return $normalized ? json_encode($normalized, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : null;
}
function wenzel_loading_schedule_first_window(?string $json): array {
    $schedule=wenzel_loading_schedule_normalize((string)$json);
    foreach (wenzel_loading_schedule_days() as $day=>$label) {
        if (!empty($schedule[$day][0])) { return $schedule[$day][0]; }
    }
    return ['from'=>'','to'=>''];
}
function wenzel_loading_schedule_editor_html(?string $json, string $legacyFrom = '', string $legacyTo = ''): string {
    $schedule=wenzel_loading_schedule_normalize((string)$json, $legacyFrom, $legacyTo);
    ob_start(); ?>
    <div class="w-loading-schedule-editor" data-loading-schedule-editor>
        <?php foreach (wenzel_loading_schedule_days() as $day=>$label): $windows=$schedule[$day] ?? [['from'=>'','to'=>'']]; ?>
            <div class="w-loading-schedule-day" data-loading-day="<?= e($day) ?>">
                <strong><?= e($label) ?></strong>
                <div class="w-loading-schedule-windows" data-loading-windows>
                    <?php foreach ($windows as $window): ?>
                        <div class="w-loading-schedule-window"><input class="uk-input" type="time" step="900" name="default_loading_schedule[<?= e($day) ?>][from][]" value="<?= e((string)($window['from'] ?? '')) ?>" aria-label="<?= e($label) ?> von"><span>bis</span><input class="uk-input" type="time" step="900" name="default_loading_schedule[<?= e($day) ?>][to][]" value="<?= e((string)($window['to'] ?? '')) ?>" aria-label="<?= e($label) ?> bis"><button class="uk-button uk-button-default uk-button-small" type="button" data-loading-remove title="Zeitfenster entfernen" aria-label="Zeitfenster entfernen"><span uk-icon="trash"></span></button></div>
                    <?php endforeach; ?>
                </div>
                <button class="uk-button uk-button-default uk-button-small" type="button" data-loading-add><span uk-icon="plus"></span> Zeitfenster</button>
            </div>
        <?php endforeach; ?>
    </div>
    <style>.w-loading-schedule-editor{display:grid;gap:10px}.w-loading-schedule-day{display:grid;grid-template-columns:105px minmax(0,1fr) auto;gap:10px;align-items:start;padding:10px 0;border-bottom:1px solid #e5e9ef}.w-loading-schedule-day>strong{padding-top:10px}.w-loading-schedule-windows{display:grid;gap:8px}.w-loading-schedule-window{display:grid;grid-template-columns:minmax(105px,1fr) auto minmax(105px,1fr) auto;gap:8px;align-items:center}.w-loading-schedule-window>span{color:#657084;font-size:.82rem}@media(max-width:700px){.w-loading-schedule-day{grid-template-columns:1fr}.w-loading-schedule-day>strong{padding-top:0}.w-loading-schedule-window{grid-template-columns:1fr auto 1fr auto}}</style>
    <script>(function(){document.querySelectorAll('[data-loading-schedule-editor]:not([data-loading-ready])').forEach(function(editor){editor.dataset.loadingReady='1';function validateRow(row){var inputs=row.querySelectorAll('input[type=time]'),from=inputs[0],to=inputs[1],message='';if((from.value&&!to.value)||(!from.value&&to.value)){message='Bitte Beginn und Ende des Zeitfensters vollständig angeben.';}else if(from.value&&to.value&&from.value>=to.value){message='Das Ende muss nach dem Beginn des Zeitfensters liegen.';}from.setCustomValidity(message);to.setCustomValidity(message);return !message;}editor.addEventListener('input',function(event){var row=event.target.closest('.w-loading-schedule-window');if(row){validateRow(row);}});var form=editor.closest('form');if(form){form.addEventListener('submit',function(){editor.querySelectorAll('.w-loading-schedule-window').forEach(validateRow);});}editor.addEventListener('click',function(event){var add=event.target.closest('[data-loading-add]');if(add){var day=add.closest('[data-loading-day]'),list=day.querySelector('[data-loading-windows]');if(list.querySelectorAll('.w-loading-schedule-window').length>=8){return;}var row=list.querySelector('.w-loading-schedule-window').cloneNode(true);row.querySelectorAll('input').forEach(function(input){input.value='';input.setCustomValidity('');});list.appendChild(row);if(window.UIkit&&UIkit.update){UIkit.update(row);}return;}var remove=event.target.closest('[data-loading-remove]');if(remove){var list=remove.closest('[data-loading-windows]'),rows=list.querySelectorAll('.w-loading-schedule-window');if(rows.length===1){rows[0].querySelectorAll('input').forEach(function(input){input.value='';input.setCustomValidity('');});}else{remove.closest('.w-loading-schedule-window').remove();}}});});})();</script>
    <?php return (string)ob_get_clean();
}
function wenzel_vies_display_normalize_address(string $value): string
{
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = trim($value);
    if ($value === '') { return ''; }

    // VIES liefert Straßenbezeichnungen je nach Register unterschiedlich.
    // Für die Anzeige/Formularübernahme wird daraus eine saubere deutsche Schreibweise.
    $value = preg_replace('/\bStrasse\b/iu', 'Straße', $value) ?: $value;
    $value = preg_replace('/\bStr\s*\.(?=\s|\d|,|$)/iu', 'Straße', $value) ?: $value;
    $value = preg_replace('/\bStr(?=\s+\d|\s*,|\s*$)/iu', 'Straße', $value) ?: $value;

    // Zusammengeschriebene Kurzformen: Hauptstr. 1 -> Hauptstraße 1, Hauptstr 1 -> Hauptstraße 1
    $value = preg_replace_callback('/(\p{L}{3,})str\s*\.(?=\s|\d|,|$)/iu', static function(array $m): string {
        return $m[1].'straße';
    }, $value) ?: $value;
    $value = preg_replace_callback('/(\p{L}{3,})str(?=\s+\d|\s*,|\s*$)/iu', static function(array $m): string {
        return $m[1].'straße';
    }, $value) ?: $value;

    $value = preg_replace('/[ \t]+/u', ' ', $value) ?: $value;
    return trim($value);
}

function wenzel_vies_strip_wrapping_quotes(string $value): string
{
    $value = trim($value);
    if ($value === '') { return ''; }

    $pairs = [
        '"' => '"',
        "'" => "'",
        '„' => '“',
        '“' => '”',
        '«' => '»',
        '‹' => '›',
    ];
    $changed = true;
    while ($changed && $value !== '') {
        $changed = false;
        foreach ($pairs as $left => $right) {
            if (str_starts_with($value, $left) && str_ends_with($value, $right)) {
                $value = trim(mb_substr($value, mb_strlen($left, 'UTF-8'), mb_strlen($value, 'UTF-8') - mb_strlen($left, 'UTF-8') - mb_strlen($right, 'UTF-8'), 'UTF-8'));
                $changed = true;
                break;
            }
        }
    }
    return $value;
}


/**
 * Einige nationale Register liefern bei einer gültigen UID für Name und/oder Adresse
 * nur technische Platzhalter wie "---". Diese Werte dürfen weder angezeigt noch in
 * Kundenstammdaten übernommen oder als echte VIES-Daten protokolliert werden.
 */
function wenzel_vies_is_placeholder_value(string $value): bool
{
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = trim($value);
    $value = function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
    if ($value === '') { return true; }

    // Reine Strich-/Punkt-/Stern-Platzhalter werden nach Entfernung der Zeichen leer.
    $compact = preg_replace('/[\s\p{P}\p{S}_]+/u', '', $value) ?: '';
    if ($compact === '') { return true; }

    return in_array($compact, [
        'NA', 'NV', 'NAVAILABLE', 'NOTAVAILABLE', 'UNAVAILABLE', 'UNKNOWN',
        'KEINEANGABE', 'NICHTVERFUEGBAR', 'NICHTVERFÜGBAR', 'NICHTBEKANNT',
    ], true);
}

function wenzel_vies_clean_registry_value(string $value, bool $multiline = false): string
{
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = str_replace(["\r\n", "\r"], "\n", trim($value));
    if ($value === '') { return ''; }

    if ($multiline) {
        $lines = preg_split('/\n+/u', $value) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $line = wenzel_vies_strip_wrapping_quotes((string)$line);
            if ($line === '' || wenzel_vies_is_placeholder_value($line)) { continue; }
            $clean[] = $line;
        }
        $value = implode("\n", $clean);
    } elseif (wenzel_vies_is_placeholder_value($value)) {
        return '';
    } else {
        $value = wenzel_vies_strip_wrapping_quotes($value);
    }

    return trim($value);
}

function wenzel_vies_normalize_request_date(string $value): string
{
    $value = trim($value);
    if ($value === '') { return ''; }
    if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $value, $m)) { return $m[1]; }
    return $value;
}

function wenzel_vies_request_date_display(string $value): string
{
    $normalized = wenzel_vies_normalize_request_date($value);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $normalized, $m)) {
        return $m[3].'.'.$m[2].'.'.$m[1];
    }
    return $normalized;
}

/** v1342: Unternehmensbezogener Zugangscode für das öffentliche Anfrageformular. */
function wenzel_customer_request_access_schema_ensure(PDO $pdo): void
{
    static $ready = false;
    if ($ready) { return; }
    if (!db_table_exists($pdo, 'customer_request_access_tokens')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_request_access_tokens (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        customer_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        token_cipher TEXT NOT NULL,
        token_prefix VARCHAR(20) NOT NULL,
        access_type VARCHAR(20) NOT NULL DEFAULT 'request',
        pickup_address_id INT UNSIGNED NULL,
        delivery_address_id INT UNSIGNED NULL,
        allowed_service_types LONGTEXT NULL,
        allowed_package_types LONGTEXT NULL,
        allow_dangerous_goods TINYINT(1) NOT NULL DEFAULT 1,
        default_stackable VARCHAR(20) NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        expires_at DATETIME NULL,
        last_used_at DATETIME NULL,
        use_count INT UNSIGNED NOT NULL DEFAULT 0,
        created_by INT UNSIGNED NULL,
        updated_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_customer_request_access_customer_type (customer_id, access_type),
        UNIQUE KEY uq_customer_request_access_hash (token_hash),
        KEY idx_customer_request_access_active (is_active, expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $accessColumns = db_table_columns($pdo, 'customer_request_access_tokens');
    if (!isset($accessColumns['access_type'])) {
        $pdo->exec("ALTER TABLE customer_request_access_tokens ADD COLUMN access_type VARCHAR(20) NOT NULL DEFAULT 'request' AFTER token_prefix");
    }
    if (!isset($accessColumns['pickup_address_id'])) {
        $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN pickup_address_id INT UNSIGNED NULL AFTER access_type');
    }
    if (!isset($accessColumns['delivery_address_id'])) {
        $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN delivery_address_id INT UNSIGNED NULL AFTER pickup_address_id');
    }
    if (!isset($accessColumns['allowed_service_types'])) {
        $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN allowed_service_types LONGTEXT NULL AFTER delivery_address_id');
    }
    if (!isset($accessColumns['allowed_package_types'])) {
        $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN allowed_package_types LONGTEXT NULL AFTER allowed_service_types');
    }
    if (!isset($accessColumns['allow_dangerous_goods'])) {
        $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN allow_dangerous_goods TINYINT(1) NOT NULL DEFAULT 1 AFTER allowed_package_types');
    }
    if (!isset($accessColumns['default_stackable'])) {
        $pdo->exec('ALTER TABLE customer_request_access_tokens ADD COLUMN default_stackable VARCHAR(20) NULL AFTER allow_dangerous_goods');
    }
    try { $pdo->exec('ALTER TABLE customer_request_access_tokens DROP INDEX uq_customer_request_access_customer'); } catch (Throwable) {}
    try { $pdo->exec('ALTER TABLE customer_request_access_tokens ADD UNIQUE KEY uq_customer_request_access_customer_type (customer_id,access_type)'); } catch (Throwable) {}
    if (db_table_exists($pdo, 'public_lead_requests')) {
        $cols = db_table_columns($pdo, 'public_lead_requests');
        if (!isset($cols['customer_id'])) {
            try { $pdo->exec('ALTER TABLE public_lead_requests ADD COLUMN customer_id INT UNSIGNED NULL AFTER lead_id, ADD INDEX idx_public_lead_requests_customer (customer_id)'); } catch (Throwable $e) { error_log('public request customer_id migration failed: '.$e->getMessage()); }
        }
        $cols = db_table_columns($pdo, 'public_lead_requests');
        if (!isset($cols['customer_contact_id'])) {
            try { $pdo->exec('ALTER TABLE public_lead_requests ADD COLUMN customer_contact_id INT UNSIGNED NULL AFTER customer_id, ADD INDEX idx_public_lead_requests_contact (customer_contact_id)'); } catch (Throwable $e) { error_log('public request customer_contact_id migration failed: '.$e->getMessage()); }
        }
    }
    $ready = true;
}

function wenzel_customer_request_access_normalize(string $code): string
{
    return strtoupper((string)(preg_replace('/[^A-Z0-9]/i', '', trim($code)) ?? ''));
}

function wenzel_customer_request_access_display(string $code): string
{
    $normalized = wenzel_customer_request_access_normalize($code);
    if (str_starts_with($normalized, 'WZL')) { $normalized = substr($normalized, 3); }
    return 'WZL-'.implode('-', str_split($normalized, 4));
}

function wenzel_customer_request_access_generate_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $random = '';
    for ($i=0; $i<16; $i++) { $random .= $alphabet[random_int(0, strlen($alphabet)-1)]; }
    return wenzel_customer_request_access_display('WZL'.$random);
}

function wenzel_customer_request_access_crypto_key(): string
{
    static $key = null;
    if (is_string($key) && strlen($key) === 32) { return $key; }

    $pdo = Database::pdo();
    $settingKey = 'customer_request_access_crypto_secret';

    // Der Schlüssel wird einmalig dauerhaft in den zentralen Einstellungen abgelegt.
    // So bleibt die Funktion auch auf Installationen ohne gepflegten APP_KEY stabil
    // und bereits erzeugte Kundencodes bleiben nach Deployments gültig.
    try {
        if (db_table_exists($pdo, 'offer_settings')) {
            $st = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:setting_key LIMIT 1');
            $st->execute([':setting_key'=>$settingKey]);
            $stored = trim((string)($st->fetchColumn() ?: ''));
            if ($stored !== '') {
                $decoded = base64_decode($stored, true);
                if (is_string($decoded) && strlen($decoded) === 32) {
                    $key = $decoded;
                    return $key;
                }
            }

            $appSecret = trim((string)Env::get('APP_KEY', ''));
            $hasUsableAppSecret = $appSecret !== ''
                && strlen($appSecret) >= 24
                && !str_starts_with(strtolower($appSecret), 'change-me');

            // Bei einem bereits gültigen APP_KEY wird exakt dieselbe Schlüsselableitung
            // wie in v1342/v1343 verwendet. Dadurch bleiben vorhandene Codes lesbar.
            $generatedKey = $hasUsableAppSecret
                ? hash('sha256', $appSecret, true)
                : random_bytes(32);
            $encoded = base64_encode($generatedKey);

            $insert = $pdo->prepare('INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (:setting_key,:setting_value,"text","Schlüssel Anfragezugang","Interner kryptografischer Schlüssel für Kundencodes. Nicht manuell ändern.",1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=IF(setting_value IS NULL OR setting_value="",VALUES(setting_value),setting_value),is_active=1,updated_at=NOW()');
            $insert->execute([':setting_key'=>$settingKey, ':setting_value'=>$encoded]);

            // Bei parallelen Erstaufrufen kann ein anderer Prozess den Schlüssel zuerst
            // gespeichert haben. Deshalb immer den tatsächlich gespeicherten Wert laden.
            $st = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:setting_key LIMIT 1');
            $st->execute([':setting_key'=>$settingKey]);
            $stored = trim((string)($st->fetchColumn() ?: ''));
            $decoded = base64_decode($stored, true);
            if (is_string($decoded) && strlen($decoded) === 32) {
                $key = $decoded;
                return $key;
            }
        }
    } catch (Throwable $e) {
        error_log('Customer request access key initialization failed: '.$e->getMessage());
    }

    throw new RuntimeException('Der Sicherheitsschlüssel für den Anfragezugang konnte nicht initialisiert werden.');
}

function wenzel_customer_request_access_encrypt(string $code): string
{
    if (!function_exists('openssl_encrypt')) { throw new RuntimeException('OpenSSL ist für die sichere Codeverwaltung erforderlich.'); }
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($code, 'aes-256-gcm', wenzel_customer_request_access_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-request-access');
    if ($cipher === false || strlen($tag) !== 16) { throw new RuntimeException('Zugriffscode konnte nicht verschlüsselt werden.'); }
    return 'v1.'.base64_encode($iv.$tag.$cipher);
}

function wenzel_customer_request_access_decrypt(string $payload): string
{
    if (!str_starts_with($payload, 'v1.') || !function_exists('openssl_decrypt')) { return ''; }
    $raw = base64_decode(substr($payload, 3), true);
    if ($raw === false || strlen($raw) < 29) { return ''; }
    $iv = substr($raw, 0, 12); $tag = substr($raw, 12, 16); $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', wenzel_customer_request_access_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-request-access');
    return is_string($plain) ? $plain : '';
}

function wenzel_customer_request_access_get(PDO $pdo, int $customerId, string $accessType = 'request'): ?array
{
    wenzel_customer_request_access_schema_ensure($pdo);
    $accessType = $accessType === 'order' ? 'order' : 'request';
    $st = $pdo->prepare('SELECT * FROM customer_request_access_tokens WHERE customer_id=:customer_id AND access_type=:access_type LIMIT 1');
    $st->execute([':customer_id'=>$customerId, ':access_type'=>$accessType]);
    $row = $st->fetch();
    if (!$row) { return null; }
    $row['code'] = wenzel_customer_request_access_decrypt((string)($row['token_cipher'] ?? ''));
    return $row;
}

function wenzel_order_access_allowed_values(mixed $stored, array $available): array
{
    $availableCodes=array_map('strval',array_keys($available));
    if ($stored === null || trim((string)$stored) === '') { return $availableCodes; }
    $decoded=json_decode((string)$stored,true);
    if (!is_array($decoded)) { return $availableCodes; }
    return array_values(array_intersect($availableCodes,array_map('strval',$decoded)));
}

function wenzel_order_access_selected_values(mixed $posted, array $available): array
{
    return array_values(array_intersect(array_map('strval',array_keys($available)),array_map('strval',(array)$posted)));
}

function wenzel_order_access_stackable_normalize(mixed $value): ?string
{
    $value=trim((string)$value);
    return in_array($value,['yes','no'],true) ? $value : null;
}

function wenzel_customer_request_access_store(PDO $pdo, int $customerId, ?int $userId, ?string $expiresAt = null, string $accessType = 'request', ?int $pickupAddressId = null, ?int $deliveryAddressId = null, ?array $allowedServiceTypes = null, ?array $allowedPackageTypes = null, bool $allowDangerousGoods = true, ?string $defaultStackable = null): array
{
    wenzel_customer_request_access_schema_ensure($pdo);
    $accessType = $accessType === 'order' ? 'order' : 'request';
    $defaultStackable=wenzel_order_access_stackable_normalize($defaultStackable);
    if ($accessType !== 'order') { $pickupAddressId = null; $deliveryAddressId = null; $allowedServiceTypes=null; $allowedPackageTypes=null; $allowDangerousGoods=true; $defaultStackable=null; }
    $allowedServiceTypesJson=$allowedServiceTypes === null ? null : json_encode(array_values($allowedServiceTypes),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $allowedPackageTypesJson=$allowedPackageTypes === null ? null : json_encode(array_values($allowedPackageTypes),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $code = wenzel_customer_request_access_generate_code();
    $normalized = wenzel_customer_request_access_normalize($code);
    $hash = hash_hmac('sha256', $normalized, wenzel_customer_request_access_crypto_key());
    $cipher = wenzel_customer_request_access_encrypt($code);
    $expiresAt = trim((string)$expiresAt);
    if ($expiresAt !== '') {
        $timestamp = strtotime($expiresAt);
        $expiresAt = $timestamp ? date('Y-m-d 23:59:59', $timestamp) : null;
    } else { $expiresAt = null; }
    $sql = 'INSERT INTO customer_request_access_tokens (customer_id,token_hash,token_cipher,token_prefix,access_type,pickup_address_id,delivery_address_id,allowed_service_types,allowed_package_types,allow_dangerous_goods,default_stackable,is_active,expires_at,last_used_at,use_count,created_by,updated_by,created_at,updated_at) VALUES (:customer_id,:token_hash,:token_cipher,:token_prefix,:access_type,:pickup_address_id,:delivery_address_id,:allowed_service_types,:allowed_package_types,:allow_dangerous_goods,:default_stackable,1,:expires_at,NULL,0,:created_by,:updated_by,NOW(),NOW()) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),token_cipher=VALUES(token_cipher),token_prefix=VALUES(token_prefix),pickup_address_id=VALUES(pickup_address_id),delivery_address_id=VALUES(delivery_address_id),allowed_service_types=VALUES(allowed_service_types),allowed_package_types=VALUES(allowed_package_types),allow_dangerous_goods=VALUES(allow_dangerous_goods),default_stackable=VALUES(default_stackable),is_active=1,expires_at=VALUES(expires_at),last_used_at=NULL,use_count=0,updated_by=VALUES(updated_by),updated_at=NOW()';
    $pdo->prepare($sql)->execute([
        ':customer_id'=>$customerId, ':token_hash'=>$hash, ':token_cipher'=>$cipher,
        ':token_prefix'=>substr($code, 0, 8), ':access_type'=>$accessType,
        ':pickup_address_id'=>$pickupAddressId, ':delivery_address_id'=>$deliveryAddressId, ':expires_at'=>$expiresAt,
        ':allowed_service_types'=>$allowedServiceTypesJson, ':allowed_package_types'=>$allowedPackageTypesJson, ':allow_dangerous_goods'=>$allowDangerousGoods?1:0, ':default_stackable'=>$defaultStackable,
        ':created_by'=>$userId ?: null, ':updated_by'=>$userId ?: null,
    ]);
    return wenzel_customer_request_access_get($pdo, $customerId, $accessType) ?? ['code'=>$code];
}

function wenzel_customer_request_access_contacts(PDO $pdo, int $customerId): array
{
    if (!db_table_exists($pdo, 'customer_contacts')) { return []; }
    $cols = db_table_columns($pdo, 'customer_contacts');
    $statusSql = isset($cols['status']) ? " AND COALESCE(status,'active')='active'" : '';
    $st = $pdo->prepare("SELECT id,salutation,title,first_name,last_name,position,department,email,phone,mobile,is_primary FROM customer_contacts WHERE customer_id=:customer_id".$statusSql." ORDER BY is_primary DESC,last_name,first_name,id");
    $st->execute([':customer_id'=>$customerId]);
    return $st->fetchAll() ?: [];
}

function wenzel_customer_request_access_session_store(string $code): void
{
    $_SESSION['public_request_customer_access'] = [
        'code'=>wenzel_customer_request_access_display($code),
        'expires_at'=>time() + 7200,
    ];
}

function wenzel_customer_request_access_session_code(): string
{
    $sessionAccess = $_SESSION['public_request_customer_access'] ?? null;
    if (!is_array($sessionAccess) || (int)($sessionAccess['expires_at'] ?? 0) < time()) {
        unset($_SESSION['public_request_customer_access']);
        return '';
    }
    return trim((string)($sessionAccess['code'] ?? ''));
}

function wenzel_customer_request_access_session_clear(): void
{
    unset($_SESSION['public_request_customer_access']);
}

function wenzel_customer_request_access_addresses(PDO $pdo, array $customer): array
{
    $customerId = (int)($customer['customer_id'] ?? $customer['id'] ?? 0);
    if ($customerId < 1) { return []; }

    $addresses = [[
        'id'=>0,
        'address_type'=>'main',
        'label'=>'Hauptadresse',
        'name'=>(string)($customer['name'] ?? ''),
        'street'=>(string)($customer['street'] ?? ''),
        'zip'=>(string)($customer['zip'] ?? ''),
        'city'=>(string)($customer['city'] ?? ''),
        'country_code'=>(string)($customer['country_code'] ?? 'AT'),
        'is_default'=>1,
        'default_delivery_equipment'=>\App\Services\PublicRequestFormatter::equipmentNormalize((string)($customer['default_delivery_equipment'] ?? '')),
        'default_loading_time_from'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($customer['default_loading_time_from'] ?? '')),
        'default_loading_time_to'=>\App\Services\PublicRequestFormatter::quarterTimeNormalize((string)($customer['default_loading_time_to'] ?? '')),
        'default_loading_schedule_json'=>(string)($customer['default_loading_schedule_json'] ?? ''),
    ]];
    if (!db_table_exists($pdo, 'customer_addresses')) { return $addresses; }

    $columns = db_table_columns($pdo, 'customer_addresses');
    $activeSql = isset($columns['is_active']) ? ' AND COALESCE(is_active,1)=1' : '';
    $defaultColumn = isset($columns['is_default']) ? 'is_default' : '0 AS is_default';
    $equipmentColumn = isset($columns['default_delivery_equipment']) ? 'default_delivery_equipment' : "'' AS default_delivery_equipment";
    $loadingFromColumn = isset($columns['default_loading_time_from']) ? 'default_loading_time_from' : "'' AS default_loading_time_from";
    $loadingToColumn = isset($columns['default_loading_time_to']) ? 'default_loading_time_to' : "'' AS default_loading_time_to";
    $loadingScheduleColumn = isset($columns['default_loading_schedule_json']) ? 'default_loading_schedule_json' : "'' AS default_loading_schedule_json";
    $st = $pdo->prepare('SELECT id,address_type,label,name,street,zip,city,country_code,'.$defaultColumn.','.$equipmentColumn.','.$loadingFromColumn.','.$loadingToColumn.','.$loadingScheduleColumn.' FROM customer_addresses WHERE customer_id=:customer_id'.$activeSql.' ORDER BY is_default DESC,address_type,label,name,city,id');
    $st->execute([':customer_id'=>$customerId]);
    $typeLabels = wenzel_customer_address_type_labels();
    foreach ($st->fetchAll() ?: [] as $row) {
        $type = (string)($row['address_type'] ?? 'other');
        $customLabel = trim((string)($row['label'] ?? ''));
        $row['label'] = (string)($typeLabels[$type] ?? 'Adresse').($customLabel !== '' ? ' · '.$customLabel : '');
        $row['name'] = trim((string)($row['name'] ?? '')) ?: (string)($customer['name'] ?? '');
        $addresses[] = $row;
    }
    return $addresses;
}

function wenzel_customer_request_access_resolve(PDO $pdo, string $code, bool $markUsed = false): ?array
{
    wenzel_customer_request_access_schema_ensure($pdo);
    wenzel_customer_addresses_schema_ensure($pdo);
    $normalized = wenzel_customer_request_access_normalize($code);
    if (strlen($normalized) !== 19 || !str_starts_with($normalized, 'WZL')) { return null; }
    $hash = hash_hmac('sha256', $normalized, wenzel_customer_request_access_crypto_key());
    $st = $pdo->prepare("SELECT t.*,c.name,c.legal_name,c.uid_number,c.street,c.zip,c.city,c.country_code,c.email,c.phone,c.default_delivery_equipment,c.default_loading_time_from,c.default_loading_time_to,c.default_loading_schedule_json,c.status customer_status FROM customer_request_access_tokens t INNER JOIN customers c ON c.id=t.customer_id WHERE t.token_hash=:token_hash AND t.is_active=1 AND (t.expires_at IS NULL OR t.expires_at>=NOW()) AND COALESCE(c.status,'active') NOT IN ('blocked','archived') LIMIT 1");
    $st->execute([':token_hash'=>$hash]);
    $row = $st->fetch();
    if (!$row || !hash_equals((string)$row['token_hash'], $hash)) { return null; }
    if ($markUsed) {
        $pdo->prepare('UPDATE customer_request_access_tokens SET last_used_at=NOW(),use_count=use_count+1,updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)$row['id']]);
    }
    $row['code'] = wenzel_customer_request_access_display($code);
    $row['contacts'] = wenzel_customer_request_access_contacts($pdo, (int)$row['customer_id']);
    $row['addresses'] = wenzel_customer_request_access_addresses($pdo, $row);
    return $row;
}

function wenzel_customer_request_access_public_url(string $code): string
{
    $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host !== '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $scheme.'://'.$host;
    } else {
        $base = rtrim((string)offer_setting_value('app_base_url', 'https://weconnect.wenzel-logistics.com'), '/');
    }
    return $base.'/anfrage?code='.rawurlencode(wenzel_customer_request_access_display($code));
}

function wenzel_system_mail_template_logo_url(): string {
    $configured = trim((string)offer_setting_value('system_mail_template_logo_url', ''));
    if ($configured !== '' && !str_contains($configured, '<') && !str_contains($configured, '>')) { return $configured; }
    return \App\Services\PublicRequestMailService::customerLogoUrl();
}

function wenzel_system_mail_template_primary(): string {
    $primary = trim((string)offer_setting_value('system_mail_template_primary', ''));
    if ($primary === '') { $primary = trim((string)offer_setting_value('public_request_customer_mail_primary', '#82BC21')); }
    return preg_match('/^#[0-9a-fA-F]{6}$/', $primary) ? $primary : '#82BC21';
}

function wenzel_system_mail_plain_to_html(string $body): string {
    $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
    if ($body === '') { return ''; }
    $paragraphs = preg_split('/\n{2,}/', $body) ?: [];
    $html = [];
    foreach ($paragraphs as $paragraph) {
        $lines = array_values(array_filter(array_map('trim', explode("\n", trim($paragraph))), static fn($line) => $line !== ''));
        if (!$lines) { continue; }
        $lineHtml = [];
        foreach ($lines as $line) {
            if (preg_match('~^https?://[^\s]+$~i', $line)) {
                $lineHtml[] = '<a href="'.e($line).'" style="color:#111429;font-weight:800;text-decoration:underline;">'.e($line).'</a>';
            } else {
                $lineHtml[] = e($line);
            }
        }
        $html[] = '<p style="'.wenzel_mail_base_style('1.65').';margin:0 0 14px;color:#273044;">'.implode('<br>', $lineHtml).'</p>';
    }
    return implode('', $html);
}

function wenzel_mail_body_with_eyebrow(string $body, string $eyebrow): string {
    $eyebrow = trim($eyebrow);
    if ($eyebrow === '') { return $body; }
    return '<!--wenzel-mail-eyebrow:'.base64_encode($eyebrow).'-->'.$body;
}

function wenzel_mail_body_without_eyebrow(string $body): string {
    return '<!--wenzel-mail-eyebrow:'.base64_encode('__WENZEL_NO_BADGE__').'-->'.$body;
}

function wenzel_mail_extract_eyebrow(string &$body): string {
    $eyebrow = '';
    $body = (string)preg_replace_callback('/<!--wenzel-mail-eyebrow:([A-Za-z0-9+\/=]+)-->/u', static function (array $m) use (&$eyebrow): string {
        $decoded = base64_decode((string)$m[1], true);
        if (is_string($decoded) && trim($decoded) !== '') { $eyebrow = trim($decoded); }
        return '';
    }, $body, 1);
    return $eyebrow;
}

function wenzel_mail_template_eyebrow(string $key, string $fallback = ''): string {
    $fallback = trim($fallback);
    if ($fallback === '') { $fallback = (string)offer_setting_value('system_mail_template_eyebrow', 'WENZEL WeConnect'); }
    return trim((string)offer_setting_value($key, $fallback));
}

function wenzel_mail_template_eyebrow_settings(): array {
    return [
        'user_invitation_mail_eyebrow' => ['label'=>'Badge Benutzer-Einladung', 'default'=>'WENZEL WeConnect'],
        'offer_mail_default_eyebrow' => ['label'=>'Badge PDF senden', 'default'=>'Angebot'],
        'offer_mail_link_eyebrow' => ['label'=>'Badge Link senden', 'default'=>'Angebotslink'],
        'offer_mail_internal_eyebrow' => ['label'=>'Badge Intern senden', 'default'=>'Interne Prüfung'],
        'offer_sales_sent_notice_eyebrow' => ['label'=>'Badge Außendienst nach Versand', 'default'=>'Angebot versendet'],
        'lead_mail_internal_eyebrow' => ['label'=>'Badge Lead intern senden', 'default'=>'Lead'],
        'lead_mail_external_eyebrow' => ['label'=>'Badge Kundenmail aus Lead', 'default'=>'Kundenmail'],
        'lead_responsible_update_eyebrow' => ['label'=>'Badge Lead-Neuerung', 'default'=>'Lead Update'],
        'lead_introduction_eyebrow' => ['label'=>'Badge Vorstellung Kundenkontakt', 'default'=>'Vorstellung'],
        'spot_price_request_mail_eyebrow' => ['label'=>'Badge Tagespreis-Preisanfrage', 'default'=>'Preisanfrage'],
        'public_request_internal_mail_eyebrow' => ['label'=>'Badge Formular intern', 'default'=>'{request.token}'],
        'public_request_customer_mail_eyebrow' => ['label'=>'Badge Formular Kundenbestätigung', 'default'=>'Referenz {request.token}'],
        'tender_final_documents_mail_eyebrow' => ['label'=>'Badge Ausschreibung Ergebnisdokumente', 'default'=>'Ergebnisdokumente'],
        'offer_customer_reminder_eyebrow' => ['label'=>'Badge Kunden-Reminder', 'default'=>'Reminder'],
        'offer_sales_reminder_eyebrow' => ['label'=>'Badge Außendienst-Reminder', 'default'=>'Außendienst'],
        'offer_approval_request_eyebrow' => ['label'=>'Badge Freigabeanforderung', 'default'=>'Freigabe'],
        'offer_approval_granted_eyebrow' => ['label'=>'Badge Freigabe erteilt', 'default'=>'Freigabe erteilt'],
    ];
}

function wenzel_system_mail_template_html(string $subject, string $bodyHtml, string $eyebrowOverride = ''): string {
    $primary = wenzel_system_mail_template_primary();
    $logoUrl = wenzel_system_mail_template_logo_url();
    $logoHeight = max(28, min(140, (int)offer_setting_value('system_mail_template_logo_height', offer_setting_value('public_request_customer_mail_logo_height', '64'))));
    $hideEyebrow = trim($eyebrowOverride) === '__WENZEL_NO_BADGE__';
    $eyebrow = $hideEyebrow ? '' : (trim($eyebrowOverride) !== '' ? trim($eyebrowOverride) : trim((string)offer_setting_value('system_mail_template_eyebrow', 'WENZEL WeConnect')));
    $footer = trim((string)offer_setting_value('system_mail_template_footer', 'wenzel-logistics.com'));
    $logoHtml = $logoUrl !== ''
        ? '<img src="'.e($logoUrl).'" alt="Wenzel Logistics" style="height:'.(int)$logoHeight.'px;width:auto;max-width:280px;display:block;border:0;">'
        : '<div style="color:#ffffff;font-weight:800;font-size:18px;letter-spacing:.02em;">Wenzel Logistics</div>';
    $eyebrowHtml = $eyebrow !== '' ? '<div style="display:inline-block;background:'.e($primary).';color:#111429;border-radius:999px;padding:6px 12px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;">'.e($eyebrow).'</div>' : '';
    $subjectMarginTop = $eyebrow !== '' ? '18px' : '0';
    return '<div style="margin:0;padding:0;background:#eef2f6;font-family:Montserrat,Arial,sans-serif;color:#111429;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eef2f6;padding:24px 0;"><tr><td align="center"><table role="presentation" width="760" cellspacing="0" cellpadding="0" style="max-width:760px;width:100%;background:#ffffff;border:1px solid #dfe5ec;border-radius:18px;overflow:hidden;"><tr><td style="padding:24px 28px;background:#111429;">'.$logoHtml.'</td></tr><tr><td style="padding:26px 28px 24px;">'.$eyebrowHtml.'<h1 style="font-size:24px;line-height:1.25;margin:'.$subjectMarginTop.' 0 16px;color:#111429;">'.e($subject).'</h1><div style="'.wenzel_mail_base_style('1.65').';color:#273044;">'.$bodyHtml.'</div></td></tr>'.($footer !== '' ? '<tr><td style="padding:18px 28px;background:#f7f9fb;color:#657084;font-size:13px;line-height:1.5;border-top:1px solid #dfe5ec;">'.wenzel_editorjs_to_html_mail($footer).'</td></tr>' : '').'</table></td></tr></table></div>';
}

function wenzel_prepare_system_mail_body(string $subject, string $body, bool $html): array {
    if (offer_setting_value('system_mail_template_enabled', '1') !== '1') { return [$body, $html]; }
    $eyebrow = wenzel_mail_extract_eyebrow($body);
    if (str_contains($body, '<html') || str_contains($body, 'max-width:760px;width:100%;background:#ffffff;border:1px solid #dfe5ec;border-radius:18px')) {
        return [$body, true];
    }
    $bodyHtml = $html || $body !== strip_tags($body) ? $body : wenzel_system_mail_plain_to_html($body);
    return [wenzel_system_mail_template_html($subject, $bodyHtml, $eyebrow), true];
}

function wenzel_lead_documents_schema_ensure(\PDO $pdo): void
{
    // Tabellen werden auch vom allgemeinen Lead-Bootstrap angelegt. Diese Funktion
    // hält neue Installationen und direkte Dokument-Routen zusätzlich robust.
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_documents (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id BIGINT UNSIGNED NOT NULL,
        uploaded_by INT UNSIGNED NULL,
        original_name VARCHAR(255) NOT NULL,
        stored_name VARCHAR(255) NOT NULL,
        mime_type VARCHAR(150) NOT NULL,
        file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
        storage_path VARCHAR(500) NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_lead_documents_lead (lead_id, created_at, id),
        CONSTRAINT fk_lead_documents_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_mail_log (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id BIGINT UNSIGNED NOT NULL,
        sent_by INT UNSIGNED NULL,
        to_email TEXT NOT NULL,
        cc_email TEXT NULL,
        subject VARCHAR(255) NOT NULL,
        body LONGTEXT NULL,
        attachment_names LONGTEXT NULL,
        status VARCHAR(30) NOT NULL,
        error_message TEXT NULL,
        created_at DATETIME NOT NULL,
        INDEX idx_lead_mail_log_lead (lead_id, created_at, id),
        CONSTRAINT fk_lead_mail_log_lead FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function wenzel_lead_storage_root(): string
{
    $root = dirname(__DIR__) . '/storage/lead_documents';
    if (!is_dir($root) && !@mkdir($root, 0770, true) && !is_dir($root)) {
        throw new RuntimeException('Dokumentenverzeichnis konnte nicht angelegt werden.');
    }
    return $root;
}

function wenzel_lead_full(\PDO $pdo, int $leadId): array
{
    // v1133: Lead-Details dürfen nicht an einem fehlenden/gelöschten Kunden-Datensatz scheitern.
    // Öffentliche Anfragen werden zunächst auf einem Sammelkunden erfasst; ist diese Verknüpfung
    // beschädigt, muss der Lead trotzdem geöffnet und korrigiert werden können.
    $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,c.main_customer_number,c.email customer_email,c.phone customer_phone,o.offer_number,u.name user_name,u.email user_email,cc.id contact_id,cc.salutation contact_salutation,cc.title contact_title,cc.first_name contact_first_name,cc.last_name contact_last_name,cc.position contact_position,cc.department contact_department,TRIM(CONCAT_WS(" ",NULLIF(cc.title,""),NULLIF(cc.first_name,""),NULLIF(cc.last_name,""))) contact_name,cc.email contact_email,cc.phone contact_phone,cc.mobile contact_mobile FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id LEFT JOIN users u ON u.id=l.responsible_user_id LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id WHERE l.id=:lead_id LIMIT 1');
    $st->execute([':lead_id'=>$leadId]);
    $lead=$st->fetch();
    if(!$lead){ throw new RuntimeException('Lead nicht gefunden.'); }
    return $lead;
}

function wenzel_lead_store_uploaded_documents(\PDO $pdo, int $leadId, ?array $files, ?int $userId = null): array
{
    wenzel_lead_documents_schema_ensure($pdo);
    if (!$files || !is_array($files['name'] ?? null)) {
        return ['count'=>0, 'errors'=>[]];
    }
    $allowed=[
        'application/pdf','image/jpeg','image/png','image/webp','text/plain','text/csv','application/zip',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/msword','application/vnd.ms-excel'
    ];
    $emlMimeTypes=['message/rfc822','text/plain','application/octet-stream'];
    $count=0; $errors=[];
    $dir=wenzel_lead_storage_root().'/'.$leadId;
    if(!is_dir($dir) && !@mkdir($dir,0770,true) && !is_dir($dir)){
        throw new RuntimeException('Lead-Dokumentenordner konnte nicht angelegt werden.');
    }
    $finfo=new finfo(FILEINFO_MIME_TYPE);
    foreach($files['name'] as $i=>$original){
        $error=(int)($files['error'][$i]??UPLOAD_ERR_NO_FILE);
        if($error===UPLOAD_ERR_NO_FILE) continue;
        if($error!==UPLOAD_ERR_OK){$errors[]=$original.': Uploadfehler '.$error;continue;}
        $size=(int)($files['size'][$i]??0);
        if($size<1||$size>20*1024*1024){$errors[]=$original.': maximal 20 MB erlaubt.';continue;}
        $tmp=(string)($files['tmp_name'][$i]??'');
        if($tmp==='' || !is_uploaded_file($tmp)){$errors[]=$original.': ungültige Upload-Datei.';continue;}
        $mime=$finfo->file($tmp)?:'application/octet-stream';
        $extension=strtolower(pathinfo(basename((string)$original),PATHINFO_EXTENSION));
        $isEml=$extension==='eml';
        if(!in_array($mime,$allowed,true) && !($isEml && in_array($mime,$emlMimeTypes,true))){$errors[]=$original.': Dateityp '.$mime.' nicht erlaubt.';continue;}
        if($isEml){$mime='message/rfc822';}
        $safe=preg_replace('/[^A-Za-z0-9._-]+/','_',basename((string)$original))?:'dokument';
        $stored=bin2hex(random_bytes(18)).'_'.substr($safe,-120);
        $full=$dir.'/'.$stored;
        if(!move_uploaded_file($tmp,$full)){$errors[]=$original.': konnte nicht gespeichert werden.';continue;}
        $rel=$leadId.'/'.$stored;
        $st=$pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (:lead_id,:uploaded_by,:original_name,:stored_name,:mime_type,:file_size,:storage_path,NOW())');
        $st->execute([':lead_id'=>$leadId,':uploaded_by'=>$userId?:null,':original_name'=>basename((string)$original),':stored_name'=>$stored,':mime_type'=>$mime,':file_size'=>$size,':storage_path'=>$rel]);
        $count++;
    }
    return ['count'=>$count,'errors'=>$errors];
}

function wenzel_lead_documents(\PDO $pdo, int $leadId): array
{
    wenzel_lead_documents_schema_ensure($pdo);
    $st=$pdo->prepare('SELECT d.*,u.name uploaded_by_name FROM lead_documents d LEFT JOIN users u ON u.id=d.uploaded_by WHERE d.lead_id=:lead_id ORDER BY d.created_at DESC,d.id DESC');
    $st->execute([':lead_id'=>$leadId]);
    return $st->fetchAll();
}


function wenzel_lead_email_import_schema_ensure(\PDO $pdo): void
{
    wenzel_lead_documents_schema_ensure($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_email_imports (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        lead_id BIGINT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        graph_message_id VARCHAR(255) NOT NULL,
        internet_message_id VARCHAR(500) NULL,
        mail_subject VARCHAR(500) NULL,
        mail_from VARCHAR(500) NULL,
        mail_to LONGTEXT NULL,
        mail_cc LONGTEXT NULL,
        mail_date DATETIME NULL,
        body_preview TEXT NULL,
        body_html LONGTEXT NULL,
        body_text LONGTEXT NULL,
        attachment_count INT UNSIGNED NOT NULL DEFAULT 0,
        imported_at DATETIME NOT NULL,
        UNIQUE KEY uq_lead_email_imports_lead_graph (lead_id, graph_message_id),
        INDEX idx_lead_email_imports_lead (lead_id, imported_at, id),
        INDEX idx_lead_email_imports_user (user_id, imported_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $importCols=db_table_columns($pdo,'lead_email_imports');
    $importAdds=[];
    if(!isset($importCols['source_connection_id'])) $importAdds[]='ADD COLUMN source_connection_id BIGINT UNSIGNED NULL AFTER user_id';
    if(!isset($importCols['source_mailbox_id'])) $importAdds[]='ADD COLUMN source_mailbox_id BIGINT UNSIGNED NULL AFTER source_connection_id';
    if(!isset($importCols['source_folder_id'])) $importAdds[]='ADD COLUMN source_folder_id VARCHAR(255) NULL AFTER source_mailbox_id';
    if(!isset($importCols['source_mailbox_address'])) $importAdds[]='ADD COLUMN source_mailbox_address VARCHAR(190) NULL AFTER source_folder_id';
    if(!isset($importCols['conversation_id'])) $importAdds[]='ADD COLUMN conversation_id VARCHAR(255) NULL AFTER internet_message_id';
    if($importAdds){ try{$pdo->exec('ALTER TABLE lead_email_imports '.implode(', ',$importAdds));}catch(Throwable $e){error_log('lead_email_imports source migration: '.$e->getMessage());} }
    $docCols=db_table_columns($pdo,'lead_documents');
    if(!isset($docCols['source_type'])){ try{$pdo->exec("ALTER TABLE lead_documents ADD COLUMN source_type VARCHAR(60) NULL AFTER storage_path");}catch(Throwable $e){error_log('lead_documents source_type migration: '.$e->getMessage());} }
    $docCols=db_table_columns($pdo,'lead_documents');
    if(!isset($docCols['source_email_import_id'])){ try{$pdo->exec("ALTER TABLE lead_documents ADD COLUMN source_email_import_id BIGINT UNSIGNED NULL AFTER source_type");}catch(Throwable $e){error_log('lead_documents source_email_import_id migration: '.$e->getMessage());} }
    if(!isset($docCols['source_meta_json'])){ try{$pdo->exec("ALTER TABLE lead_documents ADD COLUMN source_meta_json LONGTEXT NULL AFTER source_email_import_id");}catch(Throwable $e){error_log('lead_documents source_meta_json migration: '.$e->getMessage());} }
}

function wenzel_graph_mail_recipients_text(array $items): string
{
    $parts=[];
    foreach($items as $item){
        $addr=is_array($item['emailAddress']??null)?$item['emailAddress']:[];
        $name=trim((string)($addr['name']??''));
        $mail=trim((string)($addr['address']??''));
        if($mail==='') continue;
        $parts[]=$name!==''?$name.' <'.$mail.'>':$mail;
    }
    return implode(', ',$parts);
}

function wenzel_graph_mail_address_text(?array $from): string
{
    $addr=is_array($from['emailAddress']??null)?$from['emailAddress']:[];
    $name=trim((string)($addr['name']??''));
    $mail=trim((string)($addr['address']??''));
    if($mail==='') return '';
    return $name!==''?$name.' <'.$mail.'>':$mail;
}

function wenzel_graph_mail_address_parts(?array $from): array
{
    $addr=is_array($from['emailAddress']??null)?$from['emailAddress']:[];
    return [
        'name'=>trim((string)($addr['name']??'')),
        'email'=>mb_strtolower(trim((string)($addr['address']??'')),'UTF-8'),
    ];
}

function wenzel_lead_mail_source_reference(int $userId,array $message,int $mailboxId=0,string $mailboxAddress=''): string
{
    $stable=trim((string)($message['internetMessageId']??''));
    if($stable==='')$stable=trim((string)($message['id']??''));
    if($mailboxId>0){
        return 'mbx'.$mailboxId.':'.hash('sha256',$stable);
    }
    $mailboxAddress=mb_strtolower(trim($mailboxAddress),'UTF-8');
    if($mailboxAddress!==''){
        return 'mailbox:'.hash('sha256',$mailboxAddress).':'.hash('sha256',$stable);
    }
    return 'u'.$userId.':'.hash('sha256',$stable);
}

function wenzel_internal_contact_recipients(\PDO $pdo): array
{
    if (!db_table_exists($pdo, 'wenzel_contacts')) {
        return [];
    }
    try {
        $contactColumns = db_table_columns($pdo, 'wenzel_contacts');
        $hasNameColumn = isset($contactColumns['name']);
        $hasFirstNameColumn = isset($contactColumns['first_name']);
        $hasLastNameColumn = isset($contactColumns['last_name']);
        $hasEmailColumn = isset($contactColumns['email']);
        $hasActiveColumn = isset($contactColumns['is_active']);
        $hasSortColumn = isset($contactColumns['sort_order']);

        $select = ['wc.id'];
        if ($hasNameColumn) {
            $select[] = 'wc.name';
        } elseif ($hasFirstNameColumn || $hasLastNameColumn) {
            $select[] = 'TRIM(CONCAT_WS(" ", COALESCE(wc.first_name, ""), COALESCE(wc.last_name, ""))) AS name';
        } else {
            $select[] = 'CAST(wc.id AS CHAR) AS name';
        }
        if ($hasEmailColumn) {
            $select[] = 'wc.email';
        } else {
            $select[] = 'NULL AS email';
        }

        $where = [];
        if ($hasActiveColumn) {
            $where[] = 'wc.is_active=1';
        }
        if ($hasEmailColumn) {
            $where[] = 'TRIM(COALESCE(wc.email, "")) <> ""';
        }

        $order = [];
        if ($hasSortColumn) {
            $order[] = 'wc.sort_order';
        }
        $order[] = 'name';
        $order[] = 'wc.id';

        $sql = 'SELECT '.implode(', ', $select).' FROM wenzel_contacts wc';
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }
        $sql .= ' ORDER BY '.implode(', ', $order);

        $stmt = $pdo->query($sql);
        $rows = $stmt ? $stmt->fetchAll() ?: [] : [];
        $recipients = [];
        foreach ($rows as $row) {
            $name = trim((string)($row['name'] ?? ''));
            $email = trim((string)($row['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $recipients[] = ['id' => (int)($row['id'] ?? 0), 'name' => $name, 'email' => $email];
        }
        return $recipients;
    } catch (Throwable $e) {
        error_log('wenzel_internal_contact_recipients failed: '.$e->getMessage());
        return [];
    }
}

function wenzel_lead_mail_customer_match(\PDO $pdo,string $senderEmail): array
{
    $senderEmail=mb_strtolower(trim($senderEmail),'UTF-8');
    $result=['customer_id'=>0,'contact_id'=>0,'customer_name'=>'','contact_name'=>'','match_type'=>'none','label'=>'Keine eindeutige Zuordnung gefunden'];
    if(!filter_var($senderEmail,FILTER_VALIDATE_EMAIL))return $result;

    if(db_table_exists($pdo,'customer_contacts') && db_table_exists($pdo,'customers')){
        $ccCols=db_table_columns($pdo,'customer_contacts');
        if(isset($ccCols['email'])){
            $statusSql=isset($ccCols['status'])?" AND cc.status='active'":'';
            $contactOrder=isset($ccCols['is_primary'])?'cc.is_primary DESC,cc.id ASC':'cc.id ASC';
            $st=$pdo->prepare("SELECT cc.id contact_id,cc.customer_id,CONCAT_WS(' ',cc.first_name,cc.last_name) contact_name,c.name customer_name FROM customer_contacts cc INNER JOIN customers c ON c.id=cc.customer_id WHERE LOWER(TRIM(cc.email))=:sender_email".$statusSql." ORDER BY ".$contactOrder." LIMIT 2");
            $st->execute([':sender_email'=>$senderEmail]);
            $rows=$st->fetchAll()?:[];
            if(count($rows)===1){
                $row=$rows[0];
                return ['customer_id'=>(int)$row['customer_id'],'contact_id'=>(int)$row['contact_id'],'customer_name'=>(string)$row['customer_name'],'contact_name'=>trim((string)$row['contact_name']),'match_type'=>'contact_email','label'=>'Ansprechpartner anhand der E-Mail-Adresse erkannt'];
            }
        }
    }

    if(db_table_exists($pdo,'customers')){
        $cCols=db_table_columns($pdo,'customers');
        if(isset($cCols['email'])){
            $statusSql=isset($cCols['status'])?" AND status<>'archived'":'';
            $st=$pdo->prepare("SELECT id,name FROM customers WHERE LOWER(TRIM(email))=:sender_email".$statusSql." ORDER BY id ASC LIMIT 2");
            $st->execute([':sender_email'=>$senderEmail]);
            $rows=$st->fetchAll()?:[];
            if(count($rows)===1){
                return ['customer_id'=>(int)$rows[0]['id'],'contact_id'=>0,'customer_name'=>(string)$rows[0]['name'],'contact_name'=>'','match_type'=>'customer_email','label'=>'Unternehmen anhand der E-Mail-Adresse erkannt'];
            }
        }
    }

    $domain=substr(strrchr($senderEmail,'@')?:'',1);
    $publicDomains=['gmail.com','googlemail.com','gmx.at','gmx.de','gmx.net','outlook.com','hotmail.com','hotmail.de','live.com','icloud.com','aon.at','yahoo.com','yahoo.de','web.de','mail.com','proton.me','protonmail.com'];
    if($domain===''||in_array($domain,$publicDomains,true))return $result;
    $candidateMap=[];
    try{
        if(db_table_exists($pdo,'customers')){
            $cCols=db_table_columns($pdo,'customers');
            if(isset($cCols['email'])){
                $statusSql=isset($cCols['status'])?" AND status<>'archived'":'';
                $st=$pdo->prepare("SELECT id,name FROM customers WHERE LOWER(SUBSTRING_INDEX(email,'@',-1))=:sender_domain".$statusSql." LIMIT 10");
                $st->execute([':sender_domain'=>$domain]);
                foreach($st->fetchAll()?:[] as $row){$candidateMap[(int)$row['id']]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];}
            }
        }
        if(db_table_exists($pdo,'customer_contacts') && db_table_exists($pdo,'customers')){
            $ccCols=db_table_columns($pdo,'customer_contacts');
            if(isset($ccCols['email'])){
                $statusSql=isset($ccCols['status'])?" AND cc.status='active'":'';
                $st=$pdo->prepare("SELECT DISTINCT c.id,c.name FROM customer_contacts cc INNER JOIN customers c ON c.id=cc.customer_id WHERE LOWER(SUBSTRING_INDEX(cc.email,'@',-1))=:contact_domain".$statusSql." LIMIT 10");
                $st->execute([':contact_domain'=>$domain]);
                foreach($st->fetchAll()?:[] as $row){$candidateMap[(int)$row['id']]=['id'=>(int)$row['id'],'name'=>(string)$row['name']];}
            }
        }
    }catch(Throwable $ignored){$candidateMap=[];}
    if(count($candidateMap)===1){
        $row=array_values($candidateMap)[0];
        return ['customer_id'=>(int)$row['id'],'contact_id'=>0,'customer_name'=>(string)$row['name'],'contact_name'=>'','match_type'=>'unique_domain','label'=>'Unternehmen anhand der eindeutigen Absender-Domain vorgeschlagen'];
    }
    return $result;
}

function wenzel_lead_mail_form_master_data(\PDO $pdo): array
{
    $customers=[];$contacts=[];$users=[];
    try{
        $cCols=db_table_columns($pdo,'customers');
        $num=isset($cCols['main_customer_number'])?'main_customer_number':'NULL AS main_customer_number';
        $where=isset($cCols['status'])?" WHERE status<>'archived'":'';
        $customers=$pdo->query('SELECT id,name,'.$num.' FROM customers'.$where.' ORDER BY name,id')->fetchAll()?:[];
    }catch(Throwable $ignored){}
    try{
        if(db_table_exists($pdo,'customer_contacts')){
            $ccCols=db_table_columns($pdo,'customer_contacts');
            $where=isset($ccCols['status'])?" WHERE status='active'":'';
            $contacts=$pdo->query('SELECT id,customer_id,first_name,last_name,email FROM customer_contacts'.$where.' ORDER BY last_name,first_name,id')->fetchAll()?:[];
        }
    }catch(Throwable $ignored){}
    try{
        $uCols=db_table_columns($pdo,'users');
        $name=isset($uCols['name'])?'name':(isset($uCols['username'])?'username AS name':"CONCAT('User #',id) AS name");
        $where=isset($uCols['status'])?" WHERE status='active'":'';
        $users=$pdo->query('SELECT id,'.$name.' FROM users'.$where.' ORDER BY name,id')->fetchAll()?:[];
    }catch(Throwable $ignored){}
    return [$customers,$contacts,$users];
}

function wenzel_graph_mail_date_to_db(?string $iso): ?string
{
    $iso=trim((string)$iso);
    if($iso==='') return null;
    try {
        $dt=new DateTime($iso);
        $dt->setTimezone(new DateTimeZone(defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna'));
        return $dt->format('Y-m-d H:i:s');
    } catch(Throwable $e){ return null; }
}

/**
 * Liefert ein Lead-Datum in der verbindlichen Anwendungszeitzone.
 *
 * Outlook-E-Mails wurden bis v1332 durch die Hosting-Standardzeitzone teilweise
 * als UTC-Uhrzeit ohne Zeitzoneninformation gespeichert. Neue Importe tragen
 * datetime_schema_version=2 und sind bereits als Europe/Vienna normalisiert.
 */
function wenzel_lead_datetime_local(array $lead, string $field): ?DateTimeImmutable
{
    $raw=trim((string)($lead[$field] ?? ''));
    if($raw==='') return null;
    $appTz=new DateTimeZone(defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna');
    $sourceTz=$appTz;
    if((string)($lead['source'] ?? '')==='outlook_mail' && $field==='start_at'){
        $meta=[];
        $decoded=json_decode((string)($lead['metadata_json'] ?? ''),true);
        if(is_array($decoded)) $meta=$decoded;
        if((int)($meta['datetime_schema_version'] ?? 0)<2){
            $sourceTz=new DateTimeZone('UTC');
        }
    }
    try{
        $dt=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$raw,$sourceTz);
        if(!$dt){$dt=new DateTimeImmutable($raw,$sourceTz);}
        return $dt->setTimezone($appTz);
    }catch(Throwable){return null;}
}

function wenzel_lead_datetime_format(array $lead, string $field, string $format='d.m.Y H:i', string $fallback='—'): string
{
    $dt=wenzel_lead_datetime_local($lead,$field);
    return $dt ? $dt->format($format) : $fallback;
}

function wenzel_lead_activity_datetime(array $lead): ?DateTimeImmutable
{
    return !empty($lead['start_at'])
        ? wenzel_lead_datetime_local($lead,'start_at')
        : wenzel_lead_datetime_local($lead,'created_at');
}

function wenzel_html_to_plain_text(string $html): string
{
    // strip_tags() removes the tags themselves, but otherwise leaves the
    // contents of style/script blocks in the visible mail text.
    $html=preg_replace('/<(style|script|head|template|noscript)\b[^>]*>.*?<\/\1\s*>/is','',$html) ?? $html;
    $html=preg_replace('/<!--.*?-->/s','',$html) ?? $html;
    $html=preg_replace('/<\s*br\s*\/?\s*>/i',"\n",$html) ?? $html;
    $html=preg_replace('/<\/(p|div|li|tr|h[1-6])\s*>/i',"\n",$html) ?? $html;
    $html=preg_replace('/<\/(td|th)\s*>/i',"\t",$html) ?? $html;
    $text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
    $text=str_replace(["\r\n","\r","\u{00A0}"],["\n","\n",' '],$text);
    $text=preg_replace('/[ \t]+/',' ',$text) ?? $text;
    $text=preg_replace('/ *\n */',"\n",$text) ?? $text;
    $text=preg_replace('/\n{3,}/',"\n\n",$text) ?? $text;
    return trim($text);
}

function wenzel_lead_email_message_entry_text(array $message): string
{
    $subject=trim((string)($message['subject']??''));
    $from=wenzel_graph_mail_address_text(is_array($message['from']??null)?$message['from']:null);
    $to=wenzel_graph_mail_recipients_text(is_array($message['toRecipients']??null)?$message['toRecipients']:[]);
    $cc=wenzel_graph_mail_recipients_text(is_array($message['ccRecipients']??null)?$message['ccRecipients']:[]);
    $mailDate=wenzel_graph_mail_date_to_db((string)($message['receivedDateTime']??''));
    $body=is_array($message['body']??null)?$message['body']:[];
    $content=(string)($body['content']??'');
    $contentType=strtolower((string)($body['contentType']??''));
    $plain=$contentType==='html'?wenzel_html_to_plain_text($content):trim($content);
    $lines=[];
    $lines[]='E-Mail aus Outlook importiert';
    if($subject!=='')$lines[]='Betreff: '.$subject;
    if($from!=='')$lines[]='Von: '.$from;
    if($to!=='')$lines[]='An: '.$to;
    if($cc!=='')$lines[]='CC: '.$cc;
    if($mailDate)$lines[]='Datum: '.date('d.m.Y H:i',strtotime($mailDate));
    if($plain!==''){$lines[]='';$lines[]=$plain;}
    return trim(implode("\n",$lines));
}

function wenzel_lead_store_document_bytes(\PDO $pdo,int $leadId,string $originalName,string $mime,string $binary,?int $userId=null,?int $emailImportId=null,array $meta=[],string $sourceType='outlook_mail_attachment'): int
{
    // Schema-DDL führt unter MySQL zu einem impliziten Commit. Der aufrufende
    // Mailimport stellt das Schema daher vor Beginn seiner Transaktion sicher.
    if(!$pdo->inTransaction()) wenzel_lead_email_import_schema_ensure($pdo);
    $size=strlen($binary);
    if($size<1 || $size>25*1024*1024) throw new RuntimeException('Datei „'.$originalName.'“ ist leer oder größer als 25 MB.');
    $safe=preg_replace('/[^A-Za-z0-9._-]+/','_',basename($originalName))?:'outlook_anhang';
    $dir=wenzel_lead_storage_root().'/'.$leadId;
    if(!is_dir($dir) && !@mkdir($dir,0770,true) && !is_dir($dir)) throw new RuntimeException('Lead-Dokumentenordner konnte nicht angelegt werden.');
    $stored=bin2hex(random_bytes(18)).'_'.substr($safe,-120);
    $full=$dir.'/'.$stored;
    if(file_put_contents($full,$binary)===false) throw new RuntimeException('Anhang „'.$originalName.'“ konnte nicht gespeichert werden.');
    $rel=$leadId.'/'.$stored;
    $cols=db_table_columns($pdo,'lead_documents');
    if(isset($cols['source_type'],$cols['source_email_import_id'],$cols['source_meta_json'])){
        $st=$pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,source_type,source_email_import_id,source_meta_json,created_at) VALUES (:lead_id,:uploaded_by,:original_name,:stored_name,:mime_type,:file_size,:storage_path,:source_type,:source_email_import_id,:source_meta_json,NOW())');
        $st->execute([':lead_id'=>$leadId,':uploaded_by'=>$userId?:null,':original_name'=>basename($originalName),':stored_name'=>$stored,':mime_type'=>$mime?:'application/octet-stream',':file_size'=>$size,':storage_path'=>$rel,':source_type'=>$sourceType,':source_email_import_id'=>$emailImportId,':source_meta_json'=>json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    } else {
        $st=$pdo->prepare('INSERT INTO lead_documents (lead_id,uploaded_by,original_name,stored_name,mime_type,file_size,storage_path,created_at) VALUES (:lead_id,:uploaded_by,:original_name,:stored_name,:mime_type,:file_size,:storage_path,NOW())');
        $st->execute([':lead_id'=>$leadId,':uploaded_by'=>$userId?:null,':original_name'=>basename($originalName),':stored_name'=>$stored,':mime_type'=>$mime?:'application/octet-stream',':file_size'=>$size,':storage_path'=>$rel]);
    }
    return (int)$pdo->lastInsertId();
}

function wenzel_lead_mail_import_mode(?string $value, bool $legacyWithAttachments = true): string
{
    $value = trim((string)$value);
    return in_array($value, ['eml', 'mail_with_attachments', 'mail_only', 'attachments_only'], true)
        ? $value
        : ($legacyWithAttachments ? 'mail_with_attachments' : 'mail_only');
}

function wenzel_lead_import_outlook_message(\PDO $pdo,int $leadId,string $messageId,bool $withAttachments=true,int $connectionId=0,int $mailboxId=0,string $folderId='inbox',string $importMode=''): array
{
    $importMode=wenzel_lead_mail_import_mode($importMode,$withAttachments);
    $importEml=$importMode==='eml';
    $importMail=in_array($importMode,['mail_with_attachments','mail_only'],true);
    $importAttachments=in_array($importMode,['mail_with_attachments','attachments_only'],true);
    wenzel_lead_email_import_schema_ensure($pdo);
    $lead=wenzel_lead_full($pdo,$leadId);
    $userId=(int)(current_user_id() ?: 0);
    $mailbox=null;
    if($connectionId>0&&$mailboxId>0){
        $mailbox=wenzel_m365_mailbox($pdo,$userId,$mailboxId);
        if(!$mailbox||(int)$mailbox['connection_id']!==$connectionId||empty($mailbox['can_read']))throw new RuntimeException('Das ausgewählte Postfach ist nicht lesbar.');
        $access=wenzel_m365_mail_access_token($pdo,$userId,$connectionId);
        $base=wenzel_m365_mailbox_graph_base($mailbox);
    }else{
        $access=wenzel_lead_m365_access_token($pdo,$userId);$base='https://graph.microsoft.com/v1.0/me';
    }
    $select='id,internetMessageId,conversationId,subject,from,toRecipients,ccRecipients,receivedDateTime,bodyPreview,body,hasAttachments';
    $message=wenzel_graph_request('GET',$base.'/messages/'.rawurlencode($messageId).'?%24select='.rawurlencode($select),$access);
    if($importMode==='attachments_only'&&empty($message['hasAttachments'])){throw new InvalidArgumentException('Diese E-Mail enthält keine Anhänge.');}
    $emlBinary='';
    if($importEml){
        $emlBinary=wenzel_graph_request_raw($base.'/messages/'.rawurlencode((string)($message['id']??$messageId)).'/$value',$access,'message/rfc822');
        if($emlBinary==='')throw new RuntimeException('Die vollständige Originalmail konnte nicht geladen werden.');
    }
    $body=is_array($message['body']??null)?$message['body']:[];
    $content=(string)($body['content']??'');$contentType=strtolower((string)($body['contentType']??''));
    $bodyText=$contentType==='html'?wenzel_html_to_plain_text($content):trim($content);$bodyHtml=$contentType==='html'?$content:'';
    $storedBodyText=$importMail?$bodyText:'';$storedBodyHtml=$importMail?$bodyHtml:'';$storedBodyPreview=$importMail?(string)($message['bodyPreview']??''):'';
    $mailDate=wenzel_graph_mail_date_to_db((string)($message['receivedDateTime']??''));
    $mailboxAddress=$mailbox?(string)$mailbox['mailbox_address']:'';
    $cols=db_table_columns($pdo,'lead_email_imports');
    $emlSaved=0;
    $pdo->beginTransaction();
    try{
        if(isset($cols['source_connection_id'],$cols['source_mailbox_id'],$cols['source_folder_id'],$cols['source_mailbox_address'],$cols['conversation_id'])){
            $st=$pdo->prepare('INSERT INTO lead_email_imports (lead_id,user_id,source_connection_id,source_mailbox_id,source_folder_id,source_mailbox_address,graph_message_id,internet_message_id,conversation_id,mail_subject,mail_from,mail_to,mail_cc,mail_date,body_preview,body_html,body_text,attachment_count,imported_at) VALUES (:lead_id,:user_id,:source_connection_id,:source_mailbox_id,:source_folder_id,:source_mailbox_address,:graph_message_id,:internet_message_id,:conversation_id,:mail_subject,:mail_from,:mail_to,:mail_cc,:mail_date,:body_preview,:body_html,:body_text,0,NOW()) ON DUPLICATE KEY UPDATE imported_at=VALUES(imported_at),body_preview=VALUES(body_preview),body_html=VALUES(body_html),body_text=VALUES(body_text),source_connection_id=VALUES(source_connection_id),source_mailbox_id=VALUES(source_mailbox_id),source_folder_id=VALUES(source_folder_id),source_mailbox_address=VALUES(source_mailbox_address),conversation_id=VALUES(conversation_id)');
            $params=[':lead_id'=>$leadId,':user_id'=>$userId?:null,':source_connection_id'=>$connectionId?:null,':source_mailbox_id'=>$mailboxId?:null,':source_folder_id'=>$folderId,':source_mailbox_address'=>$mailboxAddress,':graph_message_id'=>(string)($message['id']??$messageId),':internet_message_id'=>(string)($message['internetMessageId']??''),':conversation_id'=>(string)($message['conversationId']??''),':mail_subject'=>(string)($message['subject']??''),':mail_from'=>wenzel_graph_mail_address_text(is_array($message['from']??null)?$message['from']:null),':mail_to'=>wenzel_graph_mail_recipients_text(is_array($message['toRecipients']??null)?$message['toRecipients']:[]),':mail_cc'=>wenzel_graph_mail_recipients_text(is_array($message['ccRecipients']??null)?$message['ccRecipients']:[]),':mail_date'=>$mailDate,':body_preview'=>$storedBodyPreview,':body_html'=>$storedBodyHtml,':body_text'=>$storedBodyText];
        }else{
            $st=$pdo->prepare('INSERT INTO lead_email_imports (lead_id,user_id,graph_message_id,internet_message_id,mail_subject,mail_from,mail_to,mail_cc,mail_date,body_preview,body_html,body_text,attachment_count,imported_at) VALUES (:lead_id,:user_id,:graph_message_id,:internet_message_id,:mail_subject,:mail_from,:mail_to,:mail_cc,:mail_date,:body_preview,:body_html,:body_text,0,NOW()) ON DUPLICATE KEY UPDATE imported_at=VALUES(imported_at),body_preview=VALUES(body_preview),body_html=VALUES(body_html),body_text=VALUES(body_text)');
            $params=[':lead_id'=>$leadId,':user_id'=>$userId?:null,':graph_message_id'=>(string)($message['id']??$messageId),':internet_message_id'=>(string)($message['internetMessageId']??''),':mail_subject'=>(string)($message['subject']??''),':mail_from'=>wenzel_graph_mail_address_text(is_array($message['from']??null)?$message['from']:null),':mail_to'=>wenzel_graph_mail_recipients_text(is_array($message['toRecipients']??null)?$message['toRecipients']:[]),':mail_cc'=>wenzel_graph_mail_recipients_text(is_array($message['ccRecipients']??null)?$message['ccRecipients']:[]),':mail_date'=>$mailDate,':body_preview'=>$storedBodyPreview,':body_html'=>$storedBodyHtml,':body_text'=>$storedBodyText];
        }
        $st->execute($params);$emailImportId=(int)$pdo->lastInsertId();
        if($emailImportId<1){$q=$pdo->prepare('SELECT id FROM lead_email_imports WHERE lead_id=:lead_id AND graph_message_id=:graph_message_id LIMIT 1');$q->execute([':lead_id'=>$leadId,':graph_message_id'=>(string)($message['id']??$messageId)]);$emailImportId=(int)($q->fetchColumn()?:0);}
        if($importMail){$entryText=wenzel_lead_email_message_entry_text($message);if($mailboxAddress!=='')$entryText="Postfach: ".$mailboxAddress."\n".$entryText;
        $entry=$pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())');$entry->execute([':lead_id'=>$leadId,':user_id'=>$userId?:null,':entry_text'=>$entryText]);}
        if($importEml){
            $emlSubject=trim((string)($message['subject']??''));$emlSubject=preg_replace('/[^A-Za-z0-9._-]+/u','_',$emlSubject)??'';$emlSubject=trim($emlSubject,'._-')?:'Outlook-Mail';
            $emlDate=$mailDate?date('Ymd-His',strtotime($mailDate)):date('Ymd-His');
            wenzel_lead_store_document_bytes($pdo,$leadId,$emlDate.'-'.substr($emlSubject,0,100).'.eml','message/rfc822',$emlBinary,$userId?:null,$emailImportId,['graph_message_id'=>(string)($message['id']??$messageId),'internet_message_id'=>(string)($message['internetMessageId']??''),'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'mailbox_address'=>$mailboxAddress,'contains_attachments'=>!empty($message['hasAttachments'])],'outlook_mail');
            $emlSaved=1;
        }
        $pdo->prepare('UPDATE leads SET updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id')->execute([':updated_by'=>$userId?:null,':lead_id'=>$leadId]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    $attachmentsSaved=0;$attachmentErrors=[];
    if($importAttachments&&!empty($message['hasAttachments'])){
        try{$attList=wenzel_graph_request('GET',$base.'/messages/'.rawurlencode((string)($message['id']??$messageId)).'/attachments?%24top=50',$access);foreach(($attList['value']??[]) as $att){
            if((string)($att['@odata.type']??'')!=='#microsoft.graph.fileAttachment'||!empty($att['isInline']))continue;$attId=(string)($att['id']??'');$full=$att;
            if(empty($full['contentBytes'])&&$attId!=='')$full=wenzel_graph_request('GET',$base.'/messages/'.rawurlencode((string)($message['id']??$messageId)).'/attachments/'.rawurlencode($attId),$access);
            $bytes=(string)($full['contentBytes']??'');if($bytes==='')continue;$binary=base64_decode($bytes,true);if($binary===false)continue;
            try{wenzel_lead_store_document_bytes($pdo,$leadId,(string)($full['name']??'outlook_anhang'),(string)($full['contentType']??'application/octet-stream'),$binary,$userId,$emailImportId,['graph_attachment_id'=>$attId,'graph_message_id'=>(string)($message['id']??$messageId),'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'mailbox_address'=>$mailboxAddress]);$attachmentsSaved++;}catch(Throwable $e){$attachmentErrors[]=$e->getMessage();}
        }$pdo->prepare('UPDATE lead_email_imports SET attachment_count=:cnt WHERE id=:id')->execute([':cnt'=>$attachmentsSaved,':id'=>$emailImportId]);}catch(Throwable $e){$attachmentErrors[]=$e->getMessage();}
    }
    Audit::log('lead.email_imported',$userId?:null,'lead',(string)$leadId,['message_id'=>$messageId,'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'mailbox_address'=>$mailboxAddress,'subject'=>(string)($message['subject']??''),'import_mode'=>$importMode,'eml'=>$emlSaved,'attachments'=>$attachmentsSaved,'errors'=>$attachmentErrors]);
    wenzel_lead_notify_responsible($pdo,$leadId,$userId,($importMode==='attachments_only'?'Outlook-Anhänge importiert: ':'Outlook-E-Mail importiert: ').(string)($message['subject']??''));
    return ['eml'=>$emlSaved,'attachments'=>$attachmentsSaved,'errors'=>$attachmentErrors,'subject'=>(string)($message['subject']??''),'import_mode'=>$importMode];
}

function wenzel_lead_entry_is_visible(array $entry): bool
{
    $text=trim((string)($entry['entry_text'] ?? ''));
    if($text!=='' && preg_match('/^Intern gesendet an:\s*/iu',$text)){
        return false;
    }
    return true;
}

function wenzel_lead_entries(\PDO $pdo, int $leadId): array
{
    $st=$pdo->prepare('SELECT le.*,u.name user_name FROM lead_entries le LEFT JOIN users u ON u.id=le.user_id WHERE le.lead_id=:lead_id ORDER BY le.created_at ASC,le.id ASC');
    $st->execute([':lead_id'=>$leadId]);
    return array_values(array_filter($st->fetchAll() ?: [], 'wenzel_lead_entry_is_visible'));
}

function wenzel_lead_entry_comments(\PDO $pdo, int $leadId): array
{
    try {
        $st=$pdo->prepare('SELECT lec.*,u.name user_name FROM lead_entry_comments lec LEFT JOIN users u ON u.id=lec.user_id WHERE lec.lead_id=:lead_id ORDER BY lec.created_at ASC,lec.id ASC');
        $st->execute([':lead_id'=>$leadId]);
        $rows=$st->fetchAll()?:[];
    } catch (Throwable $e) {
        error_log('Lead entry comments could not be loaded: '.$e->getMessage());
        return [];
    }
    $grouped=[];
    foreach($rows as $row){$grouped[(int)$row['lead_entry_id']][]=$row;}
    return $grouped;
}

function wenzel_lead_pdf_binary(\PDO $pdo, int $leadId): array
{
    if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar.'); }
    $lead=wenzel_lead_full($pdo,$leadId); $entries=wenzel_lead_entries($pdo,$leadId); $entryComments=wenzel_lead_entry_comments($pdo,$leadId); $documents=wenzel_lead_documents($pdo,$leadId); $attendees=wenzel_lead_attendees_load($pdo,$leadId);

    // Leadberichte verwenden dieselben zentralen PDF-Grundeinstellungen und dasselbe
    // Briefpapier wie die Angebots-PDFs. Dadurch bleibt die gesamte externe und
    // interne PDF-Kommunikation im Wenzel-Corporate-Design.
    $marginLeft=(float)offer_setting_value('pdf_margin_left_mm','15');
    $marginRight=(float)offer_setting_value('pdf_margin_right_mm','15');
    $marginTop=(float)offer_setting_value('pdf_margin_top_mm','20');
    $marginBottom=(float)offer_setting_value('pdf_margin_bottom_mm','20');
    $fontFamily=trim((string)offer_setting_value('pdf_font_family','Montserrat')) ?: 'Montserrat';
    $fontSizeBase=(float)offer_setting_value('pdf_font_size_base','10');

    $mpdf=new \Mpdf\Mpdf([
        'mode'=>'utf-8',
        'format'=>'A4',
        'margin_left'=>$marginLeft,
        'margin_right'=>$marginRight,
        'margin_top'=>$marginTop,
        'margin_bottom'=>$marginBottom,
        'default_font'=>$fontFamily,
        'default_font_size'=>$fontSizeBase,
    ]);

    // Berichte besitzen ein eigenes, zentral administrierbares Briefpapier.
    // Es gibt bewusst keinen Fallback auf das Angebotsbriefpapier, damit beide
    // Dokumentarten unabhängig gestaltet und gewartet werden können.
    $useLetterhead=offer_setting_value('report_pdf_use_letterhead','1') === '1';
    $letterheadPath=$useLetterhead ? branding_asset_path('report_letterhead_pdf') : null;
    if($letterheadPath && is_file($letterheadPath)){
        try{
            $mpdf->SetDocTemplate($letterheadPath,true);
        }catch(Throwable $e){
            error_log('Lead PDF letterhead could not be loaded: '.$e->getMessage());
        }
    }
    $css='body{font-family:'.htmlspecialchars($fontFamily).',Arial,sans-serif;color:#111429;font-size:'.$fontSizeBase.'pt}h1{font-size:22pt;margin:0 0 3mm}h2{font-size:14pt;border-bottom:2px solid #82BC21;padding-bottom:2mm;margin-top:8mm}.meta{color:#667085}.grid{width:100%;border-collapse:collapse;table-layout:fixed}.grid td{padding:1.25mm 1.6mm;border-bottom:1px solid #e5e7eb;vertical-align:top;line-height:1.25}.grid .grid-label{width:16%;font-size:8.5pt;font-weight:600;color:#667085;background:#f8fafc}.grid .grid-value{width:34%;font-weight:500}.grid .grid-wide{width:auto}.teams-meeting-link{color:#365314;text-decoration:underline}.attendee-table{width:100%;border-collapse:collapse}.attendee-table th{font-size:8.5pt;text-align:left;color:#667085;padding:1.8mm 2mm;border-bottom:1px solid #d0d5dd}.attendee-table td{padding:2mm;border-bottom:1px solid #e5e7eb;vertical-align:top}.attendee-name{font-weight:600}.attendee-email{font-size:8.5pt;color:#667085}.entry{margin:0 0 5mm;padding:2mm 0 3.5mm 4mm;border-left:3px solid #82BC21;border-bottom:1px solid #e5e7eb;background:transparent}.entry-meta{font-size:8.5pt;color:#667085;margin-bottom:1.5mm}.entry-result-wrap{margin:4.5mm 0 0;padding:0;page-break-before:avoid}.entry-result-table{width:100%;border-collapse:collapse;background:#f6faef;border-top:1px solid #82BC21;border-bottom:1px solid #dfe9d0}.entry-result-table td{padding:2mm 2.4mm;vertical-align:middle}.entry-result-label{width:24mm;font-size:7.8pt;font-weight:700;letter-spacing:.45px;text-transform:uppercase;color:#5f6f46;white-space:nowrap}.entry-result-value{font-size:10.2pt;font-weight:700;color:#244000;line-height:1.25}.entry-followup{font-size:8.5pt;color:#667085;margin:0 0 1.5mm}.entry-content{line-height:1.35}.entry-content p{margin:0 0 1.8mm}.entry-content p:last-child{margin-bottom:0}.entry-content h2,.entry-content h3,.entry-content h4{border:0;padding:0;margin:2.5mm 0 1.2mm;font-size:11pt}.entry-content ol{margin:1.5mm 0 2mm 5mm;padding-left:4mm}.entry-content li{margin:0 0 1mm}.entry-content .w-icon-list{margin:1mm 0 2mm!important}.entry-comments{margin:3mm 0 0;padding:2mm 2.4mm;background:#f8fafc;border-left:2px solid #d0d5dd}.entry-comments-title{font-size:8pt;font-weight:700;text-transform:uppercase;letter-spacing:.35px;color:#667085;margin:0 0 1.5mm}.entry-comment{font-size:8.8pt;line-height:1.32;margin:0 0 1.8mm}.entry-comment:last-child{margin-bottom:0}.entry-comment-meta{font-size:7.8pt;color:#667085;margin-bottom:.6mm}.doc{padding:2mm 0;border-bottom:1px solid #e5e7eb}.footer{font-size:8pt;color:#667085}';
    $mpdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);
    $html='<h1>Leadbericht</h1><div class="meta">'.e($lead['customer_name']).' · '.e($lead['subject']).'</div><h2>Stammdaten</h2><table class="grid">';
    $teamsJoinUrl=trim((string)($lead['teams_join_url']??''));
    $teamsValue=$teamsJoinUrl!=='' ? 'Teams Besprechung' : (!empty($lead['is_teams_meeting']) ? 'Wird automatisch erstellt' : '—');
    $masterRows=[
        [['Unternehmen',$lead['customer_name']],['Ansprechpartner',$lead['contact_name']?:'—']],
        [['Leadart',wenzel_lead_type_label((string)$lead['lead_type_code'])],['Status',wenzel_lead_status_label((string)$lead['status_code'])]],
        [['Verantwortlich',$lead['user_name']?:'—'],['Angebot',$lead['offer_number']?:'—']],
        [['Beginn',$lead['start_at']?date('d.m.Y H:i',strtotime($lead['start_at'])):'—'],['Ende',$lead['end_at']?date('d.m.Y H:i',strtotime($lead['end_at'])):'—']],
        [['Ort',(($lead['lead_type_code']??'')==='appointment' ? (($lead['location']??'') ?: '—') : '—')],['Teams',$teamsValue]],
    ];
    foreach($masterRows as $pair){
        $firstValue=e((string)$pair[0][1]);
        $secondValue=(string)$pair[1][0]==='Teams' && $teamsJoinUrl!==''
            ? '<a class="teams-meeting-link" href="'.e($teamsJoinUrl).'">Teams Besprechung</a>'
            : e((string)$pair[1][1]);
        $html.='<tr><td class="grid-label">'.e($pair[0][0]).'</td><td class="grid-value">'.$firstValue.'</td><td class="grid-label">'.e($pair[1][0]).'</td><td class="grid-value">'.$secondValue.'</td></tr>';
    }
    $followUp=$lead['follow_up_at']?date('d.m.Y H:i',strtotime($lead['follow_up_at'])):'—';
    $html.='<tr><td class="grid-label">Wiedervorlage</td><td class="grid-value grid-wide" colspan="3">'.e($followUp).'</td></tr></table>';
    $organizerName=trim((string)($lead['user_name']??''));
    $organizerEmail=trim((string)($lead['user_email']??''));
    if($attendees || $organizerName!=='' || $organizerEmail!==''){
        $typeLabels=['internal'=>'Interner Benutzer','customer_contact'=>'Kundenkontakt','external'=>'Extern','organizer'=>'Einladender'];
        $responseLabels=['accepted'=>'Zugesagt','declined'=>'Abgesagt','tentativelyAccepted'=>'Vorläufig','tentative'=>'Vorläufig','none'=>'Offen','notResponded'=>'Offen','organizer'=>'Organisator'];
        $html.='<h2>Teilnehmer</h2><table class="attendee-table"><thead><tr><th>Name / E-Mail</th><th>Typ</th><th>Status</th></tr></thead><tbody>';
        if($organizerName!=='' || $organizerEmail!==''){
            $organizerDisplay=$organizerName!==''?'<div class="attendee-name">'.e($organizerName).'</div>':'';
            if($organizerEmail!==''){$organizerDisplay.='<div class="attendee-email">'.e($organizerEmail).'</div>';}
            if($organizerDisplay===''){$organizerDisplay='—';}
            $html.='<tr><td>'.$organizerDisplay.'</td><td>Einladender</td><td>Organisator</td></tr>';
        }
        foreach($attendees as $attendee){
            $attendeeEmail=trim((string)($attendee['email']??''));
            if($organizerEmail!=='' && $attendeeEmail!=='' && strcasecmp($organizerEmail,$attendeeEmail)===0){continue;}
            $name=trim((string)($attendee['display_name']??''));
            $email=trim((string)($attendee['email']??''));
            $type=(string)($attendee['attendee_type']??'external');
            $status=(string)($attendee['response_status']??'');
            $display=$name!==''?'<div class="attendee-name">'.e($name).'</div>':'';
            if($email!==''){$display.='<div class="attendee-email">'.e($email).'</div>';}
            if($display===''){$display='—';}
            $html.='<tr><td>'.$display.'</td><td>'.e($typeLabels[$type]??ucfirst(str_replace('_',' ',$type))).'</td><td>'.e($status!==''?($responseLabels[$status]??ucfirst($status)):'Offen').'</td></tr>';
        }
        $html.='</tbody></table>';
    }
    $description=trim(wenzel_lead_content_text($lead['description']??''));
    if($description!==''){$html.='<h2>Lead-Inhalte</h2><p><strong>Inhalt</strong><br>'.nl2br(e($description)).'</p>';}
    if($entries){$html.='<pagebreak /><h2 style="page-break-after:avoid">Bearbeitungsverlauf</h2>';foreach($entries as $entry){$entryHtml=editorjs_html((string)($entry['entry_text']??''), ['unordered_list_icon_src' => (\App\Services\OfferPdfSettingsService::listIconSource() ?: ''), 'unordered_list_icon_size_mm' => \App\Services\OfferPdfSettingsService::listIconSizeMm()]);if($entryHtml===''){$entryHtml='<span class="meta">Kein Inhalt</span>';}$commentsHtml='';foreach(($entryComments[(int)$entry['id']]??[]) as $commentRow){$commentsHtml.='<div class="entry-comment"><div class="entry-comment-meta">'.e($commentRow['user_name']?:'System').' · '.e(date('d.m.Y H:i',strtotime((string)$commentRow['created_at']))).'</div><div>'.nl2br(e((string)$commentRow['comment_text'])).'</div></div>';}$html.='<div class="entry"><div class="entry-meta">'.e($entry['user_name']?:'System').' · '.e(date('d.m.Y H:i',strtotime($entry['created_at']))).'</div>'.(!empty($entry['follow_up_at'])?'<div class="entry-followup">Wiedervorlage: '.e(date('d.m.Y H:i',strtotime((string)$entry['follow_up_at']))).'</div>':'').'<div class="entry-content">'.$entryHtml.'</div>'.(!empty($entry['result_code'])?'<div class="entry-result-wrap"><table class="entry-result-table"><tr><td class="entry-result-label">Ergebnis</td><td class="entry-result-value">'.e(wenzel_lead_entry_result_label((string)$entry['result_code'])).'</td></tr></table></div>':'').($commentsHtml!==''?'<div class="entry-comments"><div class="entry-comments-title">Kommentare</div>'.$commentsHtml.'</div>':'').'</div>';}}else{$html.='<h2>Bearbeitungsverlauf</h2><p class="meta">Keine Verlaufseinträge vorhanden.</p>';}
    $html.='<h2>Dokumente</h2>';if(!$documents){$html.='<p class="meta">Keine Dokumente vorhanden.</p>';}else{foreach($documents as $doc){$html.='<div class="doc"><strong>'.e($doc['original_name']).'</strong><br><span class="meta">'.e(number_format(((int)$doc['file_size'])/1024,1,',','.')).' KB · '.e(date('d.m.Y H:i',strtotime($doc['created_at']))).'</span></div>';}}
    $html.='<p class="footer">Bericht erstellt am '.e(date('d.m.Y H:i')).' · Wenzel WeConnect / WeLead</p>';
    $mpdf->WriteHTML($html,\Mpdf\HTMLParserMode::HTML_BODY);
    $filename='leadbericht-'.preg_replace('/[^A-Za-z0-9_-]+/','-',(string)$lead['customer_name'].'-'.$lead['subject']).'.pdf';
    return [$filename,$mpdf->Output('',\Mpdf\Output\Destination::STRING_RETURN),$lead];
}

function wenzel_lead_document_absolute_path(array $document): string
{
    $root = realpath(wenzel_lead_storage_root());
    $storagePath = ltrim(str_replace('\\', '/', (string)($document['storage_path'] ?? '')), '/');
    $full = $root !== false ? realpath($root.'/'.$storagePath) : false;
    if ($root === false || $full === false || !is_file($full) || !str_starts_with($full, $root.DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('Gespeichertes Lead-Dokument nicht gefunden: '.(string)($document['original_name'] ?? 'unbekannt'));
    }
    return $full;
}

function wenzel_pdf_append_file_pages(\Mpdf\Mpdf $target, string $sourcePath): int
{
    $pageCount = $target->setSourceFile($sourcePath);
    for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
        $template = $target->importPage($pageNumber);
        $size = $target->getTemplateSize($template);
        $width = (float)($size['width'] ?? 210);
        $height = (float)($size['height'] ?? 297);
        $target->AddPageByArray([
            'orientation' => $width > $height ? 'L' : 'P',
            'sheet-size' => [$width, $height],
            'margin-left' => 0,
            'margin-right' => 0,
            'margin-top' => 0,
            'margin-bottom' => 0,
            'margin-header' => 0,
            'margin-footer' => 0,
        ]);
        $target->useTemplate($template, 0, 0, $width, $height, true);
    }
    return $pageCount;
}

/**
 * Erstellt eine einzelne PDF mit Leadbericht und allen gespeicherten Dokumenten.
 * PDF-Dokumente werden als Seiten angefügt; sämtliche Originaldateien werden
 * zusätzlich als eingebettete Dateien in die Ergebnis-PDF aufgenommen.
 */
function wenzel_lead_pdf_with_documents_binary(\PDO $pdo, int $leadId): array
{
    if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar.'); }
    [$reportFilename, $reportBinary, $lead] = wenzel_lead_pdf_binary($pdo, $leadId);
    $documents = wenzel_lead_documents($pdo, $leadId);
    $reportPath = tempnam(sys_get_temp_dir(), 'wenzel-lead-report-');
    if ($reportPath === false || file_put_contents($reportPath, $reportBinary) === false) {
        throw new RuntimeException('Temporäre Lead-PDF konnte nicht erstellt werden.');
    }

    try {
        $merged = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
        ]);
        $merged->SetTitle('Leadbericht mit Dokumenten');
        $merged->SetAuthor('Wenzel WeConnect / WeLead');
        wenzel_pdf_append_file_pages($merged, $reportPath);

        $associatedFiles = [];
        $usedNames = [];
        $appendedPdfCount = 0;
        foreach ($documents as $document) {
            $fullPath = wenzel_lead_document_absolute_path($document);
            $originalName = trim(basename((string)($document['original_name'] ?? ''))) ?: basename($fullPath);
            $attachmentName = $originalName;
            $nameKey = mb_strtolower($attachmentName, 'UTF-8');
            if (isset($usedNames[$nameKey])) {
                $attachmentName = (int)($document['id'] ?? 0).'-'.$attachmentName;
                $nameKey = mb_strtolower($attachmentName, 'UTF-8');
            }
            $usedNames[$nameKey] = true;
            $mime = trim((string)($document['mime_type'] ?? '')) ?: 'application/octet-stream';
            $associatedFiles[] = [
                'path' => $fullPath,
                'name' => $attachmentName,
                'mime' => $mime,
                'description' => 'Gespeichertes Dokument zum Lead #'.$leadId,
                'AFRelationship' => 'Data',
            ];
            if ($mime === 'application/pdf' || strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) === 'pdf') {
                try {
                    wenzel_pdf_append_file_pages($merged, $fullPath);
                    $appendedPdfCount++;
                } catch (Throwable $pdfError) {
                    throw new RuntimeException('PDF-Dokument konnte nicht angefügt werden: '.$originalName.'. '.$pdfError->getMessage(), 0, $pdfError);
                }
            }
        }
        if ($associatedFiles) {
            $merged->SetAssociatedFiles($associatedFiles);
        }
        $binary = $merged->Output('', \Mpdf\Output\Destination::STRING_RETURN);
        if ($binary === '' || !str_starts_with($binary, '%PDF-')) {
            throw new RuntimeException('Die zusammengeführte Lead-PDF ist ungültig.');
        }
        $base = preg_replace('/\.pdf$/i', '', $reportFilename) ?: 'leadbericht';
        try {
            Audit::log('lead.pdf_with_documents.created', current_user_id(), 'lead', (string)$leadId, [
                'document_count' => count($documents),
                'appended_pdf_count' => $appendedPdfCount,
                'embedded_file_count' => count($associatedFiles),
            ]);
        } catch (Throwable $auditError) {
            error_log('Lead PDF with documents audit failed: '.$auditError->getMessage());
        }
        return [$base.'-mit-dokumenten.pdf', $binary, $lead];
    } finally {
        @unlink($reportPath);
    }
}

function wenzel_mail_extract_inline_data_images(string $html): array
{
    if ($html === '' || stripos($html, 'data:image/') === false) { return [$html, []]; }
    $inline = [];
    $totalBytes = 0;
    $result = preg_replace_callback('~(<img\b[^>]*?\bsrc\s*=\s*["\'])data:image/(png|jpe?g|gif|webp);base64,([^"\']+)(["\'])~iu', static function (array $match) use (&$inline, &$totalBytes): string {
        $encoded = preg_replace('/\s+/', '', html_entity_decode((string)$match[3], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        $binary = base64_decode($encoded, true);
        if ($binary === false || $binary === '') { throw new RuntimeException('Ein Bild im Mailinhalt enthält ungültige Bilddaten.'); }
        $bytes = strlen($binary);
        if ($bytes > 3 * 1024 * 1024) { throw new RuntimeException('Bilder im Mailinhalt dürfen jeweils maximal 3 MB groß sein.'); }
        $hash = hash('sha256', $binary);
        $mimePart = strtolower((string)$match[2]);
        $mime = in_array($mimePart, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/'.$mimePart;
        $extension = $mime === 'image/jpeg' ? 'jpg' : $mimePart;
        if (!isset($inline[$hash])) {
            if (count($inline) >= 10 || $totalBytes + $bytes > 15 * 1024 * 1024) { throw new RuntimeException('Die Bilder im Mailinhalt überschreiten die zulässige Gesamtgröße.'); }
            $totalBytes += $bytes;
            $contentId = 'wemail-inline-'.substr($hash, 0, 24).'@wenzel-logistics.com';
            $inline[$hash] = ['name'=>'Inline-Bild-'.(count($inline) + 1).'.'.$extension, 'mime'=>$mime, 'content'=>$binary, 'inline'=>true, 'content_id'=>$contentId];
        }
        return (string)$match[1].'cid:'.$inline[$hash]['content_id'].(string)$match[4];
    }, $html);
    return [$result ?? $html, array_values($inline)];
}

function wenzel_mail_build_multi_mime(string $to,string $subject,string $body,string $fromEmail,string $fromName,string $replyTo,array $attachments,string $cc='',string $bcc='',bool $includeHeaders=true,bool $html=true): array
{
    $sanitizeHeader = [\App\Services\MailHeaderSanitizer::class, 'sanitize'];
    $to=$sanitizeHeader($to);$subject=$sanitizeHeader($subject);$fromEmail=$sanitizeHeader($fromEmail);$fromName=$sanitizeHeader($fromName);$replyTo=$sanitizeHeader($replyTo);$cc=$sanitizeHeader($cc);$bcc=$sanitizeHeader($bcc);
    $boundary='=_wenzel_multi_'.bin2hex(random_bytes(12)); $relatedBoundary='=_wenzel_related_'.bin2hex(random_bytes(12)); $headers=['MIME-Version: 1.0','From: '.mb_encode_mimeheader($fromName?:$fromEmail,'UTF-8').' <'.$fromEmail.'>','To: '.$to];
    if($replyTo!=='')$headers[]='Reply-To: '.$replyTo;if($cc!=='')$headers[]='Cc: '.$cc;if($bcc!==''&&$includeHeaders)$headers[]='Bcc: '.$bcc;$headers[]='Subject: '.mb_encode_mimeheader($subject,'UTF-8');$headers[]='Date: '.date('r');$headers[]='Content-Type: multipart/mixed; boundary="'.$boundary.'"';
    $message=implode("\r\n",array_values(array_filter($headers,static fn($h)=>$includeHeaders||!str_starts_with($h,'Bcc: '))))."\r\n\r\n";
    $inlineAttachments=array_values(array_filter($attachments,static fn($a): bool=>!empty($a['inline'])&&!empty($a['content_id'])));
    $fileAttachments=array_values(array_filter($attachments,static fn($a): bool=>empty($a['inline'])||empty($a['content_id'])));
    if($inlineAttachments){
        $message.='--'.$boundary."\r\nContent-Type: multipart/related; boundary=\"".$relatedBoundary."\"\r\n\r\n";
        $message.='--'.$relatedBoundary."\r\nContent-Type: ".($html?'text/html':'text/plain')."; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n";
        foreach($inlineAttachments as $a){$name=str_replace(['"',"\r","\n"],'_',basename((string)$a['name']));$mime=(string)($a['mime']?:'application/octet-stream');$cid=str_replace(['<','>',"\r","\n"],'',(string)$a['content_id']);$message.='--'.$relatedBoundary."\r\nContent-Type: ".$mime.'; name="'.$name."\"\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <".$cid.">\r\nContent-Disposition: inline; filename=\"".$name."\"\r\n\r\n".chunk_split(base64_encode((string)$a['content']))."\r\n";}
        $message.='--'.$relatedBoundary."--\r\n";
    }else{
        $message.='--'.$boundary."\r\nContent-Type: ".($html?'text/html':'text/plain')."; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n";
    }
    foreach($fileAttachments as $a){$name=str_replace(['"',"\r","\n"],'_',basename((string)$a['name']));$mime=(string)($a['mime']?:'application/octet-stream');$message.='--'.$boundary."\r\nContent-Type: ".$mime.'; name="'.$name."\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"".$name."\"\r\n\r\n".chunk_split(base64_encode((string)$a['content']))."\r\n";}
    $message.='--'.$boundary."--\r\n";return[$headers,$message];
}

function wenzel_send_mail_with_attachments(string $to,string $subject,string $body,string $fromEmail,string $fromName,string $replyTo,array $attachments,string $cc='',string $bcc='',bool $html=true,?array $m365Sender=null): bool
{
    $sanitizeHeader = [\App\Services\MailHeaderSanitizer::class, 'sanitize'];
    $to=$sanitizeHeader($to);$subject=$sanitizeHeader($subject);$fromEmail=$sanitizeHeader($fromEmail);$fromName=$sanitizeHeader($fromName);$replyTo=$sanitizeHeader($replyTo);$cc=$sanitizeHeader($cc);$bcc=$sanitizeHeader($bcc);
    [$body, $html] = wenzel_prepare_system_mail_body($subject, $body, $html);
    if ($html) { [$body, $inlineAttachments] = wenzel_mail_extract_inline_data_images($body); $attachments = array_merge($attachments, $inlineAttachments); }
    $transport=offer_setting_value('offer_mail_transport','php_mail');
    if($m365Sender!==null||$transport==='microsoft_graph_system'||$transport==='microsoft_graph_delegated'){
        $message=['subject'=>$subject,'body'=>['contentType'=>$html?'HTML':'Text','content'=>$body],'toRecipients'=>wenzel_graph_recipients($to),'ccRecipients'=>wenzel_graph_recipients($cc),'bccRecipients'=>wenzel_graph_recipients($bcc),'attachments'=>[]];
        foreach($attachments as $a){$graphAttachment=['@odata.type'=>'#microsoft.graph.fileAttachment','name'=>(string)$a['name'],'contentType'=>(string)($a['mime']?:'application/octet-stream'),'contentBytes'=>base64_encode((string)$a['content'])];if(!empty($a['inline'])&&!empty($a['content_id'])){$graphAttachment['isInline']=true;$graphAttachment['contentId']=(string)$a['content_id'];}$message['attachments'][]=$graphAttachment;}
        wenzel_graph_apply_sender($message, $fromEmail, $fromName, $replyTo);
        if($m365Sender!==null)return wenzel_m365_graph_send_message($message,$m365Sender);
        wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/sendMail',wenzel_m365_access_token(),['message'=>$message,'saveToSentItems'=>true]);return true;
    }
    if($transport==='smtp'){
        $host=trim((string)offer_setting_value('offer_mail_smtp_host',''));$port=(int)offer_setting_value('offer_mail_smtp_port','587');$enc=trim((string)offer_setting_value('offer_mail_smtp_encryption','tls'));$user=trim((string)offer_setting_value('offer_mail_smtp_username',''));$pass=(string)offer_setting_value('offer_mail_smtp_password','');$timeout=max(5,(int)offer_setting_value('offer_mail_smtp_timeout','20'));$helo=trim((string)offer_setting_value('offer_mail_smtp_helo','wenzel.auxilium.at'))?:'localhost';
        if($host==='')throw new RuntimeException('SMTP-Host ist nicht gesetzt.');$remote=($enc==='ssl'?'ssl://':'tcp://').$host.':'.$port;$errno=0;$errstr='';$socket=@stream_socket_client($remote,$errno,$errstr,$timeout,STREAM_CLIENT_CONNECT);if(!$socket)throw new RuntimeException('SMTP-Verbindung fehlgeschlagen: '.$errstr);stream_set_timeout($socket,$timeout);
        try{$g=wenzel_smtp_read($socket);if(substr($g,0,3)!=='220')throw new RuntimeException('SMTP-Gruß ungültig.');wenzel_smtp_command($socket,'EHLO '.$helo,['250']);if($enc==='tls'){wenzel_smtp_command($socket,'STARTTLS',['220']);if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new RuntimeException('STARTTLS fehlgeschlagen.');wenzel_smtp_command($socket,'EHLO '.$helo,['250']);}if($user!==''||$pass!==''){wenzel_smtp_command($socket,'AUTH LOGIN',['334']);wenzel_smtp_command($socket,base64_encode($user),['334']);wenzel_smtp_command($socket,base64_encode($pass),['235']);}[,$msg]=wenzel_mail_build_multi_mime($to,$subject,$body,$fromEmail,$fromName,$replyTo,$attachments,$cc,$bcc,false,$html);$rec=array_values(array_unique(array_merge(wenzel_mail_address_list($to),wenzel_mail_address_list($cc),wenzel_mail_address_list($bcc))));wenzel_smtp_command($socket,'MAIL FROM:<'.$fromEmail.'>',['250']);foreach($rec as $r)wenzel_smtp_command($socket,'RCPT TO:<'.$r.'>',['250','251']);wenzel_smtp_command($socket,'DATA',['354']);$msg=str_replace("\n.","\n..",str_replace("\r\n","\n",$msg));fwrite($socket,str_replace("\n","\r\n",$msg)."\r\n.\r\n");$resp=wenzel_smtp_read($socket);if(substr($resp,0,3)!=='250')throw new RuntimeException('SMTP DATA nicht angenommen: '.trim($resp));@wenzel_smtp_command($socket,'QUIT',['221','250']);fclose($socket);return true;}catch(Throwable $e){@fwrite($socket,"QUIT\r\n");@fclose($socket);throw $e;}
    }
    [$headers,$message]=wenzel_mail_build_multi_mime($to,$subject,$body,$fromEmail,$fromName,$replyTo,$attachments,$cc,$bcc,true,$html);$headers=array_values(array_filter($headers,static fn($h)=>!str_starts_with($h,'Subject: ')&&!str_starts_with($h,'To: ')));return mail($to,mb_encode_mimeheader($subject,'UTF-8'),preg_replace('/^.*?\r\n\r\n/s','',$message,1),implode("\r\n",$headers));
}
function wenzel_lead_create_mail_for_offer(\PDO $pdo, array $offer, array $user, string $to, string $subject, string $mailMode): void
{
    if ($mailMode === 'internal') { return; }
    wenzel_leads_schema_ensure($pdo);
    $offerId=(int)($offer['id'] ?? 0); $customerId=(int)($offer['customer_id'] ?? 0); $userId=(int)($user['id'] ?? current_user_id());
    if ($offerId < 1 || $customerId < 1 || $userId < 1) { return; }
    $sourceRef='offer-mail:'.$offerId.':'.bin2hex(random_bytes(16));
    $description='Angebot '.trim((string)($offer['offer_number'] ?? '')).' wurde per '.($mailMode === 'link' ? 'Kundenportal-Link' : 'PDF-Mail').' versendet.';
    $meta=json_encode(['to'=>$to,'mail_mode'=>$mailMode,'offer_number'=>$offer['offer_number'] ?? null], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $st=$pdo->prepare("INSERT IGNORE INTO leads (customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,is_teams_meeting,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id,:contact_id,:offer_id,:responsible_user_id,:created_by,:updated_by,'mail','completed',:subject,NULL,0,:description,'Erfolgreich versendet',NOW(),NOW(),NULL,NOW(),'offer_mail',:source_reference,:metadata,NOW(),NOW())");
    $st->execute([':customer_id'=>$customerId,':contact_id'=>($offer['customer_contact_id'] ?? null) ?: null,':offer_id'=>$offerId,':responsible_user_id'=>$userId,':created_by'=>$userId,':updated_by'=>$userId,':subject'=>$subject !== '' ? $subject : ('Angebot '.($offer['offer_number'] ?? '').' versendet'),':description'=>$description,':source_reference'=>$sourceRef,':metadata'=>$meta]);
    // v1035: Angebotsversände sofort als geschütztes Systemereignis
    // in den persönlichen Kalender „Wenzel WeLead“ übertragen.
    try {
        $leadLookup=$pdo->prepare('SELECT id FROM leads WHERE source_reference=:source_reference LIMIT 1');
        $leadLookup->execute([':source_reference'=>$sourceRef]);
        $createdLeadId=(int)($leadLookup->fetchColumn() ?: 0);
        if($createdLeadId>0){ wenzel_lead_calendar_sync($pdo,$createdLeadId,false); }
    } catch (Throwable $ignored) {
        // Der Mailversand selbst darf durch einen temporären Kalenderfehler
        // nicht als fehlgeschlagen gelten. Der Cronlauf übernimmt den Nachlauf.
    }
}


/**
 * v1228: Angebotskommentar als Lead erzeugen.
 * Ein Kommentar ist kein paralleles Notizsystem, sondern wird als Lead mit Angebot- und Kundenbezug geführt.
 */
function wenzel_offer_comment_create_lead(\PDO $pdo, int $offerId, string $commentText, int $userId = 0): int
{
    wenzel_leads_schema_ensure($pdo);
    try { wenzel_lead_calendar_schema_ensure($pdo); } catch (Throwable $ignored) {}

    $offerId = max(0, $offerId);
    $commentText = wenzel_offer_comment_plain_text($commentText);
    $commentText = preg_replace('/[\t ]+\R/u', "\n", $commentText) ?? $commentText;
    $commentText = preg_replace('/\R{3,}/u', "\n\n", $commentText) ?? $commentText;
    if ($offerId < 1) { throw new InvalidArgumentException('Angebot fehlt.'); }
    if ($commentText === '') { throw new InvalidArgumentException('Kommentar fehlt.'); }

    $offerStmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.main_customer_number FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
    $offerStmt->execute([':id' => $offerId]);
    $offer = $offerStmt->fetch();
    if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }

    $customerId = (int)($offer['customer_id'] ?? 0);
    if ($customerId < 1) { throw new RuntimeException('Angebot ist keinem Kunden zugeordnet.'); }

    $userId = $userId > 0 ? $userId : (int)(current_user_id() ?: 0);
    if ($userId < 1) { $userId = (int)($offer['updated_by'] ?? 0); }
    if ($userId < 1) { $userId = (int)($offer['created_by'] ?? 0); }
    if ($userId < 1 && db_table_exists($pdo, 'users')) {
        try { $userId = (int)($pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0); } catch (Throwable $ignored) {}
    }
    if ($userId < 1) { throw new RuntimeException('Kein verantwortlicher Benutzer für den Lead ermittelbar.'); }

    $offerNumber = trim((string)($offer['offer_number'] ?? ''));
    $offerTitle = trim((string)($offer['title'] ?? ''));
    $offerLink = wenzel_absolute_admin_url('/admin/offers/show?id='.$offerId);
    $subjectBase = 'Kommentar zu Angebot '.($offerNumber !== '' ? $offerNumber : '#'.$offerId);
    $subject = $offerTitle !== '' ? $subjectBase.' · '.mb_substr($offerTitle, 0, 120) : $subjectBase;
    $sourceRef = 'offer-comment:'.$offerId.':'.bin2hex(random_bytes(16));
    $meta = json_encode([
        'origin' => 'offer_detail_comment',
        'offer_id' => $offerId,
        'offer_link' => $offerLink,
        'offer_number' => $offerNumber !== '' ? $offerNumber : null,
        'customer_id' => $customerId,
        'customer_name' => $offer['customer_name'] ?? null,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $pdo->beginTransaction();
    try {
        $leadInsert = $pdo->prepare('INSERT INTO leads (customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id,:customer_contact_id,:offer_id,:responsible_user_id,:created_by,:updated_by,"comment","open",:subject,NULL,:description,NULL,NULL,NULL,NULL,NULL,"offer_comment",:source_reference,:metadata_json,NOW(),NOW())');
        $leadInsert->execute([
            ':customer_id' => $customerId,
            ':customer_contact_id' => ((int)($offer['customer_contact_id'] ?? 0) > 0) ? (int)$offer['customer_contact_id'] : null,
            ':offer_id' => $offerId,
            ':responsible_user_id' => $userId,
            ':created_by' => $userId,
            ':updated_by' => $userId,
            ':subject' => $subject,
            ':description' => $commentText,
            ':source_reference' => $sourceRef,
            ':metadata_json' => $meta,
        ]);
        $leadLookup = $pdo->prepare('SELECT id, offer_id, metadata_json FROM leads WHERE source=:source AND source_reference=:source_reference LIMIT 1');
        $leadLookup->execute([':source' => 'offer_comment', ':source_reference' => $sourceRef]);
        $createdLead = $leadLookup->fetch(PDO::FETCH_ASSOC) ?: [];
        $leadId = (int)($createdLead['id'] ?? 0);
        if ($leadId < 1) { throw new RuntimeException('Lead konnte nicht ermittelt werden.'); }
        $createdMeta = json_decode((string)($createdLead['metadata_json'] ?? ''), true);
        if ((int)($createdLead['offer_id'] ?? 0) !== $offerId
            || !is_array($createdMeta)
            || (string)($createdMeta['offer_link'] ?? '') !== $offerLink) {
            throw new RuntimeException('Der Link zum Angebot konnte im Lead nicht verifiziert werden.');
        }

        $entryInsert = $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,NULL,NULL,NOW(),NOW())');
        $entryInsert->execute([
            ':lead_id' => $leadId,
            ':user_id' => $userId,
            ':entry_text' => $commentText,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }

    Audit::log('offer.comment.lead_created', $userId, 'offer', (string)$offerId, ['lead_id' => $leadId, 'offer_link' => $offerLink, 'comment_length' => mb_strlen($commentText)]);
    return $leadId;
}

/**
 * v1266: Reine Angebotsnotizen für den Bereich "Kommentare / Leads zum Angebot".
 * Diese Notizen bleiben ausschließlich am Angebot und erzeugen keinen Lead.
 */
function wenzel_offer_notes_schema_ensure(\PDO $pdo): void
{
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS offer_notes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            offer_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            note_text LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_offer_notes_offer (offer_id),
            INDEX idx_offer_notes_user (user_id),
            INDEX idx_offer_notes_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        error_log('Offer notes schema ensure failed: '.$e->getMessage());
    }
}

function wenzel_offer_note_create(\PDO $pdo, int $offerId, string $noteText, int $userId = 0): int
{
    wenzel_offer_notes_schema_ensure($pdo);
    $offerId = max(0, $offerId);
    $noteText = wenzel_offer_comment_plain_text($noteText);
    $noteText = preg_replace('/[\t ]+\R/u', "\n", $noteText) ?? $noteText;
    $noteText = preg_replace('/\R{3,}/u', "\n\n", $noteText) ?? $noteText;
    if ($offerId < 1) { throw new InvalidArgumentException('Angebot fehlt.'); }
    if ($noteText === '') { throw new InvalidArgumentException('Notiz fehlt.'); }

    $offerStmt = $pdo->prepare('SELECT id FROM offers WHERE id=:id LIMIT 1');
    $offerStmt->execute([':id' => $offerId]);
    if (!$offerStmt->fetchColumn()) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }

    $userId = $userId > 0 ? $userId : (int)(current_user_id() ?: 0);
    $insert = $pdo->prepare('INSERT INTO offer_notes (offer_id,user_id,note_text,created_at,updated_at) VALUES (:offer_id,:user_id,:note_text,NOW(),NOW())');
    $insert->execute([
        ':offer_id' => $offerId,
        ':user_id' => $userId > 0 ? $userId : null,
        ':note_text' => $noteText,
    ]);
    $noteId = (int)$pdo->lastInsertId();
    Audit::log('offer.note.created', $userId, 'offer', (string)$offerId, ['note_id' => $noteId, 'note_length' => mb_strlen($noteText)]);
    return $noteId;
}

function wenzel_offer_notes(\PDO $pdo, int $offerId, int $limit = 12): array
{
    wenzel_offer_notes_schema_ensure($pdo);
    $limit = max(1, min(50, $limit));
    try {
        $stmt = $pdo->prepare('SELECT n.*, u.name AS user_name FROM offer_notes n LEFT JOIN users u ON u.id=n.user_id WHERE n.offer_id=:offer_id ORDER BY n.created_at DESC, n.id DESC LIMIT '.$limit);
        $stmt->execute([':offer_id' => $offerId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('Offer notes could not be loaded: '.$e->getMessage());
        return [];
    }
}

/**
 * v1267: Angebotskommentare/-notizen dürfen niemals als Editor.js-Roh-JSON
 * sichtbar werden. Alte gespeicherte JSON-Werte werden für Anzeige und neue
 * Speicherung in lesbaren Text/HTML normalisiert.
 */
function wenzel_offer_comment_plain_text(?string $value): string
{
    $value = trim((string)$value);
    if ($value === '') { return ''; }
    if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
        if (function_exists('editorjs_plain_text')) { return trim((string)editorjs_plain_text($value)); }
        if (function_exists('wenzel_editorjs_to_plain_text')) { return trim((string)wenzel_editorjs_to_plain_text($value)); }
    }
    $decoded = json_decode($value, true);
    if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
        $parts = [];
        foreach ($decoded['blocks'] as $block) {
            if (!is_array($block)) { continue; }
            $data = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
            $text = trim((string)($data['text'] ?? ''));
            if ($text !== '') { $parts[] = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
            if (isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    $itemText = is_array($item) ? (string)($item['content'] ?? '') : (string)$item;
                    $itemText = trim(html_entity_decode(strip_tags($itemText), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    if ($itemText !== '') { $parts[] = '• '.$itemText; }
                }
            }
        }
        return trim(implode("
", $parts));
    }
    return trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "
", $value)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

function wenzel_offer_comment_html(?string $value, string $emptyHtml = '<span class="w-muted">Kein Text gespeichert.</span>'): string
{
    $value = trim((string)$value);
    if ($value === '') { return $emptyHtml; }
    if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
        if (function_exists('editorjs_has_visible_content') && !editorjs_has_visible_content($value)) { return $emptyHtml; }
        $html = function_exists('editorjs_html') ? trim((string)editorjs_html($value)) : '';
        if ($html !== '') { return '<div class="w-editor-content">'.$html.'</div>'; }
    }
    $plain = wenzel_offer_comment_plain_text($value);
    return $plain !== '' ? '<div class="w-editor-content">'.nl2br(e($plain)).'</div>' : $emptyHtml;
}


function wenzel_offer_delete_related_table(PDO $pdo, string $table, int $offerId): int
{
    if ($offerId <= 0 || !db_table_exists($pdo, $table)) { return 0; }
    $cols = db_table_columns($pdo, $table);
    if (!isset($cols['offer_id'])) { return 0; }
    $safeTable = str_replace('`', '``', $table);
    $stmt = $pdo->prepare('DELETE FROM `' . $safeTable . '` WHERE offer_id=:offer_id');
    $stmt->execute([':offer_id' => $offerId]);
    return (int)$stmt->rowCount();
}

function wenzel_offer_delete_collect_document_files(PDO $pdo, int $offerId): array
{
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_documents')) { return []; }
    $cols = db_table_columns($pdo, 'offer_documents');
    if (!isset($cols['offer_id'], $cols['file_path'])) { return []; }
    try {
        $stmt = $pdo->prepare('SELECT id, file_name, file_path FROM offer_documents WHERE offer_id=:offer_id');
        $stmt->execute([':offer_id' => $offerId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable) {
        return [];
    }
}

function wenzel_offer_delete_unlink_files(array $files): int
{
    $deleted = 0;
    $root = realpath(__DIR__ . '/..');
    if (!$root) { return 0; }
    foreach ($files as $fileRow) {
        $rawPath = trim((string)($fileRow['file_path'] ?? ''));
        if ($rawPath === '') { continue; }
        $candidate = $rawPath;
        if ($candidate[0] !== '/') { $candidate = __DIR__ . '/../' . ltrim($candidate, '/'); }
        $real = realpath($candidate);
        if (!$real || !is_file($real)) { continue; }
        if (strpos($real, $root . DIRECTORY_SEPARATOR) !== 0) { continue; }
        try {
            if (@unlink($real)) { $deleted++; }
        } catch (Throwable) {}
    }
    return $deleted;
}

function wenzel_offer_delete(PDO $pdo, int $offerId, int $deletedBy = 0): array
{
    if ($offerId <= 0) { throw new RuntimeException('Keine gültige Angebots-ID übergeben.'); }
    if (!db_table_exists($pdo, 'offers')) { throw new RuntimeException('Angebotstabelle ist nicht vorhanden.'); }

    $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
    $stmt->execute([':id' => $offerId]);
    $offer = $stmt->fetch();
    if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }

    $documentFiles = wenzel_offer_delete_collect_document_files($pdo, $offerId);
    $stats = [
        'offer_id' => $offerId,
        'offer_number' => (string)($offer['offer_number'] ?? ''),
        'documents' => count($documentFiles),
        'files_deleted' => 0,
        'tables' => [],
    ];

    $pdo->beginTransaction();
    try {
        if (db_table_exists($pdo, 'leads')) {
            $leadCols = db_table_columns($pdo, 'leads');
            if (isset($leadCols['offer_id'])) {
                $st = $pdo->prepare('UPDATE leads SET offer_id=NULL WHERE offer_id=:offer_id');
                $st->execute([':offer_id' => $offerId]);
                $stats['tables']['leads_unlinked'] = (int)$st->rowCount();
            }
        }

        if (db_table_exists($pdo, 'spot_price_requests')) {
            $spotCols = db_table_columns($pdo, 'spot_price_requests');
            if (isset($spotCols['offer_id'])) {
                try {
                    $set = ['offer_id=NULL'];
                    if (isset($spotCols['block_instance_id'])) { $set[] = 'block_instance_id=NULL'; }
                    $st = $pdo->prepare('UPDATE spot_price_requests SET ' . implode(', ', $set) . ' WHERE offer_id=:offer_id');
                    $st->execute([':offer_id' => $offerId]);
                    $stats['tables']['spot_price_requests_unlinked'] = (int)$st->rowCount();
                } catch (Throwable $e) {
                    $stats['tables']['spot_price_requests_unlink_error'] = $e->getMessage();
                }
            }
        }

        foreach ([
            'offer_notes',
            'offer_approval_log',
            'offer_public_pdf_access_log',
            'offer_customer_actions',
            'offer_mail_log',
            'offer_freight_tariff_lines',
            'offer_customer_contacts',
            'offer_contact_assignments',
            'offer_locations',
            'offer_block_instances',
            'offer_items',
            'offer_sections',
            'offer_documents',
        ] as $table) {
            $deleted = wenzel_offer_delete_related_table($pdo, $table, $offerId);
            if ($deleted > 0) { $stats['tables'][$table] = $deleted; }
        }

        $delete = $pdo->prepare('DELETE FROM offers WHERE id=:id LIMIT 1');
        $delete->execute([':id' => $offerId]);
        if ((int)$delete->rowCount() !== 1) { throw new RuntimeException('Angebot konnte nicht gelöscht werden.'); }

        try {
            Audit::log('offer.deleted', $deletedBy ?: null, 'offer', (string)$offerId, [
                'offer_number' => (string)($offer['offer_number'] ?? ''),
                'customer_id' => (int)($offer['customer_id'] ?? 0),
                'stats' => $stats,
            ]);
        } catch (Throwable $e) {}

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }

    $stats['files_deleted'] = wenzel_offer_delete_unlink_files($documentFiles);
    return $stats;
}


/**
 * v1278: Angebote werden nicht physisch gelöscht, sondern in einen Papierkorb verschoben.
 * Dadurch bleiben Bausteine, PDFs, Mails, Leads, Auditdaten und Spot-Referenzen erhalten.
 */
function wenzel_offer_visibility_schema_ensure(PDO $pdo): void
{
    if (!db_table_exists($pdo, 'offers')) { return; }
    $columns = [
        'hidden_at' => "ALTER TABLE offers ADD COLUMN hidden_at DATETIME NULL AFTER updated_at",
        'hidden_by' => "ALTER TABLE offers ADD COLUMN hidden_by INT UNSIGNED NULL AFTER hidden_at",
        'hidden_reason' => "ALTER TABLE offers ADD COLUMN hidden_reason VARCHAR(255) NULL AFTER hidden_by",
        'restored_at' => "ALTER TABLE offers ADD COLUMN restored_at DATETIME NULL AFTER hidden_reason",
        'restored_by' => "ALTER TABLE offers ADD COLUMN restored_by INT UNSIGNED NULL AFTER restored_at",
    ];
    foreach ($columns as $column => $sql) {
        try {
            if (!db_column_exists('offers', $column)) { $pdo->exec($sql); }
        } catch (Throwable $e) {
            error_log('Offer visibility schema ensure failed for '.$column.': '.$e->getMessage());
        }
    }
    try {
        $idx = $pdo->query("SHOW INDEX FROM offers WHERE Key_name='idx_offers_hidden_at'");
        if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE offers ADD INDEX idx_offers_hidden_at (hidden_at)'); }
    } catch (Throwable $e) {}
}

function wenzel_offer_visibility_ready(PDO $pdo): bool
{
    try {
        wenzel_offer_visibility_schema_ensure($pdo);
        return db_column_exists('offers', 'hidden_at') && db_column_exists('offers', 'hidden_by') && db_column_exists('offers', 'hidden_reason');
    } catch (Throwable) { return false; }
}

function wenzel_offer_move_to_trash(PDO $pdo, int $offerId, int $userId = 0, string $reason = ''): void
{
    if ($offerId <= 0) { throw new RuntimeException('Keine gültige Angebots-ID übergeben.'); }
    if (!wenzel_offer_visibility_ready($pdo)) { throw new RuntimeException('Papierkorb-Spalten konnten nicht vorbereitet werden.'); }
    $stmt = $pdo->prepare('SELECT id, offer_number, customer_id, hidden_at FROM offers WHERE id=:id LIMIT 1');
    $stmt->execute([':id' => $offerId]);
    $offer = $stmt->fetch();
    if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }
    if (!empty($offer['hidden_at'])) { return; }
    $reason = trim(mb_substr($reason, 0, 250));
    $userId = $userId > 0 ? $userId : (int)(current_user_id() ?: 0);
    $upd = $pdo->prepare('UPDATE offers SET hidden_at=NOW(), hidden_by=:hidden_by, hidden_reason=:hidden_reason, updated_at=NOW() WHERE id=:id LIMIT 1');
    $upd->execute([
        ':hidden_by' => $userId > 0 ? $userId : null,
        ':hidden_reason' => $reason !== '' ? $reason : null,
        ':id' => $offerId,
    ]);
    Audit::log('offer.hidden', $userId ?: null, 'offer', (string)$offerId, [
        'offer_number' => (string)($offer['offer_number'] ?? ''),
        'customer_id' => (int)($offer['customer_id'] ?? 0),
        'reason' => $reason,
    ]);
}

function wenzel_offer_restore_from_trash(PDO $pdo, int $offerId, int $userId = 0): void
{
    if ($offerId <= 0) { throw new RuntimeException('Keine gültige Angebots-ID übergeben.'); }
    if (!wenzel_offer_visibility_ready($pdo)) { throw new RuntimeException('Papierkorb-Spalten konnten nicht vorbereitet werden.'); }
    $stmt = $pdo->prepare('SELECT id, offer_number, customer_id, hidden_at FROM offers WHERE id=:id LIMIT 1');
    $stmt->execute([':id' => $offerId]);
    $offer = $stmt->fetch();
    if (!$offer) { throw new RuntimeException('Angebot wurde nicht gefunden.'); }
    if (empty($offer['hidden_at'])) { return; }
    $userId = $userId > 0 ? $userId : (int)(current_user_id() ?: 0);
    $upd = $pdo->prepare('UPDATE offers SET hidden_at=NULL, hidden_by=NULL, hidden_reason=NULL, restored_at=NOW(), restored_by=:restored_by, updated_at=NOW() WHERE id=:id LIMIT 1');
    $upd->execute([
        ':restored_by' => $userId > 0 ? $userId : null,
        ':id' => $offerId,
    ]);
    Audit::log('offer.restored', $userId ?: null, 'offer', (string)$offerId, [
        'offer_number' => (string)($offer['offer_number'] ?? ''),
        'customer_id' => (int)($offer['customer_id'] ?? 0),
    ]);
}

function wenzel_offer_trash_badge_html(array $offer): string
{
    if (empty($offer['hidden_at'])) { return ''; }
    $by = trim((string)($offer['hidden_by_name'] ?? ''));
    $reason = trim((string)($offer['hidden_reason'] ?? ''));
    $html = '<span class="uk-label w-badge-inactive"><span uk-icon="trash"></span> Papierkorb</span>';
    $html .= '<div class="w-small w-muted">Ausgeblendet: '.e(date('d.m.Y H:i', strtotime((string)$offer['hidden_at'])));
    if ($by !== '') { $html .= ' · '.e($by); }
    $html .= '</div>';
    if ($reason !== '') { $html .= '<div class="w-small">'.e($reason).'</div>'; }
    return $html;
}
// v399: Audit sofort am Request-Beginn starten.
// Wichtig: Der Vorher-Stand muss VOR der eigentlichen Speicherlogik gelesen werden.
// Die finale Vorher/Nachher-Protokollierung erfolgt danach automatisch im Shutdown-Hook von Audit.
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_SESSION['user_id'])) {
        \App\Core\Audit::request((int)$_SESSION['user_id']);
    }
} catch (Throwable $e) { error_log('Audit start failed: '.$e->getMessage()); }

function db_table_columns(PDO $pdo, string $table, bool $refresh = false): array {
    static $cache = [];
    if (!$refresh && isset($cache[$table])) { return $cache[$table]; }
    $safeTable = str_replace('`', '``', $table);
    $cols = [];
    try {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . $safeTable . '`');
        if ($stmt) {
            foreach ($stmt->fetchAll() as $row) {
                $name = (string)($row['Field'] ?? '');
                if ($name !== '') { $cols[$name] = true; }
            }
        }
    } catch (Throwable) {}
    return $cache[$table] = $cols;
}

function db_table_exists(PDO $pdo, string $table): bool {
    static $cache = [];
    if (isset($cache[$table])) { return $cache[$table]; }
    $safeTable = str_replace('`', '``', $table);
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
        return $cache[$table] = ($stmt && (bool)$stmt->fetchColumn());
    } catch (Throwable) {
        return $cache[$table] = false;
    }
}

function wenzel_user_reassignment_definitions(): array {
    return [
        ['table'=>'customers','column'=>'responsible_user_id','table_label'=>'Kunden','column_label'=>'Verantwortlicher Benutzer','group'=>'Aktive Zuordnungen','default'=>true],
        ['table'=>'leads','column'=>'responsible_user_id','table_label'=>'Leads','column_label'=>'Verantwortlicher Benutzer','group'=>'Aktive Zuordnungen','default'=>true],
        ['table'=>'tenders','column'=>'owner_user_id','table_label'=>'Ausschreibungen','column_label'=>'Owner','group'=>'Aktive Zuordnungen','default'=>true],
        ['table'=>'lead_outlook_inbox','column'=>'user_id','table_label'=>'Outlook-Leads Eingang','column_label'=>'Bearbeiter','group'=>'Aktive Zuordnungen','default'=>true],
        ['table'=>'spot_price_request_dispatchers','column'=>'user_id','table_label'=>'Tagespreis-Anfragen','column_label'=>'Dispatcher','group'=>'Aktive Zuordnungen','default'=>true],
        ['table'=>'spot_price_requests','column'=>'locked_by','table_label'=>'Tagespreis-Anfragen','column_label'=>'Gesperrt durch','group'=>'Workflow','default'=>false],
        ['table'=>'spot_price_requests','column'=>'responded_by','table_label'=>'Tagespreis-Anfragen','column_label'=>'Beantwortet durch','group'=>'Workflow','default'=>false],
        ['table'=>'offers','column'=>'approval_requested_by','table_label'=>'Angebote','column_label'=>'Freigabe angefragt von','group'=>'Workflow','default'=>false],
        ['table'=>'offers','column'=>'hidden_by','table_label'=>'Angebote','column_label'=>'Ausgeblendet durch','group'=>'Workflow','default'=>false],
        ['table'=>'lead_entries','column'=>'user_id','table_label'=>'Lead-Historie','column_label'=>'Eintrag von','group'=>'Historie','default'=>false],
        ['table'=>'lead_entry_comments','column'=>'user_id','table_label'=>'Lead-Kommentare','column_label'=>'Kommentar von','group'=>'Historie','default'=>false],
        ['table'=>'lead_documents','column'=>'uploaded_by','table_label'=>'Lead-Dokumente','column_label'=>'Hochgeladen von','group'=>'Historie','default'=>false],
        ['table'=>'offer_notes','column'=>'user_id','table_label'=>'Angebotsnotizen','column_label'=>'Notiz von','group'=>'Historie','default'=>false],
        ['table'=>'offer_mail_log','column'=>'sent_by','table_label'=>'Angebotsmail-Protokoll','column_label'=>'Gesendet von','group'=>'Historie','default'=>false],
        ['table'=>'tender_documents','column'=>'uploaded_by','table_label'=>'Ausschreibungsdokumente','column_label'=>'Hochgeladen von','group'=>'Historie','default'=>false],
        ['table'=>'tender_activity_log','column'=>'actor_user_id','table_label'=>'Ausschreibungsaktivität','column_label'=>'Aktion von','group'=>'Historie','default'=>false],
        ['table'=>'created_by','column'=>'created_by','table_label'=>'Systemweit','column_label'=>'Erstellt von','group'=>'Audit','default'=>false],
        ['table'=>'updated_by','column'=>'updated_by','table_label'=>'Systemweit','column_label'=>'Aktualisiert von','group'=>'Audit','default'=>false],
    ];
}

function wenzel_user_reassignment_targets(PDO $pdo): array {
    $targets = [];
    foreach (wenzel_user_reassignment_definitions() as $def) {
        if (($def['table'] ?? '') === 'created_by' || ($def['table'] ?? '') === 'updated_by') {
            $column = (string)$def['column'];
            try {
                $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            } catch (Throwable) {
                $tables = [];
            }
            foreach ($tables as $table) {
                $table = (string)$table;
                if ($table === 'users' || $table === 'roles' || $table === 'role_permissions' || $table === 'permissions' || str_starts_with($table, 'user_') || str_contains($table, 'role') || str_contains($table, 'permission') || str_contains($table, 'audit') || str_contains($table, 'log')) { continue; }
                if (db_has_column($pdo, $table, $column)) {
                    $targets[] = array_merge($def, ['table'=>$table, 'table_label'=>$table]);
                }
            }
            continue;
        }
        if (db_table_exists($pdo, (string)$def['table']) && db_has_column($pdo, (string)$def['table'], (string)$def['column'])) {
            $targets[] = $def;
        }
    }
    $seen = [];
    return array_values(array_filter($targets, static function(array $target) use (&$seen): bool {
        $key = (string)$target['table'].'.'.(string)$target['column'];
        if (isset($seen[$key])) { return false; }
        $seen[$key] = true;
        return true;
    }));
}

function wenzel_user_reassignment_key(array $target): string {
    return (string)$target['table'].'.'.(string)$target['column'];
}

function wenzel_user_reassignment_count(PDO $pdo, array $target, int $sourceUserId): int {
    $table = (string)($target['table'] ?? '');
    $column = (string)($target['column'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) { return 0; }
    if (!db_table_exists($pdo, $table) || !db_has_column($pdo, $table, $column)) { return 0; }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM `'.str_replace('`', '``', $table).'` WHERE `'.str_replace('`', '``', $column).'`=:source_user_id');
    $stmt->execute([':source_user_id'=>$sourceUserId]);
    return (int)($stmt->fetchColumn() ?: 0);
}

function wenzel_user_reassignment_update(PDO $pdo, array $target, int $sourceUserId, int $targetUserId): int {
    $table = (string)($target['table'] ?? '');
    $column = (string)($target['column'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) { return 0; }
    if (!db_table_exists($pdo, $table) || !db_has_column($pdo, $table, $column)) { return 0; }
    $stmt = $pdo->prepare('UPDATE `'.str_replace('`', '``', $table).'` SET `'.str_replace('`', '``', $column).'`=:target_user_id WHERE `'.str_replace('`', '``', $column).'`=:source_user_id');
    $stmt->execute([':target_user_id'=>$targetUserId, ':source_user_id'=>$sourceUserId]);
    return (int)$stmt->rowCount();
}

/**
 * Zentrale Adresstypen für Kunden- und Standortadressen.
 * v1334: Niederlassungen werden getrennt von Lagerstandorten geführt.
 */
function wenzel_customer_address_type_labels(): array {
    return [
        'main' => 'Hauptadresse',
        'project' => 'Projektadresse',
        'billing' => 'Rechnungsadresse',
        'shipping' => 'Versandadresse',
        'loading' => 'Ladestelle',
        'delivery' => 'Zustelladresse',
        'warehouse' => 'Lager',
        'branch' => 'Niederlassung',
        'other' => 'Sonstige Adresse',
    ];
}

/**
 * Stellt sicher, dass bestehende Installationen den Adresstyp `branch` speichern können.
 * Die Migration 156 ist der reguläre Deploy-Weg; die Laufzeitprüfung verhindert jedoch
 * einen Fehler, wenn der Anwendungscode vor der Migration ausgerollt wird.
 */
function wenzel_customer_addresses_schema_ensure(PDO $pdo): void {
    if (db_table_exists($pdo, 'customers') && !db_column_exists('customers', 'default_delivery_equipment')) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN default_delivery_equipment VARCHAR(80) NULL');
    }
    if (db_table_exists($pdo, 'customers') && !db_column_exists('customers', 'default_loading_time_from')) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_time_from TIME NULL AFTER default_delivery_equipment');
    }
    if (db_table_exists($pdo, 'customers') && !db_column_exists('customers', 'default_loading_time_to')) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_time_to TIME NULL AFTER default_loading_time_from');
    }
    if (db_table_exists($pdo, 'customers') && !db_column_exists('customers', 'default_loading_schedule_json')) {
        $pdo->exec('ALTER TABLE customers ADD COLUMN default_loading_schedule_json JSON NULL AFTER default_loading_time_to');
    }
    if (db_table_exists($pdo, 'customers')) { db_table_columns($pdo, 'customers', true); }
    if (!db_table_exists($pdo, 'customer_addresses')) { return; }
    try {
        if (!db_column_exists('customer_addresses', 'default_delivery_equipment')) {
            $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_delivery_equipment VARCHAR(80) NULL AFTER is_default');
        }
        if (!db_column_exists('customer_addresses', 'default_loading_time_from')) {
            $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_time_from TIME NULL AFTER default_delivery_equipment');
        }
        if (!db_column_exists('customer_addresses', 'default_loading_time_to')) {
            $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_time_to TIME NULL AFTER default_loading_time_from');
        }
        if (!db_column_exists('customer_addresses', 'default_loading_schedule_json')) {
            $pdo->exec('ALTER TABLE customer_addresses ADD COLUMN default_loading_schedule_json JSON NULL AFTER default_loading_time_to');
        }
        $stmt = $pdo->query("SHOW COLUMNS FROM customer_addresses LIKE 'address_type'");
        $column = $stmt ? ($stmt->fetch() ?: []) : [];
        $type = strtolower((string)($column['Type'] ?? ''));
        if ($type !== '' && (!str_contains($type, "'branch'") || !str_contains($type, "'project'"))) {
            $pdo->exec("ALTER TABLE customer_addresses MODIFY address_type ENUM('main','project','billing','shipping','loading','delivery','warehouse','branch','other') NOT NULL DEFAULT 'main'");
        }
    } catch (Throwable $e) {
        error_log('Customer addresses schema ensure failed: '.$e->getMessage());
    }
    db_table_columns($pdo, 'customer_addresses', true);
}

/** Für Angebote auswählbare Niederlassungen eines Unternehmens. */
function wenzel_customer_branch_addresses(PDO $pdo, int $customerId): array {
    if ($customerId <= 0 || !db_table_exists($pdo, 'customer_addresses')) { return []; }
    try {
        $stmt = $pdo->prepare('SELECT id,customer_id,address_type,label,name,street,zip,city,country_code,is_default FROM customer_addresses WHERE customer_id=:customer_id AND address_type="branch" ORDER BY is_default DESC,label,name,city,id');
        $stmt->execute([':customer_id'=>$customerId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('Customer branch addresses load failed: '.$e->getMessage());
        return [];
    }
}

function wenzel_customer_branch_address_is_valid(PDO $pdo, int $customerId, int $addressId): bool {
    if ($addressId <= 0) { return true; }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM customer_addresses WHERE id=:id AND customer_id=:customer_id AND address_type="branch"');
    $stmt->execute([':id'=>$addressId, ':customer_id'=>$customerId]);
    return (int)$stmt->fetchColumn() > 0;
}

/** Überschreibt die Empfängeranschrift eines Angebots mit seiner Niederlassung. */
function wenzel_offer_apply_recipient_address(PDO $pdo, array $offer): array {
    $addressId = (int)($offer['customer_address_id'] ?? 0);
    $customerId = (int)($offer['customer_id'] ?? 0);
    if ($addressId <= 0 || $customerId <= 0 || !db_table_exists($pdo, 'customer_addresses')) { return $offer; }
    try {
        $stmt = $pdo->prepare('SELECT id,label,name,street,zip,city,country_code FROM customer_addresses WHERE id=:id AND customer_id=:customer_id AND address_type="branch" LIMIT 1');
        $stmt->execute([':id'=>$addressId, ':customer_id'=>$customerId]);
        $address = $stmt->fetch();
        if (!$address) { return $offer; }
        $offer['main_customer_name'] = (string)($offer['customer_name'] ?? '');
        if (trim((string)($address['name'] ?? '')) !== '') { $offer['customer_name'] = trim((string)$address['name']); }
        $offer['customer_name_addition'] = '';
        $offer['street_addition'] = '';
        foreach (['street','zip','city','country_code'] as $field) {
            $offer[$field] = (string)($address[$field] ?? '');
        }
        $offer['customer_address_label'] = trim((string)($address['label'] ?? ''));
    } catch (Throwable $e) {
        error_log('Offer recipient branch resolution failed: '.$e->getMessage());
    }
    return $offer;
}

function wenzel_customer_industry_options(): array {
    return [
        '' => 'Bitte wählen',
        'Automotive' => 'Automotive',
        'Bau / Baustoffe' => 'Bau / Baustoffe',
        'Chemie / Pharma' => 'Chemie / Pharma',
        'E-Commerce / Handel' => 'E-Commerce / Handel',
        'Elektronik / Technik' => 'Elektronik / Technik',
        'Industrie / Produktion' => 'Industrie / Produktion',
        'Lebensmittel' => 'Lebensmittel',
        'Maschinenbau' => 'Maschinenbau',
        'Metall / Stahl' => 'Metall / Stahl',
        'Papier / Verpackung' => 'Papier / Verpackung',
        'Textil' => 'Textil',
        'Transport / Logistik' => 'Transport / Logistik',
        'Sonstige' => 'Sonstige',
    ];
}

function wenzel_customer_profile_plain_text(mixed $value): string {
    $value = trim((string)$value);
    if ($value === '') { return ''; }
    if (function_exists('editorjs_is_json') && editorjs_is_json($value) && function_exists('editorjs_plain_text')) {
        return trim((string)editorjs_plain_text($value));
    }
    return $value;
}

function wenzel_company_register_number_normalize(mixed $value): string {
    $value = trim((string)$value);
    if ($value === '') { return ''; }
    $value = preg_replace('/^fn[\s\.\-:]*/i', '', $value) ?? $value;
    $value = preg_replace('/\s+/', '', $value) ?? $value;
    return trim($value);
}

function wenzel_zvr_number_normalize(mixed $value): string {
    $value = trim((string)$value);
    if ($value === '') { return ''; }
    $value = preg_replace('/^(zvr|zvr-zahl|vereinsregisternummer)[\s\.\-:]*/i', '', $value) ?? $value;
    $value = preg_replace('/\D+/', '', $value) ?? $value;
    return trim($value);
}

function wenzel_cas_notes_plain(mixed $value): string {
    $text = trim((string)($value ?? ''));
    if ($text === '') { return ''; }
    if (function_exists('editorjs_is_json') && editorjs_is_json($text) && function_exists('editorjs_plain_text')) {
        return trim((string)editorjs_plain_text($text));
    }
    $decoded = json_decode($text, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && array_key_exists('blocks', $decoded) && empty($decoded['blocks'])) {
        return '';
    }
    return $text;
}


/**
 * Shipping.net-Nummern werden je konkreter interner Adresse gespeichert.
 * customer_address_id = NULL bezeichnet die Hauptadresse aus dem Kundenstamm.
 */
function wenzel_shippingnet_address_numbers(PDO $pdo, int $customerId, ?int $customerAddressId): array {
    $empty = ['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
    if ($customerId <= 0 || !db_table_exists($pdo, 'customer_external_ids')) { return $empty; }
    try {
        $row = RevenueService::addressMapping($pdo, 'shippingnet', $customerId, $customerAddressId);
        return $row ? array_merge($empty, $row) : $empty;
    } catch (Throwable $e) {
        error_log('Shipping.net address numbers load failed: '.$e->getMessage());
        return $empty;
    }
}

function wenzel_save_shippingnet_address_numbers(PDO $pdo, int $customerId, ?int $customerAddressId, string $customerNumber, string $addressNumber, string $customerName, int $userId): void {
    $customerNumber = trim($customerNumber);
    $addressNumber = trim($addressNumber);
    if ($customerNumber === '' && $addressNumber === '') {
        RevenueService::clearAddressMapping($pdo, 'shippingnet', $customerId, $customerAddressId, $userId);
        return;
    }
    RevenueService::saveMapping($pdo, 'shippingnet', $addressNumber, $customerId, $customerAddressId, $customerNumber, $customerName, $userId, false);
}

/**
 * Translogica-Nummern werden wie die Shipping.net-Nummern je interner Adresse gespeichert.
 * customer_address_id = NULL bezeichnet die Hauptadresse aus dem Kundenstamm.
 */
function wenzel_translogica_address_numbers(PDO $pdo, int $customerId, ?int $customerAddressId): array {
    $empty = ['id'=>0,'source_customer_number'=>'','external_address_id'=>'','is_active'=>0];
    if ($customerId <= 0 || !db_table_exists($pdo, 'customer_external_ids')) { return $empty; }
    try {
        $row = RevenueService::addressMapping($pdo, 'translogica', $customerId, $customerAddressId);
        return $row ? array_merge($empty, $row) : $empty;
    } catch (Throwable $e) {
        error_log('Translogica address numbers load failed: '.$e->getMessage());
        return $empty;
    }
}

function wenzel_save_translogica_address_numbers(PDO $pdo, int $customerId, ?int $customerAddressId, string $customerNumber, string $addressNumber, string $customerName, int $userId): void {
    $customerNumber = trim($customerNumber);
    $addressNumber = trim($addressNumber);
    if ($customerNumber === '' && $addressNumber === '') {
        RevenueService::clearAddressMapping($pdo, 'translogica', $customerId, $customerAddressId, $userId);
        return;
    }
    RevenueService::saveMapping($pdo, 'translogica', $addressNumber, $customerId, $customerAddressId, $customerNumber, $customerName, $userId, false);
}

function wenzel_customer_contacts_schema_ensure(PDO $pdo): void {
    if (!db_table_exists($pdo, 'customer_contacts')) { return; }

    $columns = db_table_columns($pdo, 'customer_contacts');
    $definitions = [
        'salutation' => "VARCHAR(20) NOT NULL DEFAULT ''",
        'title' => 'VARCHAR(50) NULL',
        'first_name' => 'VARCHAR(100) NULL',
        'last_name' => 'VARCHAR(100) NULL',
        'position' => 'VARCHAR(150) NULL',
        'department' => 'VARCHAR(150) NULL',
        'email' => 'VARCHAR(255) NULL',
        'phone' => 'VARCHAR(80) NULL',
        'mobile' => 'VARCHAR(80) NULL',
        'birthday' => 'DATE NULL',
        'is_primary' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'is_offer_contact' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'is_invoice_contact' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'is_operations_contact' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'note' => 'TEXT NULL',
        'cas_notes' => 'TEXT NULL',
        'status' => "VARCHAR(20) NOT NULL DEFAULT 'active'",
        'created_by' => 'INT UNSIGNED NULL',
        'updated_by' => 'INT UNSIGNED NULL',
        'created_at' => 'DATETIME NULL',
        'updated_at' => 'DATETIME NULL',
    ];

    $alter = [];
    foreach ($definitions as $column => $definition) {
        if (!isset($columns[$column])) {
            $alter[] = 'ADD COLUMN `' . str_replace('`', '``', $column) . '` ' . $definition;
        }
    }
    if ($alter) {
        try {
            $pdo->exec('ALTER TABLE customer_contacts ' . implode(', ', $alter));
            db_table_columns($pdo, 'customer_contacts', true);
        } catch (Throwable $e) {
            error_log('Customer contacts schema ensure failed: ' . $e->getMessage());
        }
    }

    try {
        $idx = $pdo->query("SHOW INDEX FROM customer_contacts WHERE Key_name='idx_contact_customer'");
        if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE customer_contacts ADD INDEX idx_contact_customer (customer_id)'); }
    } catch (Throwable) {}
    try {
        $idx = $pdo->query("SHOW INDEX FROM customer_contacts WHERE Key_name='idx_contact_email'");
        if (!$idx || !$idx->fetch()) { $pdo->exec('ALTER TABLE customer_contacts ADD INDEX idx_contact_email (email)'); }
    } catch (Throwable) {}
}



/**
 * v1332: Gesellschaftsbeziehungen als schlanke Parent-Child-Hierarchie.
 * Gespeichert wird nur die direkte Muttergesellschaft. Alle weiteren Beziehungen
 * (Schwester, Enkel, Konzernobergesellschaft usw.) werden daraus abgeleitet.
 */
function wenzel_customer_company_hierarchy_schema_ensure(PDO $pdo): void {
    if (!db_table_exists($pdo, 'customers')) { return; }
    $columns = db_table_columns($pdo, 'customers');
    if (!isset($columns['parent_customer_id'])) {
        try {
            $pdo->exec('ALTER TABLE customers ADD COLUMN parent_customer_id INT UNSIGNED NULL');
            $columns = db_table_columns($pdo, 'customers', true);
        } catch (Throwable $e) {
            error_log('Customer company hierarchy schema failed: '.$e->getMessage());
        }
    }
    if (isset($columns['parent_customer_id'])) {
        try {
            $idx = $pdo->query("SHOW INDEX FROM customers WHERE Key_name='idx_customers_parent_customer'");
            if (!$idx || !$idx->fetch()) {
                $pdo->exec('ALTER TABLE customers ADD INDEX idx_customers_parent_customer (parent_customer_id)');
            }
        } catch (Throwable $e) {
            error_log('Customer company hierarchy index failed: '.$e->getMessage());
        }
    }
}

function wenzel_customer_company_row(PDO $pdo, int $customerId): array {
    if ($customerId <= 0 || !db_table_exists($pdo, 'customers')) { return []; }
    try {
        $stmt = $pdo->prepare('SELECT id,parent_customer_id,name,main_customer_number,city,country_code,status FROM customers WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$customerId]);
        return $stmt->fetch() ?: [];
    } catch (Throwable $e) {
        error_log('Customer company row failed: '.$e->getMessage());
        return [];
    }
}

/** Liefert eine verständliche Fehlermeldung oder null bei gültiger Zuordnung. */
function wenzel_customer_company_parent_validation_error(PDO $pdo, int $customerId, int $parentCustomerId): ?string {
    if ($parentCustomerId <= 0) { return null; }
    if ($customerId > 0 && $customerId === $parentCustomerId) {
        return 'Ein Unternehmen kann nicht seine eigene Muttergesellschaft sein.';
    }
    $visited = [];
    $currentId = $parentCustomerId;
    for ($depth = 0; $depth < 100 && $currentId > 0; $depth++) {
        if (isset($visited[$currentId])) {
            return 'Die ausgewählte Gesellschaft befindet sich bereits in einer fehlerhaften zyklischen Konzernstruktur.';
        }
        if ($customerId > 0 && $currentId === $customerId) {
            return 'Diese Zuordnung würde einen Kreis in der Konzernstruktur erzeugen.';
        }
        $visited[$currentId] = true;
        try {
            $stmt = $pdo->prepare('SELECT parent_customer_id FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$currentId]);
            $row = $stmt->fetch();
        } catch (Throwable $e) {
            error_log('Customer company parent validation failed: '.$e->getMessage());
            return 'Die Datenbankstruktur für Unternehmensbeziehungen ist noch nicht verfügbar.';
        }
        if (!$row) {
            return 'Die ausgewählte Muttergesellschaft wurde nicht gefunden.';
        }
        $currentId = (int)($row['parent_customer_id'] ?? 0);
    }
    if ($currentId > 0) {
        return 'Die Konzernstruktur überschreitet die zulässige Hierarchietiefe.';
    }
    return null;
}

function wenzel_customer_company_ancestors(PDO $pdo, int $customerId, int $maxDepth = 50): array {
    $result = [];
    $row = wenzel_customer_company_row($pdo, $customerId);
    $currentId = (int)($row['parent_customer_id'] ?? 0);
    $visited = [$customerId => true];
    for ($depth = 1; $currentId > 0 && $depth <= $maxDepth; $depth++) {
        if (isset($visited[$currentId])) { break; }
        $visited[$currentId] = true;
        $parent = wenzel_customer_company_row($pdo, $currentId);
        if (!$parent) { break; }
        $parent['relation_depth'] = $depth;
        $result[] = $parent;
        $currentId = (int)($parent['parent_customer_id'] ?? 0);
    }
    return $result;
}

/**
 * Lädt Untergesellschaften ebenenweise. Dadurch entsteht höchstens eine Abfrage
 * pro Hierarchieebene statt einer Abfrage pro Gesellschaft.
 */
function wenzel_customer_company_descendants(PDO $pdo, int $customerId, int $maxDepth = 50, int $maxRows = 1000): array {
    if ($customerId <= 0) { return []; }
    $result = [];
    $frontier = [$customerId];
    $visited = [$customerId => true];
    for ($depth = 1; $frontier && $depth <= $maxDepth && count($result) < $maxRows; $depth++) {
        $frontier = array_values(array_unique(array_filter(array_map('intval', $frontier), static fn(int $v): bool => $v > 0)));
        if (!$frontier) { break; }
        $placeholders = implode(',', array_fill(0, count($frontier), '?'));
        try {
            $stmt = $pdo->prepare('SELECT id,parent_customer_id,name,main_customer_number,city,country_code,status FROM customers WHERE parent_customer_id IN ('.$placeholders.') ORDER BY name,id');
            $stmt->execute($frontier);
            $rows = $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Customer company descendants failed: '.$e->getMessage());
            break;
        }
        $next = [];
        foreach ($rows as $child) {
            $childId = (int)($child['id'] ?? 0);
            if ($childId <= 0 || isset($visited[$childId])) { continue; }
            $visited[$childId] = true;
            $child['relation_depth'] = $depth;
            $result[] = $child;
            $next[] = $childId;
            if (count($result) >= $maxRows) { break; }
        }
        $frontier = $next;
    }
    return $result;
}

function wenzel_customer_company_hierarchy(PDO $pdo, int $customerId): array {
    $current = wenzel_customer_company_row($pdo, $customerId);
    if (!$current) {
        return ['current'=>[], 'ancestors'=>[], 'parent'=>[], 'siblings'=>[], 'children'=>[], 'descendants'=>[], 'root'=>[], 'group'=>[]];
    }
    $ancestors = wenzel_customer_company_ancestors($pdo, $customerId);
    $parent = $ancestors[0] ?? [];
    $descendants = wenzel_customer_company_descendants($pdo, $customerId);
    $children = array_values(array_filter($descendants, static fn(array $row): bool => (int)($row['relation_depth'] ?? 0) === 1));
    $siblings = [];
    $parentId = (int)($current['parent_customer_id'] ?? 0);
    if ($parentId > 0) {
        try {
            $stmt = $pdo->prepare('SELECT id,parent_customer_id,name,main_customer_number,city,country_code,status FROM customers WHERE parent_customer_id=:parent_id AND id<>:id ORDER BY name,id');
            $stmt->execute([':parent_id'=>$parentId, ':id'=>$customerId]);
            $siblings = $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            error_log('Customer company siblings failed: '.$e->getMessage());
        }
    }
    $root = $ancestors ? $ancestors[count($ancestors)-1] : $current;
    $rootId = (int)($root['id'] ?? $customerId);
    $group = [$root];
    $rootDescendants = $rootId === $customerId ? $descendants : wenzel_customer_company_descendants($pdo, $rootId);
    foreach ($rootDescendants as $row) { $group[] = $row; }
    $dedup = [];
    foreach ($group as $row) {
        $rowId = (int)($row['id'] ?? 0);
        if ($rowId > 0) { $dedup[$rowId] = $row; }
    }
    return [
        'current'=>$current,
        'ancestors'=>$ancestors,
        'parent'=>$parent,
        'siblings'=>$siblings,
        'children'=>$children,
        'descendants'=>$descendants,
        'root'=>$root,
        'group'=>array_values($dedup),
    ];
}

function wenzel_customer_company_meta(array $company): string {
    $parts = [];
    $number = trim((string)($company['main_customer_number'] ?? ''));
    $city = trim((string)($company['city'] ?? ''));
    if ($number !== '') { $parts[] = $number; }
    if ($city !== '') { $parts[] = $city; }
    return implode(' · ', $parts);
}

function wenzel_customer_company_tree_html(array $group, int $rootId, int $currentId): string {
    $byId = [];
    $byParent = [];
    foreach ($group as $row) {
        $id = (int)($row['id'] ?? 0);
        if ($id <= 0) { continue; }
        $byId[$id] = $row;
        $parentId = (int)($row['parent_customer_id'] ?? 0);
        $byParent[$parentId][] = $id;
    }
    if (!isset($byId[$rootId])) { return ''; }
    $render = function (int $id, int $depth, array $visited) use (&$render, $byId, $byParent, $currentId): string {
        if (!isset($byId[$id]) || isset($visited[$id]) || $depth > 50) { return ''; }
        $visited[$id] = true;
        $row = $byId[$id];
        $isCurrent = $id === $currentId;
        $meta = wenzel_customer_company_meta($row);
        $html = '<li class="w-company-tree-item'.($isCurrent ? ' is-current' : '').'">';
        $html .= '<div class="w-company-tree-node"><span class="w-company-tree-marker"></span><div><a href="/admin/customers/show?id='.$id.'"><strong>'.e((string)($row['name'] ?? 'Unternehmen')).'</strong></a>'.($isCurrent ? ' <span class="uk-label w-company-current-label">Aktuelles Unternehmen</span>' : '').($meta !== '' ? '<div class="w-small w-muted">'.e($meta).'</div>' : '').'</div></div>';
        $children = $byParent[$id] ?? [];
        if ($children) {
            usort($children, static fn(int $a, int $b): int => strnatcasecmp((string)($byId[$a]['name'] ?? ''), (string)($byId[$b]['name'] ?? '')));
            $html .= '<ul>';
            foreach ($children as $childId) { $html .= $render($childId, $depth + 1, $visited); }
            $html .= '</ul>';
        }
        return $html.'</li>';
    };
    return '<ul class="w-company-tree">'.$render($rootId, 0, []).'</ul>';
}



/** Ermittelt ausschließlich die Bereiche der ausgewählten Disponenten. */

/**
 * Liefert je Bereichsleiter alle Bereiche, die durch die gewählten Disponenten
 * benötigt werden. Ein Bereichsleiter kommt im Ergebnis genau einmal vor.
 */

/**
 * Liefert die zentral je Abteilung konfigurierte Auftragsmail zu den gewählten
 * Disponenten. Die Adresse wird bewusst live aus den Ansprechpartner-Einstellungen
 * gelesen und nicht als manuelle Angebotszuordnung gepflegt.
 */













function wenzel_person_name_parts(string $name): array {
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
    if ($name === '') { return ['first_name'=>'', 'last_name'=>'']; }
    $parts = explode(' ', $name);
    if (count($parts) === 1) { return ['first_name'=>$name, 'last_name'=>'']; }
    $lastName = array_pop($parts);
    return ['first_name'=>trim(implode(' ', $parts)), 'last_name'=>trim((string)$lastName)];
}

function wenzel_person_display_name(string $firstName, string $lastName, string $fallback = ''): string {
    $name = trim(preg_replace('/\s+/', ' ', trim($firstName).' '.trim($lastName)) ?? '');
    $fallback = trim(preg_replace('/\s+/', ' ', $fallback) ?? $fallback);
    return $name !== '' ? $name : $fallback;
}

function wenzel_person_admin_name(array $row, string $fallbackKey = 'name'): string {
    $firstName = trim((string)($row['first_name'] ?? ''));
    $lastName = trim((string)($row['last_name'] ?? ''));
    $fallback = trim((string)($row[$fallbackKey] ?? $row['name'] ?? ''));
    if ($firstName === '' && $lastName === '' && $fallback !== '') {
        $parts = wenzel_person_name_parts($fallback);
        $firstName = $parts['first_name'];
        $lastName = $parts['last_name'];
    }
    if ($lastName !== '' && $firstName !== '') { return $lastName.', '.$firstName; }
    if ($lastName !== '') { return $lastName; }
    if ($firstName !== '') { return $firstName; }
    return $fallback;
}











/**
 * Liefert den Wenzel-Kontakt des angemeldeten Benutzers nur dann, wenn dieser
 * Kontakt aktiv und tatsächlich als Innendienst klassifiziert ist.
 */

/** Prüft die fachliche Rolle des angemeldeten Benutzers für die Ansprechpartner-Vorbelegung. */

/** Liefert den aktiven Außendienst-Kontakt des angemeldeten Außendienst-Benutzers. */

/**
 * Belegt den Innendienst genau einmal beim erstmaligen Aufbau eines
 * Tagespreisangebots. Bestehende Zuordnungen werden niemals überschrieben.
 */









function wenzel_phone_lookup_normalize(string $value): string {
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    if (str_starts_with($digits, '00')) { $digits = substr($digits, 2); }
    return $digits;
}

function wenzel_phone_lookup_variants(string $value): array {
    $digits = wenzel_phone_lookup_normalize($value);
    if ($digits === '') { return []; }
    $variants = [$digits];
    if (str_starts_with($digits, '43') && strlen($digits) > 4) {
        $national = '0'.substr($digits, 2);
        $variants[] = $national;
        $variants[] = substr($digits, 2);
    } elseif (str_starts_with($digits, '0') && strlen($digits) > 2) {
        $variants[] = '43'.substr($digits, 1);
        $variants[] = substr($digits, 1);
    }
    $more = [];
    foreach ($variants as $variant) {
        $len = strlen($variant);
        foreach ([1, 2, 3, 4] as $extensionLength) {
            if ($len - $extensionLength >= 7) {
                $more[] = substr($variant, 0, -$extensionLength);
            }
        }
    }
    $variants = array_merge($variants, $more);
    return array_values(array_unique(array_filter($variants, static fn(string $v): bool => strlen($v) >= 7)));
}

function wenzel_phone_lookup_score(string $needle, string $candidate): int {
    $needleVariants = wenzel_phone_lookup_variants($needle);
    $candidateVariants = wenzel_phone_lookup_variants($candidate);
    if (!$needleVariants || !$candidateVariants) { return 0; }
    foreach ($needleVariants as $needleVariant) {
        foreach ($candidateVariants as $candidateVariant) {
            if ($needleVariant === $candidateVariant) { return 100; }
        }
    }
    foreach ($needleVariants as $needleVariant) {
        foreach ($candidateVariants as $candidateVariant) {
            if (str_ends_with($needleVariant, $candidateVariant) || str_ends_with($candidateVariant, $needleVariant)) { return 90; }
            $min = min(strlen($needleVariant), strlen($candidateVariant), 8);
            if ($min >= 7 && substr($needleVariant, -$min) === substr($candidateVariant, -$min)) { return 80; }
        }
    }
    return 0;
}

function wenzel_customer_matches_by_phone(PDO $pdo, string $phone): array {
    $needle = wenzel_phone_lookup_normalize($phone);
    if ($needle === '') { return []; }
    $matches = [];
    if (db_table_exists($pdo, 'customer_contacts') && db_table_exists($pdo, 'customers')) {
        $cols = db_table_columns($pdo, 'customer_contacts');
        $phoneCols = array_values(array_filter(['phone', 'mobile'], static fn(string $col): bool => isset($cols[$col])));
        if ($phoneCols) {
            $where = implode(' OR ', array_map(static fn(string $col): string => 'TRIM(COALESCE(cc.`'.$col.'`,""))<>""', $phoneCols));
            $nameSql = 'TRIM(CONCAT_WS(" ", NULLIF(cc.title,""), NULLIF(cc.first_name,""), NULLIF(cc.last_name,"")))';
            $stmt = $pdo->query('SELECT cc.id AS contact_id, cc.customer_id, '.$nameSql.' AS contact_name, c.name AS customer_name, '.implode(', ', array_map(static fn(string $col): string => 'cc.`'.$col.'` AS contact_'.$col, $phoneCols)).' FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE '.$where.' LIMIT 8000');
            foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                foreach ($phoneCols as $col) {
                    $raw = (string)($row['contact_'.$col] ?? '');
                    $score = wenzel_phone_lookup_score($needle, $raw);
                    if ($score <= 0) { continue; }
                    $matches[] = [
                        'score' => $score,
                        'customer_id' => (int)$row['customer_id'],
                        'customer_name' => (string)($row['customer_name'] ?? ''),
                        'contact_name' => trim((string)($row['contact_name'] ?? '')),
                        'phone' => $raw,
                        'source' => $col === 'mobile' ? 'Mobil Ansprechpartner' : 'Telefon Ansprechpartner',
                    ];
                }
            }
        }
    }
    if (db_table_exists($pdo, 'customers')) {
        $cols = db_table_columns($pdo, 'customers');
        $phoneCols = array_values(array_filter(['phone'], static fn(string $col): bool => isset($cols[$col])));
        if ($phoneCols) {
            $where = implode(' OR ', array_map(static fn(string $col): string => 'TRIM(COALESCE(c.`'.$col.'`,""))<>""', $phoneCols));
            $stmt = $pdo->query('SELECT c.id AS customer_id, c.name AS customer_name, '.implode(', ', array_map(static fn(string $col): string => 'c.`'.$col.'` AS customer_'.$col, $phoneCols)).' FROM customers c WHERE '.$where.' LIMIT 8000');
            foreach (($stmt ? $stmt->fetchAll() : []) ?: [] as $row) {
                foreach ($phoneCols as $col) {
                    $raw = (string)($row['customer_'.$col] ?? '');
                    $score = wenzel_phone_lookup_score($needle, $raw);
                    if ($score <= 0) { continue; }
                    $matches[] = [
                        'score' => $score,
                        'customer_id' => (int)$row['customer_id'],
                        'customer_name' => (string)($row['customer_name'] ?? ''),
                        'contact_name' => '',
                        'phone' => $raw,
                        'source' => 'Telefon Kunde',
                    ];
                }
            }
        }
    }
    usort($matches, static fn(array $a, array $b): int => ($b['score'] <=> $a['score']) ?: strnatcasecmp((string)$a['customer_name'], (string)$b['customer_name']));
    $seen = [];
    $unique = [];
    foreach ($matches as $match) {
        $key = (int)$match['customer_id'].'|'.wenzel_phone_lookup_normalize((string)$match['phone']);
        if (isset($seen[$key])) { continue; }
        $seen[$key] = true;
        $unique[] = $match;
    }
    return $unique;
}

function offer_block_sectors_ready(): bool {
    try {
        $pdo = Database::pdo();
        return db_table_exists($pdo, 'offer_block_sectors') && (db_column_exists('offer_blocks', 'sector_code') || db_table_exists($pdo, 'offer_block_sector_map'));
    } catch (Throwable) {
        return false;
    }
}

function offer_block_sector_options(): array {
    $fallback = [
        ['code'=>'general','name'=>'Allgemein','sort_order'=>10],
        ['code'=>'road','name'=>'Straße','sort_order'=>20],
        ['code'=>'rail','name'=>'Schiene','sort_order'=>30],
        ['code'=>'sea','name'=>'Schiff','sort_order'=>40],
        ['code'=>'air','name'=>'Flug','sort_order'=>50],
        ['code'=>'warehouse','name'=>'Lager','sort_order'=>60],
    ];
    try {
        $pdo = Database::pdo();
        if (db_table_exists($pdo, 'offer_block_sectors')) {
            $stmt = $pdo->query('SELECT code, name, sort_order FROM offer_block_sectors WHERE is_active=1 ORDER BY sort_order, name');
            $rows = $stmt ? $stmt->fetchAll() : [];
            return $rows ?: $fallback;
        }
    } catch (Throwable) {}
    return $fallback;
}


function offer_block_sectors_schema_ensure(): void {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_block_sectors')) {
            $pdo->exec("CREATE TABLE offer_block_sectors (
                code VARCHAR(80) NOT NULL PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                description TEXT NULL,
                sort_order INT NOT NULL DEFAULT 100,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        foreach ([
            ['general','Allgemein','Allgemeine Leistungen ohne spezifische Sparte',10],
            ['road','Straße','Straßen- und Stückgutlogistik',20],
            ['rail','Schiene','Schienenverkehr',30],
            ['sea','Schiff / Seefracht','Schiff und Seefracht',40],
            ['air','Luft','Luftfracht',50],
            ['warehouse','Lager','Lagerlogistik',60],
        ] as $d) {
            $check = $pdo->prepare('SELECT 1 FROM offer_block_sectors WHERE code=:code LIMIT 1');
            $check->execute([':code'=>$d[0]]);
            if (!$check->fetchColumn()) {
                $ins = $pdo->prepare('INSERT INTO offer_block_sectors (code, name, description, sort_order, is_active, created_at, updated_at) VALUES (:code,:name,:description,:sort_order,1,NOW(),NOW())');
                $ins->execute([':code'=>$d[0], ':name'=>$d[1], ':description'=>$d[2], ':sort_order'=>$d[3]]);
            }
        }
    } catch (Throwable $e) {
        error_log('offer block sectors schema ensure failed: '.$e->getMessage());
    }
}

function offer_sector_code_from_name(string $name): string {
    $name = trim($name);
    if ($name === '') { return ''; }
    $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'ae','Ö'=>'oe','Ü'=>'ue','ß'=>'ss'];
    $code = strtr($name, $map);
    $code = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $code) ?: '');
    $code = trim($code, '_');
    return substr($code !== '' ? $code : 'sector', 0, 80);
}










function offer_block_sector_name(?string $code): string {
    $code = trim((string)$code);
    foreach (offer_block_sector_options() as $sector) {
        if ((string)$sector['code'] === $code) { return (string)$sector['name']; }
    }
    return $code !== '' ? $code : 'Allgemein';
}


function offer_block_sector_codes(int $blockId, ?string $fallback = 'general'): array {
    $codes = [];
    try {
        $pdo = Database::pdo();
        if ($blockId > 0 && db_table_exists($pdo, 'offer_block_sector_map')) {
            $stmt = $pdo->prepare('SELECT sector_code FROM offer_block_sector_map WHERE block_id=:block_id ORDER BY sort_order, sector_code');
            $stmt->execute([':block_id' => $blockId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $code) {
                $code = trim((string)$code);
                if ($code !== '' && !in_array($code, $codes, true)) { $codes[] = $code; }
            }
        }
    } catch (Throwable) {}
    $fallback = trim((string)$fallback);
    if (!$codes && $fallback !== '') { $codes[] = $fallback; }
    if (!$codes) { $codes[] = 'general'; }
    return $codes;
}

function offer_block_sector_names_for_codes(array $codes): string {
    $names = [];
    foreach ($codes as $code) {
        $name = offer_block_sector_name((string)$code);
        if ($name !== '' && !in_array($name, $names, true)) { $names[] = $name; }
    }
    return implode(', ', $names);
}

function offer_block_sector_names_for_block(array $block): string {
    $id = (int)($block['id'] ?? 0);
    $fallback = (string)($block['sector_code'] ?? 'general');
    return offer_block_sector_names_for_codes(offer_block_sector_codes($id, $fallback));
}

function offer_block_save_sector_codes(int $blockId, array $codes, ?string $fallback = 'general'): string {
    $valid = [];
    foreach (offer_block_sector_options() as $sector) { $valid[(string)$sector['code']] = true; }
    $clean = [];
    foreach ($codes as $code) {
        $code = trim((string)$code);
        if ($code !== '' && isset($valid[$code]) && !in_array($code, $clean, true)) { $clean[] = $code; }
    }
    $fallback = trim((string)$fallback);
    if (!$clean && $fallback !== '' && isset($valid[$fallback])) { $clean[] = $fallback; }
    if (!$clean) { $clean[] = 'general'; }
    if ($blockId <= 0) { return $clean[0]; }
    try {
        $pdo = Database::pdo();
        if (db_table_exists($pdo, 'offer_block_sector_map')) {
            $pdo->prepare('DELETE FROM offer_block_sector_map WHERE block_id=:block_id')->execute([':block_id'=>$blockId]);
            $ins = $pdo->prepare('INSERT INTO offer_block_sector_map (block_id, sector_code, sort_order, created_at, updated_at) VALUES (:block_id, :sector_code, :sort_order, NOW(), NOW())');
            $pos = 10;
            foreach ($clean as $code) {
                $ins->execute([':block_id'=>$blockId, ':sector_code'=>$code, ':sort_order'=>$pos]);
                $pos += 10;
            }
        }
        if (db_column_exists('offer_blocks', 'sector_code')) {
            $pdo->prepare('UPDATE offer_blocks SET sector_code=:sector_code WHERE id=:id')->execute([':sector_code'=>$clean[0], ':id'=>$blockId]);
        }
    } catch (Throwable) {}
    return $clean[0];
}

function db_has_column(PDO $pdo, string $table, string $column): bool {
    $cols = db_table_columns($pdo, $table);
    return isset($cols[$column]);
}

function country_options(bool $activeOnly = true): array {
    static $cache = [];
    $key = $activeOnly ? 'active' : 'all';
    if (isset($cache[$key])) { return $cache[$key]; }
    $options = [];
    try {
        $pdo = Database::pdo();
        if (db_table_exists($pdo, 'freight_countries')) {
            $where = '';
            if ($activeOnly && db_has_column($pdo, 'freight_countries', 'is_active')) {
                $where = ' WHERE is_active=1';
            }
            $order = db_existing_order_by($pdo, 'freight_countries', ['sort_order ASC', 'name ASC', 'country_code ASC']);
            $stmt = $pdo->query('SELECT country_code, name FROM freight_countries' . $where . $order);
            if ($stmt) {
                foreach ($stmt->fetchAll() as $row) {
                    $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                    $name = trim((string)($row['name'] ?? ''));
                    if ($code !== '') {
                        $options[$code] = $name !== '' ? ($name . ' (' . $code . ')') : $code;
                    }
                }
            }
        }
    } catch (Throwable) {}
    if (!$options) {
        $options = ['AT'=>'Österreich (AT)', 'DE'=>'Deutschland (DE)', 'PL'=>'Polen (PL)'];
    }
    return $cache[$key] = $options;
}

function country_select_html(string $name, ?string $selected = 'AT', bool $required = false, bool $includeEmpty = false, string $emptyLabel = 'Alle Länder', string $extraAttrs = ''): string {
    $selected = customer_vat_country_code_normalize((string)$selected);
    $attrs = trim($extraAttrs);
    $html = '<select class="uk-select js-country-select" data-country-select="1" name="'.e($name).'"'.($required ? ' required' : '').($attrs !== '' ? ' '.$attrs : '').'>';
    if ($includeEmpty) {
        $html .= '<option value=""'.selected($selected, '').'>'.e($emptyLabel).'</option>';
    }
    $options = country_options(true);
    if ($selected !== '' && !isset($options[$selected])) {
        $options = [$selected => $selected] + $options;
    }
    foreach ($options as $code => $label) {
        $html .= '<option value="'.e((string)$code).'"'.selected($selected, (string)$code).'>'.e((string)$label).'</option>';
    }
    $html .= '</select>';
    return $html;
}

function country_name_for_code(?string $code): string {
    $code = customer_vat_country_code_normalize((string)$code);
    if ($code === '') { return ''; }
    $options = country_options(false);
    if (isset($options[$code])) { return (string)$options[$code]; }
    return $code;
}

function wenzel_region_valid_id(PDO $pdo, int $regionId, string $countryCode): ?int {
    if ($regionId <= 0 || !db_table_exists($pdo, 'freight_country_regions')) { return null; }
    $stmt = $pdo->prepare('SELECT id FROM freight_country_regions WHERE id=:id AND country_code=:country AND is_active=1 LIMIT 1');
    $stmt->execute([':id'=>$regionId, ':country'=>strtoupper(substr(trim($countryCode),0,2))]);
    $id = (int)($stmt->fetchColumn() ?: 0);
    return $id > 0 ? $id : null;
}

function wenzel_region_name_by_id(PDO $pdo, int $regionId): string {
    static $cache = [];
    if ($regionId <= 0) { return ''; }
    if (array_key_exists($regionId, $cache)) { return $cache[$regionId]; }
    if (!db_table_exists($pdo, 'freight_country_regions')) { return $cache[$regionId] = ''; }
    try {
        $stmt=$pdo->prepare('SELECT name FROM freight_country_regions WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$regionId]);
        return $cache[$regionId]=(string)($stmt->fetchColumn() ?: '');
    } catch (Throwable) { return $cache[$regionId]=''; }
}

function wenzel_region_select_html(PDO $pdo, string $name, string $countryCode, int $selectedId = 0, string $extraAttrs = ''): string {
    $countryCode = strtoupper(substr(trim($countryCode),0,2));
    $rows = [];
    if (db_table_exists($pdo, 'freight_country_regions')) {
        try {
            $rows = $pdo->query('SELECT id,country_code,region_code,name FROM freight_country_regions WHERE is_active=1 ORDER BY country_code,sort_order,name')->fetchAll() ?: [];
        } catch (Throwable) { $rows = []; }
    }
    $html = '<select class="uk-select js-region-select" data-region-select="1" data-country-field="country_code" name="'.e($name).'"'.($extraAttrs !== '' ? ' '.$extraAttrs : '').'>';
    $html .= '<option value="">Kein Bundesland / keine Region</option>';
    foreach ($rows as $row) {
        $cc = strtoupper((string)$row['country_code']);
        $label = trim((string)$row['name']);
        $code = trim((string)$row['region_code']);
        $html .= '<option value="'.(int)$row['id'].'" data-country="'.e($cc).'"'.selected($selectedId,(int)$row['id']).'>'.e($label.($code !== '' ? ' · '.$code : '')).'</option>';
    }
    $html .= '</select><div class="w-small w-muted uk-margin-small-top">Optional. Die Auswahl richtet sich nach dem gewählten Land.</div>';
    return $html;
}

function wenzel_region_select_script(): string {
    return <<<'HTML'
<script>
(function(){
  function bind(select){
    if(!select || select.dataset.regionBound === "1") return;
    select.dataset.regionBound = "1";
    var form=select.closest("form");
    var country=form ? form.querySelector('[name="'+(select.dataset.countryField||"country_code")+'"]') : null;
    function sync(){
      var cc=country ? String(country.value||"").toUpperCase() : "";
      var selected=select.options[select.selectedIndex] || null;
      var selectedValid=!selected || !selected.value || selected.getAttribute("data-country")===cc;
      Array.prototype.forEach.call(select.options,function(opt,index){
        if(index===0){ opt.hidden=false; opt.disabled=false; return; }
        var show=opt.getAttribute("data-country")===cc;
        opt.hidden=!show; opt.disabled=!show;
      });
      if(!selectedValid){ select.value=""; }
      var available=Array.prototype.some.call(select.options,function(opt,index){return index>0 && !opt.disabled;});
      select.disabled=!available;
      if(!available){ select.value=""; }
    }
    if(country){ country.addEventListener("change",sync); country.addEventListener("input",sync); }
    sync();
  }
  function init(){document.querySelectorAll("[data-region-select]").forEach(bind);}
  if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}
})();
</script>
HTML;
}
function db_existing_order_by(PDO $pdo, string $table, array $parts): string {
    $cols = db_table_columns($pdo, $table);
    $safe = [];
    foreach ($parts as $part) {
        $col = preg_split('/\s+/', trim((string)$part))[0] ?? '';
        $col = trim($col, '`');
        if ($col !== '' && isset($cols[$col])) { $safe[] = $part; }
    }
    return $safe ? (' ORDER BY ' . implode(', ', $safe)) : '';
}







function offer_block_derive_fachtyp(string $groupCode, string $editorKind = '', string $blockCode = ''): string {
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
    if (in_array($editor, ['logistics_group','contact_group','contact_placeholder','warehouse_logistics','sea_freight'], true)) {
        return 'custom';
    }
    if (in_array($editor, ['destination','service_options','free_text','table','scale'], true)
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
function offer_block_required_group_code(string $editorKind = '', string $blockCode = ''): string {
    $editor = strtolower(trim($editorKind));
    $code = strtolower(trim($blockCode));

    if ($editor === 'logistics_group' || $code === 'logistics.services') { return 'logistics_services'; }
    if ($editor === 'contact_group' || $code === 'wenzel.contact_group') { return 'contact_group'; }
    if ($editor === 'freight_spot' || $code === 'freight.spot') { return 'freight_spot'; }
    if ($editor === 'sea_freight' || $code === 'sea.freight') { return 'logistics_services'; }
    if ($editor === 'destination' || $code === 'route.destinations') { return 'destinationen'; }
    if ($code === 'wenzel.contact_placeholder') { return 'company_contact'; }
    if ($code === 'wenzel.contact_persons_placeholder') { return 'contact_persons'; }
    if ($code === 'wenzel.booking_contact_placeholder') { return 'booking_contact'; }

    return '';
}

function offer_block_normalize_group_code(PDO $pdo, string $requestedGroupCode, string $editorKind = '', string $blockCode = ''): string {
    $required = offer_block_required_group_code($editorKind, $blockCode);
    if ($required !== '') { return $required; }

    $requested = trim($requestedGroupCode);
    if ($requested !== '') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_groups WHERE code=:code AND is_active=1');
        $stmt->execute([':code'=>$requested]);
        if ((int)$stmt->fetchColumn() > 0) { return $requested; }
    }

    return 'terms';
}

function offer_block_sync_derived_fachtypen(PDO $pdo): int {
    if (!db_table_exists($pdo, 'offer_blocks') || !db_column_exists('offer_blocks', 'block_type')) { return 0; }
    $rows = $pdo->query('SELECT id, group_code, code, block_type, config_json FROM offer_blocks')->fetchAll();
    $stmt = $pdo->prepare('UPDATE offer_blocks SET block_type=:block_type, updated_at=NOW() WHERE id=:id');
    $changed = 0;
    foreach ($rows as $row) {
        $cfg = \App\Services\OfferBlockDataService::config($row);
        $editor = (string)($cfg['editor'] ?? '');
        $derived = offer_block_derive_fachtyp((string)($row['group_code'] ?? ''), $editor, (string)($row['code'] ?? ''));
        if ((string)($row['block_type'] ?? '') === $derived) { continue; }
        $stmt->execute([':block_type'=>$derived, ':id'=>(int)$row['id']]);
        $changed++;
    }
    return $changed;
}

function offer_block_fachtyp_label(string $type): string {
    return match ($type) {
        'content' => 'Inhalt',
        'freight' => 'Fracht',
        'surcharge' => 'Kosten/Zuschlag',
        'terms' => 'Bedingungen',
        default => 'Sonderbaustein',
    };
}

















function app_settings(): array { return Layout::settings(); }
function val(array $row, string $key, mixed $default = ''): mixed { return $row[$key] ?? $default; }
function checked(bool $state): string { return $state ? ' checked' : ''; }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function current_user_id(): ?int { return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null; }

function current_user_is_admin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    if ($uid <= 0) { return false; }
    try {
        if (method_exists(Auth::class, 'viewAsRoleId') && Auth::viewAsRoleId()) {
            $role = Auth::viewAsRole();
            $code = strtolower((string)($role['code'] ?? ''));
            $name = strtolower((string)($role['name'] ?? ''));
            return in_array($code, ['admin','superadmin','sysadmin'], true) || in_array($name, ['admin','superadmin','sysadmin'], true);
        }
        if (Auth::isSuperadmin($uid)) { return true; }
        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid AND (LOWER(r.code) IN ("admin","superadmin","sysadmin") OR LOWER(r.name) IN ("admin","superadmin","sysadmin")) LIMIT 1');
        $stmt->execute([':uid'=>$uid]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function current_user_is_superadmin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    return $uid > 0 && Auth::isSuperadmin($uid);
}

function current_user_is_sysadmin(): bool {
    $uid = (int)(current_user_id() ?? 0);
    return $uid > 0 && Auth::isSysadmin($uid);
}

function offer_block_soft_delete_supported(PDO $pdo): bool {
    return db_table_exists($pdo, 'offer_blocks') && db_column_exists('offer_blocks', 'deleted_at');
}

function offer_block_is_deleted(array $block): bool {
    return array_key_exists('deleted_at', $block) && !empty($block['deleted_at']);
}

function view_header(string $title = 'Wenzel Kalkulation'): void { Layout::htmlStart($title); }
function view_footer(): void { Layout::htmlEnd(); }
function login_logo_style(): string {
    $settings = Layout::settings();
    $h = (int)($settings['login_logo_height'] ?? 92);
    if ($h < 40 || $h > 260) { $h = 92; }
    $w = max(180, min(620, $h * 4));
    return 'height:'.$h.'px !important;width:auto !important;max-width:min(52vw,620px) !important;max-height:none !important;object-fit:contain;object-position:left center;display:block;flex:0 0 auto;';
}
function admin_nav(): void { Layout::nav(Auth::user()); }
function page_start(string $title, string $subtitle = ''): void { Layout::pageStart($title, $subtitle, Auth::user()); }
function page_back_action(string $href, string $label = 'Zurück'): void {
    $existing = trim((string)($GLOBALS['wenzel_page_header_aside_html'] ?? ''));
    $button = Ui::button($label, $href, 'secondary', 'arrow-left', ['class'=>'wc-page-header__back']);
    $GLOBALS['wenzel_page_header_aside_html'] = trim($button.' '.$existing);
}

function wenzel_admin_pagination_state(int $total, int $defaultPerPage = 25): array {
    $allowed = [25, 50, 100];
    $perPage = (int)($_GET['per_page'] ?? $defaultPerPage);
    if (!in_array($perPage, $allowed, true)) { $perPage = $defaultPerPage; }
    $page = max(1, (int)($_GET['page'] ?? 1));
    $pages = max(1, (int)ceil(max(0, $total) / max(1, $perPage)));
    if ($page > $pages) { $page = $pages; }
    $offset = ($page - 1) * $perPage;
    return ['total'=>$total,'per_page'=>$perPage,'page'=>$page,'pages'=>$pages,'offset'=>$offset,'allowed'=>$allowed];
}
function wenzel_admin_query_url(array $overrides = []): string {
    $base = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '/admin';
    $query = $_GET;
    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '') { unset($query[$key]); }
        else { $query[$key] = (string)$value; }
    }
    $qs = http_build_query($query);
    return $base . ($qs !== '' ? ('?' . $qs) : '');
}
function wenzel_admin_server_live_search_script(string $inputId, int $delayMs = 450): string {
    $inputJson = json_encode($inputId, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $delay = max(150, min(1500, $delayMs));
    return '<script>(function(){var input=document.getElementById('.$inputJson.');if(!input||!input.form)return;var form=input.form,timer=null,last=input.value||"",composing=false;function submitNow(){if(composing)return;window.clearTimeout(timer);var page=form.querySelector("input[name=page]");if(page)page.value="1";if((input.value||"")===last)return;last=input.value||"";if(form.requestSubmit)form.requestSubmit();else form.submit();}input.addEventListener("compositionstart",function(){composing=true;});input.addEventListener("compositionend",function(){composing=false;window.clearTimeout(timer);timer=window.setTimeout(submitNow,'.$delay.');});input.addEventListener("input",function(){window.clearTimeout(timer);timer=window.setTimeout(submitNow,'.$delay.');});input.addEventListener("keydown",function(ev){if(ev.key==="Enter"){ev.preventDefault();submitNow();}});})();</script>';
}
function wenzel_admin_pagination_controls(array $state): string {
    static $instance = 0;
    $instance++;
    $total = (int)($state['total'] ?? 0);
    $perPage = (int)($state['per_page'] ?? 25);
    $page = (int)($state['page'] ?? 1);
    $pages = (int)($state['pages'] ?? 1);
    $offset = (int)($state['offset'] ?? 0);
    $from = $total > 0 ? $offset + 1 : 0;
    $to = min($total, $offset + $perPage);
    $hidden = '';
    foreach ($_GET as $key => $value) {
        if (in_array((string)$key, ['page','per_page'], true)) { continue; }
        if (is_array($value)) { continue; }
        $hidden .= '<input type="hidden" name="'.e((string)$key).'" value="'.e((string)$value).'">';
    }
    $paginationSelectId = 'wc-pagination-size-' . $instance;
    $size = '<form method="get" class="w-pagination-size wc-pagination__size">'.$hidden.'<input type="hidden" name="page" value="1"><label for="'.e($paginationSelectId).'">Einträge pro Seite</label><select class="uk-select uk-form-small wc-pagination__select" id="'.e($paginationSelectId).'" name="per_page" onchange="this.form.submit()">';
    foreach (($state['allowed'] ?? [25,50,100]) as $option) {
        $size .= '<option value="'.(int)$option.'"'.selected((string)$perPage,(string)$option).'>'.(int)$option.'</option>';
    }
    $size .= '</select></form>';
    $links = '<nav class="w-pagination-links wc-pagination__links" aria-label="Seitennavigation">';
    $links .= $page > 1
        ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.e(wenzel_admin_query_url(['page'=>$page-1,'per_page'=>$perPage])).'" rel="prev"><span aria-hidden="true">‹</span><span>Zurück</span></a>'
        : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span aria-hidden="true">‹</span><span>Zurück</span></span>';
    $start = max(1, $page - 2); $end = min($pages, $page + 2);
    if ($start > 1) {
        $links .= '<a class="wc-pagination__link" href="'.e(wenzel_admin_query_url(['page'=>1,'per_page'=>$perPage])).'" aria-label="Seite 1">1</a>';
        if ($start > 2) { $links .= '<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>'; }
    }
    for ($i=$start; $i<=$end; $i++) {
        $links .= $i === $page
            ? '<span class="wc-pagination__link is-active" aria-current="page" aria-label="Seite '.(int)$i.'">'.(int)$i.'</span>'
            : '<a class="wc-pagination__link" href="'.e(wenzel_admin_query_url(['page'=>$i,'per_page'=>$perPage])).'" aria-label="Seite '.(int)$i.'">'.(int)$i.'</a>';
    }
    if ($end < $pages) {
        if ($end < $pages-1) { $links .= '<span class="w-pagination-ellipsis wc-pagination__ellipsis" aria-hidden="true">…</span>'; }
        $links .= '<a class="wc-pagination__link" href="'.e(wenzel_admin_query_url(['page'=>$pages,'per_page'=>$perPage])).'" aria-label="Seite '.(int)$pages.'">'.(int)$pages.'</a>';
    }
    $links .= $page < $pages
        ? '<a class="wc-pagination__link wc-pagination__link--direction" href="'.e(wenzel_admin_query_url(['page'=>$page+1,'per_page'=>$perPage])).'" rel="next"><span>Weiter</span><span aria-hidden="true">›</span></a>'
        : '<span class="wc-pagination__link wc-pagination__link--direction is-disabled" aria-disabled="true"><span>Weiter</span><span aria-hidden="true">›</span></span>';
    $links .= '</nav>';
    return '<div class="w-paginationbar wc-pagination"><div class="w-pagination-meta wc-pagination__meta" aria-live="polite">'.(int)$from.'–'.(int)$to.' von '.(int)$total.'</div>'.$size.$links.'</div>';
}

/**
 * Zentrale Filterzustände für Admin-Übersichten.
 *
 * Filter, Sortierung und Pagination werden in der serverseitigen Session je
 * Listenroute gespeichert. Dadurch bleiben sie auch nach Detailansicht,
 * Bearbeitung oder einer POST-Weiterleitung erhalten. Ein bewusster Reset
 * erfolgt über ?_filter_reset=1.
 */
function wenzel_admin_filter_memory_routes(): array
{
    $common = ['q','search','status','type','scope','page','per_page','sort','direction','initial','month','year','from','to'];
    $routes = [
        '/admin/customers' => ['q','status','initial','sort','direction','revenue_only','page','per_page'],
        '/admin/customer-contacts' => ['q','status','customer_id','page','per_page','sort','direction'],
        '/admin/customer-addresses' => ['q','type','customer_id','page','per_page','sort','direction'],
        '/admin/leads' => ['q','type','status','completion','responsible_user_id','scope','customer_id','offer_id','page','per_page'],
        '/admin/leads/calendar' => ['month','type','status','responsible_user_id','scope'],
        '/admin/leads/mail-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','page'],
        '/admin/leads/outlook-inbox' => ['connection_id','mailbox_id','folder_id','q','has_attachments','status','page'],
        '/admin/offers' => ['q','status','scope','offer_company_id','page','per_page','sort','direction'],
        '/admin/offers/cooperations' => ['q','customer_id','page','per_page'],
        '/admin/offers/trash' => ['q','status','page','per_page','sort','direction'],
        '/admin/offers/price-requests' => ['q','status','type','scope','customer_id','offer_id','page','per_page'],
        '/admin/tenders' => ['q','status','priority','owner_user_id','customer_id','page','per_page','sort','direction'],
        '/admin/users' => ['q','status','role','page','per_page','sort','direction'],
        '/admin/roles' => ['q','status','page','per_page'],
        '/admin/revenue' => ['period','from','to','source','customer_id','group_customer_id'],
        '/admin/revenue/overview' => ['period','from','to','source','customer_id','group_customer_id'],
        '/admin/revenue/bookings' => ['period','from','to','source','customer_id','group_customer_id','external_address_id','team','dispatcher','q','unmatched','warnings','import_file_id','page','per_page'],
        '/admin/revenue/mappings' => ['source','q','page','per_page'],
        '/admin/revenue/customer-mappings' => ['customer_id','source','q','page','per_page'],
        '/admin/revenue/imports' => ['status','source','q','page','per_page'],
        '/admin/revenue/profiles' => ['source','status','q','page','per_page'],
        '/admin/offers/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/admin/settings/blocks' => ['q','status','group_code','category_id','block_type','page','per_page'],
        '/admin/offers/block-templates' => ['q','status','freight_type','page','per_page'],
        '/admin/settings/block-templates' => ['q','status','freight_type','page','per_page'],
        '/admin/offers/services' => ['q','status','type','country','page','per_page'],
        '/admin/settings/services' => ['q','status','type','country','page','per_page'],
        '/admin/settings/service-categories' => ['edit','error','saved'],
        '/admin/settings/freight-costs' => ['country','q','status','page','per_page'],
        '/admin/offers/tariff-countries' => ['country','q','status','page','per_page'],
        '/admin/settings/tariff-countries' => ['country','q','status','page','per_page'],
        '/admin/offers/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/tariff-matrix' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/offers/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/matrix-admin' => ['tariff_set_id','set_id','country','zone_model_id','q','page','per_page'],
        '/admin/settings/zone-models' => ['country','q','status','page','per_page'],
        '/admin/settings/contacts' => ['q','status','department','role','page','per_page'],
        '/admin/offers/contacts' => ['q','status','department','role','page','per_page'],
        '/admin/settings/logging' => ['q','action','entity','date_from','date_to','before_id','per_page'],
    ];

    foreach ($routes as $route => $params) {
        $routes[$route] = array_values(array_unique(array_merge($common, $params)));
    }
    return $routes;
}

function wenzel_admin_filter_memory_sanitize(mixed $value): string|array|null
{
    if (is_array($value)) {
        $result = [];
        foreach (array_slice($value, 0, 50, true) as $key => $item) {
            if (is_array($item)) { continue; }
            $clean = trim((string)$item);
            if ($clean === '') { continue; }
            $result[(string)$key] = function_exists('mb_substr') ? mb_substr($clean, 0, 500) : substr($clean, 0, 500);
        }
        return $result ?: null;
    }
    if (is_object($value) || is_resource($value)) { return null; }
    $clean = trim((string)$value);
    if ($clean === '') { return null; }
    return function_exists('mb_substr') ? mb_substr($clean, 0, 1000) : substr($clean, 0, 1000);
}

/**
 * Die Angebotsübersicht besitzt fachlich getrennte Ansichten. Deren Filter
 * dürfen sich beim Wechsel zwischen „Alle“, „Meine“ und „Freigaben“ nicht
 * gegenseitig überschreiben.
 */
function wenzel_admin_filter_memory_storage_key(string $path, array $query): string
{
    if ($path !== '/admin/offers') { return $path; }

    $scope = trim(is_scalar($query['scope'] ?? null) ? (string)$query['scope'] : '');
    if (!in_array($scope, ['mine', 'approvals'], true)) { $scope = 'all'; }
    return $path.'|scope='.$scope;
}

/**
 * Liefert ausschließlich einen internen, bereinigten Rücksprung auf eine
 * freigegebene Admin-Liste. Ohne explizite URL wird der letzte Filterzustand
 * der Liste aus der Session verwendet.
 */
function wenzel_admin_list_return_url(mixed $candidate, array $allowedPaths, string $fallback): string
{
    $normalizePath = static function (string $path): string {
        $path = rtrim($path, '/');
        return $path === '' ? '/' : $path;
    };
    $allowedPaths = array_values(array_unique(array_map($normalizePath, $allowedPaths)));
    $fallback = $normalizePath($fallback);
    if (!in_array($fallback, $allowedPaths, true)) {
        $fallback = $allowedPaths[0] ?? '/admin';
    }

    $routes = wenzel_admin_filter_memory_routes();
    $raw = trim(is_scalar($candidate) ? (string)$candidate : '');
    $parts = $raw !== '' ? parse_url($raw) : false;
    $path = is_array($parts) ? $normalizePath((string)($parts['path'] ?? '')) : '';
    $isInternal = is_array($parts)
        && !isset($parts['scheme'])
        && !isset($parts['host'])
        && !isset($parts['user'])
        && !isset($parts['pass'])
        && in_array($path, $allowedPaths, true)
        && isset($routes[$path]);

    $query = [];
    if ($isInternal) {
        parse_str((string)($parts['query'] ?? ''), $query);
    } else {
        $path = $fallback;
        $memory = is_array($_SESSION['admin_filter_memory'] ?? null) ? $_SESSION['admin_filter_memory'] : [];
        $stored = $memory[$path] ?? [];
        if ($path === '/admin/offers') {
            $offerStates = array_filter(
                $memory,
                static fn(mixed $state, mixed $key): bool => is_string($key)
                    && str_starts_with($key, '/admin/offers|scope=')
                    && is_array($state),
                ARRAY_FILTER_USE_BOTH
            );
            if ($offerStates) {
                uasort($offerStates, static fn(array $a, array $b): int => ((int)($b['saved_at'] ?? 0)) <=> ((int)($a['saved_at'] ?? 0)));
                $stored = reset($offerStates) ?: $stored;
            }
        }
        $query = is_array($stored['query'] ?? null) ? $stored['query'] : [];
    }

    $allowed = array_flip($routes[$path] ?? []);
    $cleanQuery = [];
    foreach ($query as $key => $value) {
        if (!isset($allowed[(string)$key])) { continue; }
        $clean = wenzel_admin_filter_memory_sanitize($value);
        if ($clean !== null) { $cleanQuery[(string)$key] = $clean; }
    }
    return $path.($cleanQuery ? '?'.http_build_query($cleanQuery) : '');
}

function wenzel_admin_url_with_query(string $url, array $query): string
{
    $clean = [];
    foreach ($query as $key => $value) {
        $sanitized = wenzel_admin_filter_memory_sanitize($value);
        if ($sanitized !== null) { $clean[(string)$key] = $sanitized; }
    }
    if (!$clean) { return $url; }
    return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($clean);
}

function wenzel_admin_filter_memory_handle(string $path): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { return; }
    $normalized = rtrim($path, '/');
    if ($normalized === '') { $normalized = '/'; }
    $routes = wenzel_admin_filter_memory_routes();
    if (!isset($routes[$normalized])) { return; }

    $GLOBALS['wenzel_admin_filter_memory_route'] = $normalized;
    $allowed = array_flip($routes[$normalized]);
    $storeKey = 'admin_filter_memory';
    if (!isset($_SESSION[$storeKey]) || !is_array($_SESSION[$storeKey])) {
        $_SESSION[$storeKey] = [];
    }
    $memoryKey = wenzel_admin_filter_memory_storage_key($normalized, $_GET);

    if (isset($_GET['_filter_reset'])) {
        unset($_SESSION[$storeKey][$memoryKey]);
        $remaining = [];
        foreach ($_GET as $key => $value) {
            if ($key === '_filter_reset' || !isset($allowed[(string)$key])) { continue; }
            $clean = wenzel_admin_filter_memory_sanitize($value);
            if ($clean !== null) { $remaining[(string)$key] = $clean; }
        }
        if ($normalized === '/admin/offers' && !isset($remaining['scope'])) {
            $remaining['scope'] = 'all';
        }
        $target = $normalized . ($remaining ? ('?' . http_build_query($remaining)) : '');
        header('Location: ' . $target, true, 303);
        exit;
    }

    $filterState = [];
    $hasAllowedParameter = false;
    $hasFilterParameter = false;
    foreach ($_GET as $key => $value) {
        if (!isset($allowed[(string)$key])) { continue; }
        $hasAllowedParameter = true;
        if ($normalized !== '/admin/offers' || (string)$key !== 'scope') {
            $hasFilterParameter = true;
        }
        $clean = wenzel_admin_filter_memory_sanitize($value);
        if ($clean !== null) { $filterState[(string)$key] = $clean; }
    }

    // Ein Menülink wie /admin/offers?scope=mine wählt nur die Ansicht aus.
    // Er darf den zuvor darin gespeicherten Suchbegriff nicht löschen.
    if ($normalized === '/admin/offers' && $hasAllowedParameter && !$hasFilterParameter) {
        $saved = $_SESSION[$storeKey][$memoryKey]['query'] ?? null;

        // Bereits bestehende Sessions aus der Zeit vor den getrennten
        // Angebotsansichten einmalig weiterverwenden.
        if (!is_array($saved)) {
            $legacy = $_SESSION[$storeKey][$normalized] ?? null;
            $legacyQuery = is_array($legacy['query'] ?? null) ? $legacy['query'] : null;
            $requestedScope = str_replace('/admin/offers|scope=', '', $memoryKey);
            $legacyScope = trim(is_scalar($legacyQuery['scope'] ?? null) ? (string)$legacyQuery['scope'] : '');
            if ($legacyQuery && (($requestedScope === 'all' && !in_array($legacyScope, ['mine', 'approvals'], true)) || $legacyScope === $requestedScope)) {
                $saved = $legacyQuery;
                $_SESSION[$storeKey][$memoryKey] = [
                    'query' => $legacyQuery,
                    'saved_at' => (int)($legacy['saved_at'] ?? time()),
                ];
            }
        }

        if (is_array($saved) && $saved) {
            $merged = $saved;
            if (isset($filterState['scope'])) { $merged['scope'] = $filterState['scope']; }
            $targetQuery = http_build_query($merged);
            $currentQuery = http_build_query($filterState);
            if ($targetQuery !== '' && $targetQuery !== $currentQuery) {
                header('Location: '.$normalized.'?'.$targetQuery, true, 303);
                exit;
            }
        }
        return;
    }

    if ($hasAllowedParameter) {
        $_SESSION[$storeKey][$memoryKey] = [
            'query' => $filterState,
            'saved_at' => time(),
        ];
        // Begrenzung gegen unkontrolliertes Session-Wachstum.
        if (count($_SESSION[$storeKey]) > 60) {
            uasort($_SESSION[$storeKey], static fn(array $a, array $b): int => ((int)($a['saved_at'] ?? 0)) <=> ((int)($b['saved_at'] ?? 0)));
            while (count($_SESSION[$storeKey]) > 50) { array_shift($_SESSION[$storeKey]); }
        }
        if (isset($_GET['_filter_state_only'])) {
            http_response_code(204);
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            exit;
        }
        return;
    }

    $saved = $_SESSION[$storeKey][$memoryKey]['query'] ?? null;
    if (!is_array($saved) || !$saved) { return; }

    // Nicht-filterbezogene Hinweise (z. B. saved=1) bleiben erhalten.
    $merged = $saved;
    foreach ($_GET as $key => $value) {
        if ($key === '_filter_reset' || isset($allowed[(string)$key])) { continue; }
        $clean = wenzel_admin_filter_memory_sanitize($value);
        if ($clean !== null) { $merged[(string)$key] = $clean; }
    }
    $query = http_build_query($merged);
    if ($query === '') { return; }
    header('Location: ' . $normalized . '?' . $query, true, 303);
    exit;
}

function page_end(): void { Layout::pageEnd(); }
function alert_saved(): void { Ui::alertSaved(); }

function permission_category_label(string $category): string
{
    $labels = [
        'backend' => 'Backend',
        'customers' => 'Kunden',
        'offers' => 'Angebote',
        'settings' => 'Einstellungen',
        'users' => 'Benutzer & Rollen',
        'security' => 'Sicherheit',
        'system' => 'System',
        'blocks' => 'Bausteine & Preise',
        'communication' => 'Kommunikation',
        'newsletters' => 'Newsletter',
        'revenue' => 'Umsätze & Deckungsbeiträge',
    ];
    return $labels[$category] ?? ucfirst($category);
}

function status_label(string $status): string { return Ui::statusLabel($status); }

function require_login(): void { Auth::requireLogin(); }

function improvement_suggestion_sysadmin_recipients(PDO $pdo): array {
    $stmt = $pdo->query('SELECT DISTINCT LOWER(TRIM(u.email)) AS email
        FROM users u
        JOIN user_roles ur ON ur.user_id=u.id
        JOIN roles r ON r.id=ur.role_id
        WHERE u.status="active" AND (LOWER(r.code)="sysadmin" OR LOWER(r.name)="sysadmin") AND TRIM(COALESCE(u.email,""))<>""
        ORDER BY email');
    $recipients = [];
    foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : []) as $email) {
        $email = trim((string)$email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) { $recipients[$email] = $email; }
    }
    return array_values($recipients);
}

function improvement_suggestion_safe_page_url(string $url): string {
    $url = trim($url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) { return ''; }
    $parts = parse_url($url);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $requestHost = explode(':', $requestHost, 2)[0];
    return in_array($scheme, ['http','https'], true) && $host !== '' && $requestHost !== '' && hash_equals($requestHost, $host)
        ? $url
        : '';
}

function improvement_suggestion_safe_referrer_url(string $url): string {
    $url = trim($url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) { return ''; }
    $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
    return in_array($scheme, ['http','https'], true) ? $url : '';
}

function improvement_suggestion_reply_schema_ensure(PDO $pdo): void {
    if (db_table_exists($pdo, 'improvement_suggestion_replies')) { return; }
    $pdo->exec("CREATE TABLE IF NOT EXISTS improvement_suggestion_replies (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        suggestion_id BIGINT UNSIGNED NOT NULL,
        sender_user_id INT UNSIGNED NULL,
        sender_name VARCHAR(190) NULL,
        sender_email VARCHAR(190) NULL,
        recipient_email VARCHAR(190) NOT NULL,
        subject VARCHAR(190) NOT NULL,
        body_text MEDIUMTEXT NOT NULL,
        status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
        error_message TEXT NULL,
        sent_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        INDEX idx_improvement_suggestion_replies_suggestion (suggestion_id, created_at),
        INDEX idx_improvement_suggestion_replies_status (status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function improvement_suggestion_send_reply(PDO $pdo, array $suggestion, string $subject, string $message): array {
    $suggestionId = (int)($suggestion['id'] ?? 0);
    $recipient = strtolower(trim((string)($suggestion['user_email'] ?? '')));
    $subject = trim((string)(preg_replace('/[\r\n]+/u', ' ', $subject) ?? $subject));
    $message = trim($message);
    $replyId = 0;
    $sent = false;
    $error = '';
    $currentUser = Auth::user() ?: [];
    $senderUserId = (int)($currentUser['id'] ?? current_user_id() ?? 0);
    $senderName = trim((string)($currentUser['name'] ?? '')) ?: 'Systemadministration';
    $senderEmail = strtolower(trim((string)($currentUser['email'] ?? '')));

    try {
        if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Der Absender besitzt keine gültige E-Mail-Adresse.'); }
        if ($subject === '') { throw new RuntimeException('Bitte einen Betreff eingeben.'); }
        if (mb_strlen($subject, 'UTF-8') > 190) { throw new RuntimeException('Der Betreff darf höchstens 190 Zeichen enthalten.'); }
        if ($message === '') { throw new RuntimeException('Bitte eine Antwort eingeben.'); }
        if (mb_strlen($message, 'UTF-8') > 20000) { throw new RuntimeException('Die Antwort darf höchstens 20.000 Zeichen enthalten.'); }

        improvement_suggestion_reply_schema_ensure($pdo);
        $insertParams = [
            ':suggestion_id'=>$suggestionId,
            ':sender_user_id'=>$senderUserId > 0 ? $senderUserId : null,
            ':sender_name'=>$senderName,
            ':sender_email'=>filter_var($senderEmail, FILTER_VALIDATE_EMAIL) ? $senderEmail : null,
            ':recipient_email'=>$recipient,
            ':subject'=>$subject,
            ':body_text'=>$message,
        ];
        $insertSql = 'INSERT INTO improvement_suggestion_replies
            (suggestion_id,sender_user_id,sender_name,sender_email,recipient_email,subject,body_text,status,error_message,sent_at,created_at,updated_at)
            VALUES (:suggestion_id,:sender_user_id,:sender_name,:sender_email,:recipient_email,:subject,:body_text,"pending",NULL,NULL,NOW(),NOW())';
        if (method_exists($pdo, 'withoutAudit')) {
            $pdo->withoutAudit(function ($plainPdo) use ($insertSql, $insertParams, &$replyId): void {
                $insert = $plainPdo->prepare($insertSql);
                $insert->execute($insertParams);
                $replyId = (int)$plainPdo->lastInsertId();
            });
        } else {
            $insert = $pdo->prepare($insertSql);
            $insert->execute($insertParams);
            $replyId = (int)$pdo->lastInsertId();
        }
        if ($replyId <= 0) { throw new RuntimeException('Der Antwortversuch konnte nicht protokolliert werden.'); }

        $submitterName = trim((string)($suggestion['user_name'] ?? ''));
        $originalSubject = trim((string)($suggestion['subject'] ?? ''));
        $mailBody = '<div style="'.wenzel_mail_base_style('1.55').';max-width:760px">'
            .($submitterName !== '' ? '<p>Hallo '.e($submitterName).',</p>' : '')
            .'<div style="white-space:pre-wrap">'.nl2br(e($message)).'</div>'
            .'<p style="margin-top:24px;color:#667085"><strong>Ihre Meldung:</strong> #'.$suggestionId
            .($originalSubject !== '' ? ' · '.e($originalSubject) : '').'</p>'
            .'<p style="color:#667085">Freundliche Grüße<br>'.e($senderName).'<br>Wenzel WeConnect Systemadministration</p>'
            .'</div>';
        $fromEmail = trim((string)offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
        $replyTo = filter_var($senderEmail, FILTER_VALIDATE_EMAIL)
            ? $senderEmail
            : trim((string)offer_setting_value('offer_mail_reply_to', $fromEmail));
        $bcc = trim((string)offer_setting_value('offer_mail_archive_bcc', ''));
        if (!wenzel_send_mail_text($recipient, $subject, $mailBody, $fromEmail, $fromName, $replyTo, '', $bcc, true)) {
            throw new RuntimeException('Der konfigurierte Mailversand hat die Antwort nicht angenommen.');
        }

        $pdo->prepare('UPDATE improvement_suggestion_replies SET status="sent",error_message=NULL,sent_at=NOW(),updated_at=NOW() WHERE id=:id')
            ->execute([':id'=>$replyId]);
        $sent = true;
    } catch (Throwable $replyError) {
        $error = mb_substr($replyError->getMessage(), 0, 4000, 'UTF-8');
        if ($replyId > 0) {
            try {
                $pdo->prepare('UPDATE improvement_suggestion_replies SET status="failed",error_message=:error,sent_at=NULL,updated_at=NOW() WHERE id=:id')
                    ->execute([':error'=>$error, ':id'=>$replyId]);
            } catch (Throwable) {}
        }
        error_log('Improvement suggestion reply failed for #'.$suggestionId.': '.$error);
    }

    Audit::log(
        $sent ? 'improvement_suggestion.reply_sent' : 'improvement_suggestion.reply_failed',
        current_user_id(),
        'improvement_suggestion',
        (string)$suggestionId,
        ['reply_id'=>$replyId ?: null, 'recipient'=>$recipient, 'subject'=>$subject, 'error'=>$error]
    );
    return ['sent'=>$sent, 'reply_id'=>$replyId, 'recipient'=>$recipient, 'error'=>$error];
}

function improvement_suggestion_notify_sysadmins(PDO $pdo, array $suggestion): array {
    $suggestionId = (int)($suggestion['id'] ?? 0);
    $recipients = improvement_suggestion_sysadmin_recipients($pdo);
    $recipientText = implode(', ', $recipients);
    $error = '';
    $sent = false;
    try {
        if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
        if (!$recipients) { throw new RuntimeException('Es ist kein aktiver Sysadmin mit gültiger E-Mail-Adresse vorhanden.'); }
        $categoryLabels = ['improvement'=>'Verbesserung','bug'=>'Fehler','usability'=>'Bedienung','other'=>'Sonstiges'];
        $category = (string)($suggestion['category'] ?? 'improvement');
        $categoryLabel = $categoryLabels[$category] ?? 'Verbesserung';
        $subjectText = trim((string)($suggestion['subject'] ?? 'Verbesserungsvorschlag'));
        $senderName = trim((string)($suggestion['user_name'] ?? '')) ?: 'Unbekannter Benutzer';
        $senderEmail = trim((string)($suggestion['user_email'] ?? ''));
        $pageUrl = improvement_suggestion_safe_page_url((string)($suggestion['page_url'] ?? ''));
        $referrerUrl = improvement_suggestion_safe_referrer_url((string)($suggestion['referrer_url'] ?? ''));
        $detailUrl = wenzel_absolute_admin_url('/admin/settings/improvement-suggestions/show?id='.$suggestionId);
        $mailSubject = '[WeConnect #'.$suggestionId.'] '.$categoryLabel.': '.$subjectText;
        $mailBody = '<div style="'.wenzel_mail_base_style('1.55').';max-width:760px">'
            .'<h2 style="margin-top:0">Neuer Verbesserungsvorschlag</h2>'
            .'<p><strong>Kategorie:</strong> '.e($categoryLabel).'<br><strong>Erfasst von:</strong> '.e($senderName).($senderEmail !== '' ? ' &lt;'.e($senderEmail).'&gt;' : '').'<br><strong>Formularseite:</strong> '.($pageUrl !== '' ? '<a href="'.e($pageUrl).'">'.e($pageUrl).'</a>' : '—').'<br><strong>Vorherige Seite:</strong> '.($referrerUrl !== '' ? '<a href="'.e($referrerUrl).'">'.e($referrerUrl).'</a>' : 'nicht vom Browser übermittelt').'</p>'
            .'<div style="padding:14px 16px;background:#f5f7f9;border-radius:12px"><strong>'.e($subjectText).'</strong><div style="margin-top:8px">'.nl2br(e((string)($suggestion['description'] ?? ''))).'</div></div>'
            .'<p><strong>Screenshot:</strong> '.(!empty($suggestion['screenshot_path']) ? 'vorhanden' : 'nicht vorhanden').'</p>'
            .'<p><a href="'.e($detailUrl).'" style="display:inline-block;background:#82BC21;color:#111429;text-decoration:none;font-weight:800;padding:11px 16px;border-radius:9px">Vorschlag in WeConnect öffnen</a></p>'
            .'</div>';
        $fromEmail = trim((string)offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
        $replyTo = filter_var($senderEmail, FILTER_VALIDATE_EMAIL)
            ? $senderEmail
            : trim((string)offer_setting_value('offer_mail_reply_to', $fromEmail));
        if (!wenzel_send_mail_text($recipientText, $mailSubject, $mailBody, $fromEmail, $fromName, $replyTo, '', '', true)) {
            throw new RuntimeException('Der konfigurierte Mailversand hat die Nachricht nicht angenommen.');
        }
        $sent = true;
    } catch (Throwable $mailError) {
        $error = mb_substr($mailError->getMessage(), 0, 4000, 'UTF-8');
        error_log('Improvement suggestion notification failed for #'.$suggestionId.': '.$error);
    }

    if ($suggestionId > 0
        && db_column_exists('improvement_suggestions', 'notification_recipients')
        && db_column_exists('improvement_suggestions', 'notification_sent_at')
        && db_column_exists('improvement_suggestions', 'notification_error')) {
        $update = $pdo->prepare('UPDATE improvement_suggestions
            SET notification_recipients=:recipients,
                notification_sent_at='.($sent ? 'NOW()' : 'NULL').',
                notification_error=:error,
                updated_at=NOW()
            WHERE id=:id');
        $update->execute([
            ':recipients'=>$recipientText !== '' ? mb_substr($recipientText, 0, 2000, 'UTF-8') : null,
            ':error'=>$error !== '' ? $error : null,
            ':id'=>$suggestionId,
        ]);
    }
    Audit::log(
        $sent ? 'improvement_suggestion.notification_sent' : 'improvement_suggestion.notification_failed',
        current_user_id(),
        'improvement_suggestion',
        (string)$suggestionId,
        ['recipients'=>$recipients, 'error'=>$error]
    );
    return ['sent'=>$sent, 'recipients'=>$recipients, 'error'=>$error];
}

function improvement_suggestion_notify_submitter(PDO $pdo, array $suggestion): array {
    $suggestionId = (int)($suggestion['id'] ?? 0);
    $recipient = strtolower(trim((string)($suggestion['user_email'] ?? '')));
    $error = '';
    $sent = false;
    try {
        if ($suggestionId <= 0) { throw new RuntimeException('Verbesserungsvorschlag-ID fehlt.'); }
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Der einreichende Benutzer besitzt keine gültige E-Mail-Adresse.'); }
        $categoryLabels = ['improvement'=>'Verbesserung','bug'=>'Fehler','usability'=>'Bedienung','other'=>'Sonstiges'];
        $categoryLabel = $categoryLabels[(string)($suggestion['category'] ?? 'improvement')] ?? 'Verbesserung';
        $subjectText = trim((string)($suggestion['subject'] ?? 'Verbesserungsvorschlag'));
        $senderName = trim((string)($suggestion['user_name'] ?? ''));
        $mailSubject = '[WeConnect #'.$suggestionId.'] Eingangsbestätigung: '.$subjectText;
        $mailBody = '<div style="'.wenzel_mail_base_style('1.55').';max-width:760px">'
            .'<h2 style="margin-top:0">Vielen Dank für Ihren Verbesserungsvorschlag</h2>'
            .($senderName !== '' ? '<p>Hallo '.e($senderName).',</p>' : '')
            .'<p>Ihr Hinweis wurde erfolgreich in WeConnect erfasst und an die Systemadministration weitergeleitet.</p>'
            .'<p><strong>Referenz:</strong> #'.$suggestionId.'<br><strong>Kategorie:</strong> '.e($categoryLabel).'</p>'
            .'<div style="padding:14px 16px;background:#f5f7f9;border-radius:12px"><strong>'.e($subjectText).'</strong><div style="margin-top:8px">'.nl2br(e((string)($suggestion['description'] ?? ''))).'</div></div>'
            .'<p style="color:#667085">Bitte verwenden Sie die Referenz #'.$suggestionId.' bei Rückfragen.</p>'
            .'</div>';
        $fromEmail = trim((string)offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com'));
        $fromName = trim((string)offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')) ?: 'Wenzel Logistics';
        $replyTo = trim((string)offer_setting_value('offer_mail_reply_to', $fromEmail));
        if (!wenzel_send_mail_text($recipient, $mailSubject, $mailBody, $fromEmail, $fromName, $replyTo, '', '', true)) {
            throw new RuntimeException('Der konfigurierte Mailversand hat die Eingangsbestätigung nicht angenommen.');
        }
        $sent = true;
    } catch (Throwable $mailError) {
        $error = mb_substr($mailError->getMessage(), 0, 4000, 'UTF-8');
        error_log('Improvement suggestion submitter confirmation failed for #'.$suggestionId.': '.$error);
    }

    if ($suggestionId > 0
        && db_column_exists('improvement_suggestions', 'confirmation_recipient')
        && db_column_exists('improvement_suggestions', 'confirmation_sent_at')
        && db_column_exists('improvement_suggestions', 'confirmation_error')) {
        $update = $pdo->prepare('UPDATE improvement_suggestions
            SET confirmation_recipient=:recipient,
                confirmation_sent_at='.($sent ? 'NOW()' : 'NULL').',
                confirmation_error=:error,
                updated_at=NOW()
            WHERE id=:id');
        $update->execute([
            ':recipient'=>$recipient !== '' ? mb_substr($recipient, 0, 190, 'UTF-8') : null,
            ':error'=>$error !== '' ? $error : null,
            ':id'=>$suggestionId,
        ]);
    }
    Audit::log(
        $sent ? 'improvement_suggestion.confirmation_sent' : 'improvement_suggestion.confirmation_failed',
        current_user_id(),
        'improvement_suggestion',
        (string)$suggestionId,
        ['recipient'=>$recipient, 'error'=>$error]
    );
    return ['sent'=>$sent, 'recipient'=>$recipient, 'error'=>$error];
}

function serve_login_logo_cropped_svg(string $file): void {
    if (!is_file($file)) { http_response_code(404); exit; }
    $svg = file_get_contents($file);
    if ($svg === false) { http_response_code(404); exit; }
    // Das ausgelieferte Wenzel-Logo hat eine quadratische 1190er ViewBox,
    // während das eigentliche Logo nur mittig in einem schmalen Bereich liegt.
    // Für die Login-Seite wird deshalb nur der tatsächliche Logo-Bereich ausgeliefert.
    $svg = preg_replace('/<svg\b([^>]*)viewBox="[^"]*"/i', '<svg$1viewBox="450 556 300 78"', $svg, 1);
    if ($svg === null) { $svg = file_get_contents($file) ?: ''; }
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=300');
    echo $svg;
    exit;
}


function wenzel_auth_m365_redirect_uri(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = Env::get('APP_URL', $scheme . '://' . $host);
    return rtrim($base, '/') . '/admin/login/microsoft/callback';
}

function wenzel_auth_m365_tenant(): string {
    $tenant = trim((string)offer_setting_value('auth_m365_tenant_id', 'common'));
    return $tenant !== '' ? $tenant : 'common';
}

function wenzel_auth_m365_scope(): string {
    return 'openid email profile User.Read';
}

function wenzel_auth_m365_is_enabled(): bool {
    return offer_setting_value('auth_m365_enabled', '0') === '1';
}

function wenzel_auth_m365_allowed_domain(string $email): bool {
    $domainsRaw = trim((string)offer_setting_value('auth_m365_allowed_domains', ''));
    if ($domainsRaw === '') { return true; }
    $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
    if ($domain === '') { return false; }
    $allowed = array_filter(array_map(static fn($v) => strtolower(trim($v)), preg_split('/[,;\s]+/', $domainsRaw) ?: []));
    return in_array($domain, $allowed, true);
}

function wenzel_auth_m365_exchange_code(string $code): array {
    $clientId = trim((string)offer_setting_value('auth_m365_client_id', ''));
    $clientSecret = (string)offer_setting_value('auth_m365_client_secret', '');
    if ($clientId === '' || $clientSecret === '') { throw new RuntimeException('Microsoft Login ist nicht vollständig konfiguriert.'); }
    return wenzel_http_post_form('https://login.microsoftonline.com/'.wenzel_auth_m365_tenant().'/oauth2/v2.0/token', [
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => wenzel_auth_m365_redirect_uri(),
        'scope' => wenzel_auth_m365_scope(),
    ]);
}

function wenzel_auth_m365_find_user_by_email(string $email): ?array {
    $email = strtolower(trim($email));
    if ($email === '') { return null; }
    $pdo = Database::pdo();
    $cols = db_table_columns($pdo, 'users');

    // PDO mit ATTR_EMULATE_PREPARES=false erlaubt denselben benannten Parameter
    // in einem Statement nicht mehrfach. Daher getrennte Placeholder verwenden.
    $where = 'LOWER(email)=:email_primary';
    $params = [':email_primary' => $email];
    if (isset($cols['m365_email'])) {
        $where .= ' OR LOWER(m365_email)=:email_m365';
        $params[':email_m365'] = $email;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE ('.$where.') AND status="active" LIMIT 1');
    $stmt->execute($params);
    $user = $stmt->fetch();
    return $user ?: null;
}

function wenzel_auth_m365_record_login(array $user, string $email, array $graphUser = []): void {
    $pdo = Database::pdo();
    $cols = db_table_columns($pdo, 'users');
    $sets = ['last_login_at=NOW()', 'last_login_ip=:ip', 'failed_login_count=0', 'updated_at=NOW()'];
    $params = [':ip'=>$_SERVER['REMOTE_ADDR'] ?? null, ':id'=>(int)$user['id']];
    if (isset($cols['m365_email'])) { $sets[]='m365_email=:m365_email'; $params[':m365_email']=$email; }
    if (isset($cols['m365_last_login_at'])) { $sets[]='m365_last_login_at=NOW()'; }
    if (isset($cols['m365_display_name'])) { $sets[]='m365_display_name=:m365_display_name'; $params[':m365_display_name']=(string)($graphUser['displayName'] ?? ''); }
    $pdo->prepare('UPDATE users SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
}

/**
 * Prueft, ob fuer diesen Nutzer Geraete-Authentifizierung erforderlich ist,
 * BEVOR eine Session vergeben wird. Muss von JEDEM Login-Weg aufgerufen werden
 * (Passwort, 2FA, Microsoft 365 OAuth) - sonst laesst sich die Pruefung durch
 * Wahl eines anderen Login-Wegs umgehen. Gibt einen Redirect-Pfad zurueck,
 * wenn der Login-Vorgang unterbrochen werden muss, sonst null.
 */
function wenzel_device_pairing_required_redirect(array $user): ?string {
    $deviceRequired = !empty($user['device_pairing_required']) && (string)$user['device_pairing_required'] !== '0';
    if (!$deviceRequired) { return null; }
    $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
    if ($clientIp !== '' && TrustedNetworkService::isTrusted($clientIp)) {
        unset($_SESSION['pre_device_user_id']);
        $_SESSION['device_trusted_network_ip'] = $clientIp;
        try { Audit::log('login.device_trusted_network_bypass', (int)$user['id'], 'users', (string)$user['id'], ['ip'=>$clientIp]); } catch (Throwable) {}
        return null;
    }

    $stmt = Database::pdo()->prepare('SELECT 1 FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL LIMIT 1');
    $stmt->execute([':uid' => (int)$user['id']]);
    if (!$stmt->fetchColumn()) {
        Audit::log('login.device_required_blocked', (int)$user['id']);
        return '/admin/login/?device_error=' . rawurlencode('Für dieses Konto ist eine Geräte-Registrierung erforderlich. Bitte einen Administrator um einen Registrierungslink bitten.');
    }

    unset($_SESSION['pre_2fa_user_id']);
    $_SESSION['pre_device_user_id'] = (int)$user['id'];
    return '/admin/device-verify/';
}

function wenzel_auth_m365_complete_login(array $user, string $email, array $graphUser = []): void {
    if (session_status() === PHP_SESSION_ACTIVE) { @session_regenerate_id(true); }
    $userId = (int)$user['id'];
    $twoFactorEnabled = !empty($user['two_factor_enabled']) && (string)$user['two_factor_enabled'] !== '0';
    if ($twoFactorEnabled) {
        unset(
            $_SESSION['user_id'],
            $_SESSION['2fa_passed'],
            $_SESSION['pre_device_user_id'],
            $_SESSION['device_credential_id'],
            $_SESSION['browser_test_access_id'],
            $_SESSION['browser_test_access_bound_ip'],
            $_SESSION['browser_test_access_session_expires_at']
        );
        $_SESSION['pre_2fa_user_id'] = $userId;
        $_SESSION['2fa_attempts'] = 0;
        Audit::log('login.microsoft_2fa_required', $userId, 'users', (string)$userId, ['email'=>$email]);
        redirect('/admin/2fa/');
    }

    $deviceRedirect = wenzel_device_pairing_required_redirect($user);
    if ($deviceRedirect !== null) { redirect($deviceRedirect); }

    unset(
        $_SESSION['pre_2fa_user_id'],
        $_SESSION['device_credential_id'],
        $_SESSION['browser_test_access_id'],
        $_SESSION['browser_test_access_bound_ip'],
        $_SESSION['browser_test_access_session_expires_at']
    );
    $_SESSION['user_id'] = $userId;
    $_SESSION['2fa_passed'] = true;
    Audit::log('login.microsoft_success', $userId, 'users', (string)$userId, ['email'=>$email]);
}

function wenzel_after_login_redirect_path(string $default = '/admin'): string {
    $intendedUrl = Auth::consumeIntendedUrl('');
    if ($intendedUrl !== '') {
        return $intendedUrl;
    }
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0 || !Auth::can('customers.edit')) {
        return $default;
    }
    try {
        $mailStatus = wenzel_m365_mail_status(Database::pdo(), $userId, true);
        if (empty($mailStatus['ok'])) {
            return '/admin/leads/mail-accounts?mail_status='.rawurlencode((string)($mailStatus['reason'] ?? 'required'));
        }
    } catch (Throwable $e) {
        return '/admin/leads/mail-accounts?mail_status=reconnect';
    }
    return $default;
}


function wenzel_ensure_dashboard_cache_table(PDO $pdo): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `dashboard_fuel_price_cache` (
          `cache_key` varchar(80) NOT NULL,
          `source_url` varchar(500) NOT NULL,
          `fetched_at` datetime DEFAULT NULL,
          `status` varchar(20) NOT NULL DEFAULT 'ok',
          `error_message` text DEFAULT NULL,
          `payload_json` longtext NOT NULL,
          `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`cache_key`),
          KEY `idx_dashboard_fuel_price_fetched_at` (`fetched_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { error_log('Dashboard cache table ensure failed: '.$e->getMessage()); }
}

function wenzel_parse_bmwet_fuel_price_number(string $value): float {
    $normalized = str_replace([' ', "\xc2\xa0"], '', trim($value));
    $normalized = str_replace('.', '', $normalized);
    $normalized = str_replace(',', '.', $normalized);
    return is_numeric($normalized) ? (float)$normalized : 0.0;
}

function wenzel_format_fuel_price(mixed $value): string {
    $number = is_numeric($value) ? (float)$value : wenzel_parse_bmwet_fuel_price_number((string)$value);
    return number_format($number, 3, ',', '.') . ' EUR';
}

function wenzel_fetch_bmwet_fuel_prices(string $sourceUrl): array {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => "User-Agent: WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)\r\nAccept: text/html,application/xhtml+xml\r\nAccept-Language: de-AT,de;q=0.9\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $html = @file_get_contents($sourceUrl, false, $context);
    if (!is_string($html) || trim($html) === '') {
        throw new RuntimeException('BMWET-Seite konnte nicht geladen werden.');
    }
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    $pos = mb_stripos($text, 'Treibstoffpreise aktuell');
    if ($pos === false) { $pos = mb_stripos($text, 'Treibstoffpreise'); }
    $section = $pos !== false ? mb_substr($text, $pos, 12000) : $text;

    $pattern = '/(\d{2}\.\d{2}\.\d{4})\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)/u';
    if (!preg_match_all($pattern, $section, $matches, PREG_SET_ORDER)) {
        throw new RuntimeException('BMWET-Treibstoffpreistabelle konnte nicht erkannt werden.');
    }

    $rows = [];
    foreach ($matches as $match) {
        $rows[] = [
            'date' => $match[1],
            'diesel' => wenzel_parse_bmwet_fuel_price_number($match[2]),
            'eurosuper' => wenzel_parse_bmwet_fuel_price_number($match[3]),
            'super_plus' => wenzel_parse_bmwet_fuel_price_number($match[4]),
            'heating_oil_2000' => wenzel_parse_bmwet_fuel_price_number($match[5]),
            'heating_oil_station' => wenzel_parse_bmwet_fuel_price_number($match[6]),
        ];
        if (count($rows) >= 14) { break; }
    }
    if (!$rows) {
        throw new RuntimeException('Keine Treibstoffpreise auf der BMWET-Seite gefunden.');
    }
    return $rows;
}

function wenzel_dashboard_fuel_prices(PDO $pdo, bool $forceRefresh = false): array {
    $sourceUrl = 'https://www.bmwet.gv.at/Themen/Energie/kosten.html';
    $cacheKey = 'bmwet_treibstoffpreise';
    $cacheTable = 'dashboard_fuel_price_cache';
    $now = time();
    $cached = null;

    wenzel_ensure_dashboard_cache_table($pdo);

    try {
        $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:k LIMIT 1');
        $stmt->execute([':k' => $cacheKey]);
        $cached = $stmt->fetch() ?: null;
    } catch (Throwable) { $cached = null; }

    if ($cached) {
        $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
        $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
        if (!$forceRefresh && $fetchedTs > 0 && ($now - $fetchedTs) < 3600 && is_array($payload) && !empty($payload['rows'])) {
            return [
                'rows' => $payload['rows'],
                'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                'is_stale' => false,
                'error' => null,
            ];
        }
    }

    try {
        $rows = wenzel_fetch_bmwet_fuel_prices($sourceUrl);
        $payload = json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key, source_url, fetched_at, status, error_message, payload_json, created_at, updated_at) VALUES (:k,:u,NOW(),'ok',NULL,:p,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url), fetched_at=VALUES(fetched_at), status='ok', error_message=NULL, payload_json=VALUES(payload_json), updated_at=NOW()");
        $stmt->execute([':k' => $cacheKey, ':u' => $sourceUrl, ':p' => $payload]);
        return [
            'rows' => $rows,
            'source_url' => $sourceUrl,
            'fetched_at' => date('Y-m-d H:i:s'),
            'is_stale' => false,
            'error' => null,
        ];
    } catch (Throwable $e) {
        if ($cached) {
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            try {
                $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error', error_message=:err, updated_at=NOW() WHERE cache_key=:k");
                $stmt->execute([':err' => mb_substr($e->getMessage(), 0, 500), ':k' => $cacheKey]);
            } catch (Throwable) {}
            if (is_array($payload) && !empty($payload['rows'])) {
                return [
                    'rows' => $payload['rows'],
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => true,
                    'error' => $e->getMessage(),
                ];
            }
        }
        return [
            'rows' => [],
            'source_url' => $sourceUrl,
            'fetched_at' => null,
            'is_stale' => true,
            'error' => $e->getMessage(),
        ];
    }
}

function wenzel_render_dashboard_fuel_price_table(array $fuelData, bool $canRefresh = false, string $refreshHref = '/admin?fuel_refresh=1#treibstoffpreise', int $maxRows = 5, bool $showDetailLink = true): void {
    $rows = is_array($fuelData['rows'] ?? null) ? $fuelData['rows'] : [];
    $sourceUrl = (string)($fuelData['source_url'] ?? 'https://www.bmwet.gv.at/Themen/Energie/kosten.html');
    $fetchedAt = trim((string)($fuelData['fetched_at'] ?? ''));
    $isStale = !empty($fuelData['is_stale']);
    $error = trim((string)($fuelData['error'] ?? ''));

    echo '<div class="uk-margin-large-top" id="treibstoffpreise">';
    echo '<div class="w-section-head"><div><h2 class="uk-margin-remove">Treibstoffpreise aktuell</h2><div class="w-muted">BMWET-Daten · letzte 5 Wochen auf dem Dashboard</div></div><div class="w-actions">';
    if ($canRefresh) {
        echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($refreshHref).'"><span uk-icon="refresh"></span> Aktualisieren</a>';
    }
    if ($showDetailLink) {
        echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/tools/fuel-table"><span uk-icon="table"></span> Alle Treibstoffpreise</a>';
    }
    echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($sourceUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>';
    echo '</div></div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card">';
    if ($error !== '') {
        echo '<div class="uk-alert-warning uk-margin-remove-bottom" uk-alert><strong>Hinweis:</strong> '.e($error).($rows ? '<br>Es werden die zuletzt gespeicherten Werte angezeigt.' : '').'</div>';
    }
    if (!$rows) {
        echo '<div class="w-empty">Noch keine Treibstoffpreise im Cache vorhanden.</div></div></div>';
        return;
    }
    $meta = [];
    if ($fetchedAt !== '') { $meta[] = 'Zuletzt eingelesen: '.date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr'; }
    $meta[] = $isStale ? 'Cache älter als 1 Stunde / Fallback' : 'Cache aktuell';
    echo '<div class="uk-card-header"><div class="w-small w-muted">'.e(implode(' · ', $meta)).'</div></div>';
    echo '<div class="w-table-wrap"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Stichtag</th><th class="uk-text-right">Diesel</th><th class="uk-text-right">Eurosuper 95</th><th class="uk-text-right">Super Plus</th><th class="uk-text-right">Heizöl Extraleicht<br><span class="w-small w-muted">ab 2.000 Liter</span></th><th class="uk-text-right">Heizöl Extraleicht<br><span class="w-small w-muted">Tankstelle</span></th></tr></thead><tbody>';
    $count = 0;
    foreach ($rows as $row) {
        if ($maxRows > 0 && $count++ >= $maxRows) { break; }
        echo '<tr><td><strong>'.e((string)($row['date'] ?? '')).'</strong></td><td class="uk-text-right">'.e(wenzel_format_fuel_price($row['diesel'] ?? 0)).'</td><td class="uk-text-right">'.e(wenzel_format_fuel_price($row['eurosuper'] ?? 0)).'</td><td class="uk-text-right">'.e(wenzel_format_fuel_price($row['super_plus'] ?? 0)).'</td><td class="uk-text-right">'.e(wenzel_format_fuel_price($row['heating_oil_2000'] ?? 0)).'</td><td class="uk-text-right">'.e(wenzel_format_fuel_price($row['heating_oil_station'] ?? 0)).'</td></tr>';
    }
    echo '</tbody></table></div>';
    echo '<div class="uk-card-footer w-small w-muted">Quelle: Bundesministerium für Wirtschaft, Energie und Tourismus · Werte werden serverseitig gecacht und frühestens nach 60 Minuten erneut eingelesen.</div>';
    echo '</div></div>';
}

function wenzel_parse_ecb_decimal(mixed $value): float {
    $raw = trim((string)$value);
    $raw = str_replace(',', '.', $raw);
    return is_numeric($raw) ? (float)$raw : 0.0;
}

function wenzel_format_exchange_rate(mixed $value, int $decimals = 4): string {
    $number = is_numeric($value) ? (float)$value : wenzel_parse_ecb_decimal($value);
    if ($number <= 0) { return '—'; }
    return number_format($number, $decimals, ',', '.');
}

function wenzel_fetch_ecb_usd_eur_rate(string $sourceUrl): array {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => "User-Agent: WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)\r\nAccept: application/xml,text/xml,*/*\r\nAccept-Language: de-AT,de;q=0.9\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);
    $xml = @file_get_contents($sourceUrl, false, $context);
    if (!is_string($xml) || trim($xml) === '') {
        throw new RuntimeException('EZB-Wechselkursdatei konnte nicht geladen werden.');
    }
    if (!preg_match('/<Cube[^>]+time=["\']([^"\']+)["\']/i', $xml, $dateMatch)) {
        throw new RuntimeException('EZB-Stichtag konnte nicht erkannt werden.');
    }
    if (!preg_match('/<Cube[^>]+currency=["\']USD["\'][^>]+rate=["\']([^"\']+)["\']/i', $xml, $rateMatch)) {
        throw new RuntimeException('USD-Kurs konnte in der EZB-Datei nicht erkannt werden.');
    }
    $eurToUsd = wenzel_parse_ecb_decimal($rateMatch[1]);
    if ($eurToUsd <= 0) {
        throw new RuntimeException('USD-Kurs aus der EZB-Datei ist ungültig.');
    }
    return [
        'date' => (string)$dateMatch[1],
        'eur_to_usd' => $eurToUsd,
        'usd_to_eur' => 1 / $eurToUsd,
    ];
}

function wenzel_dashboard_usd_eur_rate(PDO $pdo, bool $forceRefresh = false): array {
    $sourceUrl = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    $cacheKey = 'ecb_usd_eur_rate';
    $cacheTable = 'dashboard_fuel_price_cache';
    $now = time();
    $cached = null;

    wenzel_ensure_dashboard_cache_table($pdo);

    try {
        $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:k LIMIT 1');
        $stmt->execute([':k' => $cacheKey]);
        $cached = $stmt->fetch() ?: null;
    } catch (Throwable) { $cached = null; }

    if ($cached) {
        $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
        $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
        if (!$forceRefresh && $fetchedTs > 0 && ($now - $fetchedTs) < 21600 && is_array($payload) && !empty($payload['rate'])) {
            return [
                'rate' => $payload['rate'],
                'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                'is_stale' => false,
                'error' => null,
            ];
        }
    }

    try {
        $rate = wenzel_fetch_ecb_usd_eur_rate($sourceUrl);
        $payload = json_encode(['rate' => $rate], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key, source_url, fetched_at, status, error_message, payload_json, created_at, updated_at) VALUES (:k,:u,NOW(),'ok',NULL,:p,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url), fetched_at=VALUES(fetched_at), status='ok', error_message=NULL, payload_json=VALUES(payload_json), updated_at=NOW()");
        $stmt->execute([':k' => $cacheKey, ':u' => $sourceUrl, ':p' => $payload]);
        return [
            'rate' => $rate,
            'source_url' => $sourceUrl,
            'fetched_at' => date('Y-m-d H:i:s'),
            'is_stale' => false,
            'error' => null,
        ];
    } catch (Throwable $e) {
        if ($cached) {
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            try {
                $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error', error_message=:err, updated_at=NOW() WHERE cache_key=:k");
                $stmt->execute([':err' => mb_substr($e->getMessage(), 0, 500), ':k' => $cacheKey]);
            } catch (Throwable) {}
            if (is_array($payload) && !empty($payload['rate'])) {
                return [
                    'rate' => $payload['rate'],
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => true,
                    'error' => $e->getMessage(),
                ];
            }
        }
        return [
            'rate' => null,
            'source_url' => $sourceUrl,
            'fetched_at' => null,
            'is_stale' => true,
            'error' => $e->getMessage(),
        ];
    }
}

function wenzel_render_dashboard_usd_eur_card(array $rateData, bool $canRefresh = false, string $refreshHref = '/admin?fx_refresh=1#dollarkurs-eur'): void {
    $rate = is_array($rateData['rate'] ?? null) ? $rateData['rate'] : [];
    $sourceUrl = (string)($rateData['source_url'] ?? 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
    $fetchedAt = trim((string)($rateData['fetched_at'] ?? ''));
    $isStale = !empty($rateData['is_stale']);
    $error = trim((string)($rateData['error'] ?? ''));
    $date = trim((string)($rate['date'] ?? ''));
    $eurToUsd = $rate['eur_to_usd'] ?? null;
    $usdToEur = $rate['usd_to_eur'] ?? null;
    $dateLabel = $date !== '' ? date('d.m.Y', strtotime($date) ?: time()) : '—';
    $fetchedLabel = $fetchedAt !== '' ? date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr' : '—';

    echo '<div class="uk-card uk-card-default uk-card-body w-card w-dashboard-fx-card" id="dollarkurs-eur">';
    echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap" style="gap:10px"><div><div class="w-kpi-label">Dollarkurs</div><h2 class="uk-margin-remove">EUR / USD</h2><div class="w-small w-muted"><strong>Quelle:</strong> Europäische Zentralbank (EZB) · <strong>Info vom:</strong> '.e($dateLabel).'</div></div><div class="w-actions">';
    if ($canRefresh) {
        echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($refreshHref).'"><span uk-icon="refresh"></span> Aktualisieren</a>';
    }
    echo '<a class="uk-button uk-button-default uk-button-small" href="'.e($sourceUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>';
    echo '</div></div>';
    if ($error !== '') {
        echo '<div class="uk-alert-warning uk-margin-small-top uk-margin-remove-bottom" uk-alert><strong>Hinweis:</strong> '.e($error).($rate ? '<br>Es wird der zuletzt gespeicherte Kurs angezeigt.' : '').'</div>';
    }
    if (!$rate) {
        echo '<div class="w-empty uk-margin-small-top">Noch kein Dollarkurs im Cache vorhanden.</div></div>';
        return;
    }
    echo '<div class="uk-grid-small uk-child-width-1-2@m uk-margin-top" uk-grid>';
    echo '<div><div class="w-soft uk-padding-small"><div class="w-small w-muted">1 EUR entspricht</div><div class="w-kpi-value">'.e(wenzel_format_exchange_rate($eurToUsd, 4)).' USD</div></div></div>';
    echo '<div><div class="w-soft uk-padding-small"><div class="w-small w-muted">1 USD entspricht</div><div class="w-kpi-value">'.e(wenzel_format_exchange_rate($usdToEur, 4)).' EUR</div></div></div>';
    echo '</div>';
    $meta = [];
    $meta[] = 'Quelle: Europäische Zentralbank (EZB)';
    $meta[] = 'Info vom: '.$dateLabel;
    $meta[] = 'Zuletzt eingelesen: '.$fetchedLabel;
    $meta[] = $isStale ? 'Fallback aus Cache' : 'Cache aktuell';
    echo '<div class="w-small w-muted uk-margin-small-top"><strong>Nachweis:</strong> '.e(implode(' · ', $meta)).'</div>';
    echo '</div>';
}


function wenzel_fetch_ecb_exchange_rates(string $sourceUrl): array {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'header' => "User-Agent: WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)\r\nAccept: application/xml,text/xml,*/*\r\nAccept-Language: de-AT,de;q=0.9\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $xml = @file_get_contents($sourceUrl, false, $context);
    if (!is_string($xml) || trim($xml) === '') {
        throw new RuntimeException('EZB-Wechselkursdatei konnte nicht geladen werden.');
    }
    if (!preg_match('/<Cube[^>]+time=["\']([^"\']+)["\']/i', $xml, $dateMatch)) {
        throw new RuntimeException('EZB-Stichtag konnte nicht erkannt werden.');
    }
    if (!preg_match_all('/<Cube[^>]+currency=["\']([A-Z]{3})["\'][^>]+rate=["\']([^"\']+)["\']/i', $xml, $matches, PREG_SET_ORDER)) {
        throw new RuntimeException('Wechselkurse konnten in der EZB-Datei nicht erkannt werden.');
    }
    $rates = ['EUR' => 1.0];
    foreach ($matches as $match) {
        $code = strtoupper(trim((string)($match[1] ?? '')));
        $rate = wenzel_parse_ecb_decimal($match[2] ?? 0);
        if ($code !== '' && $rate > 0) { $rates[$code] = $rate; }
    }
    ksort($rates, SORT_STRING);
    return ['date' => (string)$dateMatch[1], 'base' => 'EUR', 'rates' => $rates];
}

function wenzel_tools_exchange_rates(PDO $pdo, bool $forceRefresh = false): array {
    $sourceUrl = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    $cacheKey = 'ecb_all_exchange_rates';
    $cached = null;
    wenzel_ensure_dashboard_cache_table($pdo);
    try {
        $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:cache_key LIMIT 1');
        $stmt->execute([':cache_key' => $cacheKey]);
        $cached = $stmt->fetch() ?: null;
    } catch (Throwable) { $cached = null; }

    if ($cached) {
        $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
        $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
        if (!$forceRefresh && $fetchedTs > 0 && (time() - $fetchedTs) < 21600 && is_array($payload) && !empty($payload['rates'])) {
            return ['data'=>$payload, 'source_url'=>(string)($cached['source_url'] ?? $sourceUrl), 'fetched_at'=>(string)($cached['fetched_at'] ?? ''), 'is_stale'=>false, 'error'=>''];
        }
    }

    try {
        $data = wenzel_fetch_ecb_exchange_rates($sourceUrl);
        $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key,source_url,fetched_at,status,error_message,payload_json,created_at,updated_at) VALUES (:cache_key,:source_url,NOW(),'ok',NULL,:payload,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url),fetched_at=VALUES(fetched_at),status='ok',error_message=NULL,payload_json=VALUES(payload_json),updated_at=NOW()");
        $stmt->execute([':cache_key'=>$cacheKey, ':source_url'=>$sourceUrl, ':payload'=>$payload]);
        return ['data'=>$data, 'source_url'=>$sourceUrl, 'fetched_at'=>date('Y-m-d H:i:s'), 'is_stale'=>false, 'error'=>''];
    } catch (Throwable $e) {
        if ($cached) {
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            try {
                $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error',error_message=:error_message,updated_at=NOW() WHERE cache_key=:cache_key");
                $stmt->execute([':error_message'=>mb_substr($e->getMessage(), 0, 500), ':cache_key'=>$cacheKey]);
            } catch (Throwable) {}
            if (is_array($payload) && !empty($payload['rates'])) {
                return ['data'=>$payload, 'source_url'=>(string)($cached['source_url'] ?? $sourceUrl), 'fetched_at'=>(string)($cached['fetched_at'] ?? ''), 'is_stale'=>true, 'error'=>$e->getMessage()];
            }
        }
        return ['data'=>[], 'source_url'=>$sourceUrl, 'fetched_at'=>'', 'is_stale'=>true, 'error'=>$e->getMessage()];
    }
}

function wenzel_render_exchange_rate_tools(array $rateData, bool $canRefresh = false): void {
    $data = is_array($rateData['data'] ?? null) ? $rateData['data'] : [];
    $rates = is_array($data['rates'] ?? null) ? $data['rates'] : [];
    $sourceUrl = (string)($rateData['source_url'] ?? 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
    $fetchedAt = trim((string)($rateData['fetched_at'] ?? ''));
    $error = trim((string)($rateData['error'] ?? ''));
    $isStale = !empty($rateData['is_stale']);
    $date = trim((string)($data['date'] ?? ''));
    $dateLabel = $date !== '' ? date('d.m.Y', strtotime($date) ?: time()) : '—';
    $fetchedLabel = $fetchedAt !== '' ? date('d.m.Y H:i', strtotime($fetchedAt) ?: time()).' Uhr' : '—';

    echo '<div class="w-actionbar"><div><h2 class="w-card-title">EZB-Referenzkurse</h2><p class="w-card-subtitle">Basiswährung EUR · Stichtag '.e($dateLabel).' · serverseitig für sechs Stunden zwischengespeichert.</p></div><div class="w-actions">';
    if ($canRefresh) { echo '<a class="uk-button uk-button-default" href="/admin/tools/exchange-rates?refresh=1"><span uk-icon="refresh"></span> Aktualisieren</a>'; }
    echo '<a class="uk-button uk-button-default" href="'.e($sourceUrl).'" target="_blank" rel="noopener"><span uk-icon="link"></span> EZB-Quelle</a></div></div>';
    if ($error !== '') { echo '<div class="uk-alert-warning" uk-alert><strong>Hinweis:</strong> '.e($error).($rates ? '<br>Es werden die zuletzt gespeicherten Kurse angezeigt.' : '').'</div>'; }
    if (!$rates) { echo '<div class="w-empty">Noch keine Wechselkurse im Cache vorhanden.</div>'; return; }

    $preferred = ['USD'=>'US-Dollar', 'CHF'=>'Schweizer Franken', 'GBP'=>'Britisches Pfund', 'PLN'=>'Polnischer Złoty'];
    echo '<div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-4@l" uk-grid>';
    foreach ($preferred as $code=>$label) {
        $rate = (float)($rates[$code] ?? 0);
        echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-kpi-label">1 EUR in '.e($label).'</div><div class="w-kpi-value">'.e(wenzel_format_exchange_rate($rate, 4)).' '.e($code).'</div><div class="w-small w-muted">1 '.e($code).' = '.e($rate > 0 ? wenzel_format_exchange_rate(1 / $rate, 4) : '—').' EUR</div></div></div>';
    }
    echo '</div>';

    echo '<div class="uk-grid-large uk-child-width-1-2@l uk-margin-large-top" uk-grid><div><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-card-title">Währungsrechner</h3><p class="w-card-subtitle">Umrechnung mit den angezeigten EZB-Referenzkursen.</p><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-1"><label>Betrag</label><input class="uk-input" id="wCurrencyAmount" type="number" min="0" step="0.01" value="1"></div>';
    echo '<div class="uk-width-1-2@s"><label>Von</label><select class="uk-select" id="wCurrencyFrom">';
    foreach ($rates as $code=>$rate) { echo '<option value="'.e((string)$code).'"'.selected($code, 'EUR').'>'.e((string)$code).'</option>'; }
    echo '</select></div><div class="uk-width-1-2@s"><label>Nach</label><select class="uk-select" id="wCurrencyTo">';
    foreach ($rates as $code=>$rate) { echo '<option value="'.e((string)$code).'"'.selected($code, 'USD').'>'.e((string)$code).'</option>'; }
    echo '</select></div></div><div class="w-soft uk-padding-small uk-margin-top"><div class="w-small w-muted">Ergebnis</div><div class="w-kpi-value" id="wCurrencyResult">—</div></div><div class="w-small w-muted uk-margin-small-top">Referenzkurs, kein verbindlicher An- oder Verkaufskurs.</div></div></div>';

    echo '<div><div class="uk-card uk-card-default w-card w-table-card"><div class="uk-card-header"><h3 class="w-card-title uk-margin-remove">Alle verfügbaren Kurse</h3><div class="w-small w-muted">1 EUR entspricht dem angezeigten Fremdwährungsbetrag.</div></div><div class="w-table-wrap" style="max-height:480px;overflow:auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Währung</th><th class="uk-text-right">1 EUR</th><th class="uk-text-right">1 Einheit in EUR</th></tr></thead><tbody>';
    foreach ($rates as $code=>$rate) {
        $rate = (float)$rate;
        echo '<tr><td><strong>'.e((string)$code).'</strong></td><td class="uk-text-right">'.e(wenzel_format_exchange_rate($rate, 6)).'</td><td class="uk-text-right">'.e($rate > 0 ? wenzel_format_exchange_rate(1 / $rate, 6) : '—').'</td></tr>';
    }
    echo '</tbody></table></div><div class="uk-card-footer w-small w-muted">Stichtag: '.e($dateLabel).' · Eingelesen: '.e($fetchedLabel).' · '.e($isStale ? 'Fallback aus Cache' : 'Cache aktuell').'</div></div></div></div>';

    $json = json_encode($rates, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<script>(function(){const rates='.$json.';const amount=document.getElementById("wCurrencyAmount"),from=document.getElementById("wCurrencyFrom"),to=document.getElementById("wCurrencyTo"),result=document.getElementById("wCurrencyResult");function update(){const value=parseFloat(amount.value||"0"),fromRate=parseFloat(rates[from.value]||"0"),toRate=parseFloat(rates[to.value]||"0");if(!Number.isFinite(value)||fromRate<=0||toRate<=0){result.textContent="—";return;}const converted=(value/fromRate)*toRate;result.textContent=new Intl.NumberFormat("de-AT",{minimumFractionDigits:2,maximumFractionDigits:4}).format(converted)+" "+to.value;}[amount,from,to].forEach(function(el){el.addEventListener("input",update);el.addEventListener("change",update);});update();})();</script>';
}


function customer_vat_normalize(string $uid, string $fallbackCountry = ''): array {
    $raw = strtoupper(trim($uid));
    $raw = preg_replace('/[^A-Z0-9]/', '', $raw) ?: '';
    $country = strtoupper(substr($raw, 0, 2));
    $number = substr($raw, 2);

    if (!preg_match('/^[A-Z]{2}$/', $country)) {
        $country = strtoupper(substr(preg_replace('/[^A-Z]/', '', $fallbackCountry), 0, 2));
        $number = $raw;
    }

    // EU-VIES verwendet für Griechenland zwingend EL; Stammdaten führen häufig GR.
    if ($country === 'GR') { $country = 'EL'; }
    if ($country === 'UK') { $country = 'GB'; }
    if ($country === 'XI') { $country = 'XI'; }

    return [
        'country_code' => $country,
        'vat_number' => $number,
        'display' => $country.$number,
    ];
}

function customer_vat_syntax_check(string $uid, string $fallbackCountry = ''): array {
    $normalized = customer_vat_normalize($uid, $fallbackCountry);
    $display = (string)($normalized['display'] ?? '');
    $country = (string)($normalized['country_code'] ?? '');
    $number = (string)($normalized['vat_number'] ?? '');
    if (trim($uid) === '') {
        return ['valid'=>true, 'empty'=>true, 'checked'=>false, 'uid'=>'', 'message'=>'Keine UID eingegeben.'];
    }
    if (!preg_match('/^[A-Z]{2}$/', $country) || $number === '') {
        return ['valid'=>false, 'checked'=>true, 'uid'=>$display, 'message'=>'UID-Nummer enthält kein gültiges Länderkennzeichen.'];
    }
    $patterns = [
        'AT'=>'^U\d{8}$','BE'=>'^0?\d{9}$','BG'=>'^\d{9,10}$','CY'=>'^\d{8}[A-Z]$',
        'CZ'=>'^\d{8,10}$','DE'=>'^\d{9}$','DK'=>'^\d{8}$','EE'=>'^\d{9}$',
        'ES'=>'^[A-Z0-9]\d{7}[A-Z0-9]$','FI'=>'^\d{8}$','FR'=>'^[A-Z0-9]{2}\d{9}$',
        'EL'=>'^\d{9}$','HR'=>'^\d{11}$','HU'=>'^\d{8}$','IE'=>'^[A-Z0-9]{7,9}$',
        'IT'=>'^\d{11}$','LT'=>'^(?:\d{9}|\d{12})$','LU'=>'^\d{8}$','LV'=>'^\d{11}$',
        'MT'=>'^\d{8}$','NL'=>'^\d{9}B\d{2}$','PL'=>'^\d{10}$','PT'=>'^\d{9}$',
        'RO'=>'^\d{2,10}$','SE'=>'^\d{12}$','SI'=>'^\d{8}$','SK'=>'^\d{10}$',
        'GB'=>'^(?:\d{9}|\d{12}|GD\d{3}|HA\d{3})$','XI'=>'^(?:\d{9}|\d{12})$',
        'CH'=>'^E\d{9}(?:MWST|TVA|IVA)?$',
    ];
    if (isset($patterns[$country]) && !preg_match('/'.$patterns[$country].'/', $number)) {
        return ['valid'=>false, 'checked'=>true, 'uid'=>$display, 'message'=>'UID-Nummer entspricht nicht dem erwarteten Format für '.$country.'.'];
    }

    $checksumValid = null;
    if ($country === 'AT' && preg_match('/^U(\d{8})$/', $number, $m)) {
        $digits = array_map('intval', str_split($m[1]));
        $sum = 0;
        for ($i = 0; $i < 7; $i++) {
            $value = $digits[$i] * (($i % 2 === 1) ? 2 : 1);
            $sum += intdiv($value, 10) + ($value % 10);
        }
        $checksumValid = ((10 - (($sum + 4) % 10)) % 10) === $digits[7];
    } elseif ($country === 'DE' && preg_match('/^\d{9}$/', $number)) {
        $digits = array_map('intval', str_split($number));
        $product = 10;
        for ($i = 0; $i < 8; $i++) {
            $sum = ($digits[$i] + $product) % 10;
            if ($sum === 0) { $sum = 10; }
            $product = (2 * $sum) % 11;
        }
        $checksumValid = ((11 - $product) % 10) === $digits[8];
    } elseif ($country === 'NL' && preg_match('/^(\d{9})B\d{2}$/', $number, $m)) {
        $digits = array_map('intval', str_split($m[1]));
        $sum = 0;
        for ($i = 0; $i < 8; $i++) { $sum += $digits[$i] * (9 - $i); }
        $check = $sum % 11;
        $checksumValid = $check < 10 && $check === $digits[8];
    }
    if ($checksumValid === false) {
        return ['valid'=>false, 'checked'=>true, 'uid'=>$display, 'message'=>'UID-Nummer kann formal nicht stimmen: Prüfziffer ist ungültig.'];
    }

    return [
        'valid'=>true,
        'checked'=>$checksumValid !== null,
        'uid'=>$display,
        'message'=>$checksumValid === true ? 'UID-Nummer ist formal plausibel.' : 'UID-Format ist plausibel; für dieses Land ist keine lokale Prüfzifferprüfung hinterlegt.',
    ];
}

function customer_uid_duplicate_lookup(PDO $pdo, string $uid, string $fallbackCountry = '', ?int $excludeCustomerId = null): ?array {
    $normalized = customer_vat_normalize($uid, $fallbackCountry);
    $needle = trim((string)($normalized['display'] ?? ''));
    if ($needle === '' || strlen($needle) < 4) { return null; }
    if (!db_table_exists($pdo, 'customers')) { return null; }
    $cols = db_table_columns($pdo, 'customers');
    if (!isset($cols['uid_number'])) { return null; }

    $select = ['id', 'name', 'uid_number'];
    foreach (['main_customer_number', 'country_code', 'status'] as $optionalColumn) {
        if (isset($cols[$optionalColumn])) { $select[] = $optionalColumn; }
    }
    $sql = 'SELECT `'.implode('`,`', array_map(static fn($c) => str_replace('`', '``', $c), $select)).'` FROM customers WHERE uid_number IS NOT NULL AND TRIM(uid_number) <> ' . "''";
    $params = [];
    if ($excludeCustomerId !== null && $excludeCustomerId > 0 && isset($cols['id'])) {
        $sql .= ' AND id <> :exclude_customer_id';
        $params[':exclude_customer_id'] = $excludeCustomerId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        $rowCountry = (string)($row['country_code'] ?? $fallbackCountry);
        $candidate = customer_vat_normalize((string)($row['uid_number'] ?? ''), $rowCountry);
        if (trim((string)($candidate['display'] ?? '')) === $needle) {
            $row['uid_normalized'] = $needle;
            return $row;
        }
    }
    return null;
}

function customer_vies_extract_tag(string $xml, string $tag): string {
    if (preg_match('/<(?:\w+:)?'.preg_quote($tag, '/').'\b[^>]*>(.*?)<\/(?:\w+:)?'.preg_quote($tag, '/').'>/is', $xml, $m)) {
        return html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
    return '';
}

function wenzel_hmrc_vat_crypto_key(): string {
    return hash('sha256', wenzel_customer_request_access_crypto_key().'|wenzel-hmrc-vat-v1', true);
}

function wenzel_hmrc_vat_encrypt(string $plain): string {
    if ($plain === '') { return ''; }
    if (!function_exists('openssl_encrypt')) {
        throw new RuntimeException('OpenSSL ist für die sichere HMRC-Zugangsdatenverwaltung erforderlich.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', wenzel_hmrc_vat_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-hmrc-vat');
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('HMRC-Zugangsdaten konnten nicht verschlüsselt werden.');
    }
    return 'v1.'.rtrim(strtr(base64_encode($iv.$tag.$cipher), '+/', '-_'), '=');
}

function wenzel_hmrc_vat_decrypt(string $payload): string {
    $payload = trim($payload);
    if ($payload === '') { return ''; }
    if (!str_starts_with($payload, 'v1.')) {
        // Ein eventuell aus einem frühen Teststand übernommener Klartextwert wird
        // weiterhin lesbar gehalten und beim nächsten Speichern verschlüsselt.
        return $payload;
    }
    if (!function_exists('openssl_decrypt')) { return ''; }
    $encoded = strtr(substr($payload, 3), '-_', '+/');
    $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) { return ''; }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', wenzel_hmrc_vat_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-hmrc-vat');
    return is_string($plain) ? $plain : '';
}

function wenzel_hmrc_vat_config(PDO $pdo): array {
    $environment = strtolower(trim((string)offer_setting_value('hmrc_vat_environment', 'sandbox')));
    if (!in_array($environment, ['sandbox', 'production'], true)) { $environment = 'sandbox'; }
    $clientId = trim((string)offer_setting_value('hmrc_vat_client_id', ''));
    $secretPayload = trim((string)offer_setting_value('hmrc_vat_client_secret_encrypted', ''));
    $clientSecret = $secretPayload !== '' ? wenzel_hmrc_vat_decrypt($secretPayload) : '';
    return [
        'enabled' => offer_setting_value('hmrc_vat_check_enabled', '0') === '1',
        'environment' => $environment,
        'base_url' => $environment === 'production' ? 'https://api.service.hmrc.gov.uk' : 'https://test-api.service.hmrc.gov.uk',
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'configured' => $clientId !== '' && $clientSecret !== '',
        'client_hash' => hash('sha256', $environment.'|'.$clientId),
    ];
}

function wenzel_hmrc_vat_http(string $method, string $url, array $headers = [], string $body = '', int $timeout = 20): array {
    $response = false;
    $httpCode = 0;
    $error = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        if (!$ch) {
            return ['ok'=>false, 'http_code'=>0, 'body'=>'', 'error'=>'HTTP-Client konnte nicht gestartet werden.'];
        }
        $options = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => max(10, $timeout),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($body !== '') { $options[CURLOPT_POSTFIELDS] = $body; }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) { $error = (string)curl_error($ch); }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'timeout' => max(10, $timeout),
                'ignore_errors' => true,
            ],
        ]);
        $response = @file_get_contents($url, false, $context);
        foreach (wenzel_last_response_headers() as $line) {
            if (preg_match('/HTTP\/\S+\s+(\d+)/', (string)$line, $m)) { $httpCode = (int)$m[1]; break; }
        }
        if ($response === false) { $error = 'Keine Antwort vom HMRC-Service erhalten.'; }
    }
    return [
        'ok' => $response !== false,
        'http_code' => $httpCode,
        'body' => $response !== false ? (string)$response : '',
        'error' => $error,
    ];
}

function wenzel_hmrc_vat_clear_cached_token(): void {
    foreach ([
        'hmrc_vat_access_token_encrypted',
        'hmrc_vat_access_token_expires_at',
        'hmrc_vat_access_token_client_hash',
    ] as $key) {
        wenzel_offer_setting_save($key, '', 'text', 'HMRC VAT Token-Cache', 'Interner, automatisch verwalteter OAuth-Token-Cache. Nicht manuell ändern.');
    }
}

function wenzel_hmrc_vat_access_token(PDO $pdo, array $config): array {
    static $runtimeCache = [];
    $cacheKey = (string)($config['client_hash'] ?? '');
    if ($cacheKey !== '' && isset($runtimeCache[$cacheKey]) && (int)$runtimeCache[$cacheKey]['expires_at'] > time() + 60) {
        return ['ok'=>true, 'access_token'=>(string)$runtimeCache[$cacheKey]['access_token'], 'cached'=>true];
    }

    $storedHash = trim((string)offer_setting_value('hmrc_vat_access_token_client_hash', ''));
    $expiresAt = (int)offer_setting_value('hmrc_vat_access_token_expires_at', '0');
    $storedToken = trim((string)offer_setting_value('hmrc_vat_access_token_encrypted', ''));
    if ($storedHash !== '' && hash_equals($storedHash, $cacheKey) && $expiresAt > time() + 120 && $storedToken !== '') {
        $token = wenzel_hmrc_vat_decrypt($storedToken);
        if ($token !== '') {
            $runtimeCache[$cacheKey] = ['access_token'=>$token, 'expires_at'=>$expiresAt];
            return ['ok'=>true, 'access_token'=>$token, 'cached'=>true];
        }
    }

    $body = http_build_query([
        'client_secret' => (string)($config['client_secret'] ?? ''),
        'client_id' => (string)($config['client_id'] ?? ''),
        'grant_type' => 'client_credentials',
        'scope' => 'read:vat',
    ], '', '&', PHP_QUERY_RFC3986);
    $response = wenzel_hmrc_vat_http('POST', rtrim((string)$config['base_url'], '/').'/oauth/token', [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
        'User-Agent: Wenzel-WeConnect/1.0 HMRC-VAT-Check',
        'Content-Length: '.strlen($body),
    ], $body, 20);
    $data = json_decode((string)$response['body'], true);
    $data = is_array($data) ? $data : [];
    if ((int)$response['http_code'] < 200 || (int)$response['http_code'] >= 300 || trim((string)($data['access_token'] ?? '')) === '') {
        $code = trim((string)($data['error'] ?? $data['code'] ?? ''));
        $message = trim((string)($data['error_description'] ?? $data['message'] ?? $response['error'] ?? ''));
        return [
            'ok'=>false,
            'http_code'=>(int)$response['http_code'],
            'error_code'=>$code,
            'message'=>'HMRC-OAuth-Anmeldung fehlgeschlagen'.($code !== '' ? ' ('.$code.')' : '').($message !== '' ? ': '.$message : '.'),
        ];
    }

    $token = trim((string)$data['access_token']);
    $expiresIn = max(300, (int)($data['expires_in'] ?? 14400));
    $expiresAt = time() + $expiresIn - 120;
    wenzel_offer_setting_save('hmrc_vat_access_token_encrypted', wenzel_hmrc_vat_encrypt($token), 'text', 'HMRC VAT Access Token', 'Verschlüsselter, automatisch erneuerter OAuth-Token. Nicht manuell ändern.');
    wenzel_offer_setting_save('hmrc_vat_access_token_expires_at', (string)$expiresAt, 'number', 'HMRC VAT Token gültig bis', 'Interner Ablaufzeitpunkt des OAuth-Tokens.');
    wenzel_offer_setting_save('hmrc_vat_access_token_client_hash', $cacheKey, 'text', 'HMRC VAT Token-Konfiguration', 'Interner Fingerprint der zugehörigen HMRC-Konfiguration.');
    $runtimeCache[$cacheKey] = ['access_token'=>$token, 'expires_at'=>$expiresAt];
    return ['ok'=>true, 'access_token'=>$token, 'cached'=>false, 'expires_at'=>$expiresAt];
}

function customer_hmrc_vat_check(PDO $pdo, string $uid, string $fallbackCountry = ''): array {
    $normalized = customer_vat_normalize($uid, $fallbackCountry);
    $normalized['country_code'] = 'GB';
    $vrn = preg_replace('/\D+/', '', (string)($normalized['vat_number'] ?? '')) ?: '';
    if (!in_array(strlen($vrn), [9, 12], true)) {
        return [
            'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
            'error_type'=>'format',
            'message'=>'Eine britische VAT ID muss aus GB und einer 9- oder 12-stelligen Nummer bestehen.',
            'normalized'=>['country_code'=>'GB','vat_number'=>$vrn,'display'=>'GB'.$vrn],
            'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
        ];
    }
    $normalized = ['country_code'=>'GB','vat_number'=>$vrn,'display'=>'GB'.$vrn];
    $config = wenzel_hmrc_vat_config($pdo);
    if (empty($config['enabled'])) {
        return [
            'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
            'error_type'=>'not_configured',
            'message'=>'Die Prüfung britischer VAT IDs über HMRC ist in den Einstellungen nicht aktiviert.',
            'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
        ];
    }
    if (empty($config['configured'])) {
        return [
            'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
            'error_type'=>'not_configured',
            'message'=>'HMRC Client ID oder Client Secret fehlt. Die britische VAT ID wurde nicht geprüft.',
            'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
        ];
    }

    $token = wenzel_hmrc_vat_access_token($pdo, $config);
    if (empty($token['ok'])) {
        return [
            'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
            'error_type'=>'authentication',
            'message'=>(string)($token['message'] ?? 'HMRC-Anmeldung fehlgeschlagen.'),
            'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
            'http_code'=>(int)($token['http_code'] ?? 0),
        ];
    }

    $url = rtrim((string)$config['base_url'], '/').'/organisations/vat/check-vat-number/lookup/'.rawurlencode($vrn);
    $response = wenzel_hmrc_vat_http('GET', $url, [
        'Accept: application/vnd.hmrc.2.0+json',
        'Authorization: Bearer '.(string)$token['access_token'],
        'User-Agent: Wenzel-WeConnect/1.0 HMRC-VAT-Check',
    ], '', 20);
    $httpCode = (int)$response['http_code'];
    $data = json_decode((string)$response['body'], true);
    $data = is_array($data) ? $data : [];

    if ($httpCode === 404) {
        return [
            'ok'=>true, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
            'message'=>'Die VAT ID ist laut HMRC nicht als britisches umsatzsteuerpflichtiges Unternehmen registriert.',
            'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
            'request_date'=>date('Y-m-d'), 'request_date_display'=>date('d.m.Y'), 'http_code'=>$httpCode,
        ];
    }
    if ($httpCode < 200 || $httpCode >= 300) {
        $errorCode = trim((string)($data['code'] ?? ''));
        $errorMessage = trim((string)($data['message'] ?? $response['error'] ?? ''));
        $type = $httpCode === 400 ? 'format' : (($httpCode === 401 || $httpCode === 403) ? 'authentication' : ($httpCode === 429 ? 'throttled' : 'unavailable'));
        if ($httpCode === 401) { wenzel_hmrc_vat_clear_cached_token(); }
        return [
            'ok'=>false, 'valid'=>false, 'registry_provider'=>'hmrc', 'registry_label'=>'HMRC',
            'error_type'=>$type,
            'message'=>'HMRC-Prüfung fehlgeschlagen'.($httpCode > 0 ? ' (HTTP '.$httpCode.')' : '').($errorCode !== '' ? ' · '.$errorCode : '').($errorMessage !== '' ? ': '.$errorMessage : '.'),
            'normalized'=>$normalized,'country_code'=>'GB','vat_number'=>$vrn,'uid'=>'GB'.$vrn,
            'http_code'=>$httpCode,
        ];
    }

    $target = is_array($data['target'] ?? null) ? $data['target'] : [];
    $addressData = is_array($target['address'] ?? null) ? $target['address'] : [];
    $name = trim((string)($target['name'] ?? ''));
    $line1 = trim((string)($addressData['line1'] ?? ''));
    $postcode = strtoupper(trim((string)($addressData['postcode'] ?? '')));
    $countryCode = strtoupper(trim((string)($addressData['countryCode'] ?? 'GB'))) ?: 'GB';
    $address = trim(implode("\n", array_filter([$line1, $postcode, $countryCode], static fn($v): bool => trim((string)$v) !== '')));
    $processingDate = trim((string)($data['processingDate'] ?? ''));
    $requestDate = '';
    if ($processingDate !== '') {
        try { $requestDate = (new DateTimeImmutable($processingDate))->format('Y-m-d'); }
        catch (Throwable) { $requestDate = substr($processingDate, 0, 10); }
    }
    if ($requestDate === '') { $requestDate = date('Y-m-d'); }

    return [
        'ok'=>true,
        'valid'=>true,
        'registry_provider'=>'hmrc',
        'registry_label'=>'HMRC',
        'message'=>'Die VAT ID ist laut HMRC registriert. Firmenname und verfügbare Registeradresse wurden bereitgestellt.',
        'normalized'=>$normalized,
        'country_code'=>'GB',
        'vat_number'=>$vrn,
        'uid'=>'GB'.$vrn,
        'name'=>$name,
        'address'=>$address,
        'name_available'=>$name !== '',
        'address_available'=>$address !== '',
        'company_data_available'=>$name !== '' || $address !== '',
        'request_date'=>$requestDate,
        'request_date_display'=>date('d.m.Y', strtotime($requestDate)),
        'processing_date'=>$processingDate,
        'http_code'=>$httpCode,
        'hmrc_target'=>$target,
        'registry_address_line1'=>$line1,
        'registry_postcode'=>$postcode,
        'registry_country_code'=>$countryCode,
        // Die öffentliche HMRC-Lookup-Antwort liefert nur line1, postcode und countryCode.
        // Der Ort ist damit nicht separat verfügbar; der Datensatz ist für eine automatische
        // Adresskorrektur bewusst als unvollständig markiert.
        'address_is_partial'=>true,
    ];
}

function customer_vat_registry_check(PDO $pdo, string $uid, string $fallbackCountry = ''): array {
    $normalized = customer_vat_normalize($uid, $fallbackCountry);
    $countryCode = strtoupper((string)($normalized['country_code'] ?? ''));
    if ($countryCode === 'UK') { $countryCode = 'GB'; }
    if ($countryCode === 'GB') {
        return customer_hmrc_vat_check($pdo, $uid, $fallbackCountry);
    }
    $result = customer_vies_check($uid, $fallbackCountry);
    $result['registry_provider'] = 'vies';
    $result['registry_label'] = 'VIES';
    return $result;
}

function customer_vies_check(string $uid, string $fallbackCountry = ''): array {
    $normalized = customer_vat_normalize($uid, $fallbackCountry);
    $countryCode = $normalized['country_code'];
    $vatNumber = $normalized['vat_number'];

    if (!preg_match('/^[A-Z]{2}$/', $countryCode) || $vatNumber === '') {
        return ['ok'=>false, 'valid'=>false, 'message'=>'Bitte eine gültige UID mit Länderkennzeichen eingeben, z. B. ATU12345678.', 'normalized'=>$normalized];
    }

    $endpoint = 'https://ec.europa.eu/taxation_customs/vies/services/checkVatService';
    $soap = '<?xml version="1.0" encoding="UTF-8"?>'
        .'<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:urn="urn:ec.europa.eu:taxud:vies:services:checkVat:types">'
        .'<soapenv:Header/><soapenv:Body><urn:checkVat>'
        .'<urn:countryCode>'.htmlspecialchars($countryCode, ENT_XML1, 'UTF-8').'</urn:countryCode>'
        .'<urn:vatNumber>'.htmlspecialchars($vatNumber, ENT_XML1, 'UTF-8').'</urn:vatNumber>'
        .'</urn:checkVat></soapenv:Body></soapenv:Envelope>';

    $headers = [
        'Content-Type: text/xml; charset=utf-8',
        'SOAPAction: ""',
        'Content-Length: '.strlen($soap),
        'User-Agent: Wenzel-Kalkulation/1.0 UID-Check',
    ];

    $response = false;
    $httpCode = 0;
    $error = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $soap,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 18,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false) { $error = curl_error($ch); }
    } else {
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $soap,
                'timeout' => 18,
            ],
        ]);
        $response = @file_get_contents($endpoint, false, $context);
        foreach (wenzel_last_response_headers() as $line) {
            if (preg_match('/HTTP\/\S+\s+(\d+)/', (string)$line, $m)) { $httpCode = (int)$m[1]; break; }
        }
        if ($response === false) { $error = 'Keine Antwort vom VIES-Service erhalten.'; }
    }

    if ($response === false || trim((string)$response) === '') {
        return ['ok'=>false, 'valid'=>false, 'message'=>'VIES konnte nicht erreicht werden. '.$error, 'normalized'=>$normalized, 'http_code'=>$httpCode];
    }

    if ($httpCode >= 400) {
        return ['ok'=>false, 'valid'=>false, 'message'=>'VIES antwortet derzeit nicht korrekt (HTTP '.$httpCode.'). Bitte später erneut prüfen.', 'normalized'=>$normalized, 'http_code'=>$httpCode];
    }

    if (stripos((string)$response, '<soap:Fault') !== false || stripos((string)$response, ':Fault') !== false) {
        $fault = customer_vies_extract_tag((string)$response, 'faultstring');
        return ['ok'=>false, 'valid'=>false, 'message'=>'VIES-Fehler: '.($fault ?: 'Prüfung nicht möglich.'), 'normalized'=>$normalized, 'raw_fault'=>$fault];
    }

    $validRaw = strtolower(customer_vies_extract_tag((string)$response, 'valid'));
    $valid = in_array($validRaw, ['true','1'], true);
    $name = wenzel_vies_clean_registry_value(customer_vies_extract_tag((string)$response, 'name'));
    $address = wenzel_vies_clean_registry_value(customer_vies_extract_tag((string)$response, 'address'), true);
    $address = $address !== '' ? wenzel_vies_display_normalize_address($address) : '';
    $requestDate = wenzel_vies_normalize_request_date(customer_vies_extract_tag((string)$response, 'requestDate'));
    $nameAvailable = $name !== '';
    $addressAvailable = $address !== '';
    $companyDataAvailable = $nameAvailable || $addressAvailable;

    return [
        'ok' => true,
        'valid' => $valid,
        'message' => $valid
            ? ($companyDataAvailable
                ? 'UID ist laut VIES gültig. Verfügbare Firmendaten wurden bereitgestellt.'
                : 'UID ist laut VIES gültig. Der zuständige Mitgliedstaat stellt über VIES keine Firmenstammdaten bereit.')
            : 'UID ist laut VIES ungültig.',
        'normalized' => $normalized,
        'country_code' => $countryCode,
        'vat_number' => $vatNumber,
        'uid' => $countryCode.$vatNumber,
        'name' => $name,
        'address' => $address,
        'name_available' => $nameAvailable,
        'address_available' => $addressAvailable,
        'company_data_available' => $companyDataAvailable,
        'request_date' => $requestDate,
        'request_date_display' => wenzel_vies_request_date_display($requestDate),
    ];
}


function customer_vat_compare_normalize(string $value): string {
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = mb_strtoupper(trim($value), 'UTF-8');

    // Einheitliche Schreibweise für Firmen-/Adressvergleich.
    // Ziel: reine Schreibweisen wie Str, Str., Strasse und Straße müssen 100 % ergeben.
    $map = [
        'Ä'=>'AE','Ö'=>'OE','Ü'=>'UE','ẞ'=>'SS','ß'=>'SS',
        '&'=>' UND ',
        ' GMBH & CO KG'=>' GMBH UND CO KG',
        ' GMBH & CO. KG'=>' GMBH UND CO KG',
        ' GESELLSCHAFT M.B.H.'=>' GMBH',
        ' GESELLSCHAFT MBH'=>' GMBH',
    ];
    $value = strtr($value, $map);

    // Satzzeichen rund um Straßenabkürzungen vorab entschärfen.
    $value = preg_replace('/\bSTR\s*\.\s*/u', 'STRASSE ', $value) ?: $value;
    $value = preg_replace('/\bST\s*\.\s*/u', 'STRASSE ', $value) ?: $value;

    // Nach Umlaut-Normalisierung wird aus STRAẞE bereits STRASSE.
    // Alle Straßen-Schreibweisen werden auf exakt denselben Token normalisiert.
    $value = preg_replace('/\b(STR|STRASSE|STRASZE|STREET|ST)\b/u', 'STRASSE', $value) ?: $value;

    // Zusammengezogene Schreibweisen normalisieren:
    // GRAZERSTRASSE 54 => GRAZER STRASSE 54
    // GRAZERSTR 54     => GRAZER STRASSE 54
    $value = preg_replace('/\b([A-Z]{3,})(STRASSE|STR)\b/u', '$1 STRASSE', $value) ?: $value;

    $value = preg_replace('/\b(GESMBH|GMBH\.|G\.M\.B\.H\.|MBH)\b/u', 'GMBH', $value) ?: $value;
    $value = preg_replace('/\b(AG\.|AKTIENGESELLSCHAFT)\b/u', 'AG', $value) ?: $value;
    $value = preg_replace('/\b(KG\.|KOMMANDITGESELLSCHAFT)\b/u', 'KG', $value) ?: $value;
    $value = preg_replace('/[^A-Z0-9]+/u', ' ', $value) ?: $value;
    $value = preg_replace('/\s+/u', ' ', trim($value)) ?: '';
    return $value;
}

/**
 * Mehrsprachige Länderbezeichnungen, wie sie von VIES und Altsystemen
 * geliefert werden, auf den fachlich eindeutigen ISO-Code abbilden.
 * Die Schlüssel werden mit derselben Logik wie der Adressvergleich erzeugt.
 *
 * @return array<string,string>
 */
function customer_vat_country_aliases(): array {
    static $aliases = null;
    if (is_array($aliases)) { return $aliases; }

    $aliases = [];
    foreach (CountryNormalizer::definitions() as $code => $labels) {
        foreach ($labels as $label) {
            $normalized = customer_vat_compare_normalize($label);
            if ($normalized !== '') { $aliases[$normalized] = $code; }
        }
    }
    return $aliases;
}

function customer_vat_country_code_normalize(string $value): string {
    return CountryNormalizer::normalize($value);
}

/**
 * Nur eine Länderbezeichnung am Ende der Adresse wird ersetzt. Dadurch
 * bleiben gleichlautende Bestandteile in Firma, Straße oder Ort unverändert.
 */
function customer_vat_compare_normalize_address(string $value): string {
    $normalized = customer_vat_compare_normalize($value);
    if ($normalized === '') { return ''; }

    $aliases = customer_vat_country_aliases();
    uksort($aliases, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
    foreach ($aliases as $alias => $code) {
        if ($normalized === $alias) { return $code; }
        $suffix = ' '.$alias;
        if (str_ends_with($normalized, $suffix)) {
            return substr($normalized, 0, -strlen($suffix)).' '.$code;
        }
    }
    return $normalized;
}


function customer_vat_compare_score(string $systemValue, string $viesValue): int {
    $a = customer_vat_compare_normalize($systemValue);
    $b = customer_vat_compare_normalize($viesValue);
    if ($a === '' || $b === '') { return 0; }
    if ($a === $b) { return 100; }

    similar_text($a, $b, $percent);
    $score = (int)round($percent);

    // Bonus, wenn alle wesentlichen Wörter des kürzeren Namens enthalten sind.
    $aParts = array_values(array_filter(explode(' ', $a), static fn($v): bool => mb_strlen($v, 'UTF-8') > 1));
    $bParts = array_values(array_filter(explode(' ', $b), static fn($v): bool => mb_strlen($v, 'UTF-8') > 1));
    $short = count($aParts) <= count($bParts) ? $aParts : $bParts;
    $long = count($aParts) > count($bParts) ? $aParts : $bParts;
    if ($short) {
        $hits = 0;
        foreach ($short as $part) { if (in_array($part, $long, true)) { $hits++; } }
        $wordScore = (int)round(($hits / max(1, count($short))) * 100);
        $score = max($score, $wordScore);
    }

    return max(0, min(100, $score));
}

function customer_vat_compare_status(int $score, bool $hasSystemValue = true, bool $hasViesValue = true): string {
    if (!$hasSystemValue || !$hasViesValue) { return 'unknown'; }
    if ($score >= 92) { return 'ok'; }
    if ($score >= 72) { return 'warning'; }
    return 'critical';
}

function customer_vat_compare_status_label(string $status): string {
    return match ($status) {
        'ok' => 'OK',
        'warning' => 'leichte Abweichung',
        'critical' => 'kritische Abweichung',
        default => 'nicht prüfbar',
    };
}

function customer_vat_compare_status_badge(string $status): string {
    return match ($status) {
        'ok' => '<span class="uk-label w-badge-active">OK</span>',
        'warning' => '<span class="uk-label w-badge-disabled">Abweichung</span>',
        'critical' => '<span class="uk-label w-badge-locked">kritisch</span>',
        default => '<span class="uk-label w-badge-inactive">offen</span>',
    };
}

function customer_vat_customer_address_string(array $customer): string {
    $street = trim((string)($customer['street'] ?? ''));
    $place = trim(implode(' ', array_filter([
        (string)($customer['zip'] ?? ''),
        (string)($customer['city'] ?? ''),
    ], static fn($v): bool => trim((string)$v) !== '')));
    $country = customer_vat_country_code_normalize((string)($customer['country_code'] ?? ''));

    // Strukturierter Snapshot für künftige Prüfberichte. Der Vergleich bleibt
    // unverändert, da die Normalisierung Zeilenumbrüche wie Leerzeichen behandelt.
    return trim(implode("\n", array_filter([$street, $place, $country], static fn($v): bool => trim((string)$v) !== '')));
}

function customer_vat_report_country_label(string $countryCode): string {
    $countryCode = customer_vat_country_code_normalize($countryCode);
    if ($countryCode === '') { return ''; }
    $label = function_exists('country_name_for_code') ? trim((string)country_name_for_code($countryCode)) : $countryCode;
    if ($label === '') { return $countryCode; }
    $clean = preg_replace('/\s*\([A-Z]{2}\)\s*$/u', '', $label);
    return trim((string)($clean !== null && $clean !== '' ? $clean : $label));
}

function customer_vat_report_format_street(string $street): string {
    $street = trim(preg_replace('/\s+/u', ' ', $street) ?: $street);
    $street = preg_replace('/,\s*/u', ', ', $street) ?: $street;
    // Häufige kompakte Schreibweisen aus Altbeständen lesbar darstellen.
    $street = preg_replace('/\b(Str\.?|Straße|Strasse|Objekt|Top|Stiege|Haus|Tür)\s*(?=\d)/iu', '$1 ', $street) ?: $street;
    return trim($street);
}

function customer_vat_report_format_address(string $address, string $countryCode = ''): string {
    $address = html_entity_decode(trim($address), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($address === '') { return '—'; }

    $countryCode = customer_vat_country_code_normalize($countryCode);
    $address = preg_replace('/\r\n?|<br\s*\/?\s*>/iu', "\n", $address) ?: $address;
    $lines = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), preg_split('/\n+/', $address) ?: []), static fn(string $v): bool => $v !== ''));
    if (!$lines) { return '—'; }

    $countryTokens = array_values(array_unique(array_filter([
        $countryCode,
        $countryCode === 'GR' ? 'EL' : '',
    ], static fn(string $v): bool => $v !== '')));
    if (!$countryCode && preg_match('/\s([A-Z]{2})$/u', (string)end($lines), $countryMatch)) {
        $countryCode = strtoupper((string)$countryMatch[1]);
        if ($countryCode === 'EL') { $countryCode = 'GR'; }
        $countryTokens = array_values(array_unique(array_filter([$countryCode, $countryCode === 'GR' ? 'EL' : ''])));
    }

    // Ein alleinstehendes Länderkennzeichen am Ende entfernen.
    while ($lines && $countryTokens) {
        $last = strtoupper(trim((string)end($lines)));
        if (in_array($last, $countryTokens, true)) { array_pop($lines); continue; }
        break;
    }

    $postalCores = [
        'AT'=>'\d{4}','BE'=>'\d{4}','BG'=>'\d{4}','CY'=>'\d{4}','CZ'=>'\d{3}\s?\d{2}','DE'=>'\d{5}',
        'DK'=>'\d{4}','EE'=>'\d{5}','GR'=>'\d{3}\s?\d{2}','ES'=>'\d{5}','FI'=>'\d{5}','FR'=>'\d{5}',
        'HR'=>'\d{5}','HU'=>'\d{4}','IT'=>'\d{5}','LT'=>'\d{5}','LU'=>'\d{4}','LV'=>'\d{4}',
        'MT'=>'[A-Z]{3}\s?\d{4}','NL'=>'\d{4}\s?[A-Z]{2}','PL'=>'\d{2}-\d{3}','PT'=>'\d{4}-\d{3}',
        'RO'=>'\d{6}','SE'=>'\d{3}\s?\d{2}','SI'=>'\d{4}','SK'=>'\d{3}\s?\d{2}',
        'XI'=>'BT\d{1,2}\s?\d[A-Z]{2}','GB'=>'[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}','IE'=>'[A-Z0-9]{3}\s?[A-Z0-9]{4}',
    ];
    $postalCore = $postalCores[$countryCode] ?? '[A-Z0-9][A-Z0-9 -]{2,9}';
    $prefixTokens = array_values(array_unique(array_filter([$countryCode, $countryCode === 'GR' ? 'EL' : ''])));
    $prefixPattern = '';
    if ($prefixTokens) {
        $escaped = array_map(static fn(string $v): string => preg_quote($v, '/'), $prefixTokens);
        $prefixPattern = '(?:(?:'.implode('|', $escaped).')\s*[-–—]?\s*)?';
    }
    $postalPattern = '/^'.$prefixPattern.'('.$postalCore.')\s+(.+)$/iu';

    $streetLines = [];
    $zip = '';
    $city = '';
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        if (preg_match($postalPattern, $lines[$i], $m)) {
            $zip = strtoupper(trim((string)($m[1] ?? '')));
            $city = trim((string)($m[2] ?? ''));
            $streetLines = array_slice($lines, 0, $i);
            break;
        }
    }

    // Ältere Prüfdatensätze wurden als Einzeiler gespeichert:
    // "Straße 1 2355 Wiener Neudorf AT".
    if ($zip === '' && count($lines) === 1) {
        $line = (string)$lines[0];
        if ($countryTokens) {
            $line = preg_replace('/\s+(?:'.implode('|', array_map(static fn(string $v): string => preg_quote($v, '/'), $countryTokens)).')$/iu', '', $line) ?: $line;
        }
        $inlinePattern = '/^(.+?)\s+'.$prefixPattern.'('.$postalCore.')\s+(.+)$/iu';
        if (preg_match($inlinePattern, $line, $m)) {
            $streetLines = [trim((string)($m[1] ?? ''))];
            $zip = strtoupper(trim((string)($m[2] ?? '')));
            $city = trim((string)($m[3] ?? ''));
        }
    }

    if ($zip !== '' && $city !== '') {
        $street = customer_vat_report_format_street(implode(', ', array_filter($streetLines, static fn($v): bool => trim((string)$v) !== '')));
        $country = customer_vat_report_country_label($countryCode);
        return trim(implode("\n", array_filter([
            $street,
            trim($zip.' '.$city),
            $country,
        ], static fn($v): bool => trim((string)$v) !== '')));
    }

    // Falls die Struktur nicht sicher erkannt wird, wenigstens bestehende Zeilen
    // sauber darstellen und keine Daten erfinden.
    return trim(implode("\n", array_map('customer_vat_report_format_street', $lines)));
}

function customer_vat_compare_customer_with_vies(array $customer, array $result): array {
    $systemName = trim((string)(($customer['legal_name'] ?? '') ?: ($customer['name'] ?? '')));
    $systemAddress = customer_vat_customer_address_string($customer);
    $registryName = trim((string)($result['name'] ?? ''));
    $registryAddress = trim((string)($result['address'] ?? ''));
    $provider = strtolower(trim((string)($result['registry_provider'] ?? 'vies')));
    $registryLabel = trim((string)($result['registry_label'] ?? ($provider === 'hmrc' ? 'HMRC' : 'VIES')));
    if ($registryLabel === '') { $registryLabel = $provider === 'hmrc' ? 'HMRC' : 'VIES'; }

    $nameScore = customer_vat_compare_score($systemName, $registryName);
    $nameStatus = customer_vat_compare_status($nameScore, $systemName !== '', $registryName !== '');

    $addressScore = 0;
    $addressStatus = 'unknown';
    $addressComparisonLimited = false;
    if ($provider === 'hmrc' && !empty($result['address_is_partial'])) {
        // HMRC v2 stellt beim einfachen Lookup nur Adresszeile und Postcode bereit.
        // Daher werden ausschließlich diese tatsächlich gelieferten Komponenten verglichen;
        // ein fehlender separater Ort darf keine künstliche kritische Abweichung erzeugen.
        $systemStreet = trim((string)($customer['street'] ?? ''));
        $systemPostcode = strtoupper(preg_replace('/\s+/u', '', trim((string)($customer['zip'] ?? ''))) ?: '');
        $registryStreet = trim((string)($result['registry_address_line1'] ?? ''));
        $registryPostcode = strtoupper(preg_replace('/\s+/u', '', trim((string)($result['registry_postcode'] ?? ''))) ?: '');
        $streetScore = customer_vat_compare_score($systemStreet, $registryStreet);
        $postcodeScore = ($systemPostcode !== '' && $registryPostcode !== '')
            ? ($systemPostcode === $registryPostcode ? 100 : customer_vat_compare_score($systemPostcode, $registryPostcode))
            : 0;
        if ($systemStreet !== '' && $registryStreet !== '' && $systemPostcode !== '' && $registryPostcode !== '') {
            $addressScore = (int)round(($streetScore * 0.65) + ($postcodeScore * 0.35));
            $addressStatus = customer_vat_compare_status($addressScore, true, true);
        }
        $addressComparisonLimited = true;
    } else {
        $addressScore = customer_vat_compare_score(
            customer_vat_compare_normalize_address($systemAddress),
            customer_vat_compare_normalize_address($registryAddress)
        );
        $addressStatus = customer_vat_compare_status($addressScore, $systemAddress !== '', $registryAddress !== '');
    }

    $summaryParts = [];
    $summaryParts[] = $registryName === ''
        ? 'Firmenname: von '.$registryLabel.' nicht bereitgestellt'
        : 'Firmenname: '.customer_vat_compare_status_label($nameStatus).' ('.$nameScore.'%)';
    if ($registryAddress === '') {
        $summaryParts[] = 'Adresse: von '.$registryLabel.' nicht bereitgestellt';
    } elseif ($addressComparisonLimited) {
        $summaryParts[] = 'Adresse: eingeschränkter HMRC-Vergleich Straße/Postcode'.($addressStatus !== 'unknown' ? ' · '.customer_vat_compare_status_label($addressStatus).' ('.$addressScore.'%)' : '');
    } else {
        $summaryParts[] = 'Adresse: '.customer_vat_compare_status_label($addressStatus).' ('.$addressScore.'%)';
    }

    $overall = 'ok';
    if (empty($result['ok']) || empty($result['valid'])) { $overall = 'invalid'; }
    elseif ($registryName === '' && $registryAddress === '') { $overall = 'limited'; }
    elseif ($nameStatus === 'critical' || $addressStatus === 'critical') { $overall = 'critical'; }
    elseif ($nameStatus === 'warning' || $addressStatus === 'warning') { $overall = 'warning'; }
    elseif ($addressComparisonLimited || $nameStatus === 'unknown' || $addressStatus === 'unknown') { $overall = 'limited'; }

    return [
        'system_name' => $systemName,
        'system_address' => $systemAddress,
        // Spaltennamen bleiben aus Gründen der Rückwärtskompatibilität bestehen; der Inhalt
        // stammt je nach Länderkennzeichen aus VIES oder HMRC.
        'vies_name' => $registryName,
        'vies_address' => $registryAddress,
        'name_match_score' => $nameScore,
        'address_match_score' => $addressScore,
        'name_match_status' => $nameStatus,
        'address_match_status' => $addressStatus,
        'comparison_status' => $overall,
        'comparison_summary' => implode(' · ', $summaryParts),
        'registry_provider' => $provider,
        'registry_label' => $registryLabel,
        'address_comparison_limited' => $addressComparisonLimited,
    ];
}

function customer_vat_comparison_overall_badge(string $status): string {
    return match ($status) {
        'ok' => '<span class="uk-label w-badge-active">Daten OK</span>',
        'warning' => '<span class="uk-label w-badge-disabled">Warnung</span>',
        'limited' => '<span class="uk-label w-badge-disabled">UID gültig · Stammdaten fehlen</span>',
        'critical' => '<span class="uk-label w-badge-locked">kritisch</span>',
        'invalid' => '<span class="uk-label w-badge-locked">UID ungültig</span>',
        default => '<span class="uk-label w-badge-inactive">offen</span>',
    };
}


function customer_vat_checks_schema_ensure(PDO $pdo): void {
    try {
        if (!db_table_exists($pdo, 'customer_vat_checks')) {
            $pdo->exec('CREATE TABLE customer_vat_checks (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NULL,
                uid_input VARCHAR(64) NOT NULL,
                uid_checked VARCHAR(64) NULL,
                country_code CHAR(2) NULL,
                vat_number VARCHAR(40) NULL,
                is_valid TINYINT(1) NOT NULL DEFAULT 0,
                check_ok TINYINT(1) NOT NULL DEFAULT 0,
                message VARCHAR(255) NULL,
                vies_name VARCHAR(255) NULL,
                vies_address TEXT NULL,
                request_date VARCHAR(32) NULL,
                checked_by INT UNSIGNED NULL,
                checked_at DATETIME NOT NULL,
                name_match_score INT NULL,
                address_match_score INT NULL,
                name_match_status VARCHAR(24) NULL,
                address_match_status VARCHAR(24) NULL,
                comparison_status VARCHAR(24) NULL,
                comparison_summary VARCHAR(500) NULL,
                system_name VARCHAR(255) NULL,
                system_address TEXT NULL,
                raw_json MEDIUMTEXT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_customer_vat_checks_customer (customer_id),
                INDEX idx_customer_vat_checks_checked_at (checked_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        }
        $cols = db_table_columns($pdo, 'customer_vat_checks');
        $addColumn = static function(string $sql) use ($pdo): void { try { $pdo->exec($sql); } catch (Throwable $e) {} };
        if (!isset($cols['name_match_score'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN name_match_score INT NULL AFTER request_date'); }
        if (!isset($cols['address_match_score'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN address_match_score INT NULL AFTER name_match_score'); }
        if (!isset($cols['name_match_status'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN name_match_status VARCHAR(24) NULL AFTER address_match_score'); }
        if (!isset($cols['address_match_status'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN address_match_status VARCHAR(24) NULL AFTER name_match_status'); }
        if (!isset($cols['comparison_status'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN comparison_status VARCHAR(24) NULL AFTER address_match_status'); }
        if (!isset($cols['comparison_summary'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN comparison_summary VARCHAR(500) NULL AFTER comparison_status'); }
        if (!isset($cols['system_name'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN system_name VARCHAR(255) NULL AFTER comparison_summary'); }
        if (!isset($cols['system_address'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN system_address TEXT NULL AFTER system_name'); }
        if (!isset($cols['check_source'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN check_source VARCHAR(40) NULL AFTER raw_json'); }
        if (!isset($cols['source_import_id'])) { $addColumn('ALTER TABLE customer_vat_checks ADD COLUMN source_import_id BIGINT UNSIGNED NULL AFTER check_source'); }
    } catch (Throwable $e) {
        error_log('customer_vat_checks schema ensure failed: '.$e->getMessage());
    }
}

function customer_vat_check_store(PDO $pdo, int $customerId, string $uidInput, array $result, array $comparison = [], string $checkSource = 'manual', ?int $sourceImportId = null, ?int $checkedBy = null): void {
    customer_vat_checks_schema_ensure($pdo);
    if (!db_table_exists($pdo, 'customer_vat_checks')) { return; }

    $normalized = $result['normalized'] ?? [];
    $uidChecked = (string)($result['uid'] ?? ($normalized['display'] ?? ''));
    $countryCode = (string)($result['country_code'] ?? ($normalized['country_code'] ?? ''));
    $vatNumber = (string)($result['vat_number'] ?? ($normalized['vat_number'] ?? ''));

    // Schutz gegen doppelte Client-Auslösung / Doppelklick:
    // identische UID-Prüfungen desselben Kunden und Users innerhalb von 15 Sekunden werden nicht nochmals gespeichert.
    try {
        $dupeStmt = $pdo->prepare('SELECT id FROM customer_vat_checks
            WHERE COALESCE(customer_id,0)=COALESCE(:customer_id,0)
              AND COALESCE(checked_by,0)=COALESCE(:checked_by,0)
              AND COALESCE(uid_checked,"")=COALESCE(:uid_checked,"")
              AND COALESCE(uid_input,"")=COALESCE(:uid_input,"")
              AND checked_at >= (NOW() - INTERVAL 15 SECOND)
            ORDER BY id DESC
            LIMIT 1');
        $dupeStmt->execute([
            ':customer_id' => $customerId > 0 ? $customerId : null,
            ':checked_by' => $checkedBy !== null ? ($checkedBy > 0 ? $checkedBy : null) : (current_user_id() ?: null),
            ':uid_checked' => $uidChecked,
            ':uid_input' => $uidInput,
        ]);
        if ($dupeStmt->fetchColumn()) { return; }
    } catch (Throwable $e) {
        error_log('customer_vat_checks duplicate guard failed: '.$e->getMessage());
    }

    $stmt = $pdo->prepare('INSERT INTO customer_vat_checks
        (customer_id, uid_input, uid_checked, country_code, vat_number, is_valid, check_ok, message, vies_name, vies_address, request_date, name_match_score, address_match_score, name_match_status, address_match_status, comparison_status, comparison_summary, system_name, system_address, checked_by, checked_at, raw_json, check_source, source_import_id, created_at)
        VALUES
        (:customer_id, :uid_input, :uid_checked, :country_code, :vat_number, :is_valid, :check_ok, :message, :vies_name, :vies_address, :request_date, :name_match_score, :address_match_score, :name_match_status, :address_match_status, :comparison_status, :comparison_summary, :system_name, :system_address, :checked_by, NOW(), :raw_json, :check_source, :source_import_id, NOW())');
    $stmt->execute([
        ':customer_id' => $customerId > 0 ? $customerId : null,
        ':uid_input' => $uidInput,
        ':uid_checked' => $uidChecked !== '' ? $uidChecked : null,
        ':country_code' => $countryCode !== '' ? substr($countryCode, 0, 2) : null,
        ':vat_number' => $vatNumber !== '' ? $vatNumber : null,
        ':is_valid' => !empty($result['valid']) ? 1 : 0,
        ':check_ok' => !empty($result['ok']) ? 1 : 0,
        ':message' => substr((string)($result['message'] ?? ''), 0, 255),
        ':vies_name' => (string)($result['name'] ?? '') !== '' ? (string)$result['name'] : null,
        ':vies_address' => (string)($result['address'] ?? '') !== '' ? (string)$result['address'] : null,
        ':request_date' => (string)($result['request_date'] ?? '') !== '' ? (string)$result['request_date'] : null,
        ':name_match_score' => array_key_exists('name_match_score', $comparison) ? (int)$comparison['name_match_score'] : null,
        ':address_match_score' => array_key_exists('address_match_score', $comparison) ? (int)$comparison['address_match_score'] : null,
        ':name_match_status' => (string)($comparison['name_match_status'] ?? '') !== '' ? (string)$comparison['name_match_status'] : null,
        ':address_match_status' => (string)($comparison['address_match_status'] ?? '') !== '' ? (string)$comparison['address_match_status'] : null,
        ':comparison_status' => (string)($comparison['comparison_status'] ?? '') !== '' ? (string)$comparison['comparison_status'] : null,
        ':comparison_summary' => (string)($comparison['comparison_summary'] ?? '') !== '' ? substr((string)$comparison['comparison_summary'], 0, 500) : null,
        ':system_name' => (string)($comparison['system_name'] ?? '') !== '' ? (string)$comparison['system_name'] : null,
        ':system_address' => (string)($comparison['system_address'] ?? '') !== '' ? (string)$comparison['system_address'] : null,
        ':checked_by' => $checkedBy !== null ? ($checkedBy > 0 ? $checkedBy : null) : (current_user_id() ?: null),
        ':raw_json' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ':check_source' => substr(trim($checkSource) !== '' ? trim($checkSource) : 'manual', 0, 40),
        ':source_import_id' => $sourceImportId !== null && $sourceImportId > 0 ? $sourceImportId : null,
    ]);
}

function customer_vat_check_badge(bool $ok, bool $valid): string {
    if ($ok && $valid) { return '<span class="uk-label w-badge-active">gültig</span>'; }
    if ($ok && !$valid) { return '<span class="uk-label w-badge-locked">ungültig</span>'; }
    return '<span class="uk-label w-badge-disabled">nicht geprüft</span>';
}


function customer_vies_json_response(array $payload): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}


/**
 * v586: Lead-Inhalte können historisch als Editor.js-JSON oder als Klartext
 * gespeichert sein. Für Detailansicht und Formular beide Formate sauber
 * normalisieren, damit niemals der JSON-Rohwert sichtbar wird.
 */
function wenzel_lead_content_html(?string $value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return '<span class="w-muted">—</span>';
    }

    $decoded = json_decode($value, true);
    if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
        if (count($decoded['blocks']) === 0) {
            return '<span class="w-muted">—</span>';
        }
        $html = function_exists('editorjs_html') ? trim((string)editorjs_html($value)) : '';
        return $html !== '' ? $html : '<span class="w-muted">—</span>';
    }

    if ($value !== strip_tags($value)) {
        return '<div class="w-editor-content">'.wenzel_lead_content_sanitize_html($value).'</div>';
    }

    return nl2br(e($value));
}

function wenzel_lead_content_sanitize_html(string $html): string {
    $html = preg_replace('~<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>~isu', '', $html) ?? $html;
    $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><h1><h2><h3><h4><h5><h6><table><thead><tbody><tr><th><td><hr>');
    $html = preg_replace_callback('/<([a-z][a-z0-9]*)\b([^>]*)>/isu', static function (array $match): string {
        $tag = strtolower((string)$match[1]);
        if ($tag === 'a') {
            $href = '';
            if (preg_match('/\bhref\s*=\s*("|\')(.*?)\1/isu', (string)$match[2], $hrefMatch) === 1) {
                $candidate = trim(html_entity_decode((string)$hrefMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $scheme = strtolower((string)(parse_url($candidate, PHP_URL_SCHEME) ?? ''));
                if (in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
                    $href = $candidate;
                }
            }
            return $href !== '' ? '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" target="_blank" rel="noopener noreferrer">' : '<a>';
        }
        $alignment = '';
        if (in_array($tag, ['p', 'li', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'th', 'td'], true)
            && preg_match('/\bstyle\s*=\s*("|\')(.*?)\1/isu', (string)$match[2], $styleMatch) === 1
            && preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/iu', (string)$styleMatch[2], $alignmentMatch) === 1) {
            $alignment = strtolower((string)$alignmentMatch[1]);
        }
        return '<'.$tag.($alignment !== '' ? ' style="text-align:'.$alignment.'"' : '').'>';
    }, $html) ?? $html;
    return trim($html);
}

function wenzel_lead_content_text(?string $value): string {
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    $toPlainMultiline = static function(string $html): string {
        // Editor-/HTML-Zeilenumbrüche vor strip_tags in echte Newlines umwandeln.
        $html = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $html) ?? $html;
        $html = preg_replace('~<\s*/\s*(p|div|li|h[1-6]|blockquote)\s*>~i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        return trim($text);
    };

    $decoded = json_decode($value, true);
    if (!is_array($decoded) || !isset($decoded['blocks']) || !is_array($decoded['blocks'])) {
        return $toPlainMultiline($value);
    }

    $lines = [];
    $appendItems = static function(array $items, int $level = 0) use (&$appendItems, &$lines, $toPlainMultiline): void {
        foreach ($items as $item) {
            if (is_array($item)) {
                $content = (string)($item['content'] ?? $item['text'] ?? '');
                $children = isset($item['items']) && is_array($item['items']) ? $item['items'] : [];
            } else {
                $content = (string)$item;
                $children = [];
            }
            $text = $toPlainMultiline($content);
            if ($text !== '') {
                $lines[] = str_repeat('  ', $level) . '• ' . $text;
            }
            if ($children) {
                $appendItems($children, $level + 1);
            }
        }
    };

    foreach ($decoded['blocks'] as $block) {
        if (!is_array($block)) continue;
        $type = (string)($block['type'] ?? '');
        $data = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
        if ($type === 'list') {
            $appendItems(isset($data['items']) && is_array($data['items']) ? $data['items'] : []);
            continue;
        }
        $text = $toPlainMultiline((string)($data['text'] ?? ''));
        if ($text !== '') {
            $lines[] = $text;
        }
    }

    return trim(implode("\n", $lines));
}


// LEAD-005 / LEAD-006: benutzerspezifische Microsoft-365-Kalenderverbindung
function wenzel_lead_calendar_schema_ensure(\PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_calendar_connections (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        microsoft_email VARCHAR(190) NULL,
        access_token MEDIUMTEXT NULL,
        refresh_token MEDIUMTEXT NULL,
        token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
        calendar_id VARCHAR(255) NULL,
        calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel Offer',
        appointment_calendar_id VARCHAR(255) NULL,
        appointment_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeConnect',
        lead_calendar_id VARCHAR(255) NULL,
        lead_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeLead',
        connection_status VARCHAR(30) NOT NULL DEFAULT 'connected',
        last_error TEXT NULL,
        connected_at DATETIME NULL,
        last_synced_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY uq_user_m365_calendar_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $connCols=db_table_columns($pdo,'user_m365_calendar_connections');
    $connAdds=[];
    if(!isset($connCols['appointment_calendar_id'])) $connAdds[]='ADD COLUMN appointment_calendar_id VARCHAR(255) NULL AFTER calendar_name';
    if(!isset($connCols['appointment_calendar_name'])) $connAdds[]="ADD COLUMN appointment_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeConnect' AFTER appointment_calendar_id";
    if(!isset($connCols['lead_calendar_id'])) $connAdds[]='ADD COLUMN lead_calendar_id VARCHAR(255) NULL AFTER appointment_calendar_name';
    if(!isset($connCols['lead_calendar_name'])) $connAdds[]="ADD COLUMN lead_calendar_name VARCHAR(190) NOT NULL DEFAULT 'Wenzel WeLead' AFTER lead_calendar_id";
    if($connAdds){ try { $pdo->exec('ALTER TABLE user_m365_calendar_connections '.implode(', ',$connAdds)); } catch (Throwable $e) { error_log('Lead calendar connection schema repair failed: '.$e->getMessage()); } }
    $cols=db_table_columns($pdo,'leads');
    $adds=[];
    if(!isset($cols['outlook_calendar_id'])) $adds[]='ADD COLUMN outlook_calendar_id VARCHAR(255) NULL AFTER metadata_json';
    if(!isset($cols['outlook_event_id'])) $adds[]='ADD COLUMN outlook_event_id VARCHAR(255) NULL AFTER outlook_calendar_id';
    if(!isset($cols['outlook_sync_status'])) $adds[]="ADD COLUMN outlook_sync_status VARCHAR(30) NOT NULL DEFAULT 'not_synced' AFTER outlook_event_id";
    if(!isset($cols['outlook_last_synced_at'])) $adds[]='ADD COLUMN outlook_last_synced_at DATETIME NULL AFTER outlook_sync_status';
    if(!isset($cols['outlook_sync_error'])) $adds[]='ADD COLUMN outlook_sync_error TEXT NULL AFTER outlook_last_synced_at';
    if(!isset($cols['outlook_event_modified_at'])) $adds[]='ADD COLUMN outlook_event_modified_at DATETIME NULL AFTER outlook_last_synced_at';
    if(!isset($cols['outlook_last_pulled_at'])) $adds[]='ADD COLUMN outlook_last_pulled_at DATETIME NULL AFTER outlook_event_modified_at';
    if(!isset($cols['outlook_change_source'])) $adds[]='ADD COLUMN outlook_change_source VARCHAR(30) NULL AFTER outlook_last_pulled_at';
    if(!isset($cols['outlook_conflict_data'])) $adds[]='ADD COLUMN outlook_conflict_data MEDIUMTEXT NULL AFTER outlook_sync_error';
    if(!isset($cols['is_teams_meeting'])) $adds[]='ADD COLUMN is_teams_meeting TINYINT(1) NOT NULL DEFAULT 0 AFTER location';
    if(!isset($cols['teams_join_url'])) $adds[]='ADD COLUMN teams_join_url TEXT NULL AFTER is_teams_meeting';
    if(!isset($cols['teams_online_meeting_id'])) $adds[]='ADD COLUMN teams_online_meeting_id VARCHAR(255) NULL AFTER teams_join_url';
    if($adds){ $pdo->exec('ALTER TABLE leads '.implode(', ',$adds)); }
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_calendar_subscriptions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        subscription_id VARCHAR(255) NULL,
        calendar_id VARCHAR(255) NOT NULL,
        client_state VARCHAR(255) NOT NULL,
        expiration_at DATETIME NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        last_notification_at DATETIME NULL,
        last_renewed_at DATETIME NULL,
        last_error TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY uq_lead_calendar_subscription_user (user_id),
        KEY idx_lead_calendar_subscription_id (subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_calendar_sync_states (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        calendar_id VARCHAR(255) NOT NULL,
        delta_link MEDIUMTEXT NULL,
        window_start DATETIME NULL,
        window_end DATETIME NULL,
        last_delta_at DATETIME NULL,
        last_full_at DATETIME NULL,
        last_status VARCHAR(30) NULL,
        last_error TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id), UNIQUE KEY uq_lead_calendar_sync_state_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_outlook_inbox (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        calendar_id VARCHAR(255) NOT NULL,
        outlook_event_id VARCHAR(255) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        body_preview TEXT NULL,
        start_at DATETIME NULL,
        end_at DATETIME NULL,
        outlook_modified_at DATETIME NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        converted_lead_id BIGINT UNSIGNED NULL,
        ignored_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_lead_outlook_inbox_event (user_id,calendar_id,outlook_event_id),
        KEY idx_lead_outlook_inbox_status (status,start_at),
        KEY idx_lead_outlook_inbox_converted (converted_lead_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_attendees (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        lead_id BIGINT UNSIGNED NOT NULL,
        attendee_type VARCHAR(30) NOT NULL DEFAULT 'external',
        reference_id BIGINT UNSIGNED NULL,
        display_name VARCHAR(190) NULL,
        email VARCHAR(190) NOT NULL,
        response_status VARCHAR(30) NULL,
        source VARCHAR(30) NOT NULL DEFAULT 'wenzel',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_lead_attendee_email (lead_id,email),
        KEY idx_lead_attendee_lead (lead_id),
        KEY idx_lead_attendee_reference (attendee_type,reference_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_follow_up_outlook_events (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        lead_id BIGINT UNSIGNED NOT NULL,
        source_type VARCHAR(20) NOT NULL,
        source_id BIGINT UNSIGNED NOT NULL,
        responsible_user_id BIGINT UNSIGNED NOT NULL,
        follow_up_at DATETIME NOT NULL,
        calendar_id VARCHAR(255) NULL,
        outlook_event_id VARCHAR(255) NULL,
        outlook_event_modified_at DATETIME NULL,
        sync_status VARCHAR(30) NOT NULL DEFAULT 'not_synced',
        sync_error TEXT NULL,
        last_synced_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_lead_follow_up_source (source_type,source_id),
        KEY idx_lead_follow_up_lead (lead_id),
        KEY idx_lead_follow_up_user (responsible_user_id,follow_up_at),
        KEY idx_lead_follow_up_outlook (calendar_id,outlook_event_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS lead_calendar_sync_runs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NULL,
        run_type VARCHAR(30) NOT NULL,
        status VARCHAR(30) NOT NULL,
        processed_count INT NOT NULL DEFAULT 0,
        updated_count INT NOT NULL DEFAULT 0,
        conflict_count INT NOT NULL DEFAULT 0,
        deleted_count INT NOT NULL DEFAULT 0,
        failed_count INT NOT NULL DEFAULT 0,
        message TEXT NULL,
        started_at DATETIME NOT NULL,
        finished_at DATETIME NULL,
        PRIMARY KEY (id), KEY idx_lead_calendar_runs_started (started_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function wenzel_lead_attendees_load(PDO $pdo,int $leadId): array {
    if($leadId<1) return [];
    wenzel_lead_calendar_schema_ensure($pdo);
    $st=$pdo->prepare('SELECT * FROM lead_attendees WHERE lead_id=:lead_id ORDER BY attendee_type,display_name,email');
    $st->execute([':lead_id'=>$leadId]);
    return $st->fetchAll() ?: [];
}

/**
 * Liefert einen stabilen Vergleichswert für jene Lead-Daten, die den
 * Outlook-Termin und damit mögliche Teilnehmer-E-Mails tatsächlich ändern.
 * Status, Ergebnis, Wiedervorlage und interne Bearbeitungsdaten gehören
 * ausdrücklich nicht dazu.
 */
function wenzel_lead_appointment_snapshot(PDO $pdo,int $leadId): array {
    if($leadId<1) return [];
    $st=$pdo->prepare('SELECT id,customer_id,offer_id,responsible_user_id,lead_type_code,subject,location,is_teams_meeting,description,start_at,end_at,source FROM leads WHERE id=:lead_id LIMIT 1');
    $st->execute([':lead_id'=>$leadId]);
    $lead=$st->fetch();
    if(!$lead) return [];
    $attendees=[];
    foreach(wenzel_lead_attendees_load($pdo,$leadId) as $row){
        $email=mb_strtolower(trim((string)($row['email']??'')),'UTF-8');
        if($email==='') continue;
        $attendees[]=[
            'email'=>$email,
            'name'=>trim((string)($row['display_name']??'')),
            'type'=>trim((string)($row['attendee_type']??'')),
        ];
    }
    usort($attendees,static function(array $a,array $b): int {
        return strcmp($a['email'].'|'.$a['type'].'|'.$a['name'],$b['email'].'|'.$b['type'].'|'.$b['name']);
    });
    $description=trim(str_replace(["\r\n","\r"],["\n","\n"],wenzel_lead_content_text($lead['description']??'')));
    return [
        'customer_id'=>(int)($lead['customer_id']??0),
        'offer_id'=>(int)($lead['offer_id']??0),
        'responsible_user_id'=>(int)($lead['responsible_user_id']??0),
        'lead_type_code'=>trim((string)($lead['lead_type_code']??'')),
        'subject'=>trim((string)($lead['subject']??'')),
        'location'=>trim((string)($lead['location']??'')),
        'is_teams_meeting'=>!empty($lead['is_teams_meeting']),
        'description'=>$description,
        'start_at'=>trim((string)($lead['start_at']??'')),
        'end_at'=>trim((string)($lead['end_at']??'')),
        'source'=>trim((string)($lead['source']??'')),
        'attendees'=>$attendees,
    ];
}
function wenzel_lead_appointment_snapshot_hash(array $snapshot): string {
    if(!$snapshot) return '';
    return hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION));
}
function wenzel_lead_attendee_parse_external(string $line): ?array {
    // v1051: Externe Teilnehmer robust aus Excel/Browser/Outlook-kompatiblen
    // Schreibweisen übernehmen. Das Feld ist bewusst Klartext und kein Editor.js-Feld.
    $line=html_entity_decode($line,ENT_QUOTES|ENT_HTML5,'UTF-8');
    $line=str_replace(["\xC2\xA0","mailto:"],[' ',''],$line);
    $line=trim($line); if($line==='') return null;
    $name='';$email='';
    if(preg_match('/^(.*?)\s*[<（(]\s*([^>）)]+@[^>）)]+)\s*[>）)]$/u',$line,$m)){
        $name=trim($m[1]," \t\n\r\0\x0B\"'");
        $email=trim($m[2]);
    }elseif(preg_match('/([A-Z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,})/iu',$line,$m)){
        $email=trim($m[1]);
        $name=trim(str_replace($m[1],'',$line)," \t\n\r\0\x0B<>-–—,;:\"'");
    }else{
        $email=$line;
    }
    $email=trim($email," \t\n\r\0\x0B<>;,\"");
    $email=mb_strtolower($email,'UTF-8');
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) return null;
    return ['name'=>$name,'email'=>$email];
}
function wenzel_lead_attendees_save_from_post(PDO $pdo,int $leadId,array $post): array {
    if(!$pdo->inTransaction()){
        wenzel_lead_calendar_schema_ensure($pdo);
    }
    $rows=[];
    $userIds=array_values(array_unique(array_filter(array_map('intval',(array)($post['attendee_user_ids']??[])))));
    if($userIds){
        $marks=implode(',',array_fill(0,count($userIds),'?'));
        $st=$pdo->prepare('SELECT id,name,email FROM users WHERE id IN ('.$marks.')');$st->execute($userIds);
        foreach($st->fetchAll() as $r){$email=mb_strtolower(trim((string)($r['email']??'')),'UTF-8');if(filter_var($email,FILTER_VALIDATE_EMAIL))$rows[$email]=['type'=>'internal_user','ref'=>(int)$r['id'],'name'=>(string)($r['name']??''),'email'=>$email];}
    }
    $contactIds=array_values(array_unique(array_filter(array_map('intval',(array)($post['attendee_contact_ids']??[])))));
    if($contactIds && db_table_exists($pdo,'customer_contacts')){
        $marks=implode(',',array_fill(0,count($contactIds),'?'));
        $st=$pdo->prepare('SELECT id,first_name,last_name,email FROM customer_contacts WHERE id IN ('.$marks.')');$st->execute($contactIds);
        foreach($st->fetchAll() as $r){$email=mb_strtolower(trim((string)($r['email']??'')),'UTF-8');$name=trim((string)($r['first_name']??'').' '.(string)($r['last_name']??''));if(filter_var($email,FILTER_VALIDATE_EMAIL))$rows[$email]=['type'=>'customer_contact','ref'=>(int)$r['id'],'name'=>$name,'email'=>$email];}
    }
    $externalRaw=(string)($post['external_attendees']??'');
    $externalRaw=str_replace(["\r\n","\r","\xC2\xA0"],["\n","\n",' '],$externalRaw);
    // Eine Adresse pro Zeile ist der Standard; Semikolon wird ebenfalls als
    // Trennzeichen akzeptiert. Kommas innerhalb eines Anzeigenamens bleiben erhalten.
    $externalParts=preg_split('/[;\n]+/u',$externalRaw,-1,PREG_SPLIT_NO_EMPTY) ?: [];
    $invalidExternal=[];
    foreach($externalParts as $line){
        $parsed=wenzel_lead_attendee_parse_external($line);
        if($parsed){
            $rows[$parsed['email']]=['type'=>'external','ref'=>null,'name'=>$parsed['name'],'email'=>$parsed['email']];
        }elseif(trim($line)!==''){
            $invalidExternal[]=trim($line);
        }
    }
    if($invalidExternal){
        throw new RuntimeException('Ungültige externe Teilnehmeradresse: '.implode(', ',$invalidExternal));
    }
    $ownTransaction=!$pdo->inTransaction();
    if($ownTransaction)$pdo->beginTransaction();
    try{
        $pdo->prepare('DELETE FROM lead_attendees WHERE lead_id=:lead_id')->execute([':lead_id'=>$leadId]);
        $ins=$pdo->prepare('INSERT INTO lead_attendees (lead_id,attendee_type,reference_id,display_name,email,response_status,source,created_at,updated_at) VALUES (:lead_id,:type,:ref,:name,:email,NULL,"wenzel",NOW(),NOW())');
        foreach($rows as $r)$ins->execute([':lead_id'=>$leadId,':type'=>$r['type'],':ref'=>$r['ref'],':name'=>$r['name'],':email'=>$r['email']]);
        $verify=$pdo->prepare('SELECT COUNT(*) FROM lead_attendees WHERE lead_id=:lead_id');
        $verify->execute([':lead_id'=>$leadId]);
        if((int)$verify->fetchColumn()!==count($rows)) throw new RuntimeException('Die Teilnehmer konnten nicht vollständig gespeichert werden.');
        if($ownTransaction&&$pdo->inTransaction())$pdo->commit();
    }catch(Throwable $e){
        if($ownTransaction&&$pdo->inTransaction())$pdo->rollBack();
        throw $e;
    }
    Audit::log('lead.attendees.saved',current_user_id(),'lead',(string)$leadId,['count'=>count($rows),'emails'=>array_keys($rows)]);
    return array_values($rows);
}
function wenzel_lead_attendees_graph_payload(PDO $pdo,int $leadId,string $organizerEmail=''): array {
    $organizerEmail=mb_strtolower(trim($organizerEmail),'UTF-8');$out=[];
    foreach(wenzel_lead_attendees_load($pdo,$leadId) as $r){$email=mb_strtolower(trim((string)$r['email']),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL)||($organizerEmail!==''&&$email===$organizerEmail))continue;$out[]=['emailAddress'=>['address'=>$email,'name'=>trim((string)($r['display_name']??''))],'type'=>'required'];}
    return $out;
}
function wenzel_lead_attendees_sync_from_graph(PDO $pdo,int $leadId,array $attendees): void {
    wenzel_lead_calendar_schema_ensure($pdo);$rows=[];
    foreach($attendees as $a){if(!is_array($a))continue;$ea=is_array($a['emailAddress']??null)?$a['emailAddress']:[];$email=mb_strtolower(trim((string)($ea['address']??'')),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;$name=trim((string)($ea['name']??''));$status='';if(is_array($a['status']??null))$status=trim((string)($a['status']['response']??''));$rows[$email]=['name'=>$name,'status'=>$status];}
    $pdo->prepare('DELETE FROM lead_attendees WHERE lead_id=:lead_id')->execute([':lead_id'=>$leadId]);
    $userFind=$pdo->prepare('SELECT id,name FROM users WHERE LOWER(email)=:email LIMIT 1');
    $contactFind=db_table_exists($pdo,'customer_contacts')?$pdo->prepare('SELECT id,TRIM(CONCAT(COALESCE(first_name,"")," ",COALESCE(last_name,""))) name FROM customer_contacts WHERE LOWER(email)=:email LIMIT 1'):null;
    $ins=$pdo->prepare('INSERT INTO lead_attendees (lead_id,attendee_type,reference_id,display_name,email,response_status,source,created_at,updated_at) VALUES (:lead_id,:type,:ref,:name,:email,:status,"outlook",NOW(),NOW())');
    foreach($rows as $email=>$r){$type='external';$ref=null;$name=$r['name'];$userFind->execute([':email'=>$email]);$u=$userFind->fetch();if($u){$type='internal_user';$ref=(int)$u['id'];if($name==='')$name=(string)$u['name'];}elseif($contactFind){$contactFind->execute([':email'=>$email]);$c=$contactFind->fetch();if($c){$type='customer_contact';$ref=(int)$c['id'];if($name==='')$name=(string)$c['name'];}}$ins->execute([':lead_id'=>$leadId,':type'=>$type,':ref'=>$ref,':name'=>$name,':email'=>$email,':status'=>$r['status']]);}
}

function wenzel_lead_m365_redirect_uri(): string {
    $base=trim((string)offer_setting_value('app_url',''));
    if($base===''){
        $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
        $base=$scheme.'://'.($_SERVER['HTTP_HOST']??'localhost');
    }
    return rtrim($base,'/').'/admin/leads/microsoft/callback';
}
function wenzel_lead_m365_scope_standard(): string {
    return 'openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Calendars.ReadWrite MailboxSettings.ReadWrite';
}
function wenzel_lead_m365_scope_personal_mail(): string {
    // Nur für bewusst verbundene zusätzliche persönliche Mailkonten.
    return 'openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Mail.Send';
}
function wenzel_lead_m365_scope_shared_mail(): string {
    // Nur bei ausdrücklicher Aktivierung von Shared-Mailbox-Funktionen.
    return 'openid profile email offline_access User.Read Mail.Read Mail.ReadWrite Mail.Send Mail.Read.Shared Mail.ReadWrite.Shared Mail.Send.Shared';
}
function wenzel_lead_m365_scope_for_mode(string $mode): string {
    return match($mode) {
        'profile' => 'openid profile email offline_access User.Read',
        'contacts' => 'openid profile email offline_access User.Read Contacts.ReadWrite',
        'mail', 'personal_mail' => wenzel_lead_m365_scope_personal_mail(),
        'shared_mail' => wenzel_lead_m365_scope_shared_mail(),
        default => wenzel_lead_m365_scope_standard(),
    };
}
function wenzel_m365_scope_join(array $scopes): string {
    $out=[];
    foreach($scopes as $scope){
        foreach(preg_split('/\s+/',trim((string)$scope))?:[] as $part){
            $part=trim($part);if($part==='')continue;
            $key=mb_strtolower($part,'UTF-8');if(!isset($out[$key]))$out[$key]=$part;
        }
    }
    return implode(' ',array_values($out));
}
function wenzel_m365_reconnect_profile(PDO $pdo,int $userId,int $connectionId): array {
    $connection=wenzel_m365_mail_connection($pdo,$userId,$connectionId);
    if(!$connection)throw new RuntimeException('Die ausgewählte Microsoft-Verbindung wurde nicht gefunden.');
    $scopes=['openid profile email offline_access User.Read'];
    $needsCalendar=!empty($connection['is_default_calendar']);
    if($needsCalendar)$scopes[]='Mail.Read Calendars.ReadWrite MailboxSettings.ReadWrite';
    $st=$pdo->prepare('SELECT mailbox_type,can_read,can_send,is_enabled FROM user_m365_mailboxes WHERE connection_id=:connection_id');
    $st->execute([':connection_id'=>$connectionId]);
    $needsPersonalRead=false;$needsPersonalSend=false;$needsSharedRead=false;$needsSharedSend=false;
    foreach($st->fetchAll()?:[] as $mailbox){
        if(empty($mailbox['is_enabled']))continue;
        $isShared=(string)($mailbox['mailbox_type']??'personal')==='shared';
        if($isShared){
            if(!empty($mailbox['can_read']))$needsSharedRead=true;
            if(!empty($mailbox['can_send']))$needsSharedSend=true;
        }else{
            if(!empty($mailbox['can_read']))$needsPersonalRead=true;
            if(!empty($mailbox['can_send']))$needsPersonalSend=true;
        }
    }
    if($needsPersonalRead||$needsSharedRead)$scopes[]='Mail.Read Mail.ReadWrite';
    if($needsPersonalSend||$needsSharedSend)$scopes[]='Mail.Send';
    if($needsSharedRead)$scopes[]='Mail.Read.Shared Mail.ReadWrite.Shared';
    if($needsSharedSend)$scopes[]='Mail.Send.Shared';
    return [
        'connection'=>$connection,
        'scope'=>wenzel_m365_scope_join($scopes),
        'sync_calendar'=>$needsCalendar,
        'uses_shared'=>$needsSharedRead||$needsSharedSend,
    ];
}
function wenzel_lead_m365_scope(): string { return wenzel_lead_m365_scope_standard(); }
function wenzel_m365_scope_has(string $scopeList,string $required): bool {
    $required=mb_strtolower(trim($required),'UTF-8');
    if($required==='')return false;
    $parts=preg_split('/\s+/',mb_strtolower(trim($scopeList),'UTF-8'))?:[];
    return in_array($required,$parts,true);
}
function wenzel_lead_m365_client_id(): string { return trim((string)offer_setting_value('auth_m365_client_id','')); }
function wenzel_lead_m365_client_secret(): string { return (string)offer_setting_value('auth_m365_client_secret',''); }
function wenzel_lead_m365_tenant(): string { $v=trim((string)offer_setting_value('auth_m365_tenant_id','common')); return $v!==''?$v:'common'; }
function wenzel_lead_m365_connection(\PDO $pdo,int $userId): ?array {
    wenzel_lead_calendar_schema_ensure($pdo);
    $st=$pdo->prepare('SELECT * FROM user_m365_calendar_connections WHERE user_id=:user_id LIMIT 1');
    $st->execute([':user_id'=>$userId]); $r=$st->fetch(); return $r?:null;
}
function wenzel_lead_m365_save_connection(\PDO $pdo,int $userId,array $token,array $me): void {
    $email=trim((string)($me['mail']??$me['userPrincipalName']??''));
    $access=(string)($token['access_token']??''); $refresh=(string)($token['refresh_token']??'');
    $expires=time()+(int)($token['expires_in']??3600)-120;
    $sql='INSERT INTO user_m365_calendar_connections (user_id,microsoft_email,access_token,refresh_token,token_expires_at,connection_status,last_error,connected_at,created_at,updated_at) VALUES (:user_id,:email,:access,:refresh,:expires,"connected",NULL,NOW(),NOW(),NOW()) ON DUPLICATE KEY UPDATE microsoft_email=VALUES(microsoft_email),access_token=VALUES(access_token),refresh_token=IF(VALUES(refresh_token)<>"",VALUES(refresh_token),refresh_token),token_expires_at=VALUES(token_expires_at),connection_status="connected",last_error=NULL,connected_at=NOW(),updated_at=NOW()';
    $pdo->prepare($sql)->execute([':user_id'=>$userId,':email'=>$email,':access'=>$access,':refresh'=>$refresh,':expires'=>$expires]);
}
function wenzel_lead_m365_access_token(\PDO $pdo,int $userId): string {
    if(db_table_exists($pdo,'user_m365_connections')){
        try{$st=$pdo->prepare('SELECT id FROM user_m365_connections WHERE user_id=:user_id AND is_default_calendar=1 AND connection_status IN ("connected","error") ORDER BY id ASC LIMIT 1');$st->execute([':user_id'=>$userId]);$connectionId=(int)($st->fetchColumn()?:0);if($connectionId>0)return wenzel_m365_mail_access_token($pdo,$userId,$connectionId);}catch(Throwable $e){error_log('Unified Microsoft token fallback: '.$e->getMessage());}
    }
    $c=wenzel_lead_m365_connection($pdo,$userId);
    if(!$c) throw new RuntimeException('Für diesen Benutzer besteht keine Microsoft-Kalenderverbindung.');
    if((string)$c['access_token']!=='' && (int)$c['token_expires_at']>time()+60) return (string)$c['access_token'];
    $clientId=wenzel_lead_m365_client_id(); $secret=wenzel_lead_m365_client_secret(); $refresh=(string)($c['refresh_token']??'');
    if($clientId===''||$secret===''||$refresh==='') throw new RuntimeException('Microsoft-Kalenderverbindung muss erneut hergestellt werden.');
    // Scope bewusst nicht mitsenden: Microsoft erneuert damit nur die beim
    // ursprünglichen Consent gewährten Berechtigungen und erweitert sie nicht.
    $token=wenzel_http_post_form('https://login.microsoftonline.com/'.wenzel_lead_m365_tenant().'/oauth2/v2.0/token',[
        'client_id'=>$clientId,'client_secret'=>$secret,'grant_type'=>'refresh_token','refresh_token'=>$refresh
    ]);
    $access=(string)($token['access_token']??''); if($access==='') throw new RuntimeException('Microsoft hat kein neues Access Token geliefert.');
    $newRefresh=(string)($token['refresh_token']??$refresh); $expires=time()+(int)($token['expires_in']??3600)-120;
    $pdo->prepare('UPDATE user_m365_calendar_connections SET access_token=:access,refresh_token=:refresh,token_expires_at=:expires,connection_status="connected",last_error=NULL,updated_at=NOW() WHERE user_id=:user_id')->execute([':access'=>$access,':refresh'=>$newRefresh,':expires'=>$expires,':user_id'=>$userId]);
    return $access;
}


// v1352: mehrere Microsoft-Konten und lesbare Postfächer je WeConnect-Benutzer.
// Kalenderverbindungen bleiben aus Rückwärtskompatibilitätsgründen in
// user_m365_calendar_connections. Der Mailimport verwendet das getrennte Modell.
function wenzel_m365_mail_schema_ensure(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_connections (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id BIGINT UNSIGNED NOT NULL,
        tenant_id VARCHAR(100) NOT NULL DEFAULT '',
        microsoft_user_id VARCHAR(190) NOT NULL,
        microsoft_email VARCHAR(190) NOT NULL,
        display_name VARCHAR(190) NULL,
        access_token_cipher MEDIUMTEXT NULL,
        refresh_token_cipher MEDIUMTEXT NULL,
        token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
        granted_scopes TEXT NULL,
        connection_status VARCHAR(30) NOT NULL DEFAULT 'connected',
        is_default_mail TINYINT(1) NOT NULL DEFAULT 0,
        is_default_calendar TINYINT(1) NOT NULL DEFAULT 0,
        last_error TEXT NULL,
        connected_at DATETIME NULL,
        last_used_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_user_m365_connection_identity (user_id,tenant_id,microsoft_user_id),
        KEY idx_user_m365_connections_user (user_id,connection_status,is_default_mail,is_default_calendar)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $connectionCols=db_table_columns($pdo,'user_m365_connections');
    if(!isset($connectionCols['is_default_calendar'])){try{$pdo->exec('ALTER TABLE user_m365_connections ADD COLUMN is_default_calendar TINYINT(1) NOT NULL DEFAULT 0 AFTER is_default_mail');}catch(Throwable $e){error_log('user_m365_connections calendar flag migration: '.$e->getMessage());}}
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_mailboxes (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        connection_id BIGINT UNSIGNED NOT NULL,
        mailbox_address VARCHAR(190) NOT NULL,
        graph_mailbox_id VARCHAR(190) NULL,
        display_name VARCHAR(190) NULL,
        mailbox_type VARCHAR(30) NOT NULL DEFAULT 'personal',
        can_read TINYINT(1) NOT NULL DEFAULT 1,
        can_read_attachments TINYINT(1) NOT NULL DEFAULT 1,
        can_mark_read TINYINT(1) NOT NULL DEFAULT 0,
        can_send TINYINT(1) NOT NULL DEFAULT 0,
        send_mode VARCHAR(30) NOT NULL DEFAULT 'own',
        is_default_sender TINYINT(1) NOT NULL DEFAULT 0,
        reply_to_address VARCHAR(190) NULL,
        last_send_at DATETIME NULL,
        last_send_error TEXT NULL,
        is_enabled TINYINT(1) NOT NULL DEFAULT 1,
        verification_status VARCHAR(30) NOT NULL DEFAULT 'pending',
        verified_at DATETIME NULL,
        last_error TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_user_m365_mailbox (connection_id,mailbox_address),
        KEY idx_user_m365_mailboxes_connection (connection_id,is_enabled,can_read)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $mailboxCols=db_table_columns($pdo,'user_m365_mailboxes');
    foreach([
        'can_send'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN can_send TINYINT(1) NOT NULL DEFAULT 0 AFTER can_mark_read',
        'send_mode'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN send_mode VARCHAR(30) NOT NULL DEFAULT "own" AFTER can_send',
        'is_default_sender'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN is_default_sender TINYINT(1) NOT NULL DEFAULT 0 AFTER send_mode',
        'reply_to_address'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN reply_to_address VARCHAR(190) NULL AFTER is_default_sender',
        'last_send_at'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN last_send_at DATETIME NULL AFTER reply_to_address',
        'last_send_error'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN last_send_error TEXT NULL AFTER last_send_at',
        'graph_mailbox_id'=>'ALTER TABLE user_m365_mailboxes ADD COLUMN graph_mailbox_id VARCHAR(190) NULL AFTER mailbox_address'
    ] as $column=>$sql){if(!isset($mailboxCols[$column])){try{$pdo->exec($sql);}catch(Throwable $e){error_log('M365 mailbox schema '.$column.': '.$e->getMessage());}}}
    // Persönliche Postfächer erhalten nur jene Fähigkeiten, die im konkreten
    // OAuth-Token tatsächlich freigegeben wurden. Mail.Send.Shared darf nicht
    // fälschlich als Mail.Send interpretiert werden.
    try{$pdo->exec("UPDATE user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id SET m.can_read=IF(FIND_IN_SET('Mail.Read',REPLACE(TRIM(COALESCE(c.granted_scopes,'')),' ',','))>0,1,0),m.can_read_attachments=IF(FIND_IN_SET('Mail.Read',REPLACE(TRIM(COALESCE(c.granted_scopes,'')),' ',','))>0,1,0),m.can_send=IF(FIND_IN_SET('Mail.Send',REPLACE(TRIM(COALESCE(c.granted_scopes,'')),' ',','))>0,1,0),m.send_mode='own' WHERE m.mailbox_type='personal'");}catch(Throwable $ignored){}
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_m365_mail_preferences (
        user_id BIGINT UNSIGNED NOT NULL,
        default_connection_id BIGINT UNSIGNED NULL,
        default_mailbox_id BIGINT UNSIGNED NULL,
        default_folder_id VARCHAR(255) NULL,
        default_folder_name VARCHAR(190) NULL,
        default_sender_mailbox_id BIGINT UNSIGNED NULL,
        last_sender_mailbox_id BIGINT UNSIGNED NULL,
        remember_last_selection TINYINT(1) NOT NULL DEFAULT 1,
        last_connection_id BIGINT UNSIGNED NULL,
        last_mailbox_id BIGINT UNSIGNED NULL,
        last_folder_id VARCHAR(255) NULL,
        last_folder_name VARCHAR(190) NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $prefCols=db_table_columns($pdo,'user_m365_mail_preferences');
    if(!isset($prefCols['default_sender_mailbox_id'])){try{$pdo->exec('ALTER TABLE user_m365_mail_preferences ADD COLUMN default_sender_mailbox_id BIGINT UNSIGNED NULL AFTER default_folder_name');}catch(Throwable $e){error_log('M365 sender preference migration: '.$e->getMessage());}}
    if(!isset($prefCols['last_sender_mailbox_id'])){try{$pdo->exec('ALTER TABLE user_m365_mail_preferences ADD COLUMN last_sender_mailbox_id BIGINT UNSIGNED NULL AFTER default_sender_mailbox_id');}catch(Throwable $e){error_log('M365 sender preference migration: '.$e->getMessage());}}
    foreach(['offer_mail_log'=>['sender_connection_id'=>'BIGINT UNSIGNED NULL','sender_mailbox_id'=>'BIGINT UNSIGNED NULL','from_email'=>'VARCHAR(190) NULL'], 'lead_mail_log'=>['sender_connection_id'=>'BIGINT UNSIGNED NULL','sender_mailbox_id'=>'BIGINT UNSIGNED NULL','from_email'=>'VARCHAR(190) NULL']] as $table=>$columns){
        if(!db_table_exists($pdo,$table))continue;$cols=db_table_columns($pdo,$table);
        foreach($columns as $column=>$definition){if(!isset($cols[$column])){try{$pdo->exec('ALTER TABLE '.$table.' ADD COLUMN '.$column.' '.$definition);}catch(Throwable $e){error_log('M365 log schema '.$table.'.'.$column.': '.$e->getMessage());}}}
    }
}
function wenzel_m365_token_key(): string {
    return hash('sha256',wenzel_customer_request_access_crypto_key().'|wenzel-m365-token-v1',true);
}
function wenzel_m365_token_encrypt(string $plain): string {
    if($plain==='')return '';
    if(!function_exists('openssl_encrypt'))throw new RuntimeException('OpenSSL ist für Microsoft-Verbindungen erforderlich.');
    $iv=random_bytes(12);$tag='';
    $cipher=openssl_encrypt($plain,'aes-256-gcm',wenzel_m365_token_key(),OPENSSL_RAW_DATA,$iv,$tag,'wenzel-m365-token');
    if($cipher===false)throw new RuntimeException('Microsoft-Token konnte nicht verschlüsselt werden.');
    return 'v1.'.rtrim(strtr(base64_encode($iv.$tag.$cipher),'+/','-_'),'=');
}
function wenzel_m365_token_decrypt(string $payload): string {
    if($payload==='')return '';
    // Rückwärtskompatibilität für während der Migration übernommene Klartextwerte.
    if(!str_starts_with($payload,'v1.'))return $payload;
    $encoded=strtr(substr($payload,3),'-_','+/');$encoded.=str_repeat('=',(4-strlen($encoded)%4)%4);$raw=base64_decode($encoded,true);
    if($raw===false||strlen($raw)<29)return '';
    $iv=substr($raw,0,12);$tag=substr($raw,12,16);$cipher=substr($raw,28);
    $plain=openssl_decrypt($cipher,'aes-256-gcm',wenzel_m365_token_key(),OPENSSL_RAW_DATA,$iv,$tag,'wenzel-m365-token');
    return is_string($plain)?$plain:'';
}
function wenzel_offer_mail_m365_client_secret(): string {
    $encrypted=trim((string)offer_setting_value('offer_mail_m365_client_secret_encrypted',''));
    if($encrypted!==''){
        $plain=wenzel_m365_token_decrypt($encrypted);
        if($plain==='')throw new RuntimeException('Das verschlüsselte Microsoft-365-Client-Secret ist ungültig oder nicht mehr entschlüsselbar.');
        return $plain;
    }
    // Nur als Übergang bis zur kontrollierten Ausführung des Migrationswerkzeugs.
    return (string)offer_setting_value('offer_mail_m365_client_secret','');
}
function wenzel_m365_token_claims(string $access): array {
    $parts=explode('.',$access);if(count($parts)<2)return [];
    $body=$parts[1];$body.=str_repeat('=',(4-strlen($body)%4)%4);
    $raw=base64_decode(strtr($body,'-_','+/'),true);$data=$raw!==false?json_decode($raw,true):null;
    return is_array($data)?$data:[];
}
function wenzel_m365_mail_save_connection(PDO $pdo,int $userId,array $token,array $me,bool $makeDefault=false): int {
    wenzel_m365_mail_schema_ensure($pdo);
    $access=(string)($token['access_token']??'');$refresh=(string)($token['refresh_token']??'');
    $claims=wenzel_m365_token_claims($access);
    $tenant=trim((string)($claims['tid']??wenzel_lead_m365_tenant()));
    $msId=trim((string)($me['id']??$claims['oid']??''));
    $email=mb_strtolower(trim((string)($me['mail']??$me['userPrincipalName']??$claims['preferred_username']??'')),'UTF-8');
    if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Microsoft hat keine gültige Konto-E-Mail-Adresse geliefert.');
    if($msId==='')$msId='email:'.$email;
    $display=trim((string)($me['displayName']??$email));
    $expires=time()+(int)($token['expires_in']??3600)-120;
    $scope=trim((string)($token['scope']??$claims['scp']??''));
    $find=$pdo->prepare('SELECT id,is_default_mail FROM user_m365_connections WHERE user_id=:user_id AND tenant_id=:tenant_id AND microsoft_user_id=:microsoft_user_id LIMIT 1');
    $find->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$msId]);$existing=$find->fetch();
    if(!$existing){$legacyFind=$pdo->prepare('SELECT id,is_default_mail FROM user_m365_connections WHERE user_id=:user_id AND LOWER(microsoft_email)=:email AND (microsoft_user_id LIKE "legacy:%" OR microsoft_user_id LIKE "email:%") ORDER BY id LIMIT 1');$legacyFind->execute([':user_id'=>$userId,':email'=>$email]);$existing=$legacyFind->fetch();}
    if(!$existing){$countSt=$pdo->prepare('SELECT COUNT(*) FROM user_m365_connections WHERE user_id=:user_id');$countSt->execute([':user_id'=>$userId]);$makeDefault=$makeDefault||((int)$countSt->fetchColumn()===0);}
    if($makeDefault)$pdo->prepare('UPDATE user_m365_connections SET is_default_mail=0 WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
    if($existing){
        $id=(int)$existing['id'];
        $sets=['tenant_id=:tenant_id','microsoft_user_id=:microsoft_user_id','microsoft_email=:email','display_name=:display_name','access_token_cipher=:access','token_expires_at=:expires','granted_scopes=:scopes','connection_status="connected"','last_error=NULL','connected_at=NOW()','updated_at=NOW()'];
        $params=[':tenant_id'=>$tenant,':microsoft_user_id'=>$msId,':email'=>$email,':display_name'=>$display,':access'=>wenzel_m365_token_encrypt($access),':expires'=>$expires,':scopes'=>$scope,':id'=>$id];
        if($refresh!==''){$sets[]='refresh_token_cipher=:refresh';$params[':refresh']=wenzel_m365_token_encrypt($refresh);}
        if($makeDefault)$sets[]='is_default_mail=1';
        $pdo->prepare('UPDATE user_m365_connections SET '.implode(',',$sets).' WHERE id=:id')->execute($params);
    }else{
        $st=$pdo->prepare('INSERT INTO user_m365_connections (user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,access_token_cipher,refresh_token_cipher,token_expires_at,granted_scopes,connection_status,is_default_mail,last_error,connected_at,created_at,updated_at) VALUES (:user_id,:tenant_id,:microsoft_user_id,:email,:display_name,:access,:refresh,:expires,:scopes,"connected",:is_default,NULL,NOW(),NOW(),NOW())');
        $st->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$msId,':email'=>$email,':display_name'=>$display,':access'=>wenzel_m365_token_encrypt($access),':refresh'=>wenzel_m365_token_encrypt($refresh),':expires'=>$expires,':scopes'=>$scope,':is_default'=>$makeDefault?1:0]);
        $id=(int)$pdo->lastInsertId();
    }
    $canRead=wenzel_m365_scope_has($scope,'Mail.Read');
    $canSend=wenzel_m365_scope_has($scope,'Mail.Send');
    $verification=($canRead||$canSend)?'verified':'connected';
    $mb=$pdo->prepare('INSERT INTO user_m365_mailboxes (connection_id,mailbox_address,display_name,mailbox_type,can_read,can_read_attachments,can_mark_read,can_send,send_mode,is_enabled,verification_status,verified_at,last_error,created_at,updated_at) VALUES (:connection_id,:address,:display_name,"personal",:can_read,:can_read_attachments,0,:can_send,"own",1,:verification,NOW(),NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),mailbox_type="personal",can_read=VALUES(can_read),can_read_attachments=VALUES(can_read_attachments),can_send=VALUES(can_send),send_mode="own",is_enabled=1,verification_status=VALUES(verification_status),verified_at=NOW(),last_error=NULL,updated_at=NOW()');
    $mb->execute([':connection_id'=>$id,':address'=>$email,':display_name'=>$display,':can_read'=>$canRead?1:0,':can_read_attachments'=>$canRead?1:0,':can_send'=>$canSend?1:0,':verification'=>$verification]);
    return $id;
}
function wenzel_m365_mail_migrate_legacy(PDO $pdo,int $userId): void {
    wenzel_m365_mail_schema_ensure($pdo);
    $legacy=wenzel_lead_m365_connection($pdo,$userId);if(!$legacy)return;
    $email=mb_strtolower(trim((string)($legacy['microsoft_email']??'')),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL))return;
    $exists=$pdo->prepare('SELECT id,microsoft_user_id FROM user_m365_connections WHERE user_id=:user_id AND LOWER(microsoft_email)=:email ORDER BY id LIMIT 1');$exists->execute([':user_id'=>$userId,':email'=>$email]);$existing=$exists->fetch();$existingId=(int)($existing['id']??0);
    if($existingId>0){
        if(str_starts_with((string)($existing['microsoft_user_id']??''),'legacy:')){
            // v1352 hat bei der Legacy-Übernahme irrtümlich erweiterte Scopes
            // eingetragen. Legacy-Verbindungen stammen sicher aus dem bewährten
            // Standardprofil und werden hier entsprechend korrigiert.
            $pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=1,granted_scopes=:scopes WHERE id=:id')->execute([':scopes'=>wenzel_lead_m365_scope_standard(),':id'=>$existingId]);
            $pdo->prepare('UPDATE user_m365_mailboxes SET can_read=1,can_read_attachments=1,can_send=0,send_mode="own" WHERE connection_id=:id AND mailbox_type="personal"')->execute([':id'=>$existingId]);
        }else{$pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=1 WHERE id=:id')->execute([':id'=>$existingId]);}
        return;
    }
    $token=['access_token'=>(string)($legacy['access_token']??''),'refresh_token'=>(string)($legacy['refresh_token']??''),'expires_in'=>max(120,(int)($legacy['token_expires_at']??0)-time()+120),'scope'=>wenzel_lead_m365_scope_standard()];
    $me=['id'=>'legacy:'.hash('sha256',$email),'mail'=>$email,'displayName'=>$email];
    try{$id=wenzel_m365_mail_save_connection($pdo,$userId,$token,$me,false);$pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=1 WHERE id=:id')->execute([':id'=>$id]);}catch(Throwable $e){error_log('M365 legacy mail migration: '.$e->getMessage());}
}
function wenzel_m365_mail_ensure_personal_mailboxes(PDO $pdo,int $userId): void {
    $st=$pdo->prepare('SELECT id,microsoft_email,display_name,granted_scopes FROM user_m365_connections WHERE user_id=:user_id AND connection_status="connected"');
    $st->execute([':user_id'=>$userId]);
    $save=$pdo->prepare('INSERT INTO user_m365_mailboxes (connection_id,mailbox_address,display_name,mailbox_type,can_read,can_read_attachments,can_mark_read,can_send,send_mode,is_enabled,verification_status,verified_at,last_error,created_at,updated_at) VALUES (:connection_id,:address,:display_name,"personal",:can_read,:can_read_attachments,0,:can_send,"own",1,:verification,NOW(),NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name),mailbox_type="personal",can_read=VALUES(can_read),can_read_attachments=VALUES(can_read_attachments),can_send=VALUES(can_send),send_mode="own",is_enabled=1,verification_status=VALUES(verification_status),verified_at=NOW(),last_error=NULL,updated_at=NOW()');
    foreach($st->fetchAll()?:[] as $connection){
        $email=mb_strtolower(trim((string)($connection['microsoft_email']??'')),'UTF-8');if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;
        $scopes=(string)($connection['granted_scopes']??'');$canRead=wenzel_m365_scope_has($scopes,'Mail.Read');$canSend=wenzel_m365_scope_has($scopes,'Mail.Send');
        if(!$canRead&&!$canSend)continue;
        $display=trim((string)($connection['display_name']??''));if($display==='')$display=$email;
        $save->execute([':connection_id'=>(int)$connection['id'],':address'=>$email,':display_name'=>$display,':can_read'=>$canRead?1:0,':can_read_attachments'=>$canRead?1:0,':can_send'=>$canSend?1:0,':verification'=>($canRead||$canSend)?'verified':'connected']);
    }
}
function wenzel_m365_mail_connections(PDO $pdo,int $userId): array {
    wenzel_m365_mail_migrate_legacy($pdo,$userId);
    wenzel_m365_mail_ensure_personal_mailboxes($pdo,$userId);
    $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id ORDER BY is_default_mail DESC,display_name,microsoft_email,id');$st->execute([':user_id'=>$userId]);return $st->fetchAll()?:[];
}
function wenzel_m365_mailboxes(PDO $pdo,int $userId,int $connectionId=0): array {
    wenzel_m365_mail_migrate_legacy($pdo,$userId);
    wenzel_m365_mail_ensure_personal_mailboxes($pdo,$userId);
    $sql='SELECT m.*,c.user_id,c.microsoft_email connection_email,c.display_name connection_name,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id WHERE c.user_id=:user_id';$params=[':user_id'=>$userId];
    if($connectionId>0){$sql.=' AND c.id=:connection_id';$params[':connection_id']=$connectionId;}
    $sql.=' ORDER BY c.is_default_mail DESC,c.display_name,m.mailbox_type="personal" DESC,m.display_name,m.mailbox_address';
    $st=$pdo->prepare($sql);$st->execute($params);return $st->fetchAll()?:[];
}
function wenzel_m365_mailbox_can_read(array $mailbox): bool {
    if((string)($mailbox['connection_status']??'')!=='connected'||empty($mailbox['is_enabled'])||empty($mailbox['can_read']))return false;
    $scopes=(string)($mailbox['granted_scopes']??'');$type=(string)($mailbox['mailbox_type']??'personal');
    if($type==='shared')return wenzel_m365_scope_has($scopes,'Mail.Read.Shared');
    return wenzel_m365_scope_has($scopes,'Mail.Read');
}
function wenzel_m365_mail_connection(PDO $pdo,int $userId,int $connectionId): ?array {
    wenzel_m365_mail_migrate_legacy($pdo,$userId);
    $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE id=:id AND user_id=:user_id LIMIT 1');$st->execute([':id'=>$connectionId,':user_id'=>$userId]);$r=$st->fetch();return $r?:null;
}
function wenzel_m365_mailbox(PDO $pdo,int $userId,int $mailboxId): ?array {
    $st=$pdo->prepare('SELECT m.*,c.user_id,c.microsoft_email connection_email,c.display_name connection_name,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id WHERE m.id=:id AND c.user_id=:user_id LIMIT 1');$st->execute([':id'=>$mailboxId,':user_id'=>$userId]);$r=$st->fetch();return $r?:null;
}
function wenzel_m365_mail_access_token(PDO $pdo,int $userId,int $connectionId): string {
    $c=wenzel_m365_mail_connection($pdo,$userId,$connectionId);if(!$c)throw new RuntimeException('Das ausgewählte Microsoft-Konto ist nicht verfügbar.');
    $access=wenzel_m365_token_decrypt((string)($c['access_token_cipher']??''));
    if($access!==''&&(int)$c['token_expires_at']>time()+60){$pdo->prepare('UPDATE user_m365_connections SET last_used_at=NOW() WHERE id=:id')->execute([':id'=>$connectionId]);return $access;}
    $refresh=wenzel_m365_token_decrypt((string)($c['refresh_token_cipher']??''));
    if($refresh==='')throw new RuntimeException('Das Microsoft-Konto muss erneut verbunden werden.');
    try{
        // Kein scope-Parameter beim Refresh: exakt die bereits gewährten Rechte behalten.
        $token=wenzel_http_post_form('https://login.microsoftonline.com/'.($c['tenant_id']?:wenzel_lead_m365_tenant()).'/oauth2/v2.0/token',['client_id'=>wenzel_lead_m365_client_id(),'client_secret'=>wenzel_lead_m365_client_secret(),'grant_type'=>'refresh_token','refresh_token'=>$refresh]);
        $access=(string)($token['access_token']??'');if($access==='')throw new RuntimeException('Microsoft hat kein neues Access Token geliefert.');
        $newRefresh=(string)($token['refresh_token']??$refresh);$expires=time()+(int)($token['expires_in']??3600)-120;
        $pdo->prepare('UPDATE user_m365_connections SET access_token_cipher=:access,refresh_token_cipher=:refresh,token_expires_at=:expires,granted_scopes=:scopes,connection_status="connected",last_error=NULL,last_used_at=NOW(),updated_at=NOW() WHERE id=:id')->execute([':access'=>wenzel_m365_token_encrypt($access),':refresh'=>wenzel_m365_token_encrypt($newRefresh),':expires'=>$expires,':scopes'=>(string)($token['scope']??$c['granted_scopes']??''),':id'=>$connectionId]);
        return $access;
    }catch(Throwable $e){$pdo->prepare('UPDATE user_m365_connections SET connection_status="error",last_error=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':id'=>$connectionId]);throw $e;}
}
function wenzel_m365_profile_connections(PDO $pdo,int $userId): array {
    wenzel_m365_mail_schema_ensure($pdo);
    wenzel_m365_mail_migrate_legacy($pdo,$userId);
    $st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id ORDER BY connection_status="connected" DESC,is_default_calendar DESC,is_default_mail DESC,display_name,microsoft_email,id');
    $st->execute([':user_id'=>$userId]);
    return $st->fetchAll()?:[];
}
function wenzel_m365_profile_connection(PDO $pdo,int $userId,int $connectionId=0): ?array {
    $connections=wenzel_m365_profile_connections($pdo,$userId);
    if($connectionId>0){foreach($connections as $connection){if((int)$connection['id']===$connectionId)return $connection;}}
    foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected'&&!empty($connection['is_default_calendar']))return $connection;}
    foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected'&&!empty($connection['is_default_mail']))return $connection;}
    foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected')return $connection;}
    return $connections[0]??null;
}
function wenzel_m365_profile_read(PDO $pdo,int $userId,int $connectionId=0): array {
    $connection=wenzel_m365_profile_connection($pdo,$userId,$connectionId);
    if(!$connection)throw new RuntimeException('Für dieses Benutzerkonto ist noch kein Microsoft-365-Konto verbunden.');
    if((string)($connection['connection_status']??'')!=='connected')throw new RuntimeException('Die gewählte Microsoft-365-Verbindung ist nicht aktiv und muss erneuert werden.');
    $scopes=(string)($connection['granted_scopes']??'');
    if(!wenzel_m365_scope_has($scopes,'User.Read'))throw new RuntimeException('Der Microsoft-Verbindung fehlt die Berechtigung User.Read.');
    $access=wenzel_m365_mail_access_token($pdo,$userId,(int)$connection['id']);
    $fields=['id','displayName','givenName','surname','jobTitle','department','companyName','mail','userPrincipalName','businessPhones','mobilePhone','faxNumber','officeLocation','streetAddress','postalCode','city','state','country','preferredLanguage','employeeId','employeeType','mySite','aboutMe'];
    $url='https://graph.microsoft.com/v1.0/me?%24select='.rawurlencode(implode(',',$fields));
    $profile=wenzel_graph_request('GET',$url,$access);
    $photoAvailable=false;$photoError='';$photo=[];
    try{$photo=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/photo',$access);$photoAvailable=!empty($photo['id'])||isset($photo['height'])||isset($photo['width']);}
    catch(Throwable $e){$message=$e->getMessage();if(stripos($message,'ImageNotFound')===false&&stripos($message,'photo')===false&&stripos($message,'404')===false)$photoError=$message;}
    return ['connection'=>$connection,'profile'=>$profile,'photo_available'=>$photoAvailable,'photo'=>$photo,'photo_error'=>$photoError,'loaded_at'=>date('Y-m-d H:i:s')];
}
function wenzel_m365_profile_save_connection(PDO $pdo,int $userId,array $token,array $me): int {
    wenzel_m365_mail_schema_ensure($pdo);
    $access=(string)($token['access_token']??'');$claims=wenzel_m365_token_claims($access);
    $tenant=trim((string)($claims['tid']??wenzel_lead_m365_tenant()));
    $microsoftId=trim((string)($me['id']??$claims['oid']??''));
    $email=mb_strtolower(trim((string)($me['mail']??$me['userPrincipalName']??$claims['preferred_username']??'')),'UTF-8');
    if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Microsoft hat keine gültige Konto-E-Mail-Adresse geliefert.');
    $existing=null;
    if($microsoftId!==''){$st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id AND tenant_id=:tenant_id AND microsoft_user_id=:microsoft_user_id LIMIT 1');$st->execute([':user_id'=>$userId,':tenant_id'=>$tenant,':microsoft_user_id'=>$microsoftId]);$existing=$st->fetch()?:null;}
    if(!$existing){$st=$pdo->prepare('SELECT * FROM user_m365_connections WHERE user_id=:user_id AND LOWER(microsoft_email)=:email ORDER BY connection_status="connected" DESC,id LIMIT 1');$st->execute([':user_id'=>$userId,':email'=>$email]);$existing=$st->fetch()?:null;}
    if($existing){
        $hasExtendedScope=false;
        foreach(preg_split('/\s+/',trim((string)($existing['granted_scopes']??'')))?:[] as $scope){$scopeLower=mb_strtolower(trim($scope),'UTF-8');if($scopeLower===''||in_array($scopeLower,['openid','profile','email','offline_access','user.read'],true))continue;$hasExtendedScope=true;break;}
        if($hasExtendedScope){
            // Eine reine Profilfreigabe darf vorhandene Mail-/Kalender-Tokens nicht ersetzen.
            $pdo->prepare('UPDATE user_m365_connections SET microsoft_email=:email,display_name=:display_name,updated_at=NOW() WHERE id=:id AND user_id=:user_id')->execute([':email'=>$email,':display_name'=>trim((string)($me['displayName']??$email)),':id'=>(int)$existing['id'],':user_id'=>$userId]);
            return (int)$existing['id'];
        }
    }
    return wenzel_m365_mail_save_connection($pdo,$userId,$token,$me,false);
}
function wenzel_graph_binary_request(string $url,string $accessToken): array {
    if(!function_exists('curl_init'))throw new RuntimeException('PHP-cURL ist für Microsoft Graph erforderlich.');
    $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$accessToken,'Accept: image/*'],CURLOPT_TIMEOUT=>30]);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$contentType=(string)(curl_getinfo($ch,CURLINFO_CONTENT_TYPE)?:'');$error=curl_error($ch);
    if($body===false)throw new RuntimeException('Graph-HTTP-Fehler: '.$error);
    if($status<200||$status>=300){$json=json_decode((string)$body,true);$message=is_array($json)?(string)($json['error']['message']??$json['error_description']??'Microsoft Graph Fehler'):'Microsoft Graph Fehler';throw new RuntimeException($message,$status);}
    return ['body'=>(string)$body,'content_type'=>$contentType!==''?$contentType:'image/jpeg','status'=>$status];
}
function wenzel_m365_profile_text(mixed $value): string {
    if(is_array($value)){$parts=[];foreach($value as $item){$item=trim((string)$item);if($item!=='')$parts[]=$item;}return implode(', ',$parts);}
    return trim((string)$value);
}
function wenzel_m365_profile_address(array $profile): string {
    $line1=wenzel_m365_profile_text($profile['streetAddress']??'');$line2=trim(wenzel_m365_profile_text($profile['postalCode']??'').' '.wenzel_m365_profile_text($profile['city']??''));$line3=wenzel_m365_profile_text($profile['state']??'');$line4=wenzel_m365_profile_text($profile['country']??'');
    return implode(', ',array_values(array_filter([$line1,$line2,$line3,$line4],static fn(string $v): bool=>$v!=='')));
}

function wenzel_m365_mailbox_graph_base(array $mailbox): string {
    $type=(string)($mailbox['mailbox_type']??'personal');$address=trim((string)($mailbox['graph_mailbox_id']??''));if($address==='')$address=trim((string)($mailbox['mailbox_address']??''));
    return $type==='personal'?'https://graph.microsoft.com/v1.0/me':'https://graph.microsoft.com/v1.0/users/'.rawurlencode($address);
}
function wenzel_m365_graph_filter_string(string $value): string {
    return str_replace("'", "''", $value);
}
function wenzel_m365_shared_mailbox_resolve(string $access,string $address): array {
    $address=mb_strtolower(trim($address),'UTF-8');
    if(!filter_var($address,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Bitte eine gültige Shared-Mailbox-Adresse eingeben.');
    $select='id,displayName,mail,userPrincipalName';
    try{
        $direct=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/users/'.rawurlencode($address).'?%24select='.rawurlencode($select),$access);
        if(!empty($direct['id']))return $direct;
    }catch(Throwable $ignored){}
    $quoted=wenzel_m365_graph_filter_string($address);
    $filter="mail eq '".$quoted."' or userPrincipalName eq '".$quoted."' or proxyAddresses/any(p:p eq 'SMTP:".$quoted."' or p eq 'smtp:".$quoted."')";
    try{
        $res=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/users?%24top=5&%24select='.rawurlencode($select).'&%24filter='.rawurlencode($filter),$access);
        $rows=is_array($res['value']??null)?$res['value']:[];
        foreach($rows as $row){if(!is_array($row)||empty($row['id']))continue;return $row;}
    }catch(Throwable $ignored){}
    return ['id'=>$address,'displayName'=>'','mail'=>$address,'userPrincipalName'=>$address];
}
function wenzel_m365_shared_mailbox_verify_read(string $access,string $address): array {
    $resolved=wenzel_m365_shared_mailbox_resolve($access,$address);
    $identifiers=[];
    foreach([(string)($resolved['id']??''),(string)($resolved['userPrincipalName']??''),(string)($resolved['mail']??''),$address] as $identifier){
        $identifier=trim($identifier);
        if($identifier!==''&&!in_array($identifier,$identifiers,true))$identifiers[]=$identifier;
    }
    if(!$identifiers)throw new RuntimeException('Microsoft Graph hat keine eindeutige ID für diese Shared Mailbox geliefert.');
    $errors=[];
    foreach($identifiers as $identifier){
        $base='https://graph.microsoft.com/v1.0/users/'.rawurlencode($identifier);
        foreach([
            $base.'/mailFolders/inbox?%24select=id,displayName,totalItemCount,unreadItemCount',
            $base.'/messages?%24top=1&%24select=id,subject,receivedDateTime',
            $base.'/mailFolders?%24top=1&%24select=id,displayName,totalItemCount,unreadItemCount',
        ] as $url){
            try{
                wenzel_graph_request('GET',$url,$access);
                $resolved['id']=$identifier;
                return $resolved;
            }catch(Throwable $e){
                $errors[]=$e->getMessage();
            }
        }
    }
    $message=implode(' | ',array_values(array_unique(array_filter($errors))));
    if($message==='')$message='Microsoft Graph hat den Mail-Store nicht geöffnet.';
    $profile='';
    foreach([(string)($resolved['displayName']??''),(string)($resolved['mail']??''),(string)($resolved['userPrincipalName']??''),$address] as $candidate){$candidate=trim($candidate);if($candidate!==''){$profile=$candidate;break;}}
    if($profile==='')$profile=$address;
    throw new RuntimeException('Shared Mailbox „'.$profile.'“ wurde in Graph gefunden, aber Exchange gibt den Mail-Store für das verbundene Microsoft-Konto nicht frei. Bitte prüfen Sie Full Access für genau dieses Konto, ob die Berechtigung bereits repliziert ist und ob die Mailbox in Exchange Online vollständig bereitgestellt ist. Graph-Meldung: '.$message);
}
function wenzel_m365_mail_preferences(PDO $pdo,int $userId): array {
    wenzel_m365_mail_schema_ensure($pdo);$st=$pdo->prepare('SELECT * FROM user_m365_mail_preferences WHERE user_id=:user_id LIMIT 1');$st->execute([':user_id'=>$userId]);$r=$st->fetch();return $r?:[];
}
function wenzel_m365_mail_selection(PDO $pdo,int $userId,int $connectionId=0,int $mailboxId=0,string $folderId=''): array {
    $connections=wenzel_m365_mail_connections($pdo,$userId);$mailboxes=wenzel_m365_mailboxes($pdo,$userId);$pref=wenzel_m365_mail_preferences($pdo,$userId);
    if($connectionId<1)$connectionId=(int)(($pref['remember_last_selection']??1)?($pref['last_connection_id']??0):($pref['default_connection_id']??0));
    if($connectionId<1){foreach($connections as $c){if(!empty($c['is_default_mail'])){$connectionId=(int)$c['id'];break;}}}
    if($connectionId<1&&$connections)$connectionId=(int)$connections[0]['id'];
    if($mailboxId<1)$mailboxId=(int)(($pref['remember_last_selection']??1)?($pref['last_mailbox_id']??0):($pref['default_mailbox_id']??0));
    $selectedMailbox=null;foreach($mailboxes as $m){if((int)$m['id']===$mailboxId&&(int)$m['connection_id']===$connectionId&&wenzel_m365_mailbox_can_read($m)){$selectedMailbox=$m;break;}}
    if(!$selectedMailbox){foreach($mailboxes as $m){if((int)$m['connection_id']===$connectionId&&wenzel_m365_mailbox_can_read($m)){$selectedMailbox=$m;$mailboxId=(int)$m['id'];break;}}}
    if(!$selectedMailbox){foreach($mailboxes as $m){if(wenzel_m365_mailbox_can_read($m)){$selectedMailbox=$m;$mailboxId=(int)$m['id'];$connectionId=(int)$m['connection_id'];break;}}}
    if($folderId==='')$folderId=(string)(($pref['remember_last_selection']??1)?($pref['last_folder_id']??''):($pref['default_folder_id']??''));
    if($folderId==='')$folderId='inbox';
    return ['connections'=>$connections,'mailboxes'=>$mailboxes,'preferences'=>$pref,'connection_id'=>$connectionId,'mailbox_id'=>$mailboxId,'folder_id'=>$folderId,'mailbox'=>$selectedMailbox];
}
function wenzel_m365_mail_status(PDO $pdo,int $userId,bool $verifyToken=false): array {
    wenzel_m365_mail_schema_ensure($pdo);wenzel_m365_mail_migrate_legacy($pdo,$userId);
    $connections=wenzel_m365_mail_connections($pdo,$userId);
    if(!$connections)return ['ok'=>false,'reason'=>'missing','message'=>'Für Ihr Benutzerkonto ist noch kein Microsoft-Mailkonto verbunden. Bitte verbinden Sie Ihr Microsoft-Konto, damit E-Mail-Eingang und Versand funktionieren.'];
    $connected=[];$errorConnections=[];
    foreach($connections as $connection){if((string)($connection['connection_status']??'')==='connected')$connected[]=$connection;else $errorConnections[]=$connection;}
    if(!$connected){
        $lastError='';foreach($errorConnections as $connection){$lastError=trim((string)($connection['last_error']??''));if($lastError!=='')break;}
        return ['ok'=>false,'reason'=>'reconnect','message'=>'Ihre Microsoft-Mailverbindung ist nicht aktiv und muss erneuert werden.'.($lastError!==''?' Letzter Fehler: '.$lastError:'')];
    }
    $hasMailScope=false;
    foreach($connected as $connection){
        $scopes=(string)($connection['granted_scopes']??'');
        if(wenzel_m365_scope_has($scopes,'Mail.Read')||wenzel_m365_scope_has($scopes,'Mail.Send')||wenzel_m365_scope_has($scopes,'Mail.Read.Shared')||wenzel_m365_scope_has($scopes,'Mail.Send.Shared')){$hasMailScope=true;break;}
    }
    if(!$hasMailScope)return ['ok'=>false,'reason'=>'permissions','message'=>'Die Microsoft-Verbindung ist vorhanden, aber die Mail-Berechtigungen fehlen. Bitte geben Sie das Mailkonto erneut frei.'];
    $mailboxes=wenzel_m365_mailboxes($pdo,$userId);$readableMailbox=null;
    foreach($mailboxes as $mailbox){
        if(!wenzel_m365_mailbox_can_read($mailbox))continue;
        $readableMailbox=$mailbox;break;
    }
    if(!$readableMailbox)return ['ok'=>false,'reason'=>'mailbox','message'=>'Die Verbindung ist vorhanden, aber es ist kein lesbares Postfach eingerichtet. Bitte verbinden oder aktivieren Sie ein Postfach für den E-Mail-Eingang.'];
    if($verifyToken){
        try{wenzel_m365_mail_access_token($pdo,$userId,(int)$readableMailbox['connection_id']);}
        catch(Throwable $e){return ['ok'=>false,'reason'=>'reconnect','message'=>'Ihre Microsoft-Mailverbindung muss erneuert werden. '.$e->getMessage()];}
    }
    return ['ok'=>true,'reason'=>'ok','message'=>'Microsoft-Mailverbindung ist aktiv.'];
}
function wenzel_m365_mail_save_last_selection(PDO $pdo,int $userId,int $connectionId,int $mailboxId,string $folderId,string $folderName): void {
    $st=$pdo->prepare('INSERT INTO user_m365_mail_preferences (user_id,remember_last_selection,last_connection_id,last_mailbox_id,last_folder_id,last_folder_name,created_at,updated_at) VALUES (:user_id,1,:connection_id,:mailbox_id,:folder_id,:folder_name,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_connection_id=VALUES(last_connection_id),last_mailbox_id=VALUES(last_mailbox_id),last_folder_id=VALUES(last_folder_id),last_folder_name=VALUES(last_folder_name),updated_at=NOW()');
    $st->execute([':user_id'=>$userId,':connection_id'=>$connectionId,':mailbox_id'=>$mailboxId,':folder_id'=>$folderId,':folder_name'=>$folderName]);
}
function wenzel_m365_mail_folder_page_values(string $url,string $access): array {
    $values=[];$next=$url;$guard=0;
    while($next!==''&&$guard<20){
        $page=wenzel_graph_request('GET',$next,$access);
        foreach(($page['value']??[]) as $row){if(is_array($row))$values[]=$row;}
        $next=(string)($page['@odata.nextLink']??'');$guard++;
    }
    return $values;
}
function wenzel_m365_mail_folder_children(string $base,string $access,string $parentId,string $parentLabel,array &$seen,int $depth=0): array {
    if($parentId===''||$depth>=8||isset($seen[$parentId]))return [];
    $seen[$parentId]=true;
    $url=$base.'/mailFolders/'.rawurlencode($parentId).'/childFolders?%24top=100&%24select=id,displayName,totalItemCount,unreadItemCount,childFolderCount';
    try{$children=wenzel_m365_mail_folder_page_values($url,$access);}catch(Throwable){return [];}
    usort($children,static fn(array $a,array $b): int=>strcasecmp((string)($a['displayName']??''),(string)($b['displayName']??'')));
    $out=[];
    foreach($children as $child){
        $id=(string)($child['id']??'');$name=(string)($child['displayName']??'');
        if($id===''||$name==='')continue;
        $label=$parentLabel.' / '.$name;
        $out[]=['id'=>$id,'displayName'=>$label,'totalItemCount'=>(int)($child['totalItemCount']??0),'unreadItemCount'=>(int)($child['unreadItemCount']??0)];
        if((int)($child['childFolderCount']??0)>0)$out=array_merge($out,wenzel_m365_mail_folder_children($base,$access,$id,$label,$seen,$depth+1));
    }
    return $out;
}
function wenzel_m365_mail_folders_cache_key(array $mailbox): int {
    return (int)($mailbox['id']??0);
}
function wenzel_m365_mail_folders_invalidate_cache(int $mailboxId): void {
    if($mailboxId>0 && isset($_SESSION['wemail_folder_cache'][$mailboxId]))unset($_SESSION['wemail_folder_cache'][$mailboxId]);
}
function wenzel_m365_mail_folders(PDO $pdo,int $userId,array $mailbox,bool $forceRefresh=false): array {
    $cacheKey=wenzel_m365_mail_folders_cache_key($mailbox);
    $cacheTtl=90;
    if(!$forceRefresh && $cacheKey>0 && isset($_SESSION['wemail_folder_cache'][$cacheKey])){
        $cached=$_SESSION['wemail_folder_cache'][$cacheKey];
        if(is_array($cached) && isset($cached['data']) && is_array($cached['data']) && (time()-(int)($cached['ts']??0))<$cacheTtl){
            return $cached['data'];
        }
        unset($_SESSION['wemail_folder_cache'][$cacheKey]);
    }
    $access=wenzel_m365_mail_access_token($pdo,$userId,(int)$mailbox['connection_id']);
    $base=wenzel_m365_mailbox_graph_base($mailbox);$folders=[];$inboxGraphId='';
    $seen=[];
    try{$inbox=wenzel_graph_request('GET',$base.'/mailFolders/inbox?%24select=id,displayName,totalItemCount,unreadItemCount,childFolderCount',$access);$inboxGraphId=(string)($inbox['id']??'');$inboxLabel=(string)($inbox['displayName']??'Posteingang');$folders[]=['id'=>'inbox','displayName'=>$inboxLabel,'totalItemCount'=>(int)($inbox['totalItemCount']??0),'unreadItemCount'=>(int)($inbox['unreadItemCount']??0)];if($inboxGraphId!=='')$folders=array_merge($folders,wenzel_m365_mail_folder_children($base,$access,$inboxGraphId,$inboxLabel,$seen));}catch(Throwable $ignored){$folders[]=['id'=>'inbox','displayName'=>'Posteingang','totalItemCount'=>0,'unreadItemCount'=>0];}
    $topFolders=wenzel_m365_mail_folder_page_values($base.'/mailFolders?%24top=100&%24select=id,displayName,totalItemCount,unreadItemCount,childFolderCount',$access);$other=[];
    foreach($topFolders as $f){$id=(string)($f['id']??'');if($id===''||($inboxGraphId!==''&&$id===$inboxGraphId))continue;$other[]=$f;}
    usort($other,static fn(array $a,array $b): int=>strcasecmp((string)($a['displayName']??''),(string)($b['displayName']??'')));
    foreach($other as $folder){
        $id=(string)($folder['id']??'');$name=(string)($folder['displayName']??'');
        if($id===''||$name==='')continue;
        $folders[]=['id'=>$id,'displayName'=>$name,'totalItemCount'=>(int)($folder['totalItemCount']??0),'unreadItemCount'=>(int)($folder['unreadItemCount']??0)];
        if((int)($folder['childFolderCount']??0)>0)$folders=array_merge($folders,wenzel_m365_mail_folder_children($base,$access,$id,$name,$seen));
    }
    if($cacheKey>0)$_SESSION['wemail_folder_cache'][$cacheKey]=['ts'=>time(),'data'=>$folders];
    return $folders;
}
function wenzel_m365_mail_message_url(array $mailbox,string $messageId,string $suffix=''): string {
    return wenzel_m365_mailbox_graph_base($mailbox).'/messages/'.rawurlencode($messageId).$suffix;
}
function wenzel_m365_mail_render_selection(array $selection,array $folders,string $q,bool $onlyAttachments,string $action,string $extraHidden=''): string {
    $connectionId=(int)$selection['connection_id'];$mailboxId=(int)$selection['mailbox_id'];$folderId=(string)$selection['folder_id'];
    $html='<form method="get" action="'.e($action).'" class="uk-card uk-card-default uk-card-body w-card uk-margin"><div class="uk-grid-small uk-flex-bottom" uk-grid>'.$extraHidden;
    $html.='<div class="uk-width-1-3@m"><label>Microsoft-Konto</label><select class="uk-select" name="connection_id" id="m365MailConnection">';
    foreach($selection['connections'] as $c){$label=trim((string)($c['display_name']??''));if($label==='')$label=(string)$c['microsoft_email'];$html.='<option value="'.(int)$c['id'].'"'.selected($connectionId,(int)$c['id']).'>'.e($label.' · '.$c['microsoft_email']).'</option>';}
    $html.='</select></div><div class="uk-width-1-3@m"><label>Postfach</label><select class="uk-select" name="mailbox_id" id="m365MailMailbox">';
    foreach($selection['mailboxes'] as $m){$label=trim((string)($m['display_name']??''));if($label==='')$label=(string)$m['mailbox_address'];$kind=(string)$m['mailbox_type']==='shared'?'Shared Mailbox':'Persönlich';$html.='<option value="'.(int)$m['id'].'" data-connection="'.(int)$m['connection_id'].'"'.selected($mailboxId,(int)$m['id']).'>'.e($label.' · '.$kind).'</option>';}
    $html.='</select></div><div class="uk-width-1-3@m"><label>Ordner</label><select class="uk-select" name="folder_id">';
    if(!$folders)$html.='<option value="inbox">Posteingang</option>';else foreach($folders as $f){$fid=(string)$f['id'];$name=(string)($f['displayName']??$fid);$html.='<option value="'.e($fid).'"'.selected($folderId,$fid).'>'.e($name).'</option>';}
    $html.='</select></div><div class="uk-width-expand@m"><label>Outlook durchsuchen</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="Betreff, Absender oder Inhalt …"></div><div class="uk-width-auto@m"><label class="uk-display-block"><input class="uk-checkbox" type="checkbox" name="has_attachments" value="1"'.($onlyAttachments?' checked':'').'> nur mit Anhängen</label></div><div class="uk-width-auto@m"><button class="uk-button w-primary"><span uk-icon="search"></span> E-Mails laden</button></div></div></form>';
    $html.='<script>(function(){var c=document.getElementById("m365MailConnection"),m=document.getElementById("m365MailMailbox");if(!c||!m)return;function filter(){var first=null;Array.from(m.options).forEach(function(o){var show=o.dataset.connection===c.value;o.hidden=!show;o.disabled=!show;if(show&&!first)first=o;});if(!m.selectedOptions.length||m.selectedOptions[0].disabled){if(first)first.selected=true;}}c.addEventListener("change",function(){filter();this.form.submit();});m.addEventListener("change",function(){this.form.submit();});filter();})();</script>';
    return $html;
}

function wenzel_m365_sender_options(PDO $pdo,int $userId): array {
    wenzel_m365_mail_schema_ensure($pdo);wenzel_m365_mail_migrate_legacy($pdo,$userId);
    $st=$pdo->prepare('SELECT m.*,c.microsoft_email connection_email,c.display_name connection_name,c.connection_status,c.granted_scopes FROM user_m365_mailboxes m INNER JOIN user_m365_connections c ON c.id=m.connection_id WHERE c.user_id=:user_id AND c.connection_status="connected" AND m.is_enabled=1 AND m.can_send=1 ORDER BY m.is_default_sender DESC,c.is_default_mail DESC,c.display_name,m.mailbox_type="personal" DESC,m.display_name,m.mailbox_address');
    $st->execute([':user_id'=>$userId]);$rows=$st->fetchAll()?:[];
    return array_values(array_filter($rows,static function(array $row): bool {
        $scopes=(string)($row['granted_scopes']??'');
        if(!wenzel_m365_scope_has($scopes,'Mail.Send'))return false;
        return (string)($row['mailbox_type']??'personal')!=='shared'||wenzel_m365_scope_has($scopes,'Mail.Send.Shared');
    }));
}
function wenzel_m365_sender_selection(PDO $pdo,int $userId,int $mailboxId=0,bool $withToken=false): ?array {
    $options=wenzel_m365_sender_options($pdo,$userId);$pref=wenzel_m365_mail_preferences($pdo,$userId);
    if($mailboxId<1)$mailboxId=(int)($pref['last_sender_mailbox_id']??$pref['default_sender_mailbox_id']??0);
    $sender=null;foreach($options as $option){if((int)$option['id']===$mailboxId){$sender=$option;break;}}
    if(!$sender){foreach($options as $option){if(!empty($option['is_default_sender'])){$sender=$option;break;}}}
    if(!$sender&&$options)$sender=$options[0];
    if(!$sender)return null;
    if($withToken){$sender['access_token']=wenzel_m365_mail_access_token($pdo,$userId,(int)$sender['connection_id']);}
    return $sender;
}
function wenzel_m365_sender_save_last(PDO $pdo,int $userId,int $mailboxId): void {
    $pdo->prepare('INSERT INTO user_m365_mail_preferences (user_id,last_sender_mailbox_id,created_at,updated_at) VALUES (:user_id,:mailbox_id,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_sender_mailbox_id=VALUES(last_sender_mailbox_id),updated_at=NOW()')->execute([':user_id'=>$userId,':mailbox_id'=>$mailboxId]);
}
function wenzel_m365_sender_select_html(array $options,?array $selected,string $name='sender_mailbox_id'): string {
    if(!$options)return '<div class="uk-alert-warning" uk-alert>Kein Microsoft-Absender verfügbar. <a href="/admin/leads/mail-accounts">Microsoft-Mailkonten verwalten</a>.</div>';
    $selectedId=(int)($selected['id']??0);$html='<label>Absender / Microsoft-Postfach</label><select class="uk-select" name="'.e($name).'" required>';
    foreach($options as $option){$label=trim((string)($option['display_name']??''))?:((string)$option['mailbox_address']);$kind=(string)$option['mailbox_type']==='shared'?'Shared Mailbox':'Persönliches Postfach';$account=(string)($option['connection_email']??'');$html.='<option value="'.(int)$option['id'].'"'.selected($selectedId,(int)$option['id']).'>'.e($label.' <'.$option['mailbox_address'].'> · '.$kind.' · Konto '.$account).'</option>';}
    return $html.'</select><div class="w-small w-muted uk-margin-small-top">Das gelesene Postfach und der Versandabsender sind unabhängig voneinander.</div>';
}
function wenzel_m365_sender_context(PDO $pdo,int $userId,int $mailboxId,array $user=[]): array {
    $sender=wenzel_m365_sender_selection($pdo,$userId,$mailboxId,true);
    if(!$sender&&$mailboxId>0)throw new RuntimeException('Der ausgewählte Microsoft-Absender ist nicht verfügbar oder nicht zum Versand freigegeben.');
    if(!$sender){[$email,$name,$reply]=wenzel_mail_sender_context($user);return [$email,$name,$reply,null];}
    $email=(string)$sender['mailbox_address'];$name=trim((string)($sender['display_name']??''))?:$email;
    $reply=wenzel_valid_email_or_empty((string)($sender['reply_to_address']??''));if($reply==='')$reply=wenzel_offer_default_reply_to($user);
    wenzel_m365_sender_save_last($pdo,$userId,(int)$sender['id']);return [$email,$name,$reply,$sender];
}
function wenzel_m365_graph_send_message(array $message,array $sender): bool {
    $access=(string)($sender['access_token']??'');if($access==='')throw new RuntimeException('Microsoft-Zugriffstoken für den Absender fehlt.');
    $address=wenzel_valid_email_or_empty((string)($sender['mailbox_address']??''));if($address==='')throw new RuntimeException('Die Absenderadresse ist ungültig.');
    $scopes=(string)($sender['granted_scopes']??'');
    if(!wenzel_m365_scope_has($scopes,'Mail.Send'))throw new RuntimeException('Für dieses persönliche Microsoft-Konto wurde die optionale Berechtigung Mail.Send noch nicht freigegeben.');
    if((string)($sender['mailbox_type']??'personal')==='shared'&&!wenzel_m365_scope_has($scopes,'Mail.Send.Shared'))throw new RuntimeException('Für diese Shared Mailbox wurde Mail.Send.Shared noch nicht freigegeben.');
    if((string)($sender['mailbox_type']??'personal')==='shared'){$message['from']=['emailAddress'=>['address'=>$address,'name'=>(string)($sender['display_name']??$address)]];}
    try{
        wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/sendMail',$access,['message'=>$message,'saveToSentItems'=>true]);
        try{Database::pdo()->prepare('UPDATE user_m365_mailboxes SET last_send_at=NOW(),last_send_error=NULL,updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)$sender['id']]);}catch(Throwable $ignored){}
        return true;
    }catch(Throwable $e){try{Database::pdo()->prepare('UPDATE user_m365_mailboxes SET last_send_error=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':id'=>(int)$sender['id']]);}catch(Throwable $ignored){}throw new RuntimeException('Versand über '.(string)$sender['mailbox_address'].' fehlgeschlagen: '.$e->getMessage(),0,$e);}
}

function wenzel_lead_calendar_name_for_bucket(string $bucket): string {
    return $bucket === 'appointments' ? 'Wenzel WeConnect' : 'Wenzel WeLead';
}
function wenzel_lead_calendar_bucket_for_type(string $leadType): string {
    return $leadType === 'appointment' ? 'appointments' : 'leads';
}
function wenzel_lead_calendar_bucket_for_lead(array $lead): string {
    return wenzel_lead_calendar_bucket_for_type((string)($lead['lead_type_code'] ?? ''));
}
function wenzel_lead_graph_calendar_find_by_name(array $calendars,string $name): ?array {
    $needle=mb_strtolower(trim($name),'UTF-8');
    foreach($calendars as $cal){
        if(mb_strtolower(trim((string)($cal['name']??'')),'UTF-8')===$needle){ return is_array($cal)?$cal:null; }
    }
    return null;
}
function wenzel_lead_graph_calendar_create(string $access,string $name): string {
    $created=wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/calendars',$access,['name'=>$name]);
    return (string)($created['id']??'');
}
function wenzel_lead_m365_calendar_ids(\PDO $pdo,int $userId,bool $forceRefresh=false): array {
    wenzel_lead_calendar_schema_ensure($pdo);
    $c=wenzel_lead_m365_connection($pdo,$userId); $access=wenzel_lead_m365_access_token($pdo,$userId);
    $appointmentName=wenzel_lead_calendar_name_for_bucket('appointments');
    $leadName=wenzel_lead_calendar_name_for_bucket('leads');
    $appointmentId=trim((string)($c['appointment_calendar_id']??''));
    $leadId=trim((string)($c['lead_calendar_id']??''));
    if(!$forceRefresh && $appointmentId!=='' && $leadId!==''){
        return ['appointments'=>$appointmentId,'leads'=>$leadId,'appointment_name'=>$appointmentName,'lead_name'=>$leadName];
    }
    $list=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/calendars?$select=id,name',$access);
    $calendars=is_array($list['value']??null)?$list['value']:[];
    $appointmentCal=wenzel_lead_graph_calendar_find_by_name($calendars,$appointmentName);
    $leadCal=wenzel_lead_graph_calendar_find_by_name($calendars,$leadName);
    $legacyOffer=wenzel_lead_graph_calendar_find_by_name($calendars,'Wenzel Offer');
    $legacyLeads=wenzel_lead_graph_calendar_find_by_name($calendars,'Wenzel Leads');

    if(!$leadCal && $legacyLeads){
        $leadCal=$legacyLeads;
        if(!empty($leadCal['id'])){
            try{ wenzel_graph_request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode((string)$leadCal['id']),$access,['name'=>$leadName]); $leadCal['name']=$leadName; }
            catch(Throwable $e){ Audit::log('lead.outlook.calendar_rename_failed',current_user_id(),'outlook_calendar',(string)$leadCal['id'],['from'=>'Wenzel Leads','to'=>$leadName,'error'=>$e->getMessage()]); }
        }
    }
    if(!$leadCal && $legacyOffer){
        $leadCal=$legacyOffer;
        if(!empty($leadCal['id'])){
            try{ wenzel_graph_request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode((string)$leadCal['id']),$access,['name'=>$leadName]); $leadCal['name']=$leadName; }
            catch(Throwable $e){ Audit::log('lead.outlook.calendar_rename_failed',current_user_id(),'outlook_calendar',(string)$leadCal['id'],['from'=>'Wenzel Offer','to'=>$leadName,'error'=>$e->getMessage()]); }
        }
    }
    $leadId=(string)($leadCal['id']??'');
    if($leadId==='') $leadId=wenzel_lead_graph_calendar_create($access,$leadName);
    if($leadId==='') throw new RuntimeException('Der Outlook-Kalender „'.$leadName.'“ konnte nicht angelegt werden.');

    $appointmentId=(string)($appointmentCal['id']??'');
    if($appointmentId==='') $appointmentId=wenzel_lead_graph_calendar_create($access,$appointmentName);
    if($appointmentId==='') throw new RuntimeException('Der Outlook-Kalender „'.$appointmentName.'“ konnte nicht angelegt werden.');

    $pdo->prepare('UPDATE user_m365_calendar_connections SET calendar_id=:legacy_calendar_id,calendar_name=:legacy_calendar_name,appointment_calendar_id=:appointment_calendar_id,appointment_calendar_name=:appointment_calendar_name,lead_calendar_id=:lead_calendar_id,lead_calendar_name=:lead_calendar_name,updated_at=NOW() WHERE user_id=:user_id')->execute([
        ':legacy_calendar_id'=>$leadId,':legacy_calendar_name'=>$leadName,':appointment_calendar_id'=>$appointmentId,':appointment_calendar_name'=>$appointmentName,':lead_calendar_id'=>$leadId,':lead_calendar_name'=>$leadName,':user_id'=>$userId
    ]);
    return ['appointments'=>$appointmentId,'leads'=>$leadId,'appointment_name'=>$appointmentName,'lead_name'=>$leadName];
}
function wenzel_lead_m365_calendar_id_for_bucket(\PDO $pdo,int $userId,string $bucket): string {
    $ids=wenzel_lead_m365_calendar_ids($pdo,$userId,false);
    return (string)($ids[$bucket==='appointments'?'appointments':'leads'] ?? '');
}
function wenzel_lead_m365_calendar_id_for_type(\PDO $pdo,int $userId,string $leadType): string {
    return wenzel_lead_m365_calendar_id_for_bucket($pdo,$userId,wenzel_lead_calendar_bucket_for_type($leadType));
}
function wenzel_lead_m365_calendar_id(\PDO $pdo,int $userId): string {
    return wenzel_lead_m365_calendar_id_for_bucket($pdo,$userId,'appointments');
}
function wenzel_lead_calendar_setting(string $key,string $default=''): string { return trim((string)offer_setting_value($key,$default)); }
function wenzel_lead_calendar_enabled(): bool { return wenzel_lead_calendar_setting('lead_calendar_sync_enabled','1')==='1'; }
function wenzel_lead_calendar_type_enabled(string $type): bool {
    $raw=wenzel_lead_calendar_setting('lead_calendar_sync_types','phone,appointment,mail,request,comment,introduction');
    $types=array_values(array_filter(array_map('trim',explode(',',$raw))));
    return in_array($type,$types,true);
}
function wenzel_lead_calendar_default_duration(string $type): int {
    $key=$type==='appointment'?'lead_calendar_duration_appointment':($type==='phone'?'lead_calendar_duration_phone':'lead_calendar_duration_mail');
    $fallback=$type==='appointment'?'60':'30';
    return max(5,min(480,(int)wenzel_lead_calendar_setting($key,$fallback)));
}
function wenzel_lead_calendar_reminder_minutes(): int { return max(0,min(10080,(int)wenzel_lead_calendar_setting('lead_calendar_reminder_minutes','15'))); }
function wenzel_lead_follow_up_calendar_enabled(): bool { return wenzel_lead_calendar_setting('lead_calendar_follow_up_sync_enabled','1')==='1'; }
function wenzel_lead_follow_up_calendar_duration(): int { return max(5,min(480,(int)wenzel_lead_calendar_setting('lead_calendar_duration_follow_up','30'))); }
function wenzel_lead_follow_up_calendar_category_config(): array {
    return [
        'name'=>wenzel_lead_calendar_setting('lead_calendar_category_follow_up_name','Wenzel – Wiedervorlage'),
        'color'=>wenzel_lead_calendar_setting('lead_calendar_category_follow_up_color','preset1')
    ];
}

function wenzel_lead_calendar_category_config(string $type,bool $offerSent=false): array {
    if($offerSent){
        return [
            'name'=>wenzel_lead_calendar_setting('lead_calendar_category_offer_sent_name','Wenzel – Angebot gesendet'),
            'color'=>wenzel_lead_calendar_setting('lead_calendar_category_offer_sent_color','preset4')
        ];
    }
    $map=[
        'appointment'=>['key'=>'appointment','name'=>'Wenzel – Termin','color'=>'preset0'],
        'phone'=>['key'=>'phone','name'=>'Wenzel – Telefonat','color'=>'preset7'],
        'mail'=>['key'=>'mail','name'=>'Wenzel – Mail','color'=>'preset3'],
        'request'=>['key'=>'request','name'=>'Wenzel – Anfrage','color'=>'preset5'],
        'comment'=>['key'=>'comment','name'=>'Wenzel – Kommentar','color'=>'preset8'],
        'introduction'=>['key'=>'introduction','name'=>'Wenzel – Vorstellung','color'=>'preset3'],
    ];
    $cfg=$map[$type]??$map['mail'];
    return [
        'name'=>wenzel_lead_calendar_setting('lead_calendar_category_'.$cfg['key'].'_name',$cfg['name']),
        'color'=>wenzel_lead_calendar_setting('lead_calendar_category_'.$cfg['key'].'_color',$cfg['color'])
    ];
}
function wenzel_lead_calendar_category_ensure(string $access,string $name,string $color): void {
    $name=trim($name); if($name==='') return;
    $allowed=array_merge(['none'],array_map(static fn($i)=>'preset'.$i,range(0,24)));
    if(!in_array($color,$allowed,true))$color='preset0';
    try{
        $list=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/outlook/masterCategories?%24top=100',$access);
        foreach(($list['value']??[]) as $row){
            if(mb_strtolower(trim((string)($row['displayName']??'')),'UTF-8')===mb_strtolower($name,'UTF-8')){
                if((string)($row['color']??'')!==$color && !empty($row['id'])){
                    wenzel_graph_request('PATCH','https://graph.microsoft.com/v1.0/me/outlook/masterCategories/'.rawurlencode((string)$row['id']),$access,['color'=>$color]);
                }
                return;
            }
        }
        wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/outlook/masterCategories',$access,['displayName'=>$name,'color'=>$color]);
    }catch(Throwable $e){
        // Die Termin-Synchronisierung darf bei fehlender Kategorie-Berechtigung nicht blockieren.
        Audit::log('lead.outlook.category_failed',current_user_id(),'outlook_category',$name,['error'=>$e->getMessage()]);
    }
}

function wenzel_lead_calendar_reverse_enabled(): bool { return wenzel_lead_calendar_setting('lead_calendar_reverse_sync_enabled','1')==='1'; }
function wenzel_lead_calendar_reverse_title_enabled(): bool { return wenzel_lead_calendar_setting('lead_calendar_reverse_sync_title','0')==='1'; }
function wenzel_lead_app_timezone_name(): string {
    return defined('WENZEL_APP_TIMEZONE') ? WENZEL_APP_TIMEZONE : 'Europe/Vienna';
}
function wenzel_lead_graph_timezone_name(): string {
    $tz=wenzel_lead_app_timezone_name();
    return match($tz){
        'Europe/Vienna','Europe/Berlin','Europe/Rome','Europe/Zurich','Europe/Stockholm','Europe/Amsterdam' => 'W. Europe Standard Time',
        default => $tz,
    };
}
function wenzel_lead_graph_datetime(?array $value): ?DateTime {
    if(!$value || empty($value['dateTime'])) return null;
    $raw=(string)$value['dateTime']; $tzName=trim((string)($value['timeZone']??wenzel_lead_app_timezone_name())) ?: wenzel_lead_app_timezone_name();
    if($tzName==='W. Europe Standard Time'){$tzName='Europe/Vienna';}
    try{ $tz=new DateTimeZone($tzName); }catch(Throwable $e){ $tz=new DateTimeZone(wenzel_lead_app_timezone_name()); }
    try{ $dt=new DateTime($raw,$tz); }catch(Throwable $e){ return null; }
    $dt->setTimezone(new DateTimeZone(wenzel_lead_app_timezone_name())); return $dt;
}
function wenzel_lead_iso_to_db(?string $value): ?string {
    $value=trim((string)$value); if($value==='') return null;
    try{$dt=new DateTime($value);$dt->setTimezone(new DateTimeZone(wenzel_lead_app_timezone_name()));return $dt->format('Y-m-d H:i:s');}catch(Throwable $e){return null;}
}


function wenzel_lead_calendar_auto_enabled(): bool { return wenzel_lead_calendar_setting('lead_calendar_auto_sync_enabled','1')==='1'; }
function wenzel_lead_calendar_delta_minutes(): int { return max(5,min(1440,(int)wenzel_lead_calendar_setting('lead_calendar_delta_interval_minutes','10'))); }
function wenzel_lead_calendar_conflict_minutes(): int { return max(0,min(1440,(int)wenzel_lead_calendar_setting('lead_calendar_conflict_minutes','5'))); }
function wenzel_lead_calendar_webhook_url(): string {
    $base=trim((string)offer_setting_value('app_url',offer_setting_value('app_base_url','')));
    if($base===''){$scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';$base=$scheme.'://'.($_SERVER['HTTP_HOST']??'localhost');}
    return rtrim($base,'/').'/webhooks/microsoft/lead-calendar';
}
function wenzel_lead_calendar_subscription_ensure(\PDO $pdo,int $userId,bool $force=false): array {
    wenzel_lead_calendar_schema_ensure($pdo);
    $calendarId=wenzel_lead_m365_calendar_id($pdo,$userId); $access=wenzel_lead_m365_access_token($pdo,$userId);
    $st=$pdo->prepare('SELECT * FROM lead_calendar_subscriptions WHERE user_id=:uid LIMIT 1');$st->execute([':uid'=>$userId]);$row=$st->fetch()?:null;
    if(!$force && $row && (string)$row['status']==='active' && !empty($row['expiration_at']) && strtotime((string)$row['expiration_at'])>time()+86400) return $row;
    $expiration=(new DateTime('now',new DateTimeZone('UTC')))->modify('+2 days')->format('Y-m-d\\TH:i:s\\Z');
    $clientState=$row && !empty($row['client_state'])?(string)$row['client_state']:bin2hex(random_bytes(24));
    try{
        if($row && !empty($row['subscription_id'])){
            $res=wenzel_graph_request('PATCH','https://graph.microsoft.com/v1.0/subscriptions/'.rawurlencode((string)$row['subscription_id']),$access,['expirationDateTime'=>$expiration]);
            $subId=(string)($res['id']??$row['subscription_id']);
        }else{
            $res=wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/subscriptions',$access,[
                'changeType'=>'created,updated,deleted','notificationUrl'=>wenzel_lead_calendar_webhook_url(),
                'resource'=>'/me/calendars/'.$calendarId.'/events','expirationDateTime'=>$expiration,'clientState'=>$clientState,
                'latestSupportedTlsVersion'=>'v1_2'
            ]);$subId=(string)($res['id']??'');
        }
        if($subId==='')throw new RuntimeException('Microsoft hat keine Subscription-ID geliefert.');
        $expDb=wenzel_lead_iso_to_db((string)($res['expirationDateTime']??$expiration));
        $sql='INSERT INTO lead_calendar_subscriptions (user_id,subscription_id,calendar_id,client_state,expiration_at,status,last_renewed_at,last_error,created_at,updated_at) VALUES (:uid,:sid,:cid,:state,:exp,"active",NOW(),NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE subscription_id=VALUES(subscription_id),calendar_id=VALUES(calendar_id),client_state=VALUES(client_state),expiration_at=VALUES(expiration_at),status="active",last_renewed_at=NOW(),last_error=NULL,updated_at=NOW()';
        $pdo->prepare($sql)->execute([':uid'=>$userId,':sid'=>$subId,':cid'=>$calendarId,':state'=>$clientState,':exp'=>$expDb]);
    }catch(Throwable $e){
        $sql='INSERT INTO lead_calendar_subscriptions (user_id,subscription_id,calendar_id,client_state,status,last_error,created_at,updated_at) VALUES (:uid,:sid,:cid,:state,"error",:err,NOW(),NOW()) ON DUPLICATE KEY UPDATE status="error",last_error=VALUES(last_error),updated_at=NOW()';
        $pdo->prepare($sql)->execute([':uid'=>$userId,':sid'=>$row['subscription_id']??null,':cid'=>$calendarId,':state'=>$clientState,':err'=>$e->getMessage()]); throw $e;
    }
    $st->execute([':uid'=>$userId]);return $st->fetch()?:[];
}
function wenzel_lead_calendar_inbox_upsert(\PDO $pdo,int $userId,string $calendarId,string $eventId,array $event): bool {
    if($eventId==='') return false;
    $categories=array_map(static fn($v)=>mb_strtolower(trim((string)$v),'UTF-8'),is_array($event['categories']??null)?$event['categories']:[]);
    $bodyPreview=trim((string)($event['bodyPreview']??''));
    if(in_array('angebot gesendet',$categories,true) || stripos($bodyPreview,'Systemeintrag aus Wenzel Offer')!==false || stripos($bodyPreview,'Systemeintrag aus Wenzel WeLead')!==false) return false;
    $start=wenzel_lead_graph_datetime(is_array($event['start']??null)?$event['start']:null);
    $end=wenzel_lead_graph_datetime(is_array($event['end']??null)?$event['end']:null);
    if(!$start || !$end) return false;
    $modified=wenzel_lead_iso_to_db((string)($event['lastModifiedDateTime']??''));
    $subject=trim((string)($event['subject']??'')); if($subject==='')$subject='Outlook-Termin';
    $sql='INSERT INTO lead_outlook_inbox (user_id,calendar_id,outlook_event_id,subject,body_preview,start_at,end_at,outlook_modified_at,status,created_at,updated_at) VALUES (:uid,:cid,:eid,:subject,:body,:start_at,:end_at,:modified,"pending",NOW(),NOW()) ON DUPLICATE KEY UPDATE subject=VALUES(subject),body_preview=VALUES(body_preview),start_at=VALUES(start_at),end_at=VALUES(end_at),outlook_modified_at=VALUES(outlook_modified_at),updated_at=NOW()';
    $pdo->prepare($sql)->execute([':uid'=>$userId,':cid'=>$calendarId,':eid'=>$eventId,':subject'=>$subject,':body'=>$bodyPreview!==''?$bodyPreview:null,':start_at'=>$start->format('Y-m-d H:i:s'),':end_at'=>$end->format('Y-m-d H:i:s'),':modified'=>$modified]);
    return true;
}
function wenzel_lead_calendar_apply_delta(\PDO $pdo,int $userId,bool $forceFull=false,bool $manual=false): array {
    wenzel_lead_calendar_schema_ensure($pdo);$result=['processed'=>0,'updated'=>0,'unchanged'=>0,'conflict'=>0,'deleted'=>0,'imported'=>0,'failed'=>0];
    // Neue Outlook-Einträge werden unabhängig von der Rücksynchronisierung
    // bestehender Leads erkannt. Manuelle Abrufe funktionieren auch bei
    // deaktivierter Automatik.
    if(!$manual && !wenzel_lead_calendar_auto_enabled())return $result;
    $calendarId=wenzel_lead_m365_calendar_id($pdo,$userId);$access=wenzel_lead_m365_access_token($pdo,$userId);
    $st=$pdo->prepare('SELECT * FROM lead_calendar_sync_states WHERE user_id=:uid LIMIT 1');$st->execute([':uid'=>$userId]);$state=$st->fetch()?:null;
    if($state && (string)($state['calendar_id']??'')!==$calendarId){$state['delta_link']=null;$forceFull=true;}
    $start=(new DateTime('now',new DateTimeZone('UTC')))->modify('-30 days');$end=(new DateTime('now',new DateTimeZone('UTC')))->modify('+365 days');
    $url=(!$forceFull && $state && !empty($state['delta_link']))?(string)$state['delta_link']:'https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/calendarView/delta?startDateTime='.rawurlencode($start->format('Y-m-d\\TH:i:s\\Z')).'&endDateTime='.rawurlencode($end->format('Y-m-d\\TH:i:s\\Z')).'&$select=id,subject,start,end,bodyPreview,location,categories,lastModifiedDateTime,isCancelled';
    $deltaLink='';$guard=0;$seenEventIds=[];
    do{
        $page=wenzel_graph_request('GET',$url,$access);$guard++;
        foreach(($page['value']??[]) as $event){$eventId=(string)($event['id']??'');if($eventId==='')continue;$result['processed']++;
            if(empty($event['@removed']) && empty($event['isCancelled'])) $seenEventIds[$eventId]=true;
            $q=$pdo->prepare('SELECT id FROM leads WHERE responsible_user_id=:uid AND outlook_calendar_id=:cid AND outlook_event_id=:eid LIMIT 1');$q->execute([':uid'=>$userId,':cid'=>$calendarId,':eid'=>$eventId]);$leadId=(int)($q->fetchColumn()?:0);
            if($leadId<1){
                if(!empty($event['@removed']) || !empty($event['isCancelled'])) continue;
                $full=$event;
                if(empty($full['start']) || empty($full['end'])){
                    try{$full=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,subject,start,end,bodyPreview,location,categories,lastModifiedDateTime,isCancelled',$access);}catch(Throwable $ignored){$result['failed']++;continue;}
                }
                if(wenzel_lead_calendar_inbox_upsert($pdo,$userId,$calendarId,$eventId,$full))$result['imported']++;
                continue;
            }
            if(wenzel_lead_calendar_reverse_enabled()){
                $status=wenzel_lead_calendar_pull($pdo,$leadId,false);if(isset($result[$status]))$result[$status]++;else$result['failed']++;
            }else{$result['unchanged']++;}
        }
        $url=(string)($page['@odata.nextLink']??'');$deltaLink=(string)($page['@odata.deltaLink']??$deltaLink);
    }while($url!=='' && $guard<100);

    // Ein erzwungener Vollabgleich liefert nur den aktuellen Kalenderbestand.
    // Gelöschte Termine erscheinen dabei nicht zwingend als @removed-Eintrag.
    // Deshalb werden die bekannten Outlook-IDs innerhalb des Abgleichfensters
    // mit dem tatsächlich vorhandenen Bestand verglichen.
    if($forceFull){
        $windowFrom=$start->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s');
        $windowTo=$end->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s');

        $known=$pdo->prepare('SELECT id,outlook_event_id,source FROM leads WHERE responsible_user_id=:uid AND outlook_calendar_id=:cid AND outlook_event_id IS NOT NULL AND outlook_event_id<>"" AND COALESCE(start_at,follow_up_at,created_at)>=:window_from AND COALESCE(start_at,follow_up_at,created_at)<:window_to');
        $known->execute([':uid'=>$userId,':cid'=>$calendarId,':window_from'=>$windowFrom,':window_to'=>$windowTo]);
        foreach($known->fetchAll() as $knownLead){
            $knownEventId=(string)($knownLead['outlook_event_id']??'');
            if($knownEventId==='' || isset($seenEventIds[$knownEventId])) continue;
            if((string)($knownLead['source']??'')==='offer_mail'){
                // Geschützte Angebotsversände werden wiederhergestellt.
                if(!wenzel_lead_calendar_sync($pdo,(int)$knownLead['id'],false)) $result['failed']++;
                continue;
            }
            $pdo->prepare('UPDATE leads SET outlook_sync_status="deleted_in_outlook",outlook_last_pulled_at=NOW(),outlook_change_source="outlook",outlook_sync_error=:error WHERE id=:lead_id')->execute([':error'=>'Der verknüpfte Outlook-Termin wurde gelöscht.',':lead_id'=>(int)$knownLead['id']]);
            Audit::log('lead.outlook.deleted',current_user_id(),'lead',(string)$knownLead['id'],['source'=>'full_reconciliation']);
            $result['deleted']++;
        }

        $pending=$pdo->prepare('SELECT id,outlook_event_id FROM lead_outlook_inbox WHERE user_id=:uid AND calendar_id=:cid AND status="pending" AND start_at>=:window_from AND start_at<:window_to');
        $pending->execute([':uid'=>$userId,':cid'=>$calendarId,':window_from'=>$windowFrom,':window_to'=>$windowTo]);
        foreach($pending->fetchAll() as $pendingItem){
            $pendingEventId=(string)($pendingItem['outlook_event_id']??'');
            if($pendingEventId==='' || isset($seenEventIds[$pendingEventId])) continue;
            $pdo->prepare('UPDATE lead_outlook_inbox SET status="deleted_in_outlook",updated_at=NOW() WHERE id=:id')->execute([':id'=>(int)$pendingItem['id']]);
            $result['deleted']++;
        }
    }
    $sql='INSERT INTO lead_calendar_sync_states (user_id,calendar_id,delta_link,window_start,window_end,last_delta_at,last_full_at,last_status,last_error,created_at,updated_at) VALUES (:uid,:cid,:delta,:ws,:we,NOW(),'.($forceFull?'NOW()':'NULL').',"success",NULL,NOW(),NOW()) ON DUPLICATE KEY UPDATE calendar_id=VALUES(calendar_id),delta_link=VALUES(delta_link),window_start=VALUES(window_start),window_end=VALUES(window_end),last_delta_at=NOW(),last_full_at='.($forceFull?'NOW()':'last_full_at').',last_status="success",last_error=NULL,updated_at=NOW()';
    $pdo->prepare($sql)->execute([':uid'=>$userId,':cid'=>$calendarId,':delta'=>$deltaLink?:($state['delta_link']??null),':ws'=>$start->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s'),':we'=>$end->setTimezone(new DateTimeZone('Europe/Vienna'))->format('Y-m-d H:i:s')]);
    return $result;
}
function wenzel_lead_calendar_auto_run(\PDO $pdo,bool $force=false,?float $deadline=null): array {
    wenzel_lead_calendar_schema_ensure($pdo);
    $total=['users'=>0,'processed'=>0,'updated'=>0,'unchanged'=>0,'conflict'=>0,'deleted'=>0,'imported'=>0,'failed'=>0,'subscriptions'=>0,'partial'=>false];
    $deadlineReached=static fn(): bool=>$deadline!==null&&microtime(true)>=$deadline;
    $rows=$pdo->query('SELECT user_id,last_synced_at FROM user_m365_calendar_connections WHERE connection_status="connected" ORDER BY user_id ASC')->fetchAll();
    foreach($rows as $row){
        if($deadlineReached()){$total['partial']=true;break;}
        $uid=(int)$row['user_id'];
        $total['users']++;
        try{
            $sub=wenzel_lead_calendar_subscription_ensure($pdo,$uid,false);
            if(($sub['status']??'')==='active')$total['subscriptions']++;
        }catch(Throwable $e){$total['failed']++;}

        // Delta zuerst verarbeiten: Änderungen aus Outlook dürfen nicht hinter
        // umfangreichen Wiederholungsjobs warten.
        if($deadlineReached()){$total['partial']=true;break;}
        $st=$pdo->prepare('SELECT last_delta_at,last_full_at FROM lead_calendar_sync_states WHERE user_id=:uid');
        $st->execute([':uid'=>$uid]);
        $state=$st->fetch()?:[];
        $due=$force||empty($state['last_delta_at'])||strtotime((string)$state['last_delta_at'])<=time()-wenzel_lead_calendar_delta_minutes()*60;
        if($due){
            $full=empty($state['last_full_at'])||strtotime((string)$state['last_full_at'])<=time()-86400;
            try{
                $r=wenzel_lead_calendar_apply_delta($pdo,$uid,$full);
                foreach(['processed','updated','unchanged','conflict','deleted','imported','failed'] as $k)$total[$k]+=(int)$r[$k];
            }catch(Throwable $e){
                $total['failed']++;
                $pdo->prepare('INSERT INTO lead_calendar_sync_states (user_id,calendar_id,last_status,last_error,created_at,updated_at) VALUES (:uid,"","error",:err,NOW(),NOW()) ON DUPLICATE KEY UPDATE last_status="error",last_error=VALUES(last_error),updated_at=NOW()')->execute([':uid'=>$uid,':err'=>$e->getMessage()]);
            }
        }

        // Nur fehlende, fehlerhafte oder seit der letzten Übertragung geänderte
        // Angebotsversände nachholen. Erfolgreiche Einträge werden nicht bei jedem
        // Fünf-Minuten-Lauf erneut an Microsoft gesendet.
        if($deadlineReached()){$total['partial']=true;break;}
        try{
            $protected=$pdo->prepare('SELECT id FROM leads WHERE responsible_user_id=:uid AND source="offer_mail" AND created_at>=DATE_SUB(NOW(),INTERVAL 365 DAY) AND (outlook_event_id IS NULL OR COALESCE(outlook_sync_status,"")<>"synced" OR outlook_last_synced_at IS NULL OR updated_at>outlook_last_synced_at) ORDER BY id ASC LIMIT 25');
            $protected->execute([':uid'=>$uid]);
            foreach($protected->fetchAll() as $protectedLead){
                if($deadlineReached()){$total['partial']=true;break 2;}
                if(!wenzel_lead_calendar_sync($pdo,(int)$protectedLead['id'],false))$total['failed']++;
            }
        }catch(Throwable $e){$total['failed']++;}

        // Wiedervorlagen sind ebenfalls ein inkrementeller Reparaturlauf.
        if($deadlineReached()){$total['partial']=true;break;}
        try{
            $followUps=$pdo->prepare('SELECT DISTINCT l.id FROM leads l LEFT JOIN lead_entries le ON le.lead_id=l.id WHERE l.responsible_user_id=:uid AND (l.follow_up_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) OR le.follow_up_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)) AND (NOT EXISTS (SELECT 1 FROM lead_follow_up_outlook_events foe WHERE foe.lead_id=l.id) OR EXISTS (SELECT 1 FROM lead_follow_up_outlook_events foe WHERE foe.lead_id=l.id AND foe.sync_status<>"synced")) ORDER BY l.id ASC LIMIT 25');
            $followUps->execute([':uid'=>$uid]);
            foreach($followUps->fetchAll() as $followUpLead){
                if($deadlineReached()){$total['partial']=true;break 2;}
                if(!wenzel_lead_follow_up_calendar_sync($pdo,(int)$followUpLead['id'],false))$total['failed']++;
            }
        }catch(Throwable $e){
            $total['failed']++;
            Audit::log('lead.outlook.follow_up_retry_failed',current_user_id(),'user',(string)$uid,['error'=>$e->getMessage()]);
        }
    }
    return $total;
}
function wenzel_graph_error_is_missing_object(string $message): bool {
    $m=mb_strtolower($message);
    foreach([
        'erroritemnotfound',
        'resourcenotfound',
        'resource not found',
        'itemnotfound',
        'item not found',
        'not found',
        'object was not found',
        'specified object was not found',
        'not found in the store',
        'the specified object was not found in the store',
    ] as $needle){
        if($needle!=='' && mb_strpos($m,$needle)!==false) return true;
    }
    return false;
}

function wenzel_lead_follow_up_calendar_sources(PDO $pdo,array $lead): array {
    $leadId=(int)($lead['id']??0);
    if($leadId<1) return [];
    $status=(string)($lead['status_code']??'');
    if(!empty($lead['deleted_at'])) return [];
    $sources=[];
    // Eine allgemeine Wiedervorlage ist nur bei einem aktiven Lead gültig.
    // Explizite künftige Wiedervorlagen aus dem Bearbeitungsverlauf bleiben
    // auch bei einem historisch bereits als erledigt markierten Lead wirksam.
    $leadFollowUp=trim((string)($lead['follow_up_at']??''));
    if(!in_array($status,['completed','cancelled'],true) && $leadFollowUp!==''){
        $sources['lead:'.$leadId]=[
            'source_type'=>'lead','source_id'=>$leadId,'follow_up_at'=>$leadFollowUp,
            'context'=>'Wiedervorlage aus den Lead-Stammdaten'
        ];
    }
    $st=$pdo->prepare('SELECT id,entry_text,follow_up_at FROM lead_entries WHERE lead_id=:lead_id AND follow_up_at IS NOT NULL ORDER BY follow_up_at ASC,id ASC');
    $st->execute([':lead_id'=>$leadId]);
    $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna'));
    foreach($st->fetchAll() as $entry){
        $entryId=(int)($entry['id']??0); $at=trim((string)($entry['follow_up_at']??''));
        if($entryId<1 || $at==='') continue;
        if(in_array($status,['completed','cancelled'],true)){
            try{$entryDate=new DateTimeImmutable($at,new DateTimeZone('Europe/Vienna'));}catch(Throwable $e){continue;}
            if($entryDate<$now) continue;
        }
        $excerpt=trim(wenzel_editorjs_to_plain_text((string)($entry['entry_text']??'')));
        if($excerpt!=='') $excerpt=mb_substr($excerpt,0,500);
        $sources['entry:'.$entryId]=[
            'source_type'=>'entry','source_id'=>$entryId,'follow_up_at'=>$at,
            'context'=>'Wiedervorlage aus dem Bearbeitungsverlauf','excerpt'=>$excerpt
        ];
    }
    return $sources;
}
function wenzel_lead_follow_up_calendar_delete_row(PDO $pdo,array $row,bool $throw=false): bool {
    try{
        $userId=(int)($row['responsible_user_id']??0);
        $calendarId=trim((string)($row['calendar_id']??''));
        $eventId=trim((string)($row['outlook_event_id']??''));
        if($eventId!=='' && $calendarId!=='' && $userId>0){
            $access=wenzel_lead_m365_access_token($pdo,$userId);
            wenzel_lead_calendar_delete_event_if_exists($access,$calendarId,$eventId);
        }
        $pdo->prepare('DELETE FROM lead_follow_up_outlook_events WHERE id=:id')->execute([':id'=>(int)$row['id']]);
        return true;
    }catch(Throwable $e){
        try{$pdo->prepare('UPDATE lead_follow_up_outlook_events SET sync_status="error",sync_error=:error,updated_at=NOW() WHERE id=:id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':id'=>(int)$row['id']]);}catch(Throwable $ignored){}
        Audit::log('lead.outlook.follow_up_delete_failed',current_user_id(),'lead',(string)($row['lead_id']??''),['source_type'=>$row['source_type']??null,'source_id'=>$row['source_id']??null,'error'=>$e->getMessage()]);
        if($throw) throw $e;
        return false;
    }
}
function wenzel_lead_follow_up_calendar_sync(PDO $pdo,int $leadId,bool $throw=false): bool {
    try{
        wenzel_lead_calendar_schema_ensure($pdo);
        $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,o.offer_number FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id WHERE l.id=:lead_id LIMIT 1');
        $st->execute([':lead_id'=>$leadId]); $lead=$st->fetch();
        if(!$lead) throw new RuntimeException('Lead für die Wiedervorlagen-Synchronisierung nicht gefunden.');
        $existingStmt=$pdo->prepare('SELECT * FROM lead_follow_up_outlook_events WHERE lead_id=:lead_id ORDER BY id ASC');
        $existingStmt->execute([':lead_id'=>$leadId]);
        $existing=[]; foreach($existingStmt->fetchAll() as $row){$existing[(string)$row['source_type'].':'.(int)$row['source_id']]=$row;}

        if(!wenzel_lead_calendar_enabled() || !wenzel_lead_follow_up_calendar_enabled()){
            return true;
        }
        $sources=wenzel_lead_follow_up_calendar_sources($pdo,$lead);
        $ok=true;
        foreach($existing as $key=>$row){
            if(!isset($sources[$key])){
                if(!wenzel_lead_follow_up_calendar_delete_row($pdo,$row,false)) $ok=false;
                unset($existing[$key]);
            }
        }
        if(!$sources) return $ok;
        $userId=(int)($lead['responsible_user_id']??0);
        if($userId<1) throw new RuntimeException('Für die Wiedervorlage ist kein verantwortlicher Benutzer zugeordnet.');
        $access=wenzel_lead_m365_access_token($pdo,$userId);
        $calendarId=wenzel_lead_m365_calendar_id_for_bucket($pdo,$userId,'leads');
        if($calendarId==='') throw new RuntimeException('Der Outlook-Kalender „Wenzel WeLead“ konnte nicht ermittelt werden.');
        $base=trim((string)offer_setting_value('app_url',''));
        if($base==='') $base=((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost');
        $category=wenzel_lead_follow_up_calendar_category_config();
        if(trim((string)$category['name'])!=='') wenzel_lead_calendar_category_ensure($access,(string)$category['name'],(string)$category['color']);
        $duration=wenzel_lead_follow_up_calendar_duration();
        foreach($sources as $key=>$source){
            $row=$existing[$key]??null;
            try{
                $start=new DateTime((string)$source['follow_up_at'],new DateTimeZone('Europe/Vienna'));
                $end=(clone $start)->modify('+'.$duration.' minutes');
                $title=trim((string)$lead['customer_name']).' * '.trim((string)$lead['subject']).' * Wiedervorlage';
                $body="Systemeintrag aus Wenzel WeLead.\nDiese Wiedervorlage wird im Wenzel-System verwaltet.\n\n";
                $body.='Kunde: '.(string)$lead['customer_name']."\n";
                $body.='Leadart: '.wenzel_lead_type_label((string)$lead['lead_type_code'])."\n";
                $body.='Quelle: '.(string)$source['context']."\n";
                if(!empty($lead['offer_number'])) $body.='Angebot: '.(string)$lead['offer_number']."\n";
                if(!empty($source['excerpt'])) $body.="\nNotiz:\n".(string)$source['excerpt']."\n";
                $body.="\nLead öffnen: ".rtrim($base,'/').'/admin/leads/show?id='.$leadId;
                $payload=[
                    'subject'=>$title,
                    'body'=>['contentType'=>'text','content'=>$body],
                    'start'=>['dateTime'=>$start->format('Y-m-d\TH:i:s'),'timeZone'=>wenzel_lead_graph_timezone_name()],
                    'end'=>['dateTime'=>$end->format('Y-m-d\TH:i:s'),'timeZone'=>wenzel_lead_graph_timezone_name()],
                    'showAs'=>'free',
                    'isReminderOn'=>wenzel_lead_calendar_reminder_minutes()>0,
                    'reminderMinutesBeforeStart'=>wenzel_lead_calendar_reminder_minutes(),
                    'sensitivity'=>'normal'
                ];
                if(trim((string)$category['name'])!=='') $payload['categories']=[(string)$category['name']];
                $eventId=trim((string)($row['outlook_event_id']??''));
                $storedCalendarId=trim((string)($row['calendar_id']??''));
                $storedUserId=(int)($row['responsible_user_id']??0);
                if($row && ($storedUserId!==$userId || ($storedCalendarId!=='' && $storedCalendarId!==$calendarId))){
                    if(!wenzel_lead_follow_up_calendar_delete_row($pdo,$row,false)){
                        throw new RuntimeException('Die bestehende Wiedervorlage konnte nicht aus dem bisherigen Outlook-Kalender entfernt werden.');
                    }
                    $row=null; $eventId=''; $storedCalendarId='';
                }
                $created=[];
                if($eventId!==''){
                    try{
                        wenzel_graph_request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId),$access,$payload);
                    }catch(Throwable $patchError){
                        if(wenzel_graph_error_is_missing_object($patchError->getMessage())) $eventId=''; else throw $patchError;
                    }
                }
                if($eventId===''){
                    $created=wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events',$access,$payload);
                    $eventId=trim((string)($created['id']??''));
                    if($eventId==='') throw new RuntimeException('Microsoft hat keine Termin-ID für die Wiedervorlage geliefert.');
                }
                $eventState=$created;
                try{$eventState=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,lastModifiedDateTime',$access);}catch(Throwable $ignored){}
                $eventModified=wenzel_lead_iso_to_db((string)($eventState['lastModifiedDateTime']??''));
                $sql='INSERT INTO lead_follow_up_outlook_events (lead_id,source_type,source_id,responsible_user_id,follow_up_at,calendar_id,outlook_event_id,outlook_event_modified_at,sync_status,sync_error,last_synced_at,created_at,updated_at) VALUES (:lead_id,:source_type,:source_id,:user_id,:follow_up_at,:calendar_id,:event_id,:event_modified,"synced",NULL,NOW(),NOW(),NOW()) ON DUPLICATE KEY UPDATE lead_id=VALUES(lead_id),responsible_user_id=VALUES(responsible_user_id),follow_up_at=VALUES(follow_up_at),calendar_id=VALUES(calendar_id),outlook_event_id=VALUES(outlook_event_id),outlook_event_modified_at=VALUES(outlook_event_modified_at),sync_status="synced",sync_error=NULL,last_synced_at=NOW(),updated_at=NOW()';
                $pdo->prepare($sql)->execute([
                    ':lead_id'=>$leadId,':source_type'=>$source['source_type'],':source_id'=>$source['source_id'],':user_id'=>$userId,
                    ':follow_up_at'=>$start->format('Y-m-d H:i:s'),':calendar_id'=>$calendarId,':event_id'=>$eventId,':event_modified'=>$eventModified
                ]);
            }catch(Throwable $sourceError){
                $ok=false;
                $sql='INSERT INTO lead_follow_up_outlook_events (lead_id,source_type,source_id,responsible_user_id,follow_up_at,sync_status,sync_error,created_at,updated_at) VALUES (:lead_id,:source_type,:source_id,:user_id,:follow_up_at,"error",:error,NOW(),NOW()) ON DUPLICATE KEY UPDATE lead_id=VALUES(lead_id),responsible_user_id=VALUES(responsible_user_id),follow_up_at=VALUES(follow_up_at),sync_status="error",sync_error=VALUES(sync_error),updated_at=NOW()';
                $pdo->prepare($sql)->execute([':lead_id'=>$leadId,':source_type'=>$source['source_type'],':source_id'=>$source['source_id'],':user_id'=>$userId,':follow_up_at'=>$source['follow_up_at'],':error'=>mb_substr($sourceError->getMessage(),0,2000)]);
                Audit::log('lead.outlook.follow_up_sync_failed',current_user_id(),'lead',(string)$leadId,['source_type'=>$source['source_type'],'source_id'=>$source['source_id'],'error'=>$sourceError->getMessage()]);
                if($throw) throw $sourceError;
            }
        }
        if($ok) Audit::log('lead.outlook.follow_up_synced',current_user_id(),'lead',(string)$leadId,['count'=>count($sources),'calendar'=>'Wenzel WeLead']);
        return $ok;
    }catch(Throwable $e){
        Audit::log('lead.outlook.follow_up_sync_failed',current_user_id(),'lead',(string)$leadId,['error'=>$e->getMessage()]);
        if($throw) throw $e;
        return false;
    }
}

function wenzel_lead_calendar_sync(\PDO $pdo,int $leadId,bool $throw=false,bool $appointmentChanged=false): bool {
    try{
        wenzel_lead_calendar_schema_ensure($pdo);
        $st=$pdo->prepare('SELECT l.*,COALESCE(c.name,"Öffentliche Anfrage / Kunde fehlt") customer_name,o.offer_number,o.title offer_title FROM leads l LEFT JOIN customers c ON c.id=l.customer_id LEFT JOIN offers o ON o.id=l.offer_id WHERE l.id=:lead_id LIMIT 1');
        $st->execute([':lead_id'=>$leadId]); $lead=$st->fetch(); if(!$lead) throw new RuntimeException('Lead nicht gefunden.');
        $leadType=(string)$lead['lead_type_code'];
        $isOfferSent=(string)($lead['source'] ?? '') === 'offer_mail';
        if((string)($lead['status_code'] ?? '')==='cancelled' && !$isOfferSent){
            return wenzel_lead_calendar_cancel_sync($pdo,$leadId,$throw);
        }
        // Ein bereits bestehender Kundentermin wird nur dann an Microsoft
        // übertragen, wenn beim Speichern tatsächlich terminrelevante Daten
        // geändert wurden. Reine Status-, Ergebnis- oder Wiedervorlagenänderungen
        // dürfen keine erneute Terminmail an Teilnehmer auslösen.
        if($leadType==='appointment' && !$isOfferSent && !$appointmentChanged){
            Audit::log('lead.outlook.appointment_unchanged_skipped',current_user_id(),'lead',(string)$leadId,[
                'reason'=>'no_saved_appointment_change',
                'event_linked'=>trim((string)($lead['outlook_event_id']??''))!==''
            ]);
            return wenzel_lead_follow_up_calendar_sync($pdo,$leadId,false);
        }
        // Angebotsversände sind eine eigene, geschützte Kalenderkategorie.
        // Sie werden immer synchronisiert, sobald die globale Kalendersynchronisierung aktiv ist.
        if(!wenzel_lead_calendar_enabled() || (!$isOfferSent && !wenzel_lead_calendar_type_enabled($leadType))){
            $pdo->prepare('UPDATE leads SET outlook_sync_status="not_required",outlook_sync_error=NULL WHERE id=:lead_id')->execute([':lead_id'=>$leadId]);
            return wenzel_lead_follow_up_calendar_sync($pdo,$leadId,false);
        }
        $userId=(int)($lead['responsible_user_id']??0); if($userId<1) throw new RuntimeException('Kein verantwortlicher Benutzer zugeordnet.');
        $startSource=(string)($lead['start_at']??'');
        if($startSource==='') $startSource=(string)($lead['follow_up_at']??'');
        if($startSource==='') $startSource=(string)($lead['created_at']??'');
        if($startSource==='') throw new RuntimeException('Für die Kalendersynchronisierung ist kein Datum verfügbar.');
        $start=new DateTime($startSource,new DateTimeZone('Europe/Vienna'));
        $duration=wenzel_lead_calendar_default_duration($leadType);
        $end=!empty($lead['end_at'])?new DateTime((string)$lead['end_at'],new DateTimeZone('Europe/Vienna')):(clone $start)->modify('+'.$duration.' minutes');
        if($end<=$start) $end=(clone $start)->modify('+'.$duration.' minutes');
        $access=wenzel_lead_m365_access_token($pdo,$userId); $calendarBucket=wenzel_lead_calendar_bucket_for_lead($lead); $calendarId=wenzel_lead_m365_calendar_id_for_bucket($pdo,$userId,$calendarBucket);
        $base=trim((string)offer_setting_value('app_url','')); if($base==='') $base=((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost');
        if($isOfferSent){
            $offerNumber=trim((string)($lead['offer_number']??''));
            $offerTitle=trim((string)($lead['offer_title']??''));
            $title=trim((string)$lead['customer_name']).' * Angebot '.($offerNumber!==''?$offerNumber:'ohne Nummer').' * '.($offerTitle!==''?$offerTitle.' ':'').'gesendet';
            $body="Systemeintrag aus Wenzel WeLead.\nÄnderungen in Outlook werden automatisch auf die im Wenzel-System gespeicherten Werte zurückgesetzt.\n\n";
            $body.='Kunde: '.(string)$lead['customer_name']."\n";
            if($offerNumber!=='') $body.='Angebot: '.$offerNumber."\n";
            if($offerTitle!=='') $body.='Titel: '.$offerTitle."\n";
            $body.="\nAngebot öffnen: ".rtrim($base,'/').'/admin/offers/show?id='.(int)$lead['offer_id'];
        }else{
            $title=trim((string)$lead['customer_name']).' * '.trim((string)$lead['subject']).' * '.wenzel_lead_type_label((string)$lead['lead_type_code']);

            // Outlook sendet bei einem Kalenderereignis denselben Beschreibungstext an
            // alle eingeladenen Teilnehmer. Deshalb darf der Termintext keine internen
            // Wenzel-URLs, Lead-IDs oder Bearbeitungshinweise enthalten. Interne Details
            // bleiben ausschließlich in der Lead-Detailansicht des Wenzel-Systems.
            $publicDescription=trim(wenzel_lead_content_text($lead['description']??''));
            if($publicDescription!==''){
                $appHost=(string)(parse_url(rtrim($base,'/'),PHP_URL_HOST)??'');
                if($appHost!==''){
                    $publicDescription=preg_replace('~https?://'.preg_quote($appHost,'~').'/admin/\S*~iu','',$publicDescription)??$publicDescription;
                }
                $publicDescription=preg_replace('~https?://offer\.wenzel-logistics\.com/admin/\S*~iu','',$publicDescription)??$publicDescription;
                $publicDescription=preg_replace('~(?:Lead|Datensatz|ID)\s*(?:öffnen|bearbeiten|#|Nr\.?|ID)?\s*[:#-]?\s*\d+~iu','',$publicDescription)??$publicDescription;
                $publicDescription=trim(preg_replace("/\n{3,}/","\n\n",$publicDescription)??$publicDescription);
            }

            $body='Kunde: '.(string)$lead['customer_name']."\n";
            if(!empty($lead['offer_number'])) $body.='Angebot: '.(string)$lead['offer_number']."\n";
            $body.='Terminart: '.wenzel_lead_type_label((string)$lead['lead_type_code']);
            if($publicDescription!=='') $body.="\n\n".$publicDescription;
        }
        $appointmentWithoutReminder=(!$isOfferSent && $leadType==='appointment');
        $payload=['subject'=>$title,'body'=>['contentType'=>'text','content'=>$body],'start'=>['dateTime'=>$start->format('Y-m-d\TH:i:s'),'timeZone'=>wenzel_lead_graph_timezone_name()],'end'=>['dateTime'=>$end->format('Y-m-d\TH:i:s'),'timeZone'=>wenzel_lead_graph_timezone_name()],'showAs'=>$isOfferSent?'free':'busy','isReminderOn'=>($isOfferSent||$appointmentWithoutReminder)?false:(wenzel_lead_calendar_reminder_minutes()>0),'reminderMinutesBeforeStart'=>($isOfferSent||$appointmentWithoutReminder)?0:wenzel_lead_calendar_reminder_minutes()];
        if(!$isOfferSent && $leadType==='appointment'){
            $isTeams=!empty($lead['is_teams_meeting']);
            if($isTeams){
                $payload['isOnlineMeeting']=true;
                $payload['onlineMeetingProvider']='teamsForBusiness';
                $payload['location']=['displayName'=>'Microsoft Teams'];
            }elseif(trim((string)($lead['location']??''))!==''){
                $payload['location']=['displayName'=>trim((string)$lead['location'])];
            }
        }
        if(!$isOfferSent){$organizerEmail='';$mailStmt=$pdo->prepare('SELECT microsoft_email FROM user_m365_calendar_connections WHERE user_id=:uid LIMIT 1');$mailStmt->execute([':uid'=>$userId]);$organizerEmail=(string)($mailStmt->fetchColumn()?:'');$payload['attendees']=wenzel_lead_attendees_graph_payload($pdo,$leadId,$organizerEmail);}
        $category=wenzel_lead_calendar_category_config($leadType,$isOfferSent);
        if(trim((string)$category['name'])!==''){
            wenzel_lead_calendar_category_ensure($access,(string)$category['name'],(string)$category['color']);
            $payload['categories']=[(string)$category['name']];
        }
        if($isOfferSent){$payload['sensitivity']='normal';}
        $eventId=trim((string)($lead['outlook_event_id']??''));
        $storedCalendarId=trim((string)($lead['outlook_calendar_id']??''));
        if($eventId!=='' && $storedCalendarId!=='' && $storedCalendarId!==$calendarId){
            // Der Lead gehört nach der neuen Zwei-Kalender-Logik in einen anderen Outlook-Kalender.
            // Event-IDs sind kalenderbezogen; deshalb wird im Zielkalender ein neues Ereignis angelegt.
            $eventId='';
        }
        if($eventId!==''){
            try{
                wenzel_graph_request('PATCH','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId),$access,$payload);
            }catch(Throwable $patchError){
                $message=$patchError->getMessage();
                if(wenzel_graph_error_is_missing_object($message)){
                    // Der in Wenzel gespeicherte Outlook-Termin existiert nicht mehr.
                    // In diesem Fall darf nicht auf dem alten Objekt gepatcht werden;
                    // stattdessen wird unten ein neuer Outlook-Termin angelegt.
                    $pdo->prepare('UPDATE leads SET outlook_event_id=NULL,outlook_event_modified_at=NULL,outlook_sync_status="deleted_in_outlook",outlook_sync_error=:error,outlook_change_source="outlook",updated_at=NOW() WHERE id=:lead_id')
                        ->execute([':error'=>'Der verknüpfte Outlook-Termin wurde in Outlook nicht gefunden und wird neu angelegt.',':lead_id'=>$leadId]);
                    $eventId='';
                }else{ throw $patchError; }
            }
        }
        $created=[];
        if($eventId===''){
            $created=wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events',$access,$payload);
            $eventId=(string)($created['id']??''); if($eventId==='') throw new RuntimeException('Microsoft hat keine Termin-ID geliefert.');
        }
        $eventState=$created;
        try{$eventState=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,lastModifiedDateTime,isOnlineMeeting,onlineMeeting,onlineMeetingUrl',$access);}catch(Throwable $ignored){}
        $eventModified=wenzel_lead_iso_to_db((string)($eventState['lastModifiedDateTime']??''));
        $teamsJoinUrl=trim((string)($eventState['onlineMeeting']['joinUrl']??$eventState['onlineMeetingUrl']??$lead['teams_join_url']??''));
        $teamsMeetingId=trim((string)($eventState['onlineMeeting']['conferenceId']??$lead['teams_online_meeting_id']??''));
        $pdo->prepare('UPDATE leads SET outlook_calendar_id=:calendar_id,outlook_event_id=:event_id,teams_join_url=:teams_join_url,teams_online_meeting_id=:teams_meeting_id,outlook_sync_status="synced",outlook_last_synced_at=NOW(),outlook_event_modified_at=:event_modified,outlook_change_source="wenzel",outlook_conflict_data=NULL,outlook_sync_error=NULL WHERE id=:lead_id')->execute([':calendar_id'=>$calendarId,':event_id'=>$eventId,':teams_join_url'=>$teamsJoinUrl!==''?$teamsJoinUrl:null,':teams_meeting_id'=>$teamsMeetingId!==''?$teamsMeetingId:null,':event_modified'=>$eventModified,':lead_id'=>$leadId]);
        $pdo->prepare('UPDATE user_m365_calendar_connections SET last_synced_at=NOW(),connection_status="connected",last_error=NULL,updated_at=NOW() WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
        Audit::log('lead.outlook.synced',current_user_id(),'lead',(string)$leadId,['calendar'=>wenzel_lead_calendar_name_for_bucket($calendarBucket)]);
        return wenzel_lead_follow_up_calendar_sync($pdo,$leadId,false);
    }catch(Throwable $e){
        try{$pdo->prepare('UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId]);}catch(Throwable $ignored){}
        Audit::log('lead.outlook.sync_failed',current_user_id(),'lead',(string)$leadId,['error'=>$e->getMessage()]); if($throw) throw $e; return false;
    }
}


function wenzel_lead_calendar_pull(\PDO $pdo,int $leadId,bool $throw=false): string {
    try{
        wenzel_lead_calendar_schema_ensure($pdo);
        if(!wenzel_lead_calendar_reverse_enabled()) return 'disabled';
        $st=$pdo->prepare('SELECT * FROM leads WHERE id=:lead_id LIMIT 1');$st->execute([':lead_id'=>$leadId]);$lead=$st->fetch();
        if(!$lead) throw new RuntimeException('Lead nicht gefunden.');
        if((string)($lead['source'] ?? '') === 'offer_mail'){ return wenzel_lead_calendar_sync($pdo,$leadId,false)?'updated':'failed'; }
        $eventId=trim((string)($lead['outlook_event_id']??''));$calendarId=trim((string)($lead['outlook_calendar_id']??''));
        if($eventId===''||$calendarId==='') return 'not_linked';
        $userId=(int)($lead['responsible_user_id']??0);if($userId<1) throw new RuntimeException('Kein verantwortlicher Benutzer zugeordnet.');
        $access=wenzel_lead_m365_access_token($pdo,$userId);
        try{
            $event=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId).'?%24select=id,subject,start,end,lastModifiedDateTime,isCancelled,attendees,location,isOnlineMeeting,onlineMeeting,onlineMeetingUrl',$access);
        }catch(Throwable $e){
            $msg=$e->getMessage();
            if(wenzel_graph_error_is_missing_object($msg)){
                $pdo->prepare('UPDATE leads SET outlook_sync_status="deleted_in_outlook",outlook_last_pulled_at=NOW(),outlook_change_source="outlook",outlook_sync_error=:error WHERE id=:lead_id')->execute([':error'=>'Der verknüpfte Outlook-Termin wurde gelöscht oder in Outlook nicht gefunden.',':lead_id'=>$leadId]);
                Audit::log('lead.outlook.deleted',current_user_id(),'lead',(string)$leadId,['graph_error'=>$msg]); return 'deleted';
            }
            throw $e;
        }
        $eventModified=wenzel_lead_iso_to_db((string)($event['lastModifiedDateTime']??''));
        $storedModified=(string)($lead['outlook_event_modified_at']??'');
        if($eventModified && $storedModified && strtotime($eventModified)<=strtotime($storedModified)){
            $pdo->prepare('UPDATE leads SET outlook_last_pulled_at=NOW(),outlook_sync_status="synced",outlook_sync_error=NULL WHERE id=:lead_id')->execute([':lead_id'=>$leadId]); return 'unchanged';
        }
        $start=wenzel_lead_graph_datetime(is_array($event['start']??null)?$event['start']:null);
        $end=wenzel_lead_graph_datetime(is_array($event['end']??null)?$event['end']:null);
        if(!$start||!$end) throw new RuntimeException('Outlook-Termin enthält kein gültiges Datum.');
        $lastSync=(string)($lead['outlook_last_synced_at']??'');
        $leadUpdated=(string)($lead['updated_at']??'');
        $conflictSeconds=wenzel_lead_calendar_conflict_minutes()*60; $localChanged=$lastSync!==''&&$leadUpdated!==''&&strtotime($leadUpdated)>strtotime($lastSync)+2; if($localChanged && $eventModified && $conflictSeconds>0){$localChanged=abs(strtotime($leadUpdated)-strtotime($eventModified))<=$conflictSeconds;}
        if($localChanged){
            $conflict=['outlook_start'=>$start->format('Y-m-d H:i:s'),'outlook_end'=>$end->format('Y-m-d H:i:s'),'outlook_subject'=>(string)($event['subject']??''),'outlook_modified'=>$eventModified,'wenzel_start'=>$lead['start_at']??null,'wenzel_end'=>$lead['end_at']??null,'wenzel_updated'=>$leadUpdated];
            $pdo->prepare('UPDATE leads SET outlook_sync_status="conflict",outlook_last_pulled_at=NOW(),outlook_conflict_data=:conflict,outlook_sync_error="Termin wurde in Outlook und Wenzel geändert." WHERE id=:lead_id')->execute([':conflict'=>json_encode($conflict,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),':lead_id'=>$leadId]);
            Audit::log('lead.outlook.conflict',current_user_id(),'lead',(string)$leadId,$conflict); return 'conflict';
        }
        $subject=trim((string)($event['subject']??''));
        $isTeamsEvent=!empty($event['isOnlineMeeting']) || !empty($event['onlineMeeting']['joinUrl']) || !empty($event['onlineMeetingUrl']);
        $teamsJoinUrl=trim((string)($event['onlineMeeting']['joinUrl']??$event['onlineMeetingUrl']??''));
        $teamsMeetingId=trim((string)($event['onlineMeeting']['conferenceId']??''));
        $eventLocation=trim((string)($event['location']['displayName']??''));
        if($isTeamsEvent && $eventLocation==='') $eventLocation='Microsoft Teams';
        $params=[':start_at'=>$start->format('Y-m-d H:i:s'),':end_at'=>$end->format('Y-m-d H:i:s'),':event_modified'=>$eventModified,':is_teams_meeting'=>$isTeamsEvent?1:0,':teams_join_url'=>$teamsJoinUrl!==''?$teamsJoinUrl:null,':teams_meeting_id'=>$teamsMeetingId!==''?$teamsMeetingId:null,':location'=>$eventLocation!==''?$eventLocation:($lead['location']??null),':lead_id'=>$leadId];
        $set='start_at=:start_at,end_at=:end_at,location=:location,is_teams_meeting=:is_teams_meeting,teams_join_url=:teams_join_url,teams_online_meeting_id=:teams_meeting_id,outlook_sync_status="synced",outlook_last_synced_at=NOW(),outlook_last_pulled_at=NOW(),outlook_event_modified_at=:event_modified,outlook_change_source="outlook",outlook_conflict_data=NULL,outlook_sync_error=NULL';
        if(wenzel_lead_calendar_reverse_title_enabled() && $subject!==''){$set.=',subject=:subject';$params[':subject']=$subject;}
        $pdo->prepare('UPDATE leads SET '.$set.',updated_at=NOW() WHERE id=:lead_id')->execute($params);
        if(isset($event['attendees']) && is_array($event['attendees'])) wenzel_lead_attendees_sync_from_graph($pdo,$leadId,$event['attendees']);
        $pdo->prepare('UPDATE user_m365_calendar_connections SET last_synced_at=NOW(),connection_status="connected",last_error=NULL,updated_at=NOW() WHERE user_id=:user_id')->execute([':user_id'=>$userId]);
        Audit::log('lead.outlook.pulled',current_user_id(),'lead',(string)$leadId,['start_at'=>$params[':start_at'],'end_at'=>$params[':end_at'],'title_synced'=>wenzel_lead_calendar_reverse_title_enabled()]); return 'updated';
    }catch(Throwable $e){
        try{$pdo->prepare('UPDATE leads SET outlook_sync_status="error",outlook_last_pulled_at=NOW(),outlook_sync_error=:error WHERE id=:lead_id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId]);}catch(Throwable $ignored){}
        Audit::log('lead.outlook.pull_failed',current_user_id(),'lead',(string)$leadId,['error'=>$e->getMessage()]); if($throw) throw $e; return 'error';
    }
}
function wenzel_lead_calendar_pull_all(\PDO $pdo,?int $userId=null): array {
    wenzel_lead_calendar_schema_ensure($pdo);
    $sql='SELECT id FROM leads WHERE outlook_event_id IS NOT NULL AND outlook_event_id<>""';$params=[]; if(db_column_exists('leads','deleted_at')){$sql.=' AND deleted_at IS NULL';}
    if($userId){$sql.=' AND responsible_user_id=:user_id';$params[':user_id']=$userId;}$sql.=' ORDER BY id ASC';
    $st=$pdo->prepare($sql);$st->execute($params);$result=['updated'=>0,'unchanged'=>0,'conflict'=>0,'deleted'=>0,'failed'=>0,'not_linked'=>0,'disabled'=>0];
    foreach($st->fetchAll() as $row){$status=wenzel_lead_calendar_pull($pdo,(int)$row['id'],false);if(isset($result[$status]))$result[$status]++;else$result['failed']++;}
    return $result;
}

function wenzel_lead_calendar_delete_event_if_exists(string $access,string $calendarId,string $eventId): bool {
    $calendarId=trim($calendarId); $eventId=trim($eventId);
    if($calendarId==='' || $eventId==='') return false;
    try{
        wenzel_graph_request('DELETE','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId),$access);
        return true;
    }catch(Throwable $e){
        if(wenzel_graph_error_is_missing_object($e->getMessage())) return false;
        throw $e;
    }
}

function wenzel_lead_calendar_cancel_event_if_exists(string $access,string $calendarId,string $eventId,string $comment=''): bool {
    $calendarId=trim($calendarId); $eventId=trim($eventId);
    if($calendarId==='' || $eventId==='') return false;
    $comment=trim($comment);
    if($comment==='') $comment='Der Termin wurde abgesagt.';
    try{
        wenzel_graph_request('POST','https://graph.microsoft.com/v1.0/me/calendars/'.rawurlencode($calendarId).'/events/'.rawurlencode($eventId).'/cancel',$access,['comment'=>$comment]);
        return true;
    }catch(Throwable $cancelError){
        if(wenzel_graph_error_is_missing_object($cancelError->getMessage())) return false;
        try{
            return wenzel_lead_calendar_delete_event_if_exists($access,$calendarId,$eventId);
        }catch(Throwable $deleteError){
            throw $cancelError;
        }
    }
}

function wenzel_lead_calendar_cancel_sync(\PDO $pdo,int $leadId,bool $throw=false): bool {
    try{
        wenzel_lead_calendar_schema_ensure($pdo);
        $st=$pdo->prepare('SELECT id,responsible_user_id,subject,lead_type_code,outlook_calendar_id,outlook_event_id FROM leads WHERE id=:lead_id LIMIT 1');
        $st->execute([':lead_id'=>$leadId]);
        $lead=$st->fetch();
        if(!$lead) throw new RuntimeException('Lead nicht gefunden.');
        $calendarId=trim((string)($lead['outlook_calendar_id']??''));
        $eventId=trim((string)($lead['outlook_event_id']??''));
        $deleted=false;
        if($calendarId!=='' && $eventId!==''){
            $userId=(int)($lead['responsible_user_id']??0);
            if($userId<1) throw new RuntimeException('Kein verantwortlicher Benutzer zugeordnet.');
            $access=wenzel_lead_m365_access_token($pdo,$userId);
            $comment='Der Termin wurde in Wenzel WeConnect abgesagt.';
            $subject=trim((string)($lead['subject']??''));
            if($subject!=='') $comment.="\n\n".$subject;
            $deleted=wenzel_lead_calendar_cancel_event_if_exists($access,$calendarId,$eventId,$comment);
        }
        $pdo->prepare('UPDATE leads SET outlook_event_id=NULL,outlook_event_modified_at=NULL,teams_join_url=NULL,teams_online_meeting_id=NULL,outlook_sync_status=:status,outlook_sync_error=NULL,outlook_change_source="wenzel",outlook_last_synced_at=NOW(),updated_at=NOW() WHERE id=:lead_id')->execute([
            ':status'=>$deleted?'cancelled':'not_required',
            ':lead_id'=>$leadId,
        ]);
        wenzel_lead_follow_up_calendar_sync($pdo,$leadId,false);
        Audit::log('lead.outlook.cancelled',current_user_id(),'lead',(string)$leadId,['event_deleted'=>$deleted,'calendar_id'=>$calendarId,'event_id'=>$eventId]);
        return true;
    }catch(Throwable $e){
        try{$pdo->prepare('UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId]);}catch(Throwable $ignored){}
        Audit::log('lead.outlook.cancel_failed',current_user_id(),'lead',(string)$leadId,['error'=>$e->getMessage()]);
        if($throw) throw $e;
        return false;
    }
}
function wenzel_lead_calendar_resync_existing_appointments(PDO $pdo,?int $onlyUserId=null): array {
    wenzel_lead_calendar_schema_ensure($pdo);
    $result=['processed'=>0,'resynced'=>0,'moved'=>0,'recreated'=>0,'old_deleted'=>0,'skipped'=>0,'failed'=>0];
    $where=['l.lead_type_code="appointment"'];
    if(db_column_exists('leads','deleted_at')) $where[]='l.deleted_at IS NULL';
    $params=[];
    if($onlyUserId && $onlyUserId>0){$where[]='l.responsible_user_id=:only_user_id';$params[':only_user_id']=$onlyUserId;}
    $sql='SELECT l.id,l.responsible_user_id,l.outlook_calendar_id,l.outlook_event_id FROM leads l WHERE '.implode(' AND ',$where).' ORDER BY l.id ASC';
    $st=$pdo->prepare($sql);$st->execute($params);
    $calendarCache=[];$accessCache=[];
    foreach($st->fetchAll() as $row){
        $result['processed']++;
        $leadId=(int)$row['id']; $userId=(int)($row['responsible_user_id']??0);
        if($userId<1){$result['skipped']++;continue;}
        try{
            if(!isset($calendarCache[$userId])){
                // ForceRefresh stellt sicher, dass die beiden Zielkalender wirklich existieren
                // und alte Namen vor dem Resync sauber aufgelöst sind.
                $calendarCache[$userId]=wenzel_lead_m365_calendar_ids($pdo,$userId,true);
            }
            $targetCalendarId=(string)($calendarCache[$userId]['appointments']??'');
            if($targetCalendarId==='') throw new RuntimeException('Zielkalender Wenzel WeConnect konnte nicht ermittelt werden.');
            $oldCalendarId=trim((string)($row['outlook_calendar_id']??''));
            $oldEventId=trim((string)($row['outlook_event_id']??''));
            $needsMove=($oldEventId!=='' && $oldCalendarId!=='' && $oldCalendarId!==$targetCalendarId);
            $hadEvent=($oldEventId!=='' && $oldCalendarId!=='');

            // Bestehende Kundentermine werden beim Massen-Resync nicht verschoben
            // oder neu geschrieben, weil Microsoft dadurch Teilnehmer-Mails auslösen
            // könnte. Eine bewusste Neuanlage erfolgt ausschließlich über die Aktion
            // „Outlook-Termin neu erstellen“ am einzelnen Lead.
            if($hadEvent){
                $result['skipped']++;
                Audit::log('lead.outlook.resync_appointment_skipped',current_user_id(),'lead',(string)$leadId,[
                    'reason'=>$needsMove?'calendar_move_requires_explicit_recreate':'customer_notification_protection',
                    'old_calendar_id'=>$oldCalendarId,
                    'target_calendar_id'=>$targetCalendarId,
                    'event_id'=>$oldEventId
                ]);
                continue;
            }
            $result['skipped']++;
            Audit::log('lead.outlook.resync_appointment_skipped',current_user_id(),'lead',(string)$leadId,[
                'reason'=>'missing_event_requires_explicit_recreate',
                'target_calendar_id'=>$targetCalendarId
            ]);
        }catch(Throwable $e){
            $result['failed']++;
            try{$pdo->prepare('UPDATE leads SET outlook_sync_status="error",outlook_sync_error=:error WHERE id=:lead_id')->execute([':error'=>mb_substr($e->getMessage(),0,2000),':lead_id'=>$leadId]);}catch(Throwable $ignored){}
            Audit::log('lead.outlook.resync_appointment_failed',current_user_id(),'lead',(string)$leadId,['error'=>$e->getMessage()]);
        }
    }
    Audit::log('lead.outlook.resync_appointments',current_user_id(),'lead',null,$result);
    return $result;
}

/**
 * Europaweite Straßenentfernungsberechnung mit Kundendaten- und Subadresssuche.
 */
function wenzel_route_distance_country_options(): array
{
    $defaults = [
        'AL'=>'Albanien','AD'=>'Andorra','AT'=>'Österreich','BE'=>'Belgien','BY'=>'Belarus','BA'=>'Bosnien und Herzegowina',
        'BG'=>'Bulgarien','CY'=>'Zypern','CZ'=>'Tschechien','DE'=>'Deutschland','DK'=>'Dänemark','EE'=>'Estland','ES'=>'Spanien',
        'FI'=>'Finnland','FR'=>'Frankreich','GB'=>'Vereinigtes Königreich','GR'=>'Griechenland','HR'=>'Kroatien','HU'=>'Ungarn',
        'IE'=>'Irland','IS'=>'Island','IT'=>'Italien','LI'=>'Liechtenstein','LT'=>'Litauen','LU'=>'Luxemburg','LV'=>'Lettland',
        'MC'=>'Monaco','MD'=>'Moldau','ME'=>'Montenegro','MK'=>'Nordmazedonien','MT'=>'Malta','NL'=>'Niederlande',
        'NO'=>'Norwegen','PL'=>'Polen','PT'=>'Portugal','RO'=>'Rumänien','RS'=>'Serbien','RU'=>'Russland','SE'=>'Schweden',
        'CH'=>'Schweiz','SI'=>'Slowenien','SK'=>'Slowakei','SM'=>'San Marino','TR'=>'Türkei','UA'=>'Ukraine','VA'=>'Vatikanstadt',
        'XK'=>'Kosovo',
    ];
    try {
        foreach (country_options(false) as $code => $label) {
            $code = strtoupper(trim((string)$code));
            if ($code !== '') { $defaults[$code] = (string)$label; }
        }
    } catch (Throwable) {}
    asort($defaults, SORT_NATURAL | SORT_FLAG_CASE);
    return $defaults;
}

function wenzel_route_distance_type_labels(): array
{
    return [
        'main'=>'Hauptadresse',
        'project'=>'Projektadresse',
        'billing'=>'Rechnungsadresse',
        'shipping'=>'Versandadresse',
        'loading'=>'Abhol-/Ladestelle',
        'delivery'=>'Lieferadresse',
        'warehouse'=>'Lager',
        'branch'=>'Niederlassung',
        'other'=>'Sonstige Adresse',
    ];
}

function wenzel_route_distance_address_search(PDO $pdo, string $query = '', int $customerId = 0, int $limit = 30): array
{
    $query = trim($query);
    $customerId = max(0, $customerId);
    $limit = max(1, min(60, $limit));
    if ($customerId <= 0 && mb_strlen($query, 'UTF-8') < 2) { return []; }
    if (!db_table_exists($pdo, 'customers')) { return []; }

    $items = [];
    $typeLabels = wenzel_route_distance_type_labels();
    $hasSystemNumbers = db_table_exists($pdo, 'customer_system_numbers');
    $hasShippingnetNumbers = db_table_exists($pdo, 'customer_external_ids');
    $mainQualitySelect = db_column_exists('customers', 'address_quality_status') ? ',c.address_quality_status,c.address_quality_reason,c.address_quality_source' : ',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';
    $mainWhere = ['c.status <> "archived"'];
    $mainParams = [];
    if ($customerId > 0) {
        $mainWhere[] = 'c.id=:customer_id';
        $mainParams[':customer_id'] = $customerId;
    }
    if ($query !== '') {
        $searchParts = [];
        foreach (['c.name','c.legal_name','c.main_customer_number','c.street','c.zip','c.city','c.country_code'] as $index => $column) {
            $placeholder = ':route_main_q'.$index;
            $searchParts[] = $column.' LIKE '.$placeholder;
            $mainParams[$placeholder] = '%'.$query.'%';
        }
        if ($hasSystemNumbers) {
            $placeholder = ':route_main_system_q';
            $searchParts[] = 'EXISTS (SELECT 1 FROM customer_system_numbers csn WHERE csn.customer_id=c.id AND csn.customer_number LIKE '.$placeholder.')';
            $mainParams[$placeholder] = '%'.$query.'%';
        }
        if ($hasShippingnetNumbers) {
            $searchParts[] = 'EXISTS (SELECT 1 FROM customer_external_ids cei WHERE cei.customer_id=c.id AND cei.source="shippingnet" AND cei.is_active=1 AND (cei.source_customer_number LIKE :route_main_sn_q OR cei.external_address_id LIKE :route_main_sn_addr_q))';
            $mainParams[':route_main_sn_q'] = '%'.$query.'%';
            $mainParams[':route_main_sn_addr_q'] = '%'.$query.'%';
        }
        $mainWhere[] = '('.implode(' OR ', $searchParts).')';
    }
    try {
        $stmt = $pdo->prepare('SELECT c.id AS customer_id,c.name AS customer_name,c.main_customer_number,c.street,c.zip,c.city,c.country_code'.$mainQualitySelect.'
            FROM customers c WHERE '.implode(' AND ', $mainWhere).' ORDER BY c.name,c.id LIMIT '.$limit);
        $stmt->execute($mainParams);
        foreach ($stmt->fetchAll() ?: [] as $row) {
            if (trim((string)($row['street'] ?? '')).trim((string)($row['zip'] ?? '')).trim((string)($row['city'] ?? '')) === '') { continue; }
            $addressLine = trim((string)($row['street'] ?? '')).', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')).' · '.strtoupper((string)($row['country_code'] ?? ''));
            $qualityStatus = trim((string)($row['address_quality_status'] ?? ''));
            $qualityReason = trim((string)($row['address_quality_reason'] ?? ''));
            $qualityWarning = $qualityStatus !== '' ? 'ACHTUNG Adresse pruefen'.($qualityReason !== '' ? ': '.$qualityReason : '') : '';
            $items[] = [
                'key'=>'customer:'.(int)$row['customer_id'].':main',
                'source'=>'customer_main',
                'customer_id'=>(int)$row['customer_id'],
                'customer_address_id'=>0,
                'customer_name'=>(string)($row['customer_name'] ?? ''),
                'customer_number'=>(string)($row['main_customer_number'] ?? ''),
                'type'=>'main',
                'type_label'=>'Hauptadresse',
                'address_label'=>'Hauptadresse',
                'company'=>(string)($row['customer_name'] ?? ''),
                'street'=>(string)($row['street'] ?? ''),
                'zip'=>(string)($row['zip'] ?? ''),
                'city'=>(string)($row['city'] ?? ''),
                'country_code'=>strtoupper((string)($row['country_code'] ?? 'AT')),
                'display'=>(string)($row['customer_name'] ?? '').' · Hauptadresse',
                'subline'=>($qualityWarning !== '' ? $qualityWarning.' · ' : '').$addressLine.((string)($row['main_customer_number'] ?? '') !== '' ? ' · '.(string)$row['main_customer_number'] : ''),
                'address_quality_status'=>$qualityStatus,
                'address_quality_reason'=>$qualityReason,
                'address_quality_source'=>(string)($row['address_quality_source'] ?? ''),
                'address_quality_warning'=>$qualityWarning,
            ];
        }
    } catch (Throwable $e) {
        error_log('Route address main search failed: '.$e->getMessage());
    }

    if (count($items) < $limit && db_table_exists($pdo, 'customer_addresses')) {
        $subWhere = ['c.status <> "archived"'];
        $subParams = [];
        if ($customerId > 0) {
            $subWhere[] = 'ca.customer_id=:customer_id';
            $subParams[':customer_id'] = $customerId;
        }
        if ($query !== '') {
            $searchParts = [];
            foreach (['c.name','c.main_customer_number','ca.label','ca.name','ca.street','ca.zip','ca.city','ca.country_code'] as $index => $column) {
                $placeholder = ':route_sub_q'.$index;
                $searchParts[] = $column.' LIKE '.$placeholder;
                $subParams[$placeholder] = '%'.$query.'%';
            }
            if ($hasSystemNumbers) {
                $placeholder = ':route_sub_system_q';
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_system_numbers csn WHERE csn.customer_id=c.id AND csn.customer_number LIKE '.$placeholder.')';
                $subParams[$placeholder] = '%'.$query.'%';
            }
            if ($hasShippingnetNumbers) {
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_external_ids cei WHERE cei.customer_id=c.id AND cei.source="shippingnet" AND cei.is_active=1 AND (cei.source_customer_number LIKE :route_sub_sn_q OR cei.external_address_id LIKE :route_sub_sn_addr_q))';
                $subParams[':route_sub_sn_q'] = '%'.$query.'%';
                $subParams[':route_sub_sn_addr_q'] = '%'.$query.'%';
            }
            $subWhere[] = '('.implode(' OR ', $searchParts).')';
        }
        try {
            $remaining = $limit - count($items);
            $qualitySelect = db_column_exists('customer_addresses', 'address_quality_status') ? ',ca.address_quality_status,ca.address_quality_reason,ca.address_quality_source' : ',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';
            $stmt = $pdo->prepare('SELECT ca.id,ca.customer_id,ca.address_type,ca.label,ca.name,ca.street,ca.zip,ca.city,ca.country_code,ca.is_default,c.name AS customer_name,c.main_customer_number'.$qualitySelect.'
                FROM customer_addresses ca JOIN customers c ON c.id=ca.customer_id
                WHERE '.implode(' AND ', $subWhere).'
                ORDER BY c.name,ca.is_default DESC,ca.address_type,ca.label,ca.city,ca.id LIMIT '.$remaining);
            $stmt->execute($subParams);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                if (trim((string)($row['street'] ?? '')).trim((string)($row['zip'] ?? '')).trim((string)($row['city'] ?? '')) === '') { continue; }
                $type = (string)($row['address_type'] ?? 'other');
                $typeLabel = $typeLabels[$type] ?? ucfirst($type);
                $label = trim((string)($row['label'] ?? '')) ?: $typeLabel;
                $company = trim((string)($row['name'] ?? '')) ?: (string)($row['customer_name'] ?? '');
                $addressLine = trim((string)($row['street'] ?? '')).', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')).' · '.strtoupper((string)($row['country_code'] ?? ''));
                $qualityStatus = trim((string)($row['address_quality_status'] ?? ''));
                $qualityReason = trim((string)($row['address_quality_reason'] ?? ''));
                $qualityWarning = $qualityStatus !== '' ? 'ACHTUNG Adresse pruefen'.($qualityReason !== '' ? ': '.$qualityReason : '') : '';
                $items[] = [
                    'key'=>'customer:'.(int)$row['customer_id'].':address:'.(int)$row['id'],
                    'source'=>'customer_address',
                    'customer_id'=>(int)$row['customer_id'],
                    'customer_address_id'=>(int)$row['id'],
                    'customer_name'=>(string)($row['customer_name'] ?? ''),
                    'customer_number'=>(string)($row['main_customer_number'] ?? ''),
                    'type'=>$type,
                    'type_label'=>$typeLabel,
                    'address_label'=>$label,
                    'company'=>$company,
                    'street'=>(string)($row['street'] ?? ''),
                    'zip'=>(string)($row['zip'] ?? ''),
                    'city'=>(string)($row['city'] ?? ''),
                    'country_code'=>strtoupper((string)($row['country_code'] ?? 'AT')),
                    'display'=>(string)($row['customer_name'] ?? '').' · '.$label,
                    'subline'=>($qualityWarning !== '' ? $qualityWarning.' · ' : '').$addressLine.' · '.$typeLabel.((string)($row['main_customer_number'] ?? '') !== '' ? ' · '.(string)$row['main_customer_number'] : ''),
                    'address_quality_status'=>$qualityStatus,
                    'address_quality_reason'=>$qualityReason,
                    'address_quality_source'=>(string)($row['address_quality_source'] ?? ''),
                    'address_quality_warning'=>$qualityWarning,
                ];
            }
        } catch (Throwable $e) {
            error_log('Route address sub search failed: '.$e->getMessage());
        }
    }
    return array_slice($items, 0, $limit);
}

function wenzel_route_distance_post_address(string $prefix): array
{
    return [
        'customer_id'=>(int)($_POST[$prefix.'_customer_id'] ?? 0),
        'customer_address_id'=>(int)($_POST[$prefix.'_customer_address_id'] ?? 0),
        'company'=>trim((string)($_POST[$prefix.'_company'] ?? '')),
        'address_label'=>trim((string)($_POST[$prefix.'_address_label'] ?? '')),
        'street'=>trim((string)($_POST[$prefix.'_street'] ?? '')),
        'zip'=>trim((string)($_POST[$prefix.'_zip'] ?? '')),
        'city'=>trim((string)($_POST[$prefix.'_city'] ?? '')),
        'country_code'=>strtoupper(substr(trim((string)($_POST[$prefix.'_country_code'] ?? '')), 0, 2)),
    ];
}

function wenzel_route_distance_osrm_base_url(): string
{
    $base = '';
    try {
        if (function_exists('offer_setting_value')) {
            $base = trim((string)offer_setting_value('route_osrm_base_url', ''));
            if ($base === '') { $base = trim((string)offer_setting_value('intermodal_osrm_base_url', '')); }
        }
    } catch (Throwable) {}
    if ($base === '') { $base = trim((string)(getenv('ROUTE_OSRM_BASE_URL') ?: getenv('OSRM_BASE_URL') ?: 'https://router.project-osrm.org')); }
    return rtrim($base, '/');
}

function wenzel_route_distance_duration_label(int $seconds): string
{
    if ($seconds <= 0) { return '—'; }
    $minutes = (int)round($seconds / 60);
    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;
    if ($hours > 0) { return $hours.' Std. '.str_pad((string)$rest, 2, '0', STR_PAD_LEFT).' Min.'; }
    return $rest.' Min.';
}

function wenzel_route_distance_customer_section(PDO $pdo, int $customerId): void
{
    try {
        $routes = RouteDistanceService::routesForCustomer($pdo, $customerId, 100);
    } catch (Throwable $e) {
        error_log('Customer routes section failed: '.$e->getMessage());
        return;
    }
    echo '<div id="customer-routes" class="uk-card uk-card-default uk-card-body w-card w-tab-panel" data-customer-tab-panel="routes" role="tabpanel" aria-labelledby="customer-tab-button-routes" hidden>';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="uk-margin-remove">Gespeicherte Routen</h3><div class="w-small w-muted">Europaweit berechnete Straßenentfernungen mit unveränderlichem Adress-Snapshot.</div></div><a class="uk-button w-primary uk-button-small" href="/admin/tools/route-distance?customer_id='.(int)$customerId.'"><span uk-icon="world"></span> Entfernung berechnen</a></div>';
    echo '<div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Route</th><th>Absender</th><th>Empfänger</th><th>Entfernung</th><th>Berechnet</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($routes as $route) {
        $sender = trim((string)($route['sender_company'] ?? ''));
        $senderSub = trim((string)($route['sender_street'] ?? '').', '.(string)($route['sender_zip'] ?? '').' '.(string)($route['sender_city'] ?? '')).' · '.(string)($route['sender_country_code'] ?? '');
        $recipient = trim((string)($route['recipient_company'] ?? ''));
        $recipientSub = trim((string)($route['recipient_street'] ?? '').', '.(string)($route['recipient_zip'] ?? '').' '.(string)($route['recipient_city'] ?? '')).' · '.(string)($route['recipient_country_code'] ?? '');
        $distance = number_format(((int)($route['distance_m'] ?? 0))/1000, 1, ',', '.').' km';
        $calculated = !empty($route['calculated_at']) ? date('d.m.Y H:i', strtotime((string)$route['calculated_at'])) : '—';
        echo '<tr><td><strong>'.e((string)($route['route_name'] ?? 'Route')).'</strong><div class="w-small w-muted">'.e((string)($route['route_provider'] ?? RouteDistanceService::PROVIDER)).'</div></td>';
        echo '<td>'.($sender !== '' ? '<strong>'.e($sender).'</strong><br>' : '').'<span class="w-small">'.e($senderSub).'</span></td>';
        echo '<td>'.($recipient !== '' ? '<strong>'.e($recipient).'</strong><br>' : '').'<span class="w-small">'.e($recipientSub).'</span></td>';
        echo '<td><strong>'.e($distance).'</strong><div class="w-small w-muted">'.e(wenzel_route_distance_duration_label((int)($route['duration_s'] ?? 0))).'</div></td>';
        echo '<td>'.e($calculated).'</td><td class="uk-text-right"><div class="uk-flex uk-flex-right uk-flex-wrap" style="gap:6px"><a class="uk-button uk-button-default uk-button-small" href="/admin/tools/route-distance?route_id='.(int)$route['id'].'"><span uk-icon="refresh"></span> Verwenden</a>';
        if (Auth::can('customers.edit')) {
            echo '<form method="post" action="/admin/tools/route-distance/delete" onsubmit="return confirm(\'Gespeicherte Route wirklich löschen?\');">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$route['id'].'"><input type="hidden" name="customer_id" value="'.(int)$customerId.'"><button class="uk-button uk-button-danger uk-button-small" type="submit" title="Route löschen"><span uk-icon="trash"></span></button></form>';
        }
        echo '</div></td></tr>';
    }
    if (!$routes) { echo '<tr><td colspan="6" class="w-muted">Noch keine Route bei diesem Kunden gespeichert.</td></tr>'; }
    echo '</tbody></table></div></div>';
}


/** Rendert die Kundendetailseite für den zentralen Router und den Legacy-Fallback. */


function offers_tables_ready(): bool {
    try {
        $pdo = Database::pdo();
        foreach (['offer_settings','offer_templates','offers','offer_sections','offer_items','offer_documents'] as $table) {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
            if (!$stmt || !$stmt->fetchColumn()) {
                return false;
            }
        }
        return true;
    } catch (Throwable) {
        return false;
    }
}

function require_offers_ready(): void {
    if (offers_tables_ready()) {
        return;
    }
    page_start('Angebotstool noch nicht installiert', 'Die Datenbanktabellen für Angebote fehlen noch.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt</h3><p>Bitte zuerst die Angebots-Migration ausführen. Danach funktioniert der Angebotsbereich.</p></div>';
    echo '<div class="w-form-panel"><h2 class="w-card-title">Auszuführender Befehl</h2><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/006_offer_tool_preparation.sql</pre>';
    echo '<p class="w-card-subtitle">Wenn die Migration bereits ausgeführt wurde, bitte prüfen, ob sie gegen die richtige Datenbank <strong>wenzel_db</strong> gelaufen ist.</p></div>';
    page_end();
    exit;
}

function offer_setting(string $key, string $default = ''): string {
    try {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $v = $stmt->fetchColumn();
        return $v !== false && $v !== null && $v !== '' ? (string)$v : $default;
    } catch (Throwable) {
        return $default;
    }
}

function offer_number_preview(string $format = '', ?int $next = null, ?DateTimeInterface $date = null, ?string $prefixOverride = null): string {
    $date = $date ?: new DateTimeImmutable('now');
    $defaultPrefix = trim((string)offer_setting('offer_number_prefix', 'AN'));
    $prefix = trim((string)($prefixOverride ?? $defaultPrefix));
    if ($format === '') {
        $format = (string)offer_setting('offer_number_format', 'AN{yy}-{number:5}');
    }
    if ($prefixOverride !== null && !str_contains($format, '{prefix}') && $defaultPrefix !== '' && str_starts_with($format, $defaultPrefix)) {
        $format = $prefix.substr($format, strlen($defaultPrefix));
    } elseif ($prefixOverride !== null && !str_contains($format, '{prefix}')) {
        $format = preg_replace('/^[A-Za-z]+/', $prefix, $format, 1) ?? $format;
    }
    if ($next === null) {
        $next = max(1, (int)offer_setting('offer_number_next', '1'));
    }
    $defaultDigits = max(1, min(10, (int)offer_setting('offer_number_digits', '5')));

    // v210: zentrale, robuste Parser-Logik für Nummernkreis-Variablen.
    // Wichtig: {number:5} muss VOR der allgemeinen Bereinigung ersetzt werden,
    // sonst wird daraus z.B. AN26--number-5.
    $out = (string)$format;
    $out = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
        $digits = max(1, min(10, (int)$m[1]));
        return str_pad((string)$next, $digits, '0', STR_PAD_LEFT);
    }, $out) ?? $out;

    $number = str_pad((string)$next, $defaultDigits, '0', STR_PAD_LEFT);
    $replacements = [
        '{prefix}' => $prefix,
        '{yyyy}' => $date->format('Y'),
        '{yy}' => $date->format('y'),
        '{yymm}' => $date->format('ym'),
        '{mm}' => $date->format('m'),
        '{number}' => $number,
    ];
    $out = strtr($out, $replacements);

    // Abwärtskompatibilität für alte Formate ohne geschweifte Klammern.
    // Reihenfolge lang vor kurz, damit yyyy/yymm nicht teilweise durch yy ersetzt wird.
    $out = str_replace(['yymm','yyyy','yy','mm'], [$date->format('ym'),$date->format('Y'),$date->format('y'),$date->format('m')], $out);

    // Falls noch unbekannte {variablen} enthalten sind, klar entfernen statt kaputte Fragmente zu erzeugen.
    $out = preg_replace('/\{[^}]+\}/', '', $out) ?? $out;
    $out = preg_replace('/[^A-Za-z0-9_.\-\/]+/', '-', trim((string)$out)) ?? '';
    $out = preg_replace('/-+/', '-', $out) ?? $out;
    return trim((string)$out, '-_.') ?: ($prefix . '-' . $number);
}

function build_offer_number(): string {
    $legacyUseYear = offer_setting('offer_number_year', '') === '1';
    $format = offer_setting('offer_number_format', '');
    if ($format === '') {
        $format = offer_setting('offer_number_prefix', 'ANG') . '-' . ($legacyUseYear ? '{yyyy}-' : '') . '{number}';
    }
    return offer_number_preview($format);
}


function upsert_offer_setting_compat(PDO $pdo, string $key, string $value, string $type = 'text', string $label = '', string $description = ''): void {
    if (!db_table_exists($pdo, 'offer_settings')) { return; }
    $cols = db_table_columns($pdo, 'offer_settings');
    if (!isset($cols['setting_key']) || !isset($cols['setting_value'])) { return; }

    $data = [
        'setting_key' => $key,
        'setting_value' => $value,
        'setting_type' => $type,
        'label' => $label,
        'description' => $description,
        'is_active' => 1,
    ];
    $insertCols = [];
    $placeholders = [];
    $params = [];
    foreach ($data as $column => $val) {
        if (isset($cols[$column])) {
            $insertCols[] = '`' . $column . '`';
            $placeholders[] = ':' . $column;
            $params[':' . $column] = $val;
        }
    }
    foreach (['created_at','updated_at'] as $ts) {
        if (isset($cols[$ts])) { $insertCols[] = '`' . $ts . '`'; $placeholders[] = 'NOW()'; }
    }
    if (!$insertCols) { return; }
    $updates = [];
    foreach (['setting_type','label','description','is_active','updated_at'] as $column) {
        if (isset($cols[$column])) {
            $updates[] = '`' . $column . '`=' . ($column === 'updated_at' ? 'NOW()' : 'VALUES(`' . $column . '`)');
        }
    }
    if (!$updates && isset($cols['setting_value'])) { $updates[] = '`setting_value`=`setting_value`'; }
    $sql = 'INSERT INTO offer_settings (' . implode(',', $insertCols) . ') VALUES (' . implode(',', $placeholders) . ') ON DUPLICATE KEY UPDATE ' . implode(',', $updates);
    $pdo->prepare($sql)->execute($params);
}

function offer_numbering_ensure_defaults(PDO $pdo): void {
    if (!db_table_exists($pdo, 'offer_settings')) { return; }
    $defaults = [
        ['offer_number_prefix', 'AN', 'text', 'Angebotsnummer Präfix', 'Präfix für Angebotsnummern.'],
        ['offer_number_format', 'AN{yy}-{number:5}', 'text', 'Format der Angebotsnummer', 'Variablen: {yy}, {yyyy}, {yymm}, {mm}, {number}, {number:5}.'],
        ['offer_number_digits', '5', 'number', 'Stellen der laufenden Nummer', 'Anzahl Stellen für {number}.'],
        ['offer_number_next', '1', 'number', 'Nächste Angebotsnummer', 'Nächste laufende Nummer.'],
    ];
    foreach ($defaults as [$k,$v,$t,$l,$d]) {
        upsert_offer_setting_compat($pdo, $k, $v, $t, $l, $d);
    }
}

function offer_number_format_with_dynamic_number(string $format, int $next, ?DateTimeInterface $date = null, ?string $prefixOverride = null): string {
    // Unterstützt zusätzlich {number:4}, {number:5}, usw.
    $digits = max(1, min(10, (int)offer_setting('offer_number_digits', '5')));
    $format = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
        $d = max(1, min(10, (int)$m[1]));
        return str_pad((string)$next, $d, '0', STR_PAD_LEFT);
    }, $format) ?? $format;
    return offer_number_preview($format, $next, $date, $prefixOverride);
}


function customer_number_preview(string $format = '', ?int $next = null, ?DateTimeInterface $date = null): string {
    $date = $date ?: new DateTimeImmutable('now');
    $prefix = trim((string)offer_setting('customer_number_prefix', 'K'));
    if ($format === '') {
        $format = (string)offer_setting('customer_number_format', 'K{number:5}');
    }
    if ($next === null) {
        $next = max(1, (int)offer_setting('customer_number_next', '1'));
    }
    $defaultDigits = max(1, min(10, (int)offer_setting('customer_number_digits', '5')));

    $out = (string)$format;
    $out = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
        $digits = max(1, min(10, (int)$m[1]));
        return str_pad((string)$next, $digits, '0', STR_PAD_LEFT);
    }, $out) ?? $out;

    $number = str_pad((string)$next, $defaultDigits, '0', STR_PAD_LEFT);
    $replacements = [
        '{prefix}' => $prefix,
        '{yyyy}' => $date->format('Y'),
        '{yy}' => $date->format('y'),
        '{yymm}' => $date->format('ym'),
        '{mm}' => $date->format('m'),
        '{number}' => $number,
    ];
    $out = strtr($out, $replacements);
    $out = str_replace(['yymm','yyyy','yy','mm'], [$date->format('ym'),$date->format('Y'),$date->format('y'),$date->format('m')], $out);
    $out = preg_replace('/\{[^}]+\}/', '', $out) ?? $out;
    $out = preg_replace('/[^A-Za-z0-9_.\-\/]+/', '-', trim((string)$out)) ?? '';
    $out = preg_replace('/-+/', '-', $out) ?? $out;
    return trim((string)$out, '-_.') ?: ($prefix . $number);
}


function resolve_created_customer_id(PDO $pdo, int $lastInsertId, string $customerNumber = '', string $customerName = ''): int {
    if (!db_table_exists($pdo, 'customers')) { return 0; }
    $cols = db_table_columns($pdo, 'customers');

    $customerNumber = trim($customerNumber);
    if ($customerNumber !== '' && isset($cols['main_customer_number']) && isset($cols['id'])) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE main_customer_number=:number ORDER BY id DESC LIMIT 1');
            $stmt->execute([':number'=>$customerNumber]);
            $id = (int)$stmt->fetchColumn();
            if ($id > 0) { return $id; }
        } catch (Throwable $e) { error_log('Resolve customer id by number failed: '.$e->getMessage()); }
    }

    if ($lastInsertId > 0 && isset($cols['id'])) {
        try {
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$lastInsertId]);
            $id = (int)$stmt->fetchColumn();
            if ($id > 0) { return $id; }
        } catch (Throwable $e) { error_log('Resolve customer id by lastInsertId failed: '.$e->getMessage()); }
    }

    $customerName = trim($customerName);
    if ($customerName !== '' && isset($cols['name']) && isset($cols['id'])) {
        try {
            $order = isset($cols['created_at']) ? ' ORDER BY created_at DESC, id DESC' : ' ORDER BY id DESC';
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE name=:name'.$order.' LIMIT 1');
            $stmt->execute([':name'=>$customerName]);
            $id = (int)$stmt->fetchColumn();
            if ($id > 0) { return $id; }
        } catch (Throwable $e) { error_log('Resolve customer id by name failed: '.$e->getMessage()); }
    }

    return 0;
}

function customer_numbering_ensure_defaults(PDO $pdo): void {
    if (!db_table_exists($pdo, 'offer_settings')) { return; }
    $defaults = [
        ['customer_number_prefix', 'K', 'text', 'Kundennummer Präfix', 'Präfix für automatisch vergebene Kundennummern.'],
        ['customer_number_format', 'K{number:5}', 'text', 'Format der Kundennummer', 'Variablen: {prefix}, {yy}, {yyyy}, {yymm}, {mm}, {number}, {number:5}. Beispiel: K{number:5} = K00003.'],
        ['customer_number_digits', '5', 'number', 'Stellen der Kundennummer', 'Anzahl Stellen für {number}.'],
        ['customer_number_next', '1', 'number', 'Nächste Kundennummer', 'Nächste laufende Kundennummer.'],
    ];
    foreach ($defaults as [$k,$v,$t,$l,$d]) {
        upsert_offer_setting_compat($pdo, $k, $v, $t, $l, $d);
    }
}

function customer_number_format_with_dynamic_number(string $format, int $next, ?DateTimeInterface $date = null): string {
    $format = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
        $d = max(1, min(10, (int)$m[1]));
        return str_pad((string)$next, $d, '0', STR_PAD_LEFT);
    }, $format) ?? $format;
    return customer_number_preview($format, $next, $date);
}


function customer_number_exists(PDO $pdo, string $number, int $excludeId = 0): bool {
    $number = trim($number);
    if ($number === '' || !db_table_exists($pdo, 'customers')) { return false; }
    $cols = db_table_columns($pdo, 'customers');
    if (!isset($cols['main_customer_number'])) { return false; }
    try {
        if ($excludeId > 0 && isset($cols['id'])) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:number AND id<>:id');
            $stmt->execute([':number'=>$number, ':id'=>$excludeId]);
        } else {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:number');
            $stmt->execute([':number'=>$number]);
        }
        return (int)$stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('Customer number duplicate check failed: '.$e->getMessage());
        return false;
    }
}

function reserve_unique_customer_number(PDO $pdo): string {
    $candidate = reserve_customer_number($pdo);
    if ($candidate !== '' && !customer_number_exists($pdo, $candidate)) { return $candidate; }
    for ($i = 0; $i < 50; $i++) {
        $candidate = 'K' . date('ymdHis') . ($i > 0 ? '-' . $i : '');
        if (!customer_number_exists($pdo, $candidate)) { return $candidate; }
    }
    return 'K' . bin2hex(random_bytes(5));
}

function reserve_customer_number(PDO $pdo): string {
    try { customer_numbering_ensure_defaults($pdo); } catch (Throwable $e) { error_log('Customer numbering defaults failed: '.$e->getMessage()); }
    if (!db_table_exists($pdo, 'offer_settings')) {
        return 'K' . date('ymdHis');
    }

    $startedTransaction = false;
    try {
        $cols = db_table_columns($pdo, 'offer_settings');
        if (!isset($cols['setting_key']) || !isset($cols['setting_value'])) {
            return 'K' . date('ymdHis');
        }
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }
        $activeSql = isset($cols['is_active']) ? ' AND COALESCE(is_active,1)=1' : '';
        $rowStmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key="customer_number_next"' . $activeSql . ' LIMIT 1 FOR UPDATE');
        $rowStmt->execute();
        $rawNext = $rowStmt->fetchColumn();
        if ($rawNext === false || $rawNext === null || (string)$rawNext === '') {
            $next = 1;
            upsert_offer_setting_compat($pdo, 'customer_number_next', '1', 'number', 'Nächste Kundennummer', 'Nächste laufende Kundennummer.');
        } else {
            $next = max(1, (int)$rawNext);
        }

        $format = offer_setting('customer_number_format', 'K{number:5}');
        $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE main_customer_number=:customer_number');
        do {
            $candidate = customer_number_format_with_dynamic_number($format, $next);
            $existsStmt->execute([':customer_number'=>$candidate]);
            $exists = (int)$existsStmt->fetchColumn() > 0;
            if ($exists) { $next++; }
        } while ($exists);

        $setUpdated = isset($cols['updated_at']) ? ', updated_at=NOW()' : '';
        $pdo->prepare('UPDATE offer_settings SET setting_value=:next_value' . $setUpdated . ' WHERE setting_key="customer_number_next"')->execute([':next_value'=>(string)($next + 1)]);
        if ($startedTransaction) { $pdo->commit(); }
        return $candidate;
    } catch (Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Customer number reserve failed: '.$e->getMessage());
        return 'K' . date('ymdHis');
    }
}

function reserve_offer_number(PDO $pdo, ?string $companyPrefix = null): string {
    offer_numbering_ensure_defaults($pdo);
    if (!db_table_exists($pdo, 'offer_settings')) {
        // Sicherheitsfallback, falls die Einstellungen noch nicht migriert sind.
        $fallbackPrefix = trim((string)($companyPrefix ?? 'AN')) ?: 'AN';
        return preg_replace('/[^A-Za-z0-9_-]+/', '', $fallbackPrefix).date('y').'-'.date('His');
    }

    $startedTransaction = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $startedTransaction = true;
    }
    try {
        $rowStmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key="offer_number_next" LIMIT 1 FOR UPDATE');
        $rowStmt->execute();
        $rawNext = $rowStmt->fetchColumn();
        if ($rawNext === false || $rawNext === null || (string)$rawNext === '') {
            $next = 1;
            $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES ("offer_number_next", "1", "number", "Nächste Angebotsnummer", "Nächste laufende Nummer.", 1, NOW(), NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()')->execute();
        } else {
            $next = max(1, (int)$rawNext);
        }

        $format = offer_setting('offer_number_format', 'AN{yy}-{number:5}');
        $candidate = '';
        $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM offers WHERE offer_number=:offer_number');
        do {
            $candidate = offer_number_format_with_dynamic_number($format, $next, null, $companyPrefix);
            $existsStmt->execute([':offer_number'=>$candidate]);
            $exists = (int)$existsStmt->fetchColumn() > 0;
            if ($exists) { $next++; }
        } while ($exists);

        $pdo->prepare('UPDATE offer_settings SET setting_value=:next_value, updated_at=NOW() WHERE setting_key="offer_number_next"')->execute([':next_value'=>(string)($next + 1)]);
        if ($startedTransaction) { $pdo->commit(); }
        return $candidate;
    } catch (Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

function wenzel_cooperation_schema_ensure(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS cooperation_agreements (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        agreement_number VARCHAR(60) NOT NULL UNIQUE,
        offer_id INT UNSIGNED NOT NULL,
        original_offer_number VARCHAR(60) NOT NULL,
        intro_text LONGTEXT NULL,
        customer_contact_id INT UNSIGNED NULL,
        customer_signatory_name VARCHAR(255) NOT NULL,
        wenzel_contact_id INT UNSIGNED NULL,
        wenzel_signatory_name VARCHAR(255) NOT NULL,
        created_by INT UNSIGNED NULL,
        updated_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_cooperation_offer (offer_id),
        INDEX idx_cooperation_created (created_at),
        CONSTRAINT fk_cooperation_offer FOREIGN KEY (offer_id) REFERENCES offers(id) ON DELETE RESTRICT
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    try {
        $idx = $pdo->query("SHOW INDEX FROM cooperation_agreements WHERE Key_name='uq_cooperation_offer'");
        if (!$idx || !$idx->fetch()) {
            $pdo->exec('ALTER TABLE cooperation_agreements ADD UNIQUE KEY uq_cooperation_offer (offer_id)');
        }
    } catch (Throwable $e) {
        error_log('Cooperation agreement unique offer index ensure failed: '.$e->getMessage());
    }
    if (db_table_exists($pdo, 'offer_settings')) {
        upsert_offer_setting_compat($pdo, 'cooperation_number_format', 'KV{yy}-{number:5}', 'text', 'Format Kooperationsvereinbarung', 'Eigener Nummernkreis für Kooperationsvereinbarungen. Variablen: {yy}, {yyyy}, {number}, {number:5}.');
        upsert_offer_setting_compat($pdo, 'cooperation_number_next', '1', 'number', 'Nächste Kooperationsvereinbarung', 'Nächste laufende Nummer für Kooperationsvereinbarungen.');
        upsert_offer_setting_compat($pdo, 'cooperation_intro_template', wenzel_cooperation_intro_template_default(), 'textarea', 'Einleitung Kooperationsvereinbarung', 'Standard-Einleitung für aus Angeboten erzeugte Kooperationsvereinbarungen.');
    }
    wenzel_cooperation_intro_template_ensure_block($pdo);
}

function wenzel_cooperation_number_format(string $format, int $next, ?DateTimeInterface $date = null): string {
    $date = $date ?: new DateTimeImmutable('now');
    $format = trim($format) !== '' ? $format : 'KV{yy}-{number:5}';
    $format = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
        return str_pad((string)$next, max(1, min(10, (int)$m[1])), '0', STR_PAD_LEFT);
    }, $format) ?? $format;
    $out = strtr($format, [
        '{yyyy}' => $date->format('Y'),
        '{yy}' => $date->format('y'),
        '{yymm}' => $date->format('ym'),
        '{mm}' => $date->format('m'),
        '{number}' => str_pad((string)$next, 5, '0', STR_PAD_LEFT),
    ]);
    $out = preg_replace('/\{[^}]+\}/', '', $out) ?? $out;
    $out = preg_replace('/[^A-Za-z0-9_.\-\/]+/', '-', trim($out)) ?? '';
    $out = preg_replace('/-+/', '-', $out) ?? $out;
    return trim($out, '-_.') ?: ('KV' . $date->format('y') . '-' . str_pad((string)$next, 5, '0', STR_PAD_LEFT));
}

function wenzel_reserve_cooperation_number(PDO $pdo): string {
    wenzel_cooperation_schema_ensure($pdo);
    $startedTransaction = false;
    if (!$pdo->inTransaction()) { $pdo->beginTransaction(); $startedTransaction = true; }
    try {
        $rowStmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key="cooperation_number_next" LIMIT 1 FOR UPDATE');
        $rowStmt->execute();
        $next = max(1, (int)($rowStmt->fetchColumn() ?: 1));
        $format = offer_setting('cooperation_number_format', 'KV{yy}-{number:5}');
        $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM cooperation_agreements WHERE agreement_number=:number');
        do {
            $candidate = wenzel_cooperation_number_format($format, $next);
            $existsStmt->execute([':number' => $candidate]);
            $exists = (int)$existsStmt->fetchColumn() > 0;
            if ($exists) { $next++; }
        } while ($exists);
        $pdo->prepare('UPDATE offer_settings SET setting_value=:next_value, updated_at=NOW() WHERE setting_key="cooperation_number_next"')->execute([':next_value' => (string)($next + 1)]);
        if ($startedTransaction) { $pdo->commit(); }
        return $candidate;
    } catch (Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

function wenzel_cooperation_intro_template_default(): string {
    return "Sehr geehrte Damen und Herren,\n\nauf Basis des angenommenen Angebots {offer_number} halten wir die nachfolgende Kooperationsvereinbarung fest. Die Leistungen, Konditionen und Rahmenbedingungen ergeben sich aus den folgenden Vereinbarungsbestandteilen.";
}

function wenzel_cooperation_intro_template_ensure_block(PDO $pdo): void {
    if (!db_table_exists($pdo, 'offer_blocks') || !db_column_exists('offer_blocks', 'default_data_json')) {
        return;
    }
    $stmt = $pdo->prepare("SELECT id, default_data_json FROM offer_blocks WHERE code='intro.signature' LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetch();
    if (!$row) {
        return;
    }
    $data = [];
    if (!empty($row['default_data_json'])) {
        $decoded = json_decode((string)$row['default_data_json'], true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }
    if (trim((string)($data['cooperation_intro_template'] ?? '')) !== '') {
        return;
    }
    $data['cooperation_intro_template'] = offer_setting('cooperation_intro_template', wenzel_cooperation_intro_template_default());
    $pdo->prepare('UPDATE offer_blocks SET default_data_json=:default_data_json, updated_at=NOW() WHERE id=:id')->execute([
        ':default_data_json' => json_encode($data, JSON_UNESCAPED_UNICODE),
        ':id' => (int)$row['id'],
    ]);
}

function wenzel_cooperation_intro_template_from_block(): string {
    $fallback = offer_setting('cooperation_intro_template', wenzel_cooperation_intro_template_default());
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_blocks') || !db_column_exists('offer_blocks', 'default_data_json')) {
            return $fallback;
        }
        $deletedFilter = db_column_exists('offer_blocks', 'deleted_at') ? ' AND deleted_at IS NULL' : '';
        $stmt = $pdo->query("SELECT default_data_json FROM offer_blocks WHERE (code='intro.signature' OR group_code='intro' OR block_type='intro_text')" . $deletedFilter . " ORDER BY CASE WHEN code='intro.signature' THEN 0 WHEN group_code='intro' THEN 1 ELSE 2 END, sort_order, id LIMIT 1");
        $raw = $stmt ? (string)($stmt->fetchColumn() ?: '') : '';
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && trim((string)($decoded['cooperation_intro_template'] ?? '')) !== '') {
                return (string)$decoded['cooperation_intro_template'];
            }
        }
    } catch (Throwable $e) {
        return $fallback;
    }
    return $fallback;
}

function wenzel_cooperation_default_intro(array $offer): string {
    $tpl = wenzel_cooperation_intro_template_from_block();
    return strtr($tpl, [
        '{offer_number}' => (string)($offer['offer_number'] ?? ''),
        '{customer_name}' => (string)($offer['customer_name'] ?? ''),
        '{offer_title}' => (string)($offer['title'] ?? ''),
    ]);
}

function wenzel_contact_display_name(array $row): string {
    return trim((string)($row['name'] ?? '')) ?: trim((string)($row['title'] ?? '').' '.(string)($row['first_name'] ?? '').' '.(string)($row['last_name'] ?? ''));
}

function wenzel_cooperation_signature_html(array $agreement, array $offer = []): string {
    $customer = trim((string)($agreement['customer_signatory_name'] ?? ''));
    $wenzel = trim((string)($agreement['wenzel_signatory_name'] ?? ''));
    $customerCompany = trim((string)($offer['customer_name'] ?? '')) ?: 'Kunde';
    $wenzelCompany = 'Wenzel Logistics GmbH';
    $esc = static fn(string $value): string => htmlspecialchars($value !== '' ? $value : ' ', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<pagebreak /><h3>Unterschriften</h3>';
    $leftCell = 'width:50%;vertical-align:top;padding:0 10mm 0 0;';
    $rightCell = 'width:50%;vertical-align:top;padding:0 0 0 10mm;';
    $lineCell = 'background-color:#111;height:0.25mm;line-height:0.25mm;font-size:1px;padding:0;';
    $labelCell = 'font-size:9pt;color:#111429;line-height:1.35;padding:1.8mm 0 0 0;vertical-align:top;';
    $spacerCell = 'height:25mm;line-height:25mm;font-size:1px;padding:0;';
    $topSpacerCell = 'height:20mm;line-height:20mm;font-size:1px;padding:0;';
    $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
    $html .= '<tr><td style="'.$topSpacerCell.'" colspan="2">&nbsp;</td></tr>';
    $html .= '<tr><td style="'.$leftCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'">Datum, Ort</td></tr></table></td><td style="'.$rightCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'">Datum, Ort</td></tr></table></td></tr>';
    $html .= '<tr><td style="'.$leftCell.$spacerCell.'">&nbsp;</td><td style="'.$rightCell.$spacerCell.'">&nbsp;</td></tr>';
    $html .= '<tr><td style="'.$leftCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'"><strong>'.$esc($customerCompany).'</strong><br>'.$esc($customer).'</td></tr></table></td><td style="'.$rightCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'"><strong>'.$esc($wenzelCompany).'</strong><br>'.$esc($wenzel).'</td></tr></table></td></tr>';
    $html .= '</table>';
    return $html;
}

function wenzel_cooperation_offer(PDO $pdo, int $offerId): ?array {
    if ($offerId <= 0) { return null; }
    $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.name_addition AS customer_name_addition, c.main_customer_number, c.street, c.street_addition, c.zip, c.city, c.country_code, c.email, c.phone, c.customer_logo_path,
        cc.salutation AS contact_salutation, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.title AS contact_title, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile
        FROM offers o
        JOIN customers c ON c.id=o.customer_id
        LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id
        WHERE o.id=:id
        LIMIT 1');
    $stmt->execute([':id' => $offerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function wenzel_cooperation_offer_is_accepted(array $offer): bool {
    $statusKey = wenzel_offer_status_key((string)($offer['status'] ?? ''));
    return $statusKey === 'accepted' || (string)($offer['customer_response_status'] ?? '') === 'accepted';
}

function wenzel_cooperation_customer_contacts(PDO $pdo, int $customerId): array {
    if ($customerId <= 0 || !db_table_exists($pdo, 'customer_contacts')) { return []; }
    $statusSql = db_column_exists('customer_contacts', 'status') ? ' AND COALESCE(status,"active") IN ("active","invited","")' : '';
    $order = (db_column_exists('customer_contacts', 'is_primary') ? 'is_primary DESC, ' : '')
        . (db_column_exists('customer_contacts', 'is_offer_contact') ? 'is_offer_contact DESC, ' : '')
        . 'last_name, first_name, id';
    $stmt = $pdo->prepare('SELECT id, title, first_name, last_name, position, department, email FROM customer_contacts WHERE customer_id=:customer_id'.$statusSql.' ORDER BY '.$order);
    $stmt->execute([':customer_id' => $customerId]);
    return $stmt->fetchAll() ?: [];
}

function wenzel_cooperation_wenzel_contacts(PDO $pdo): array {
    if (!db_table_exists($pdo, 'wenzel_contacts')) { return []; }
    $order = db_column_exists('wenzel_contacts', 'sort_order') ? 'sort_order, name' : 'name';
    $stmt = $pdo->query('SELECT id, name, role_title, email FROM wenzel_contacts WHERE is_active=1 ORDER BY '.$order);
    return $stmt ? ($stmt->fetchAll() ?: []) : [];
}

function wenzel_cooperation_selected_name(array $rows, int $id): string {
    if ($id <= 0) { return ''; }
    foreach ($rows as $row) {
        if ((int)($row['id'] ?? 0) === $id) {
            return wenzel_contact_display_name($row);
        }
    }
    return '';
}

function wenzel_cooperation_pdf_settings(array $agreement, array $offer = []): array {
    return [
        'margin_left'=>(float)offer_setting_value('pdf_margin_left_mm', '15'),
        'margin_right'=>(float)offer_setting_value('pdf_margin_right_mm', '15'),
        'margin_top'=>(float)offer_setting_value('pdf_margin_top_mm', '20'),
        'margin_bottom'=>(float)offer_setting_value('pdf_margin_bottom_mm', '20'),
        'font_family'=>offer_setting_value('pdf_font_family', 'Helvetica'),
        'font_size_base'=>(float)offer_setting_value('pdf_font_size_base', '10'),
        'font_size_heading'=>(float)offer_setting_value('pdf_font_size_heading', '16'),
        'document_label'=>'Kooperationsvereinbarung',
        'document_number'=>(string)($agreement['agreement_number'] ?? ''),
        'reference_offer_number'=>(string)($agreement['original_offer_number'] ?? ''),
        'append_signature_html'=>wenzel_cooperation_signature_html($agreement, $offer),
    ];
}

function offer_status_label(string $status): string {
    $statusKey = function_exists('wenzel_offer_status_key') ? wenzel_offer_status_key($status) : trim($status);
    $labels = [];
    try {
        if (class_exists(Database::class)) {
            $labels = wenzel_offer_status_options(Database::pdo());
        }
    } catch (Throwable $e) {}
    if (!$labels && function_exists('wenzel_offer_status_defaults')) {
        foreach (wenzel_offer_status_defaults() as $row) {
            $labels[(string)$row[0]] = (string)$row[1];
        }
    }
    $class = match($statusKey) {
        'accepted','approved' => 'w-badge-active',
        'sent','delivered','downloaded','viewed','approval_pending','review','calculation','change_requested' => 'w-badge-locked',
        'rejected','expired','cancelled','archived' => 'w-badge-disabled',
        default => 'w-badge-inactive',
    };
    $label = $labels[$statusKey] ?? trim($status);
    return '<span class="uk-label '.$class.'">'.e($label !== '' ? $label : '—').'</span>';
}


function dashboard_offer_scope(PDO $pdo, array $user, string $offerAlias = 'o'): array {
    $userId = (int)($user['id'] ?? current_user_id() ?? 0);
    $contactId = (int)($user['wenzel_contact_id'] ?? 0);
    $a = preg_replace('/[^A-Za-z0-9_]/', '', $offerAlias) ?: 'o';
    $info = [
        'where' => [],
        'params' => [],
        'contact' => null,
        'label' => 'Benutzerbezug',
        'description' => 'von mir angelegt',
        'mode' => 'user',
    ];

    if ($contactId > 0 && db_table_exists($pdo, 'wenzel_contacts') && db_table_exists($pdo, 'offer_contact_assignments')) {
        try {
            $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id WHERE wc.id=:id AND wc.is_active=1 LIMIT 1');
            $stmt->execute([':id'=>$contactId]);
            $contact = $stmt->fetch();
            if ($contact) {
                $roleLabels = [
                    'processor' => 'Innendienst',
                    'sales' => 'Außendienst',
                    'dispatcher' => 'Dispo',
                    'area_lead' => 'Bereichsleitung',
                    'mailbox' => 'Auftragsmail',
                ];
                $roles = [];
                foreach (array_keys($roleLabels) as $role) {
                    if (\App\Services\OfferContactRoleService::isValid($pdo, (int)$contact['id'], $role)) {
                        $roles[] = $role;
                    }
                }
                if (!$roles) {
                    $dept = strtolower((string)($contact['department_name'] ?? ''));
                    if (!empty($contact['is_sales']) || str_contains($dept, 'außen') || str_contains($dept, 'aussen')) { $roles[] = 'sales'; }
                    if (!empty($contact['is_processor']) || str_contains($dept, 'innen')) { $roles[] = 'processor'; }
                }
                if (!$roles) { $roles = array_keys($roleLabels); }
                $placeholders = [];
                foreach (array_values(array_unique($roles)) as $idx=>$role) {
                    $key = ':dash_role_'.$idx;
                    $placeholders[] = $key;
                    $info['params'][$key] = $role;
                }
                $info['params'][':dash_contact_id'] = (int)$contact['id'];
                $info['where'][] = 'EXISTS (SELECT 1 FROM offer_contact_assignments oca_dash WHERE oca_dash.offer_id='.$a.'.id AND oca_dash.contact_id=:dash_contact_id AND oca_dash.assignment_role IN ('.implode(',', $placeholders).'))';
                $info['contact'] = $contact;
                $roleNames = [];
                foreach (array_values(array_unique($roles)) as $role) {
                    $roleNames[] = $roleLabels[$role] ?? 'Ansprechpartner';
                }
                $roleLabel = implode(' / ', array_unique($roleNames));
                $info['label'] = $roleLabel.' + Anlage';
                $info['description'] = 'zugeordnet als '.strtolower($roleLabel).' oder von mir angelegt';
                $info['mode'] = 'contact';
            }
        } catch (Throwable) {}
    }

    if ($userId > 0 && db_has_column($pdo, 'offers', 'created_by')) {
        $info['where'][] = $a.'.created_by = :dash_created_uid';
        $info['params'][':dash_created_uid'] = $userId;
    }
    if (!$info['where']) { $info['where'][] = '1=0'; }
    return $info;
}

function offer_setting_value(string $key, string $default = ''): string {
    static $settings = null;
    static $singleCache = [];

    $key = trim($key);
    if ($key === '') { return $default; }

    // Performance-Fix v261:
    // Früher hat jeder Aufruf eine eigene SELECT-Abfrage erzeugt. In der PDF-Erzeugung
    // wird diese Funktion dutzende Male aufgerufen (Schriften, Footer, Icons, Margins,
    // Textbausteine). Das erzeugt spürbare Wartezeit. Deshalb laden wir die aktiven
    // Einstellungen pro Request einmalig und lesen danach nur noch aus RAM.
    if ($settings === null) {
        $settings = [];
        try {
            $stmt = Database::pdo()->query('SELECT setting_key, setting_value FROM offer_settings WHERE is_active=1');
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $k = (string)($row['setting_key'] ?? '');
                    if ($k !== '') { $settings[$k] = (string)($row['setting_value'] ?? ''); }
                }
            }
        } catch (Throwable) {
            $settings = [];
        }
    }

    if (array_key_exists($key, $settings)) {
        $value = (string)$settings[$key];
        return $value !== '' ? $value : $default;
    }

    // Fallback für Installationen, bei denen offer_settings noch nicht vollständig ist.
    if (array_key_exists($key, $singleCache)) {
        $value = $singleCache[$key];
        return $value !== '' ? $value : $default;
    }
    try {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $v = $stmt->fetchColumn();
        $singleCache[$key] = ($v !== false && $v !== null) ? (string)$v : '';
        return $singleCache[$key] !== '' ? $singleCache[$key] : $default;
    } catch (Throwable) {
        $singleCache[$key] = '';
        return $default;
    }
}

function wenzel_system_cron_key(bool $create = false): string {
    static $createdKey = '';
    if ($createdKey !== '') { return $createdKey; }
    $key = trim((string)offer_setting_value('system_cron_key', ''));
    if ($key === '' && $create) {
        $key = bin2hex(random_bytes(32));
        wenzel_offer_setting_save(
            'system_cron_key',
            $key,
            'text',
            'System-Cron-Schlüssel',
            'Gemeinsamer Schlüssel für alle serverseitigen Cronjobs.'
        );
        $createdKey = $key;
    }
    return $key;
}

function wenzel_cron_provided_key(): string {
    $provided = trim((string)($_GET['key'] ?? ($_SERVER['HTTP_X_CRON_KEY'] ?? '')));
    if ($provided === '' && !empty($_SERVER['HTTP_AUTHORIZATION'])
        && preg_match('/^Bearer\s+(.+)$/i', (string)$_SERVER['HTTP_AUTHORIZATION'], $matches)) {
        $provided = trim((string)$matches[1]);
    }
    return $provided;
}

function wenzel_cron_status_record(string $name, array $payload): void {
    $name = preg_replace('/[^a-z0-9_\\-]/i', '_', trim($name));
    if ($name === '') { return; }
    $payload = ['recorded_at'=>date('Y-m-d H:i:s'), 'build'=>defined('WENZEL_BUILD_ID') ? WENZEL_BUILD_ID : null] + $payload;
    try {
        wenzel_offer_setting_save(
            'cron_status_'.$name,
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            'json',
            'Cronstatus '.$name,
            'Letzter bekannter Aufruf und Ergebnis des Cronjobs.'
        );
    } catch (Throwable) {}
}

function wenzel_cron_status_read(string $name): array {
    $raw = trim((string)offer_setting_value('cron_status_'.$name, ''));
    if ($raw === '') { return []; }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function wenzel_cron_status_line(array $cron): string {
    if (!$cron) { return 'Cron: noch kein Aufruf registriert.'; }
    $recordedAt = trim((string)($cron['recorded_at'] ?? ''));
    $status = trim((string)($cron['status'] ?? ''));
    $message = trim((string)($cron['message'] ?? ''));
    $reason = trim((string)($cron['reason'] ?? ''));
    $parts = ['Cron'];
    if ($recordedAt !== '') { $parts[] = 'letzter Aufruf '.$recordedAt; }
    if ($status !== '') { $parts[] = $status; }
    if (!empty($cron['skipped']) && $reason !== '') { $parts[] = 'übersprungen: '.$reason; }
    if ($message !== '') { $parts[] = $message; }
    if (!empty($cron['error'])) { $parts[] = 'Fehler: '.trim((string)$cron['error']); }
    return implode(' · ', $parts);
}

function wenzel_dashboard_greeting_schema_ready(PDO $pdo): bool {
    return db_table_exists($pdo, 'dashboard_greeting_quotes');
}

function wenzel_dashboard_greeting_trigger_schema_ready(): bool {
    return db_column_exists('dashboard_greeting_quotes', 'weekday_scope')
        && db_column_exists('dashboard_greeting_quotes', 'month_scope')
        && db_column_exists('dashboard_greeting_quotes', 'season_scope');
}

function wenzel_dashboard_greeting_timezone(): DateTimeZone {
    $timezone = defined('WENZEL_APP_TIMEZONE') ? (string)WENZEL_APP_TIMEZONE : 'Europe/Vienna';
    try {
        return new DateTimeZone($timezone);
    } catch (Throwable) {
        return new DateTimeZone('Europe/Vienna');
    }
}

function wenzel_dashboard_greeting_time_defaults(): array {
    return [
        'morning' => '05:00',
        'midday' => '10:00',
        'afternoon' => '14:00',
        'evening' => '18:00',
    ];
}

function wenzel_dashboard_greeting_time_settings(): array {
    $settings = [];
    foreach (wenzel_dashboard_greeting_time_defaults() as $scope => $default) {
        $value = trim((string)offer_setting_value('dashboard_greeting_time_'.$scope.'_start', $default));
        $settings[$scope] = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $default;
    }
    return $settings;
}

function wenzel_dashboard_greeting_time_minutes(string $value): int {
    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
        return -1;
    }
    [$hour, $minute] = array_map('intval', explode(':', $value, 2));
    return $hour * 60 + $minute;
}

function wenzel_dashboard_greeting_validate_time_settings(array $values): array {
    $validated = [];
    foreach (wenzel_dashboard_greeting_time_defaults() as $scope => $default) {
        $value = trim((string)($values[$scope] ?? ''));
        if (wenzel_dashboard_greeting_time_minutes($value) < 0) {
            throw new RuntimeException('Bitte für jede Tageszeit eine gültige Uhrzeit im Format HH:MM angeben.');
        }
        $validated[$scope] = $value;
    }
    $minutes = array_map('wenzel_dashboard_greeting_time_minutes', $validated);
    if (!($minutes['morning'] < $minutes['midday']
        && $minutes['midday'] < $minutes['afternoon']
        && $minutes['afternoon'] < $minutes['evening'])) {
        throw new RuntimeException('Die Startzeiten müssen in der Reihenfolge Morgen, Mittag, Nachmittag und Abend aufsteigend sein.');
    }
    return $validated;
}

function wenzel_dashboard_greeting_time_format_minutes(int $minutes): string {
    $minutes = ($minutes + 1440) % 1440;
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function wenzel_dashboard_greeting_time_scope(?DateTimeInterface $now = null): string {
    $now = $now ?: new DateTimeImmutable('now', wenzel_dashboard_greeting_timezone());
    $minuteOfDay = (int)$now->format('G') * 60 + (int)$now->format('i');
    $settings = array_map('wenzel_dashboard_greeting_time_minutes', wenzel_dashboard_greeting_time_settings());
    if ($minuteOfDay >= $settings['morning'] && $minuteOfDay < $settings['midday']) { return 'morning'; }
    if ($minuteOfDay >= $settings['midday'] && $minuteOfDay < $settings['afternoon']) { return 'midday'; }
    if ($minuteOfDay >= $settings['afternoon'] && $minuteOfDay < $settings['evening']) { return 'afternoon'; }
    return 'evening';
}

function wenzel_dashboard_greeting_label(string $scope): string {
    return match ($scope) {
        'morning' => 'Guten Morgen',
        'midday' => 'Guten Tag',
        'afternoon' => 'Schönen Nachmittag',
        'evening' => 'Guten Abend',
        default => 'Willkommen',
    };
}

function wenzel_dashboard_greeting_scope_label(string $scope): string {
    return match ($scope) {
        'morning' => 'Morgen',
        'midday' => 'Mittag',
        'afternoon' => 'Nachmittag',
        'evening' => 'Abend',
        default => 'Immer',
    };
}

function wenzel_dashboard_greeting_scopes(): array {
    $settings = wenzel_dashboard_greeting_time_settings();
    $minutes = array_map('wenzel_dashboard_greeting_time_minutes', $settings);
    return [
        'all' => 'Immer',
        'morning' => 'Morgen ('.$settings['morning'].'–'.wenzel_dashboard_greeting_time_format_minutes($minutes['midday'] - 1).')',
        'midday' => 'Mittag ('.$settings['midday'].'–'.wenzel_dashboard_greeting_time_format_minutes($minutes['afternoon'] - 1).')',
        'afternoon' => 'Nachmittag ('.$settings['afternoon'].'–'.wenzel_dashboard_greeting_time_format_minutes($minutes['evening'] - 1).')',
        'evening' => 'Abend ('.$settings['evening'].'–'.wenzel_dashboard_greeting_time_format_minutes($minutes['morning'] - 1).')',
    ];
}

function wenzel_dashboard_greeting_weekday_scopes(): array {
    return [
        'all' => 'Alle Wochentage',
        '1' => 'Montag',
        '2' => 'Dienstag',
        '3' => 'Mittwoch',
        '4' => 'Donnerstag',
        '5' => 'Freitag',
        '6' => 'Samstag',
        '7' => 'Sonntag',
    ];
}

function wenzel_dashboard_greeting_month_scopes(): array {
    return [
        'all' => 'Alle Monate',
        '1' => 'Jänner',
        '2' => 'Februar',
        '3' => 'März',
        '4' => 'April',
        '5' => 'Mai',
        '6' => 'Juni',
        '7' => 'Juli',
        '8' => 'August',
        '9' => 'September',
        '10' => 'Oktober',
        '11' => 'November',
        '12' => 'Dezember',
    ];
}

function wenzel_dashboard_greeting_season_scopes(): array {
    return [
        'all' => 'Alle Jahreszeiten',
        'spring' => 'Frühling',
        'summer' => 'Sommer',
        'autumn' => 'Herbst',
        'winter' => 'Winter',
    ];
}

function wenzel_dashboard_greeting_weekday_scope(?DateTimeInterface $now = null): string {
    $now = $now ?: new DateTimeImmutable('now', wenzel_dashboard_greeting_timezone());
    return $now->format('N');
}

function wenzel_dashboard_greeting_month_scope(?DateTimeInterface $now = null): string {
    $now = $now ?: new DateTimeImmutable('now', wenzel_dashboard_greeting_timezone());
    return $now->format('n');
}

function wenzel_dashboard_greeting_season_scope(?DateTimeInterface $now = null): string {
    $month = (int)wenzel_dashboard_greeting_month_scope($now);
    return match (true) {
        $month >= 3 && $month <= 5 => 'spring',
        $month >= 6 && $month <= 8 => 'summer',
        $month >= 9 && $month <= 11 => 'autumn',
        default => 'winter',
    };
}

function wenzel_dashboard_greeting_trigger_label(string $dimension, string $scope): string {
    $options = match ($dimension) {
        'time' => wenzel_dashboard_greeting_scopes(),
        'weekday' => wenzel_dashboard_greeting_weekday_scopes(),
        'month' => wenzel_dashboard_greeting_month_scopes(),
        'season' => wenzel_dashboard_greeting_season_scopes(),
        default => [],
    };
    return (string)($options[$scope] ?? $scope);
}

function wenzel_dashboard_greeting_ai_crypto_key(): string {
    return hash('sha256', wenzel_customer_request_access_crypto_key().'|wenzel-dashboard-greeting-ai-v1', true);
}

function wenzel_dashboard_greeting_ai_encrypt(string $plain): string {
    if ($plain === '') { return ''; }
    if (!function_exists('openssl_encrypt')) { throw new RuntimeException('OpenSSL ist für die sichere KI-Key-Verwaltung erforderlich.'); }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', wenzel_dashboard_greeting_ai_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-dashboard-greeting-ai');
    if ($cipher === false || strlen($tag) !== 16) { throw new RuntimeException('KI-Key konnte nicht verschlüsselt werden.'); }
    return 'v1.'.rtrim(strtr(base64_encode($iv.$tag.$cipher), '+/', '-_'), '=');
}

function wenzel_dashboard_greeting_ai_decrypt(string $payload): string {
    $payload = trim($payload);
    if ($payload === '') { return ''; }
    if (!str_starts_with($payload, 'v1.')) { return $payload; }
    if (!function_exists('openssl_decrypt')) { return ''; }
    $encoded = strtr(substr($payload, 3), '-_', '+/');
    $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) { return ''; }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', wenzel_dashboard_greeting_ai_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-dashboard-greeting-ai');
    return is_string($plain) ? $plain : '';
}

function wenzel_dashboard_greeting_pick(PDO $pdo, int $userId, string $scope, ?DateTimeInterface $now = null): ?array {
    if (!wenzel_dashboard_greeting_schema_ready($pdo)) { return null; }
    try {
        $today = $now ?: new DateTimeImmutable('now', wenzel_dashboard_greeting_timezone());
        $seed = (int)($today->format('Ymd') . substr((string)max(0, $userId), -2));
        if (!wenzel_dashboard_greeting_trigger_schema_ready()) {
            $stmt = $pdo->prepare("SELECT * FROM dashboard_greeting_quotes WHERE is_active=1 AND time_scope IN (:scope,'all') ORDER BY CASE WHEN time_scope=:scope_rank THEN 0 ELSE 1 END, RAND(:seed) LIMIT 1");
            $stmt->execute([':scope'=>$scope, ':scope_rank'=>$scope, ':seed'=>$seed]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ?: null;
        }
        $weekday = wenzel_dashboard_greeting_weekday_scope($today);
        $month = wenzel_dashboard_greeting_month_scope($today);
        $season = wenzel_dashboard_greeting_season_scope($today);
        $stmt = $pdo->prepare(
            "SELECT * FROM dashboard_greeting_quotes
             WHERE is_active=1
               AND time_scope IN (:time_scope,'all')
               AND weekday_scope IN (:weekday_scope,'all')
               AND month_scope IN (:month_scope,'all')
               AND season_scope IN (:season_scope,'all')
             ORDER BY (
                 (CASE WHEN time_scope=:time_rank THEN 1 ELSE 0 END) +
                 (CASE WHEN weekday_scope=:weekday_rank THEN 1 ELSE 0 END) +
                 (CASE WHEN month_scope=:month_rank THEN 1 ELSE 0 END) +
                 (CASE WHEN season_scope=:season_rank THEN 1 ELSE 0 END)
             ) DESC, RAND(:seed)
             LIMIT 1"
        );
        $stmt->execute([
            ':time_scope'=>$scope,
            ':weekday_scope'=>$weekday,
            ':month_scope'=>$month,
            ':season_scope'=>$season,
            ':time_rank'=>$scope,
            ':weekday_rank'=>$weekday,
            ':month_rank'=>$month,
            ':season_rank'=>$season,
            ':seed'=>$seed,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

function wenzel_dashboard_greeting_render(PDO $pdo, array $user): void {
    $now = new DateTimeImmutable('now', wenzel_dashboard_greeting_timezone());
    $scope = wenzel_dashboard_greeting_time_scope($now);
    $name = trim((string)($user['name'] ?? $user['username'] ?? ''));
    $firstName = trim((string)preg_split('/\s+/u', $name)[0]);
    $greeting = wenzel_dashboard_greeting_label($scope) . ($firstName !== '' ? ', ' . $firstName : '');
    $quote = wenzel_dashboard_greeting_pick($pdo, (int)($user['id'] ?? 0), $scope, $now);
    $quoteText = trim((string)($quote['quote_text'] ?? ''));
    if ($quoteText === '') {
        $quoteText = 'Heute ist ein guter Tag, um Dinge klarer, schneller und besser zu machen.';
    }
    echo '<section class="uk-card uk-card-default uk-card-body w-card w-dashboard-greeting uk-margin-bottom">';
    echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap" style="gap:16px">';
    echo '<div><div class="w-small w-muted">'.e($now->format('d.m.Y H:i')).' · '.e(wenzel_dashboard_greeting_scope_label($scope)).'</div><h2 class="uk-margin-small-top uk-margin-remove-bottom">'.e($greeting).'</h2><p class="uk-text-lead uk-margin-small-top uk-margin-remove-bottom">'.e($quoteText).'</p></div>';
    echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/settings/dashboard-greetings"><span uk-icon="settings"></span> Begrüßungen</a>';
    echo '</div></section>';
}

function wenzel_dashboard_european_holidays_render(PDO $pdo): void {
    $rows = EuropeanHolidayService::upcoming($pdo, 30, 14);
    if (!EuropeanHolidayService::tableReady($pdo)) {
        return;
    }
    echo '<section class="uk-card uk-card-default w-card w-table-card uk-margin-top uk-margin-bottom">';
    echo '<div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px"><div><h3 class="w-card-title uk-margin-remove">Kommende europäische Feiertage</h3><div class="w-small w-muted">National gültige Feiertage der nächsten 14 Tage, nach Datum gruppiert.</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/tools/european-holidays"><span uk-icon="calendar"></span> Alle Feiertage</a></div></div>';
    if (!$rows) {
        echo '<div class="w-empty">In den nächsten 14 Tagen sind keine europäischen Feiertage hinterlegt.</div></section>';
        return;
    }
    echo '<div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Datum</th><th>Feiertag</th><th>Länder</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $dateLabel = date('d.m.Y', strtotime((string)$row['holiday_date']));
        $codes = trim((string)($row['country_codes'] ?? $row['country_code'] ?? ''));
        echo '<tr><td><strong>'.e($dateLabel).'</strong></td><td>'.e((string)$row['holiday_name']).'</td><td><span class="uk-label w-badge-inactive">'.e($codes).'</span></td></tr>';
    }
    echo '</tbody></table></div></section>';
}

function wenzel_dashboard_greeting_save_quote(
    PDO $pdo,
    int $id,
    string $quoteText,
    string $timeScope,
    string $weekdayScope,
    string $monthScope,
    string $seasonScope,
    string $category,
    bool $isActive
): void {
    if (!wenzel_dashboard_greeting_schema_ready($pdo)) { throw new RuntimeException('Die Tabelle dashboard_greeting_quotes fehlt. Bitte Migration 194 ausführen.'); }
    if (!wenzel_dashboard_greeting_trigger_schema_ready()) { throw new RuntimeException('Die Begrüßungs-Trigger fehlen. Bitte Migration 200 ausführen.'); }
    $quoteText = trim($quoteText);
    if ($quoteText === '') { throw new RuntimeException('Bitte einen Spruch erfassen.'); }
    $allowed = array_keys(wenzel_dashboard_greeting_scopes());
    if (!in_array($timeScope, $allowed, true)) { $timeScope = 'all'; }
    $allowed = array_keys(wenzel_dashboard_greeting_weekday_scopes());
    if (!in_array($weekdayScope, $allowed, true)) { $weekdayScope = 'all'; }
    $allowed = array_keys(wenzel_dashboard_greeting_month_scopes());
    if (!in_array($monthScope, $allowed, true)) { $monthScope = 'all'; }
    $allowed = array_keys(wenzel_dashboard_greeting_season_scopes());
    if (!in_array($seasonScope, $allowed, true)) { $seasonScope = 'all'; }
    $category = trim($category) !== '' ? trim($category) : 'Alltag';
    if ($id > 0) {
        $stmt = $pdo->prepare('UPDATE dashboard_greeting_quotes SET quote_text=:quote_text, time_scope=:time_scope, weekday_scope=:weekday_scope, month_scope=:month_scope, season_scope=:season_scope, category=:category, is_active=:is_active, updated_at=NOW() WHERE id=:id');
        $stmt->execute([':quote_text'=>$quoteText, ':time_scope'=>$timeScope, ':weekday_scope'=>$weekdayScope, ':month_scope'=>$monthScope, ':season_scope'=>$seasonScope, ':category'=>$category, ':is_active'=>$isActive ? 1 : 0, ':id'=>$id]);
        return;
    }
    $stmt = $pdo->prepare('INSERT INTO dashboard_greeting_quotes (quote_text, time_scope, weekday_scope, month_scope, season_scope, category, is_active, sort_order, created_by, created_at, updated_at) VALUES (:quote_text,:time_scope,:weekday_scope,:month_scope,:season_scope,:category,:is_active,100,:created_by,NOW(),NOW())');
    $stmt->execute([':quote_text'=>$quoteText, ':time_scope'=>$timeScope, ':weekday_scope'=>$weekdayScope, ':month_scope'=>$monthScope, ':season_scope'=>$seasonScope, ':category'=>$category, ':is_active'=>$isActive ? 1 : 0, ':created_by'=>(int)(current_user_id() ?? 0)]);
}

function wenzel_dashboard_greeting_extract_json_array(string $content): array {
    $content = trim($content);
    $decoded = json_decode($content, true);
    if (is_array($decoded) && array_is_list($decoded)) { return $decoded; }
    if (is_array($decoded) && isset($decoded['quotes']) && is_array($decoded['quotes'])) { return $decoded['quotes']; }
    if (preg_match('/\[[\s\S]*\]/u', $content, $m)) {
        $decoded = json_decode($m[0], true);
        if (is_array($decoded)) { return $decoded; }
    }
    throw new RuntimeException('Die KI-Antwort konnte nicht als JSON-Liste gelesen werden.');
}

function wenzel_dashboard_greeting_ai_generate(PDO $pdo, int $count, string $tone): int {
    if (!wenzel_dashboard_greeting_schema_ready($pdo)) { throw new RuntimeException('Die Tabelle dashboard_greeting_quotes fehlt. Bitte Migration 194 ausführen.'); }
    if (!function_exists('curl_init')) { throw new RuntimeException('PHP-cURL ist für die KI-Befüllung erforderlich.'); }
    $endpoint = trim((string)offer_setting_value('dashboard_greeting_ai_endpoint', ''));
    $model = trim((string)offer_setting_value('dashboard_greeting_ai_model', ''));
    $apiKey = trim(wenzel_dashboard_greeting_ai_decrypt((string)offer_setting_value('dashboard_greeting_ai_api_key_encrypted', offer_setting_value('dashboard_greeting_ai_api_key', ''))));
    if ($endpoint === '' || $model === '' || $apiKey === '') {
        throw new RuntimeException('Bitte KI-Endpunkt, Modell und API-Key speichern.');
    }
    $count = max(3, min(40, $count));
    $tone = trim($tone) !== '' ? trim($tone) : 'charmant, professionell, kurz, logistiknah';
    $payload = [
        'model' => $model,
        'temperature' => 0.85,
        'messages' => [
            ['role'=>'system', 'content'=>'Du erzeugst kurze deutsche Begrüßungssprüche für WENZEL WeConnect, ein internes Logistiksystem. Schreibe professionell, charmant, motivierend, ohne Emojis, ohne Pathos. Gib ausschließlich JSON zurück.'],
            ['role'=>'user', 'content'=>'Erzeuge '.$count.' verschiedene Sprüche. Ton: '.$tone.'. Jeder Eintrag braucht quote_text, time_scope, weekday_scope, month_scope, season_scope und category. Erlaubt: time_scope all|morning|midday|afternoon|evening; weekday_scope all|1|2|3|4|5|6|7 (Montag=1); month_scope all|1 bis 12; season_scope all|spring|summer|autumn|winter. Nutze spezielle Trigger nur, wenn der Text wirklich dazu passt. JSON-Format: [{"quote_text":"...","time_scope":"all","weekday_scope":"all","month_scope":"all","season_scope":"all","category":"Alltag"}].'],
        ],
    ];
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.$apiKey],
        CURLOPT_TIMEOUT => 60,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($raw === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('KI-Anfrage fehlgeschlagen: HTTP '.$status.($err !== '' ? ' · '.$err : ''));
    }
    $response = json_decode((string)$raw, true);
    $content = (string)($response['choices'][0]['message']['content'] ?? '');
    if ($content === '') { throw new RuntimeException('Die KI hat keinen lesbaren Inhalt geliefert.'); }
    $items = wenzel_dashboard_greeting_extract_json_array($content);
    $allowed = array_keys(wenzel_dashboard_greeting_scopes());
    $inserted = 0;
    foreach ($items as $item) {
        if (!is_array($item)) { continue; }
        $text = trim((string)($item['quote_text'] ?? $item['text'] ?? ''));
        if ($text === '') { continue; }
        $scope = trim((string)($item['time_scope'] ?? 'all'));
        if (!in_array($scope, $allowed, true)) { $scope = 'all'; }
        $category = trim((string)($item['category'] ?? 'KI'));
        $weekdayScope = trim((string)($item['weekday_scope'] ?? 'all'));
        $monthScope = trim((string)($item['month_scope'] ?? 'all'));
        $seasonScope = trim((string)($item['season_scope'] ?? 'all'));
        wenzel_dashboard_greeting_save_quote($pdo, 0, $text, $scope, $weekdayScope, $monthScope, $seasonScope, $category !== '' ? $category : 'KI', true);
        $inserted++;
    }
    if ($inserted === 0) { throw new RuntimeException('Die KI-Antwort enthielt keine verwendbaren Sprüche.'); }
    return $inserted;
}

function design_setting_value(string $key, string $default = ''): string {
    static $settings = null;
    static $singleCache = [];
    $key = trim($key);
    if ($key === '') { return $default; }
    if ($settings === null) {
        $settings = [];
        try {
            if (db_table_exists(Database::pdo(), 'design_settings')) {
                $stmt = Database::pdo()->query('SELECT setting_key, setting_value FROM design_settings WHERE is_active=1');
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $k = (string)($row['setting_key'] ?? '');
                        if ($k !== '') { $settings[$k] = (string)($row['setting_value'] ?? ''); }
                    }
                }
            }
        } catch (Throwable) { $settings = []; }
    }
    if (array_key_exists($key, $settings)) {
        $value = (string)$settings[$key];
        return $value !== '' ? $value : $default;
    }
    if (array_key_exists($key, $singleCache)) {
        $value = $singleCache[$key];
        return $value !== '' ? $value : $default;
    }
    try {
        if (db_table_exists(Database::pdo(), 'design_settings')) {
            $stmt = Database::pdo()->prepare('SELECT setting_value FROM design_settings WHERE setting_key=:k AND is_active=1 LIMIT 1');
            $stmt->execute([':k'=>$key]);
            $v = $stmt->fetchColumn();
            $singleCache[$key] = ($v !== false && $v !== null) ? (string)$v : '';
            return $singleCache[$key] !== '' ? $singleCache[$key] : $default;
        }
    } catch (Throwable) {}
    $singleCache[$key] = '';
    return $default;
}

function admin_brand_title(): string { return trim((string)design_setting_value('admin_brand_title', 'Wenzel Admin')) ?: 'Wenzel Admin'; }
function admin_brand_subtitle(): string { return trim((string)design_setting_value('admin_brand_subtitle', 'Angebots- und Kalkulationstool')) ?: 'Angebots- und Kalkulationstool'; }
function login_brand_subtitle(): string { return trim((string)design_setting_value('login_brand_subtitle', 'Einheitlicher Backend-Zugang')) ?: 'Einheitlicher Backend-Zugang'; }

function format_eur(float $value): string {
    return number_format($value, 2, ',', '.') . ' EUR';
}

function format_price_number(float $value): string {
    return number_format($value, 2, ',', '.');
}








function branding_asset_path(string $key): ?string {
    try {
        $stmt = Database::pdo()->prepare('SELECT file_path FROM branding_assets WHERE asset_key=:k AND is_active=1 LIMIT 1');
        $stmt->execute([':k'=>$key]);
        $path = $stmt->fetchColumn();
        if (!$path) {
            return null;
        }
        $file = realpath(__DIR__ . '/../' . (string)$path);
        $root = realpath(__DIR__ . '/../storage/branding');
        if (!$file || !$root || !str_starts_with($file, $root) || !is_file($file)) {
            return null;
        }
        return $file;
    } catch (Throwable) {
        return null;
    }
}

function wenzel_contact_asset_path(?array $contact, string $field): ?string {
    if (!$contact || empty($contact[$field])) {
        return null;
    }
    $rel = (string)$contact[$field];
    $file = realpath(__DIR__ . '/../' . $rel);
    $root = realpath(__DIR__ . '/../storage/contacts');
    if (!$file || !$root || !str_starts_with($file, $root) || !is_file($file)) {
        return null;
    }
    return $file;
}

function wenzel_contact_asset_url(?array $contact, string $type): string {
    $id = (int)($contact['id'] ?? 0);
    if ($id <= 0 || !in_array($type, ['photo','signature'], true)) {
        return '';
    }
    return '/admin/offers/contact-asset?id=' . $id . '&type=' . $type;
}




function save_wenzel_contact_upload(array $file, string $kind, int $maxBytes = 5242880): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Upload fehlgeschlagen.');
    }
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('Die Datei ist zu groß. Maximal 5 MB erlaubt.');
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = $kind === 'signature' ? ['svg'] : ['jpg','jpeg','png','webp','svg'];
    if (!in_array($ext, $allowed, true)) {
        throw new RuntimeException($kind === 'signature' ? 'Für die Unterschrift ist nur SVG erlaubt.' : 'Für das Foto sind JPG, PNG, WEBP oder SVG erlaubt.');
    }
    $dir = __DIR__ . '/../storage/contacts/' . $kind;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $filename = $kind . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        throw new RuntimeException('Datei konnte nicht gespeichert werden.');
    }
    return 'storage/contacts/' . $kind . '/' . $filename;
}


function save_customer_logo_upload(array $file, int $maxBytes = 5242880): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Kundenlogo-Upload fehlgeschlagen.');
    }
    if ((int)($file['size'] ?? 0) > $maxBytes) {
        throw new RuntimeException('Das Kundenlogo ist zu groß. Maximal 5 MB erlaubt.');
    }
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowed = ['jpg','jpeg','png','webp','svg'];
    if (!in_array($ext, $allowed, true)) {
        throw new RuntimeException('Für das Kundenlogo sind JPG, PNG, WEBP oder SVG erlaubt.');
    }
    $dir = __DIR__ . '/../storage/customers/logos';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $filename = 'customer-logo-' . date('YmdHis') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        throw new RuntimeException('Kundenlogo konnte nicht gespeichert werden.');
    }
    return 'storage/customers/logos/' . $filename;
}

function customer_logo_path(?array $customer): ?string {
    if (!$customer || empty($customer['customer_logo_path'])) {
        return null;
    }
    $rel = ltrim((string)$customer['customer_logo_path'], '/');
    if ($rel === '' || str_contains($rel, '..')) {
        return null;
    }

    // Serverstände waren bereits unterschiedlich aufgebaut: storage/ kann neben public/
    // liegen oder direkt unter public/. Für die PDF-Erzeugung muss daher der echte
    // lokale Dateipfad robust aufgelöst werden; eine Admin-URL reicht mPDF nicht.
    $candidates = [
        __DIR__ . '/../' . $rel,
        __DIR__ . '/' . $rel,
    ];
    $roots = array_filter([
        realpath(__DIR__ . '/../storage/customers/logos'),
        realpath(__DIR__ . '/storage/customers/logos'),
    ]);

    foreach ($candidates as $candidate) {
        $file = realpath($candidate);
        if (!$file || !is_file($file)) {
            continue;
        }
        foreach ($roots as $root) {
            if (str_starts_with($file, $root)) {
                return $file;
            }
        }
    }
    return null;
}

function customer_logo_url(int $customerId): string {
    return '/admin/customers/logo?id=' . $customerId;
}

/** Liefert alle aktiven Ansprechpartner einer Angebotsrolle. */


/**
 * Liefert den Verfasser eines Angebots als Wenzel-Ansprechpartner.
 * Ein verknüpfter Ansprechpartner ist führend; ohne Verknüpfung werden die
 * Benutzerstammdaten verwendet. Maßgeblich ist immer offers.created_by.
 */

/**
 * Hinterlegt den verknüpften Wenzel-Kontakt des Angebotsverfassers dauerhaft
 * als Innendienst, sofern für das Angebot noch kein Innendienst gespeichert ist.
 */

function wenzel_offer_contact_card_html(string $label, ?array $contact, int $offerId): string {
    if ($contact) {
        $showOnPdf = ((int)($contact['assignment_show_on_pdf'] ?? 1) === 1);
        $roleLine = trim((string)(($contact['role_title'] ?? '') ?: ($contact['department_name'] ?? '')));
        $phoneLine = (string)((($contact['phone'] ?? '') ?: ($contact['mobile'] ?? '')) ?: '—');
        $html = '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card">';
        $html .= '<div class="w-kpi-label">'.e($label).'</div>';
        $html .= '<div class="w-card-title">'.e((string)($contact['name'] ?? '—')).'</div>';
        $html .= '<div class="w-small w-muted">'.e($roleLine ?: '—').'</div>';
        $html .= '<div class="w-small">'.e((string)(($contact['email'] ?? '') ?: '—')).' · '.e($phoneLine).'</div>';
        if (!$showOnPdf) {
            $html .= '<div class="w-small w-muted uk-margin-small-top"><span uk-icon="warning"></span> Ausgewählt, aber nicht im PDF angedruckt.</div>';
        }
        $html .= '</div>';
        return $html;
    }
    return '<div class="uk-card uk-card-default uk-card-body w-card w-offer-info-card"><div class="w-kpi-label">'.e($label).'</div><div class="w-card-title">Nicht ausgewählt</div><div class="w-small w-muted"><a href="/admin/offers/edit?id='.(int)$offerId.'">Jetzt festlegen</a></div></div>';
}

function offer_normalize_plz_range_label(?string $label, ?string $from = '', ?string $to = ''): array {
    $label = trim((string)$label);
    $from = trim((string)$from);
    $to = trim((string)$to);

    // In der Ausgabe der Matrix keine wiederholten Präfixe wie „PLZ 80-85“ anzeigen.
    // Gewünscht ist: „74-75, 80-85“ statt „PLZ 80-85, PLZ 74-75“.
    $label = preg_replace('/\bPLZs?\b\s*[:：-]?\s*/iu', '', $label) ?? $label;
    $label = trim($label, " 	


,;:-");

    if ($label === '') {
        if ($from !== '' && $to !== '' && $from !== $to) { $label = $from.'–'.$to; }
        elseif ($from !== '') { $label = $from; }
        elseif ($to !== '') { $label = $to; }
    }

    // Bindestrich für die Ausgabe vereinheitlichen.
    $label = preg_replace('/\s*[–—-]\s*/u', '-', $label) ?? $label;

    // Numerischen Sortierschlüssel aus Label oder PLZ-von ableiten.
    $sortSource = $from !== '' ? $from : $label;
    preg_match('/\d+/', $sortSource, $m);
    $sort = isset($m[0]) ? (int)$m[0] : 999999999;

    return ['label' => $label, 'sort' => $sort];
}


function offer_plz_label_pdf_lines(string $label, int $maxChars = 15): array {
    $label = str_replace(["\r\n", "\r"], "\n", $label);
    $label = preg_replace('~<br\s*/?>~i', "\n", $label) ?? $label;
    $label = trim($label);
    if ($label === '') { return ['']; }

    $lines = [];
    $sourceLines = preg_split('/\n+/u', $label) ?: [$label];
    foreach ($sourceLines as $sourceLine) {
        $sourceLine = trim(preg_replace('/[ \t]+/u', ' ', (string)$sourceLine) ?? (string)$sourceLine);
        $sourceLine = trim($sourceLine, " \t,;:");
        if ($sourceLine === '') { continue; }
        $parts = array_values(array_filter(array_map(static function($part): string {
            return trim((string)$part, " \t,;:");
        }, explode(',', $sourceLine)), static fn($v) => $v !== ''));
        if (!$parts) { $parts = [$sourceLine]; }
        $line = '';
        foreach ($parts as $part) {
            $candidate = $line === '' ? $part : $line . ', ' . $part;
            if ($line !== '' && mb_strlen($candidate) > $maxChars) {
                $lines[] = $line;
                $line = $part;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') { $lines[] = $line; }
    }
    return $lines ?: [$label];
}

function offer_plz_label_pdf_text(string $label, int $maxChars = 15): string {
    return implode("\n", offer_plz_label_pdf_lines($label, $maxChars));
}

function offer_plz_label_pdf_html(string $label, int $maxChars = 15): string {
    $lines = offer_plz_label_pdf_lines($label, $maxChars);
    return implode('<br>', array_map(static fn($line) => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines));
}

function offer_zone_plz_labels(array $zoneIds): array {
    $zoneIds = array_values(array_unique(array_filter(array_map('intval', $zoneIds))));
    if (!$zoneIds) { return []; }
    try {
        $pdo = Database::pdo();
        $map = [];
        $missingZoneIds = [];

        if (db_table_columns($pdo, 'freight_tariff_zone_plz_ranges')) {
            $in = implode(',', $zoneIds);
            $stmt = $pdo->query('SELECT zone_id, country_code, plz_from, plz_to, label, sort_order FROM freight_tariff_zone_plz_ranges WHERE zone_id IN ('.$in.') ORDER BY zone_id, plz_from, plz_to, sort_order');
            foreach (($stmt ? $stmt->fetchAll() : []) as $r) {
                $zoneId = (int)($r['zone_id'] ?? 0);
                if ($zoneId <= 0) { continue; }
                $normalized = offer_normalize_plz_range_label($r['label'] ?? '', $r['plz_from'] ?? '', $r['plz_to'] ?? '');
                if ($normalized['label'] !== '') {
                    $key = mb_strtolower((string)$normalized['label']);
                    $map[$zoneId][$key] = $normalized + ['sort' => (int)($r['sort_order'] ?? 0)];
                }
            }
            foreach ($zoneIds as $zoneId) {
                if (!isset($map[$zoneId])) { $missingZoneIds[] = $zoneId; }
            }
        } else {
            $missingZoneIds = $zoneIds;
        }

        if ($missingZoneIds) {
            $zoneIdList = implode(',', array_unique($missingZoneIds));
            if (db_table_exists($pdo, 'freight_tariff_zones') && db_table_exists($pdo, 'freight_tariff_sets') && db_table_exists($pdo, 'freight_zone_model_zones') && db_table_exists($pdo, 'freight_zone_model_plz_ranges')) {
                $zoneRows = $pdo->query('SELECT z.id, z.zone_number, z.zone_name, s.zone_model_id FROM freight_tariff_zones z LEFT JOIN freight_tariff_sets s ON s.id=z.tariff_set_id WHERE z.id IN ('.$zoneIdList.') ORDER BY z.id')->fetchAll() ?: [];
                $modelZoneIds = [];
                foreach ($zoneRows as $zoneRow) {
                    $zoneId = (int)($zoneRow['id'] ?? 0);
                    $zoneModelId = (int)($zoneRow['zone_model_id'] ?? 0);
                    if ($zoneId <= 0 || $zoneModelId <= 0) { continue; }
                    $zoneNumber = (int)($zoneRow['zone_number'] ?? 0);
                    $zoneName = trim((string)($zoneRow['zone_name'] ?? ''));
                    $zoneNameVariants = array_values(array_unique(array_filter([
                        $zoneName,
                        $zoneName !== '' ? 'Zone '.$zoneName : '',
                        $zoneName !== '' ? preg_replace('/^zone\s+/iu', '', $zoneName) : '',
                    ], static fn($v) => $v !== '')));

                    $params = [':model_id' => $zoneModelId];
                    $where = ['zone_model_id=:model_id'];
                    if ($zoneNumber > 0) {
                        $where[] = 'zone_number=:zone_number';
                        $params[':zone_number'] = $zoneNumber;
                    }
                    if ($zoneNameVariants) {
                        $placeholders = [];
                        foreach ($zoneNameVariants as $idx => $variant) {
                            $key = ':zone_name_'.$idx;
                            $placeholders[] = $key;
                            $params[$key] = $variant;
                        }
                        $where[] = 'zone_name IN ('.implode(',', $placeholders).')';
                    }
                    $query = 'SELECT id FROM freight_zone_model_zones WHERE '.implode(' AND ', $where).' ORDER BY id DESC LIMIT 1';
                    $stmt = $pdo->prepare($query);
                    $stmt->execute($params);
                    $modelZoneId = (int)($stmt->fetchColumn() ?: 0);
                    if ($modelZoneId > 0) { $modelZoneIds[$zoneId] = $modelZoneId; }
                }
                if ($modelZoneIds) {
                    $modelZoneIdList = implode(',', array_unique(array_values($modelZoneIds)));
                    $rangesStmt = $pdo->query('SELECT zone_id, plz_from, plz_to, label, sort_order FROM freight_zone_model_plz_ranges WHERE zone_id IN ('.$modelZoneIdList.') ORDER BY zone_id, plz_from, plz_to, sort_order');
                    foreach (($rangesStmt ? $rangesStmt->fetchAll() : []) as $r) {
                        $modelZoneId = (int)($r['zone_id'] ?? 0);
                        if ($modelZoneId <= 0) { continue; }
                        $sourceZoneId = array_search($modelZoneId, $modelZoneIds, true);
                        if ($sourceZoneId === false) { continue; }
                        $normalized = offer_normalize_plz_range_label($r['label'] ?? '', $r['plz_from'] ?? '', $r['plz_to'] ?? '');
                        if ($normalized['label'] !== '') {
                            $key = mb_strtolower((string)$normalized['label']);
                            $map[(int)$sourceZoneId][$key] = $normalized + ['sort' => (int)($r['sort_order'] ?? 0)];
                        }
                    }
                }
            }
        }

        $out = [];
        foreach ($zoneIds as $zoneId) {
            $items = $map[$zoneId] ?? [];
            if (!$items) { continue; }
            uasort($items, static function(array $a, array $b): int {
                return ($a['sort'] <=> $b['sort']) ?: strnatcasecmp((string)$a['label'], (string)$b['label']);
            });
            $out[$zoneId] = implode(', ', array_column($items, 'label'));
        }
        return $out;
    } catch (Throwable) {
        return [];
    }
}


function wenzel_offer_block_data_set(PDO $pdo, int $blockInstanceId, string $key, mixed $value): void {
    if ($blockInstanceId <= 0 || $key === '') { return; }
    try {
        $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$blockInstanceId]);
        $raw = (string)($stmt->fetchColumn() ?: '');
        $data = [];
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) { $data = $decoded; }
        }
        $data[$key] = $value;
        $upd = $pdo->prepare('UPDATE offer_block_instances SET data_json=:data, updated_at=NOW() WHERE id=:id');
        $upd->execute([':data'=>json_encode($data, JSON_UNESCAPED_UNICODE), ':id'=>$blockInstanceId]);
    } catch (Throwable) {}
}


function wenzel_offer_block_data_get_all(PDO $pdo, int $blockInstanceId): array {
    if ($blockInstanceId <= 0) { return []; }
    try {
        $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$blockInstanceId]);
        $raw = (string)($stmt->fetchColumn() ?: '');
        if ($raw === '') { return []; }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    } catch (Throwable) { return []; }
}

function wenzel_ensure_freight_pallet_height_column(PDO $pdo): void {
    try {
        if (db_table_exists($pdo, 'freight_tariff_sets') && !db_column_exists('freight_tariff_sets', 'pallet_height_cm')) {
            $pdo->exec('ALTER TABLE freight_tariff_sets ADD COLUMN pallet_height_cm DECIMAL(8,2) NULL AFTER pallet_width_cm');
        }
    } catch (Throwable $e) {
        // Darf keine Seite blockieren; Migration 110 liefert denselben Strukturstand.
    }
}

function wenzel_ensure_freight_pallet_short_label_column(PDO $pdo): void {
    try {
        if (db_table_exists($pdo, 'freight_pallet_types') && !db_has_column($pdo, 'freight_pallet_types', 'short_label')) {
            $pdo->exec('ALTER TABLE freight_pallet_types ADD COLUMN short_label VARCHAR(40) NULL AFTER name');
        }
    } catch (Throwable $e) {
        // Darf keine Seite blockieren; ohne Kurzbezeichnung wird der Lademittel-Code verwendet.
    }
}

function offer_freight_rows_from_tariff_set(int $tariffSetId, ?int $blockInstanceId = null): array {
    if ($tariffSetId <= 0) { return []; }
    try {
        $pdo = Database::pdo();
        if (!\App\Services\FreightMatrixCatalogService::tariffReady()) { return []; }
        $stmt = $pdo->prepare('SELECT
                NULL AS id,
                NULL AS offer_id,
                :block_instance_id AS block_instance_id,
                p.tariff_set_id,
                p.zone_id,
                p.price_row_id,
                r.pallet_count,
                s.name AS tariff_name,
                s.country_code,
                s.country_scope,
                s.pallet_type_code,
                s.pallet_type_name,
                s.pallet_height_cm,
                s.max_weight_from_kg,
                s.max_weight_to_kg,
                s.max_weight_kg,
                z.zone_name,
                z.zone_number,
                z.description AS zone_description,
                z.sort_order AS zone_sort_order,
                r.row_label,
                r.sort_order AS row_sort_order,
                p.net_price,
                1.000 AS quantity,
                p.net_price AS net_total,
                p.currency,
                p.created_at,
                p.updated_at,
                (z.sort_order * 1000 + r.sort_order) AS sort_order
            FROM freight_tariff_prices p
            JOIN freight_tariff_sets s ON s.id=p.tariff_set_id
            JOIN freight_tariff_zones z ON z.id=p.zone_id
            JOIN freight_tariff_price_rows r ON r.id=p.price_row_id
            WHERE p.tariff_set_id=:set_id
            ORDER BY z.sort_order, z.zone_number, r.sort_order, r.pallet_count');
        $stmt->execute([':set_id'=>$tariffSetId, ':block_instance_id'=>$blockInstanceId]);
        return $stmt->fetchAll();
    } catch (Throwable) { return []; }
}









function wenzel_rebuild_offer_matrix_line_sort(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId = 0): void {
    if ($offerId <= 0 || $tariffSetId <= 0) { return; }
    $whereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : '';
    $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
    if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
    $sql = 'SELECT l.id FROM offer_freight_tariff_lines l
            LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id
            LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id
            WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$whereBlock.'
            ORDER BY COALESCE(r.sort_order,1000), r.row_label, COALESCE(z.sort_order,z.zone_number,1000), l.id';
    $stmt = $pdo->prepare($sql); $stmt->execute($params);
    $upd = $pdo->prepare('UPDATE offer_freight_tariff_lines SET sort_order=:sort_order, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
    $sort = 10;
    foreach ($stmt->fetchAll() as $line) { $upd->execute([':sort_order'=>$sort, ':id'=>(int)$line['id'], ':offer_id'=>$offerId]); $sort += 10; }
}


function wenzel_offer_freight_line_count(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId = 0): int {
    if ($offerId <= 0 || $tariffSetId <= 0) { return 0; }
    $whereBlock = $blockInstanceId > 0 ? ' AND block_instance_id=:block_instance_id' : ' AND block_instance_id IS NULL';
    $params = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
    if ($blockInstanceId > 0) { $params[':block_instance_id'] = $blockInstanceId; }
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND tariff_set_id=:tariff_set_id'.$whereBlock);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}


function wenzel_freight_offer_matrix_tables_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            tenant_id INT NULL,
            offer_id INT NOT NULL,
            block_instance_id INT NULL,
            source_tariff_set_id INT NULL,
            zone_model_id INT NULL,
            name VARCHAR(255) NOT NULL,
            origin_label VARCHAR(255) NULL,
            destination_label VARCHAR(255) NULL,
            freight_type VARCHAR(80) NULL,
            load_unit_code VARCHAR(80) NULL,
            load_unit_name VARCHAR(255) NULL,
            weight_from_kg DECIMAL(12,2) NULL,
            weight_to_kg DECIMAL(12,2) NULL,
            height_cm DECIMAL(12,2) NULL,
            stackable VARCHAR(20) NULL,
            price_basis VARCHAR(80) NULL,
            currency VARCHAR(10) NOT NULL DEFAULT "EUR",
            valid_from DATE NULL,
            valid_to DATE NULL,
            status VARCHAR(40) NOT NULL DEFAULT "offer_specific",
            is_customized TINYINT(1) NOT NULL DEFAULT 0,
            created_by INT NULL,
            updated_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            KEY idx_offer_freight_matrices_offer (offer_id, block_instance_id),
            KEY idx_offer_freight_matrices_source (source_tariff_set_id),
            KEY idx_offer_freight_matrices_zone_model (zone_model_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrix_rows (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_matrix_id INT NOT NULL,
            source_price_row_id INT NULL,
            row_label VARCHAR(255) NOT NULL,
            pallet_count INT NULL,
            quantity_from DECIMAL(12,2) NULL,
            quantity_to DECIMAL(12,2) NULL,
            sort_order INT NOT NULL DEFAULT 100,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            KEY idx_offer_freight_matrix_rows_matrix (offer_matrix_id),
            KEY idx_offer_freight_matrix_rows_source (source_price_row_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_matrix_cells (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_matrix_id INT NOT NULL,
            offer_matrix_row_id INT NOT NULL,
            source_zone_id INT NULL,
            source_offer_line_id INT NULL,
            zone_no INT NOT NULL,
            zone_label VARCHAR(120) NULL,
            price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            currency VARCHAR(10) NOT NULL DEFAULT "EUR",
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            KEY idx_offer_freight_matrix_cells_matrix (offer_matrix_id),
            KEY idx_offer_freight_matrix_cells_row (offer_matrix_row_id),
            KEY idx_offer_freight_matrix_cells_zone (zone_no, source_zone_id),
            KEY idx_offer_freight_matrix_cells_line (source_offer_line_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_freight_price_adjustments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offer_matrix_id INT NULL,
            offer_id INT NOT NULL,
            block_instance_id INT NULL,
            tariff_set_id INT NULL,
            adjustment_type VARCHAR(40) NOT NULL DEFAULT "zone_percent",
            percent_value DECIMAL(10,4) NULL,
            amount_value DECIMAL(12,2) NULL,
            zone_ids TEXT NULL,
            zone_numbers TEXT NULL,
            note TEXT NULL,
            created_by INT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_offer_freight_adjustments_offer (offer_id, block_instance_id),
            KEY idx_offer_freight_adjustments_matrix (offer_matrix_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        try {
            if (!db_column_exists('offer_freight_price_adjustments', 'amount_value')) {
                $pdo->exec('ALTER TABLE offer_freight_price_adjustments ADD COLUMN amount_value DECIMAL(12,2) NULL AFTER percent_value');
            }
        } catch (Throwable $ignore) {}
    } catch (Throwable $e) {
        error_log('offer freight matrix table ensure failed: '.$e->getMessage());
    }
}

function wenzel_freight_decimal_or_null($value): ?float {
    $raw = trim((string)$value);
    if ($raw === '') { return null; }
    return (float)str_replace(',', '.', $raw);
}

function wenzel_freight_generated_zone_model_name(string $originLabel, string $destinationLabel, int $zoneCount = 0): string {
    $origin = trim($originLabel) !== '' ? trim($originLabel) : 'Absenderbereich';
    $dest = trim($destinationLabel) !== '' ? trim($destinationLabel) : 'Empfängerbereich';
    $suffix = $zoneCount > 0 ? ' · '.$zoneCount.' Zonen' : '';
    return $origin.' → '.$dest.$suffix;
}

function wenzel_freight_generated_matrix_name(array $set, array $basis = [], int $zoneCount = 0): string {
    $country = strtoupper(trim((string)($basis['country_code'] ?? $set['country_code'] ?? '')));
    $origin = trim((string)($basis['origin_label'] ?? $set['origin_label'] ?? ''));
    $dest = trim((string)($basis['destination_label'] ?? $set['country_scope'] ?? $set['zone_model_sender_location'] ?? $country));
    if ($origin === '') { $origin = $country !== '' ? $country : 'Absender'; }
    if ($dest === '') { $dest = $country !== '' ? $country : 'Empfänger'; }
    $unit = trim((string)($basis['load_unit_name'] ?? $basis['pallet_type_name'] ?? $set['pallet_type_name'] ?? $set['loading_equipment_name'] ?? $set['tariff_basis'] ?? ''));
    $wf = trim((string)($basis['weight_from'] ?? $set['max_weight_from_kg'] ?? ''));
    $wt = trim((string)($basis['weight_to'] ?? $set['max_weight_to_kg'] ?? $set['max_weight_kg'] ?? ''));
    $height = trim((string)($basis['height_cm'] ?? $set['pallet_height_cm'] ?? ''));
    $stack = strtolower(trim((string)($basis['stackable'] ?? $set['stackable'] ?? $set['is_stackable'] ?? '')));
    if (in_array($stack, ['1','true','yes','ja'], true)) { $stack = 'stapelbar'; }
    elseif (in_array($stack, ['0','false','no','nein'], true)) { $stack = 'nicht stapelbar'; }
    else { $stack = ''; }
    $parts = [wenzel_freight_generated_zone_model_name($origin, $dest, $zoneCount)];
    if ($unit !== '') { $parts[] = $unit; }
    if ($wf !== '' || $wt !== '') { $parts[] = trim(($wf !== '' ? $wf : '0').'–'.($wt !== '' ? $wt : 'offen').' kg'); }
    if ($height !== '') { $parts[] = 'Höhe '.$height.' cm'; }
    if ($stack !== '') { $parts[] = $stack; }
    return implode(' · ', array_filter($parts, static fn($v) => trim((string)$v) !== ''));
}

function wenzel_freight_offer_matrix_snapshot_sync(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId = 0): int {
    if ($offerId <= 0 || $tariffSetId <= 0) { return 0; }
    wenzel_freight_offer_matrix_tables_ensure($pdo);
    if (!db_table_exists($pdo, 'offer_freight_matrices')) { return 0; }
    try {
        $setStmt = $pdo->prepare('SELECT s.*, zm.name AS zone_model_name, zm.sender_location_label AS zone_model_sender_location FROM freight_tariff_sets s LEFT JOIN freight_zone_models zm ON zm.id=s.zone_model_id WHERE s.id=:id LIMIT 1');
        $setStmt->execute([':id'=>$tariffSetId]);
        $set = $setStmt->fetch() ?: [];
        if (!$set) { return 0; }
        $basis = $blockInstanceId > 0 ? wenzel_offer_block_data_get_all($pdo, $blockInstanceId) : [];
        $zoneCountStmt = $pdo->prepare('SELECT COUNT(*) FROM freight_tariff_zones WHERE tariff_set_id=:id');
        $zoneCountStmt->execute([':id'=>$tariffSetId]);
        $zoneCount = (int)$zoneCountStmt->fetchColumn();
        $name = trim((string)($basis['freight_matrix_basis_name'] ?? ''));
        if ($name === '') { $name = wenzel_freight_generated_matrix_name($set, [
            'country_code'=>$basis['freight_matrix_basis_country_code'] ?? null,
            'pallet_type_name'=>$basis['freight_matrix_basis_pallet_type_name'] ?? null,
            'weight_from'=>$basis['freight_matrix_basis_weight_from'] ?? null,
            'weight_to'=>$basis['freight_matrix_basis_weight_to'] ?? null,
            'height_cm'=>$basis['freight_matrix_basis_pallet_height_cm'] ?? null,
            'stackable'=>$basis['freight_matrix_basis_stackable'] ?? null,
        ], $zoneCount); }
        $whereBlock = $blockInstanceId > 0 ? 'block_instance_id=:block_instance_id' : 'block_instance_id IS NULL';
        $find = $pdo->prepare('SELECT id FROM offer_freight_matrices WHERE offer_id=:offer_id AND source_tariff_set_id=:set_id AND '.$whereBlock.' ORDER BY id DESC LIMIT 1');
        $findParams = [':offer_id'=>$offerId, ':set_id'=>$tariffSetId];
        if ($blockInstanceId > 0) { $findParams[':block_instance_id'] = $blockInstanceId; }
        $find->execute($findParams);
        $matrixId = (int)($find->fetchColumn() ?: 0);
        $data = [
            ':offer_id'=>$offerId,
            ':block_instance_id'=>$blockInstanceId ?: null,
            ':source_tariff_set_id'=>$tariffSetId,
            ':zone_model_id'=>(int)($basis['freight_matrix_basis_zone_model_id'] ?? $set['zone_model_id'] ?? 0) ?: null,
            ':name'=>$name,
            ':origin_label'=>trim((string)($set['country_code'] ?? '')),
            ':destination_label'=>trim((string)($basis['freight_matrix_basis_country_scope'] ?? $set['country_scope'] ?? $set['country_code'] ?? '')),
            ':load_unit_code'=>trim((string)($basis['freight_matrix_basis_pallet_type_code'] ?? $set['pallet_type_code'] ?? $set['loading_equipment_code'] ?? '')),
            ':load_unit_name'=>trim((string)($basis['freight_matrix_basis_pallet_type_name'] ?? $set['pallet_type_name'] ?? $set['loading_equipment_name'] ?? '')),
            ':weight_from_kg'=>wenzel_freight_decimal_or_null($basis['freight_matrix_basis_weight_from'] ?? $set['max_weight_from_kg'] ?? null),
            ':weight_to_kg'=>wenzel_freight_decimal_or_null($basis['freight_matrix_basis_weight_to'] ?? $set['max_weight_to_kg'] ?? $set['max_weight_kg'] ?? null),
            ':height_cm'=>wenzel_freight_decimal_or_null($basis['freight_matrix_basis_pallet_height_cm'] ?? $set['pallet_height_cm'] ?? null),
            ':stackable'=>trim((string)($basis['freight_matrix_basis_stackable'] ?? $set['stackable'] ?? $set['is_stackable'] ?? '')),
            ':price_basis'=>trim((string)($set['tariff_basis'] ?? '')),
            ':currency'=>'EUR',
            ':valid_from'=>trim((string)($basis['freight_matrix_basis_valid_from'] ?? $set['valid_from'] ?? '')) ?: null,
            ':valid_to'=>trim((string)($basis['freight_matrix_basis_valid_to'] ?? $set['valid_to'] ?? '')) ?: null,
            ':updated_by'=>current_user_id(),
        ];
        if ($matrixId > 0) {
            $data[':id'] = $matrixId;
            $pdo->prepare('UPDATE offer_freight_matrices SET zone_model_id=:zone_model_id,name=:name,origin_label=:origin_label,destination_label=:destination_label,load_unit_code=:load_unit_code,load_unit_name=:load_unit_name,weight_from_kg=:weight_from_kg,weight_to_kg=:weight_to_kg,height_cm=:height_cm,stackable=:stackable,price_basis=:price_basis,currency=:currency,valid_from=:valid_from,valid_to=:valid_to,is_customized=1,updated_by=:updated_by,updated_at=NOW() WHERE id=:id AND offer_id=:offer_id')->execute($data);
        } else {
            $data[':created_by'] = current_user_id();
            $pdo->prepare('INSERT INTO offer_freight_matrices (offer_id,block_instance_id,source_tariff_set_id,zone_model_id,name,origin_label,destination_label,load_unit_code,load_unit_name,weight_from_kg,weight_to_kg,height_cm,stackable,price_basis,currency,valid_from,valid_to,is_customized,created_by,updated_by,created_at,updated_at) VALUES (:offer_id,:block_instance_id,:source_tariff_set_id,:zone_model_id,:name,:origin_label,:destination_label,:load_unit_code,:load_unit_name,:weight_from_kg,:weight_to_kg,:height_cm,:stackable,:price_basis,:currency,:valid_from,:valid_to,1,:created_by,:updated_by,NOW(),NOW())')->execute($data);
            $matrixId = (int)$pdo->lastInsertId();
        }
        if ($matrixId <= 0) { return 0; }
        $pdo->prepare('DELETE FROM offer_freight_matrix_cells WHERE offer_matrix_id=:id')->execute([':id'=>$matrixId]);
        $pdo->prepare('DELETE FROM offer_freight_matrix_rows WHERE offer_matrix_id=:id')->execute([':id'=>$matrixId]);
        $lineWhereBlock = $blockInstanceId > 0 ? ' AND l.block_instance_id=:block_instance_id' : ' AND l.block_instance_id IS NULL';
        $lineParams = [':offer_id'=>$offerId, ':tariff_set_id'=>$tariffSetId];
        if ($blockInstanceId > 0) { $lineParams[':block_instance_id'] = $blockInstanceId; }
        $lineStmt = $pdo->prepare('SELECT l.*, z.zone_number, z.zone_name, r.row_label AS master_row_label, r.sort_order AS row_sort_order FROM offer_freight_tariff_lines l LEFT JOIN freight_tariff_zones z ON z.id=l.zone_id LEFT JOIN freight_tariff_price_rows r ON r.id=l.price_row_id WHERE l.offer_id=:offer_id AND l.tariff_set_id=:tariff_set_id'.$lineWhereBlock.' ORDER BY COALESCE(r.sort_order,l.sort_order), l.price_row_id, COALESCE(z.sort_order,z.zone_number), l.id');
        $lineStmt->execute($lineParams);
        $rowMap = [];
        $insertRow = $pdo->prepare('INSERT INTO offer_freight_matrix_rows (offer_matrix_id,source_price_row_id,row_label,pallet_count,sort_order,created_at,updated_at) VALUES (:matrix_id,:source_price_row_id,:row_label,:pallet_count,:sort_order,NOW(),NOW())');
        $insertCell = $pdo->prepare('INSERT INTO offer_freight_matrix_cells (offer_matrix_id,offer_matrix_row_id,source_zone_id,source_offer_line_id,zone_no,zone_label,price,currency,created_at,updated_at) VALUES (:matrix_id,:row_id,:source_zone_id,:source_offer_line_id,:zone_no,:zone_label,:price,:currency,NOW(),NOW())');
        foreach ($lineStmt->fetchAll() as $line) {
            $sourceRowId = (int)($line['price_row_id'] ?? 0);
            if ($sourceRowId <= 0) { continue; }
            if (!isset($rowMap[$sourceRowId])) {
                $rowLabel = trim((string)($line['from_text'] ?: $line['master_row_label'] ?: $line['route_label'] ?: ('Zeile '.$sourceRowId)));
                $insertRow->execute([
                    ':matrix_id'=>$matrixId,
                    ':source_price_row_id'=>$sourceRowId,
                    ':row_label'=>$rowLabel,
                    ':pallet_count'=>(int)($line['pallet_count'] ?? 0) ?: null,
                    ':sort_order'=>(int)($line['row_sort_order'] ?? $line['sort_order'] ?? 100),
                ]);
                $rowMap[$sourceRowId] = (int)$pdo->lastInsertId();
            }
            $insertCell->execute([
                ':matrix_id'=>$matrixId,
                ':row_id'=>$rowMap[$sourceRowId],
                ':source_zone_id'=>(int)($line['zone_id'] ?? 0) ?: null,
                ':source_offer_line_id'=>(int)$line['id'],
                ':zone_no'=>(int)($line['zone_number'] ?? 0),
                ':zone_label'=>trim((string)($line['zone_name'] ?? '')),
                ':price'=>(float)($line['net_price'] ?? 0),
                ':currency'=>'EUR',
            ]);
        }
        return $matrixId;
    } catch (Throwable $e) {
        error_log('offer freight matrix snapshot sync failed: '.$e->getMessage());
        return 0;
    }
}

function wenzel_offer_freight_matrix_materialize(PDO $pdo, int $offerId, int $tariffSetId, int $blockInstanceId = 0, bool $replaceExisting = false): int {
    if ($offerId <= 0 || $tariffSetId <= 0) { return 0; }
    if (!$replaceExisting && wenzel_offer_freight_line_count($pdo, $offerId, $tariffSetId, $blockInstanceId) > 0) { return 0; }

    $stmt = $pdo->prepare('SELECT * FROM freight_tariff_sets WHERE id=:id AND is_active=1 LIMIT 1');
    $stmt->execute([':id'=>$tariffSetId]);
    $matrixSet = $stmt->fetch();
    if (!$matrixSet) { return 0; }

    if ($replaceExisting) {
        if ($blockInstanceId > 0) {
            $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND block_instance_id=:block_instance_id')->execute([':offer_id'=>$offerId, ':block_instance_id'=>$blockInstanceId]);
        } else {
            $pdo->prepare('DELETE FROM offer_freight_tariff_lines WHERE offer_id=:offer_id AND block_instance_id IS NULL')->execute([':offer_id'=>$offerId]);
        }
    }

    $stmt = $pdo->prepare('SELECT r.id AS row_id, r.pallet_count, r.weight_from_kg, r.weight_to_kg, r.row_label, r.info_text, r.sort_order AS row_sort, z.id AS zone_id, z.zone_name, z.zone_number, z.description AS zone_description, z.sort_order AS zone_sort, p.net_price, p.currency
        FROM freight_tariff_prices p
        JOIN freight_tariff_price_rows r ON r.id=p.price_row_id
        JOIN freight_tariff_zones z ON z.id=p.zone_id
        WHERE p.tariff_set_id=:set_id
        ORDER BY r.sort_order, r.row_label, z.sort_order, z.zone_number');
    $stmt->execute([':set_id'=>$tariffSetId]);
    $cells = $stmt->fetchAll();
    if (!$cells) { return 0; }

    $insert = $pdo->prepare('INSERT INTO offer_freight_tariff_lines
        (offer_id, block_instance_id, tariff_set_id, zone_id, price_row_id, pallet_count, route_label, from_text, to_text, net_price, quantity, net_total, note, sort_order, created_by, updated_by, created_at, updated_at)
        VALUES
        (:offer_id, :block_instance_id, :tariff_set_id, :zone_id, :price_row_id, :pallet_count, :route_label, :from_text, :to_text, :net_price, 1.000, :net_price_total, :note, :sort_order, :created_by, :updated_by, NOW(), NOW())');

    $sort = 10;
    $inserted = 0;
    $weightText = trim((string)($matrixSet['max_weight_from_kg'] ?? '0')).'–'.trim((string)($matrixSet['max_weight_to_kg'] ?? $matrixSet['max_weight_kg'] ?? '')).' kg';
    $palletText = trim((string)($matrixSet['pallet_type_name'] ?? $matrixSet['tariff_basis'] ?? 'Palette'));
    foreach ($cells as $cell) {
        $label = 'Frachtkosten '.$matrixSet['country_code'].' · '.$cell['zone_name'];
        $fromText = trim((string)$cell['row_label']);
        $toText = trim((string)$cell['zone_name']);
        $insert->execute([
            ':offer_id'=>$offerId,
            ':block_instance_id'=>$blockInstanceId ?: null,
            ':tariff_set_id'=>$tariffSetId,
            ':zone_id'=>(int)$cell['zone_id'],
            ':price_row_id'=>(int)$cell['row_id'],
            ':pallet_count'=>(int)$cell['pallet_count'],
            ':route_label'=>$label,
            ':from_text'=>$fromText,
            ':to_text'=>$toText,
            ':net_price'=>(float)$cell['net_price'],
            ':net_price_total'=>(float)$cell['net_price'],
            ':note'=>trim((string)($cell['info_text'] ?? '')) ?: ($replaceExisting ? 'Aus kompletter Frachtkosten-Matrix ins Angebot übernommen.' : 'Automatisch im Angebot gespeicherte Frachtkostentabelle.'),
            ':sort_order'=>$sort,
            ':created_by'=>current_user_id(),
            ':updated_by'=>current_user_id(),
        ]);
        $sort += 10;
        $inserted++;
    }
    if ($blockInstanceId > 0) {
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_tariff_set_id', $tariffSetId);

        // Länge und Breite gehören zum Angebotsbaustein. Bereits dort erfasste
        // Werte dürfen beim Materialisieren nicht aus Matrix-/Lademittelstammdaten
        // überschrieben werden.
        $storedBlockData = wenzel_offer_block_data_get_all($pdo, $blockInstanceId);
        $blockPalletLength = trim((string)(($storedBlockData['freight_matrix_basis_pallet_length_cm'] ?? '') ?: ($storedBlockData['freight_matrix_assistant_length_cm'] ?? '')));
        $blockPalletWidth = trim((string)(($storedBlockData['freight_matrix_basis_pallet_width_cm'] ?? '') ?: ($storedBlockData['freight_matrix_assistant_width_cm'] ?? '')));

        // v1027: Die Grunddaten der Angebotsmatrix werden beim Übernehmen als eigener
        // Snapshot im Angebotsbaustein gespeichert. Der PDF-Renderer verwendet danach
        // ausschließlich diese Angebotsdaten und keine später veränderten Stammdaten.
        $zoneModelId = (int)($matrixSet['zone_model_id'] ?? 0);
        $zoneModelName = '';
        if ($zoneModelId > 0 && db_table_exists($pdo, 'freight_zone_models')) {
            $zmStmt = $pdo->prepare('SELECT name FROM freight_zone_models WHERE id=:id LIMIT 1');
            $zmStmt->execute([':id'=>$zoneModelId]);
            $zoneModelName = trim((string)($zmStmt->fetchColumn() ?: ''));
        }
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_zone_model_id', $zoneModelId > 0 ? (string)$zoneModelId : '');
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_zone_model_name', $zoneModelName);
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_code', trim((string)(($matrixSet['pallet_type_code'] ?? '') ?: ($matrixSet['loading_equipment_code'] ?? ''))));
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_type_name', trim((string)(($matrixSet['pallet_type_name'] ?? '') ?: ($matrixSet['loading_equipment_name'] ?? ''))));
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_length_cm', $blockPalletLength);
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_width_cm', $blockPalletWidth);
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_pallet_height_cm', trim((string)($matrixSet['pallet_height_cm'] ?? '')));
        $snapshotStackable = trim((string)($matrixSet['stackable'] ?? $matrixSet['is_stackable'] ?? ''));
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_stackable', $snapshotStackable);
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_weight_from', trim((string)($matrixSet['max_weight_from_kg'] ?? '')));
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_weight_to', trim((string)(($matrixSet['max_weight_to_kg'] ?? '') ?: ($matrixSet['max_weight_kg'] ?? ''))));
        wenzel_offer_block_data_set($pdo, $blockInstanceId, 'freight_matrix_basis_description', trim((string)($matrixSet['description'] ?? '')));
    }
    wenzel_rebuild_offer_matrix_line_sort($pdo, $offerId, $tariffSetId, $blockInstanceId);
    return $inserted;
}


function wenzel_freight_pallet_height_label(mixed $value): string {
    $raw = trim((string)$value);
    if ($raw === '') { return ''; }
    $normalized = str_replace(',', '.', $raw);
    if (!is_numeric($normalized)) { return $raw; }
    $num = (float)$normalized;
    if ($num <= 0) { return ''; }
    $display = number_format($num, (abs($num - round($num)) < 0.005 ? 0 : 2), ',', '.');
    return $display . ' cm';
}

function wenzel_freight_pallet_dimensions_label(mixed $lengthValue, mixed $widthValue): string {
    $format = static function(mixed $value): string {
        $raw = trim((string)$value);
        if ($raw === '') { return ''; }
        $normalized = str_replace(',', '.', $raw);
        if (!is_numeric($normalized) || (float)$normalized <= 0) { return ''; }
        $num = (float)$normalized;
        return number_format($num, abs($num - round($num)) < 0.005 ? 0 : 2, ',', '.');
    };
    $length = $format($lengthValue);
    $width = $format($widthValue);
    if ($length === '' && $width === '') { return ''; }
    if ($length !== '' && $width !== '') { return $length.' × '.$width.' cm'; }
    return ($length !== '' ? 'Länge '.$length : 'Breite '.$width).' cm';
}

function wenzel_freight_stackable_label(mixed $value): string {
    $raw = strtolower(trim((string)$value));
    if ($raw === '') { return ''; }
    if (in_array($raw, ['1','yes','ja','true','y'], true)) { return 'ja'; }
    if (in_array($raw, ['0','no','nein','false','n'], true)) { return 'nein'; }
    return trim((string)$value);
}

function wenzel_freight_basis_weight_label(array $blockData): string {
    $from = trim((string)($blockData['freight_matrix_basis_weight_from'] ?? ''));
    $to = trim((string)($blockData['freight_matrix_basis_weight_to'] ?? ''));
    if ($from === '' && $to === '') { return ''; }
    $fmt = static function(string $value): string {
        $normalized = str_replace(',', '.', trim($value));
        if ($normalized === '' || !is_numeric($normalized)) { return trim($value); }
        $num = (float)$normalized;
        return number_format($num, abs($num - round($num)) < 0.005 ? 0 : 2, ',', '.');
    };
    return ($from !== '' ? $fmt($from) : '0').'–'.($to !== '' ? $fmt($to) : '').' kg';
}

function wenzel_freight_basis_meta_from_block_data(array $blockData, array $group = [], bool $includePalletFallback = true): array {
    $meta = [];
    $pallet = trim((string)($blockData['freight_matrix_basis_pallet_type_name'] ?? ''));
    if ($includePalletFallback && $pallet === '') { $pallet = trim((string)($group['pallet'] ?? '')); }
    $weight = wenzel_freight_basis_weight_label($blockData);
    $dimensions = wenzel_freight_pallet_dimensions_label(
        $blockData['freight_matrix_basis_pallet_length_cm'] ?? '',
        $blockData['freight_matrix_basis_pallet_width_cm'] ?? ''
    );
    $height = wenzel_freight_pallet_height_label($blockData['freight_matrix_basis_pallet_height_cm'] ?? '');
    $stackable = wenzel_freight_stackable_label($blockData['freight_matrix_basis_stackable'] ?? '');
    if ($pallet !== '') { $meta[] = 'Lademittel: '.$pallet; }
    // Gewicht, Abmessungen und Höhe nur aus angebotsspezifischen Matrix-Grunddaten.
    if ($weight !== '') { $meta[] = 'Gewicht: '.$weight; }
    if ($dimensions !== '') { $meta[] = 'Abmessungen: '.$dimensions; }
    if ($height !== '') { $meta[] = 'Palettenhöhe: '.$height; }
    if ($stackable !== '') { $meta[] = 'Stapelbar: '.ucfirst($stackable); }
    return $meta;
}














function wenzel_price_parse(string $raw): ?float {
    $raw = trim($raw);
    if ($raw === '') { return null; }
    $clean = preg_replace('/[^0-9,\.\-]/u', '', $raw);
    if ($clean === '' || $clean === '-' || $clean === null) { return null; }
    if (str_contains($clean, ',') && str_contains($clean, '.')) {
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
    } elseif (str_contains($clean, ',')) {
        $clean = str_replace(',', '.', $clean);
    }
    if (!is_numeric($clean)) { return null; }
    return (float)$clean;
}

function wenzel_price_format_like(string $oldRaw, float $value, int $decimals = 2): string {
    $prefix = preg_match('/^\s*€/u', $oldRaw) ? '€ ' : '';
    $suffix = preg_match('/%\s*$/u', $oldRaw) ? ' %' : (preg_match('/€\s*$/u', $oldRaw) ? ' €' : '');
    $formatted = number_format($value, $decimals, ',', '');
    return $prefix . $formatted . $suffix;
}

function wenzel_adjust_price_value(float $value, float $percent, int $decimals = 2): float {
    return round($value * (1 + ($percent / 100)), max(0, min(4, $decimals)));
}

function wenzel_adjust_price_json_value(mixed $value, float $percent, int $decimals, int &$changed): mixed {
    if (is_array($value)) {
        foreach ($value as $k => $v) {
            $key = mb_strtolower((string)$k, 'UTF-8');
            $isPriceKey = preg_match('/(amount|preis|price|kosten|fee|tarif|wert|netto|brutto|gesamt|summe|zuschlag)/u', $key) === 1;
            if ($isPriceKey && is_string($v)) {
                $parsed = wenzel_price_parse($v);
                if ($parsed !== null) {
                    $value[$k] = wenzel_price_format_like($v, wenzel_adjust_price_value($parsed, $percent, $decimals), $decimals);
                    $changed++;
                    continue;
                }
            }
            if ($isPriceKey && is_numeric($v)) {
                $value[$k] = wenzel_adjust_price_value((float)$v, $percent, $decimals);
                $changed++;
                continue;
            }
            // In Tabellen/Staffeln sind Preise oft ohne sprechenden Key gespeichert. Dort nur Werte mit Euro-Hinweis oder Dezimalbeträge erhöhen.
            if (is_string($v) && (str_contains($v, '€') || preg_match('/^\s*\d+[\.,]\d{1,4}\s*$/u', $v))) {
                $parsed = wenzel_price_parse($v);
                if ($parsed !== null) {
                    $value[$k] = wenzel_price_format_like($v, wenzel_adjust_price_value($parsed, $percent, $decimals), $decimals);
                    $changed++;
                    continue;
                }
            }
            $value[$k] = wenzel_adjust_price_json_value($v, $percent, $decimals, $changed);
        }
    }
    return $value;
}

function wenzel_apply_json_price_adjustment(?string $json, float $percent, int $decimals, int &$changed): ?string {
    $changed = 0;
    if (!$json) { return $json; }
    $data = json_decode($json, true);
    if (!is_array($data)) { return $json; }
    $new = wenzel_adjust_price_json_value($data, $percent, $decimals, $changed);
    return $changed > 0 ? json_encode($new, JSON_UNESCAPED_UNICODE) : $json;
}

function wenzel_editorjs_to_plain_text(string $value): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    $decoded = json_decode($value, true);
    if (!is_array($decoded) || !isset($decoded['blocks']) || !is_array($decoded['blocks'])) {
        return $value;
    }
    $lines = [];
    foreach ($decoded['blocks'] as $block) {
        $type = (string)($block['type'] ?? 'paragraph');
        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
        if ($type === 'list' && isset($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $item) {
                $text = is_array($item) ? (string)($item['content'] ?? '') : (string)$item;
                $text = function_exists('editorjs_multiline_plain_text')
                    ? editorjs_multiline_plain_text($text)
                    : trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $text)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                if ($text !== '') { $lines[] = '• ' . $text; }
            }
            continue;
        }
        $text = (string)($data['text'] ?? '');
        $text = function_exists('editorjs_multiline_plain_text')
            ? editorjs_multiline_plain_text($text)
            : trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $text)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        if ($text !== '') { $lines[] = $text; }
    }
    return implode("\n\n", $lines);
}


function wenzel_offer_mail_template_map(array $offer, array $user): array {
    $userName = (string)($user['name'] ?? $user['username'] ?? '');
    $userEmail = (string)($user['email'] ?? '');
    $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
    $contactName = trim((string)(($offer['first_name'] ?? $offer['contact_first_name'] ?? '') . ' ' . ($offer['last_name'] ?? $offer['contact_last_name'] ?? '')));
    $offerId = (int)($offer['id'] ?? 0);
    $signatureWebsite = wenzel_signature_website_values();
    $globalCompanyContact = \App\Services\OfferContactDataService::companyData();
    $globalCompanyCentral = is_array($globalCompanyContact['central'] ?? null) ? $globalCompanyContact['central'] : [];
    $companySignatureValues = wenzel_offer_company_signature_values($offer, [
        'company'=>offer_setting_value('signature_company_name', offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')),
        'website'=>$signatureWebsite['website'],
        'url'=>$signatureWebsite['url'],
        'logo_url'=>offer_setting_value('signature_logo_url', ''),
        'office'=>'',
        'extra'=>'',
        'company_phone'=>(string)($globalCompanyCentral['phone'] ?? ''),
        'company_uid'=>(string)($globalCompanyCentral['uid'] ?? ''),
        'company_register'=>(string)($globalCompanyCentral['company_register'] ?? ''),
        'company_court'=>(string)($globalCompanyCentral['court'] ?? ''),
        'company_legal_notes'=>(string)($globalCompanyCentral['legal_notes'] ?? ''),
        'company_certifications'=>(string)($globalCompanyCentral['certifications'] ?? ''),
    ]);
    $userId = (int)($user['id'] ?? 0);
    if ($offerId > 0 && $userId > 0) {
        try {
            $signatureValues = wenzel_signature_effective_values(Database::pdo(), $userId);
            $userSignature = wenzel_signature_render_plain(wenzel_offer_company_signature_values($offer, $signatureValues));
        } catch (Throwable $e) {
            error_log('Offer company signature values failed for offer '.$offerId.': '.$e->getMessage());
        }
    }
    $portalUrl = ($offerId > 0 && function_exists('wenzel_offer_portal_url')) ? wenzel_offer_portal_url($offerId) : '';
    $processorContact = $offerId > 0 ? \App\Services\OfferSignatureService::contactForRole($offerId, 'processor', \current_user_id()) : null;
    $salesContact = $offerId > 0 ? \App\Services\OfferSignatureService::contactForRole($offerId, 'sales', \current_user_id()) : null;
    $processorSignature = $offerId > 0 ? \App\Views\OfferSignatureRenderer::plainForRole($offerId, 'processor', false, \current_user_id()) : '';
    $salesSignature = $offerId > 0 ? \App\Views\OfferSignatureRenderer::plainForRole($offerId, 'sales', false, \current_user_id()) : '';
    $map = [
        '{{offer_number}}' => (string)($offer['offer_number'] ?? ''),
        '{{offer.number}}' => (string)($offer['offer_number'] ?? ''),
        '{{customer_name}}' => (string)($offer['customer_name'] ?? ''),
        '{{customer.name}}' => (string)($offer['customer_name'] ?? ''),
        '{{offer_title}}' => (string)($offer['title'] ?? ''),
        '{{offer.title}}' => (string)($offer['title'] ?? ''),
        '{{offer_portal_url}}' => $portalUrl,
        '{{offer.portal_url}}' => $portalUrl,
        '{{offer_admin_url}}' => wenzel_offer_admin_url($offerId),
        '{{offer.admin_url}}' => wenzel_offer_admin_url($offerId),
        '{{offer_url}}' => $portalUrl !== '' ? $portalUrl : wenzel_offer_admin_url($offerId),
        '{{offer.url}}' => $portalUrl !== '' ? $portalUrl : wenzel_offer_admin_url($offerId),
        '{{user_name}}' => $userName,
        '{{user.name}}' => $userName,
        '{{user_email}}' => $userEmail,
        '{{user.email}}' => $userEmail,
        '{{user_signature}}' => $userSignature,
        '{{user.signature}}' => $userSignature,
        '{{customer_contact}}' => $contactName,
        '{{customer.contact_name}}' => $contactName,
        '{{customer_briefanrede}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
        '{{customer_letter_salutation}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
        '{{customer.briefanrede}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
        '{{customer.letter_salutation}}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
        '{{customer_salutation_formal}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
        '{{customer.salutation_formal}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
        '{customer_salutation_formal}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
        '{{customer_salutation_formal_comma}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
        '{{customer.salutation_formal_comma}}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
        '{customer_salutation_formal_comma}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
        '{{customer_salutation_short}}' => \App\Services\OfferTextVariableService::salutationShort($offer),
        '{{customer.salutation_short}}' => \App\Services\OfferTextVariableService::salutationShort($offer),
        '{{customer_lastname}}' => \App\Services\OfferTextVariableService::contactLastName($offer),
        '{{customer.lastname}}' => \App\Services\OfferTextVariableService::contactLastName($offer),
        '{offer.number}' => (string)($offer['offer_number'] ?? ''),
        '{offer.title}' => (string)($offer['title'] ?? ''),
        '{offer.valid_until}' => (string)($offer['valid_until'] ?? ''),
        '{offer.url}' => $portalUrl !== '' ? $portalUrl : wenzel_offer_admin_url($offerId),
        '{offer.admin_url}' => wenzel_offer_admin_url($offerId),
        '{offer.portal_url}' => $portalUrl,
        '{customer.name}' => (string)($offer['customer_name'] ?? ''),
        '{customer.email}' => (string)(($offer['contact_email'] ?? '') ?: ($offer['customer_email'] ?? '')),
        '{customer.contact_name}' => $contactName,
        '{customer.briefanrede}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
        '{customer.letter_salutation}' => \App\Services\OfferTextVariableService::letterSalutation($offer),
        '{customer.salutation_formal}' => \App\Services\OfferTextVariableService::salutationFormal($offer, false),
        '{customer.salutation_formal_comma}' => \App\Services\OfferTextVariableService::salutationFormal($offer, true),
        '{customer.salutation_short}' => \App\Services\OfferTextVariableService::salutationShort($offer),
        '{customer.lastname}' => \App\Services\OfferTextVariableService::contactLastName($offer),
        '{user.name}' => $userName,
        '{user.email}' => $userEmail,
        '{user.signature}' => $userSignature,
        '{company}' => (string)($companySignatureValues['company'] ?? ''),
        '{company.name}' => (string)($companySignatureValues['company'] ?? ''),
        '{company.website}' => (string)($companySignatureValues['website'] ?? ''),
        '{company.url}' => (string)($companySignatureValues['url'] ?? ''),
        '{company.address}' => (string)($companySignatureValues['office'] ?? ''),
        '{company.logo_url}' => (string)($companySignatureValues['logo_url'] ?? ''),
        '{company.extra}' => (string)($companySignatureValues['extra'] ?? ''),
        '{company.phone}' => (string)($companySignatureValues['company_phone'] ?? ''),
        '{company.uid}' => (string)($companySignatureValues['company_uid'] ?? ''),
        '{company.register}' => (string)($companySignatureValues['company_register'] ?? ''),
        '{company.court}' => (string)($companySignatureValues['company_court'] ?? ''),
        '{company.legal_notes}' => (string)($companySignatureValues['company_legal_notes'] ?? ''),
        '{company.certifications}' => (string)($companySignatureValues['company_certifications'] ?? ''),
        '{wenzel.signatur.innendienst}' => $processorSignature,
        '{wenzel.innendienst.signatur}' => $processorSignature,
        '{{wenzel_signatur_innendienst}}' => $processorSignature,
        '{{wenzel_innendienst_signatur}}' => $processorSignature,
        '{{wenzel.signatur.innendienst}}' => $processorSignature,
        '{{wenzel.innendienst.signatur}}' => $processorSignature,
        '{wenzel.signature.processor}' => $processorSignature,
        '{{wenzel_signature_processor}}' => $processorSignature,
        '{wenzel.signatur.aussendienst}' => $salesSignature,
        '{wenzel.aussendienst.signatur}' => $salesSignature,
        '{{wenzel_signatur_aussendienst}}' => $salesSignature,
        '{{wenzel_aussendienst_signatur}}' => $salesSignature,
        '{{wenzel.signatur.aussendienst}}' => $salesSignature,
        '{{wenzel.aussendienst.signatur}}' => $salesSignature,
        '{wenzel.signature.sales}' => $salesSignature,
        '{{wenzel_signature_sales}}' => $salesSignature,
        '{wenzel_innendienst_name}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'name'),
        '{wenzel_innendienst_funktion}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'role_title'),
        '{wenzel_innendienst_email}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'email'),
        '{wenzel_innendienst_telefon}' => \App\Services\OfferSignatureService::contactValue($processorContact, 'phone'),
        '{wenzel_aussendienst_name}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'name'),
        '{wenzel_aussendienst_funktion}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'role_title'),
        '{wenzel_aussendienst_email}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'email'),
        '{wenzel_aussendienst_telefon}' => \App\Services\OfferSignatureService::contactValue($salesContact, 'phone'),
    ];
    return \App\Services\OfferTextVariableService::withBraceAliases($map);
}


function wenzel_mail_template_value_for_editor_block(string $value, bool $isSignature = false): string {
    $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
    if ($value === '') { return ''; }
    $lines = explode("\n", $value);
    $safeLines = [];
    foreach ($lines as $line) {
        $safeLines[] = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    $joined = implode('<br>', $safeLines);
    // Signaturen werden fachlich als Block verstanden. So wird aus
    // "Mit freundlichen Grüßen {user.signature}" keine zusammengeklebte Zeile.
    return $isSignature ? '<br>' . $joined : $joined;
}

function wenzel_editorjs_apply_template_map(string $template, array $map): string {
    $template = trim($template);
    if ($template === '') { return ''; }
    if (!function_exists('editorjs_is_json') || !editorjs_is_json($template)) {
        return strtr($template, $map);
    }

    $signatureKeys = ['{user.signature}', '{{user_signature}}', '{wenzel.signatur.innendienst}', '{wenzel.innendienst.signatur}', '{{wenzel.signatur.innendienst}}', '{{wenzel.innendienst.signatur}}', '{{wenzel_signatur_innendienst}}', '{{wenzel_innendienst_signatur}}', '{wenzel.signature.processor}', '{{wenzel_signature_processor}}', '{wenzel.signatur.aussendienst}', '{wenzel.aussendienst.signatur}', '{{wenzel.signatur.aussendienst}}', '{{wenzel.aussendienst.signatur}}', '{{wenzel_signatur_aussendienst}}', '{{wenzel_aussendienst_signatur}}', '{wenzel.signature.sales}', '{{wenzel_signature_sales}}'];
    $signatureKeys = array_keys(\App\Services\OfferTextVariableService::withBraceAliases(array_fill_keys($signatureKeys, true)));
    $blockMap = [];
    foreach ($map as $key => $value) {
        $blockMap[(string)$key] = wenzel_mail_template_value_for_editor_block((string)$value, in_array((string)$key, $signatureKeys, true));
    }

    $data = json_decode($template, true);
    if (!is_array($data) || !isset($data['blocks']) || !is_array($data['blocks'])) {
        return strtr($template, $map);
    }

    $replaceText = static function (&$text) use ($blockMap): void {
        if (is_string($text) && $text !== '') {
            $text = strtr($text, $blockMap);
        }
    };

    $walkItems = static function (&$items) use (&$walkItems, $replaceText): void {
        if (!is_array($items)) { return; }
        foreach ($items as &$item) {
            if (is_array($item)) {
                if (isset($item['content'])) { $replaceText($item['content']); }
                if (isset($item['text'])) { $replaceText($item['text']); }
                if (isset($item['data']['text'])) { $replaceText($item['data']['text']); }
                if (isset($item['items'])) { $walkItems($item['items']); }
            } elseif (is_string($item)) {
                $replaceText($item);
            }
        }
        unset($item);
    };

    $newBlocks = [];
    foreach ($data['blocks'] as &$block) {
        if (!is_array($block)) { continue; }

        $textRef = $block['data']['text'] ?? null;
        $signatureKey = null;
        if (is_string($textRef)) {
            foreach ($signatureKeys as $candidateKey) {
                if (array_key_exists($candidateKey, $map) && strpos($textRef, $candidateKey) !== false) {
                    $signatureKey = $candidateKey;
                    break;
                }
            }
        }

        // Mehrzeilige User-Signaturen nicht als <br>-Kette in einen Editor.js-Absatz drücken.
        // Editor.js normalisiert solche Absätze später teilweise und klebt dann Zeilen wie
        // Telefon/E-Mail/Web zusammen. Deshalb wird der Signatur-Platzhalter in eigene
        // Absatzblöcke aufgelöst. So entspricht {user.signature} dem gespeicherten Text.
        if ($signatureKey !== null && is_string($textRef)) {
            $parts = explode($signatureKey, $textRef, 2);
            $prefix = strtr((string)($parts[0] ?? ''), array_diff_key($blockMap, array_flip($signatureKeys)));
            $suffix = strtr((string)($parts[1] ?? ''), array_diff_key($blockMap, array_flip($signatureKeys)));
            $makeParagraph = static function (string $text): array {
                return [
                    'id' => substr('sig'.bin2hex(random_bytes(8)), 0, 12),
                    'type' => 'paragraph',
                    'data' => ['text' => $text],
                ];
            };
            $prefixClean = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "
", $prefix)));
            if ($prefixClean !== '') { $newBlocks[] = $makeParagraph($prefix); }
            $signatureText = method_exists(\App\Services\OfferSignatureService::class, 'preserveLines')
                ? \App\Services\OfferSignatureService::preserveLines((string)($map[$signatureKey] ?? ''))
                : trim((string)($map[$signatureKey] ?? ''));
            foreach (explode("
", str_replace(["
", "
"], "
", $signatureText)) as $line) {
                $line = trim($line);
                if ($line === '') { continue; }
                $newBlocks[] = $makeParagraph(htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }
            $suffixClean = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "
", $suffix)));
            if ($suffixClean !== '') { $newBlocks[] = $makeParagraph($suffix); }
            continue;
        }

        if (isset($block['data']['text'])) { $replaceText($block['data']['text']); }
        if (isset($block['data']['caption'])) { $replaceText($block['data']['caption']); }
        if (isset($block['data']['items'])) { $walkItems($block['data']['items']); }
        $newBlocks[] = $block;
    }
    unset($block);
    $data['blocks'] = $newBlocks;

    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function wenzel_editorjs_to_html_mail(string $value): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
        $html = function_exists('editorjs_html') ? editorjs_html($value) : '';
        if (trim($html) !== '') { return $html; }
        return nl2br(e(editorjs_plain_text($value)));
    }
    if ($value !== strip_tags($value)) { return $value; }
    return nl2br(e($value));
}

function wenzel_mail_font_size_pt(): float {
    $raw = str_replace(',', '.', trim((string)offer_setting_value('offer_mail_font_size_pt', '10.5')));
    $value = is_numeric($raw) ? (float)$raw : 10.5;
    return max(8.0, min(14.0, $value));
}

function wenzel_mail_font_size_css(): string {
    $value = number_format(wenzel_mail_font_size_pt(), 1, '.', '');
    return rtrim(rtrim($value, '0'), '.').'pt';
}

function wenzel_mail_base_style(string $lineHeight = '1.58'): string {
    return 'font-family:Montserrat,Arial,sans-serif;font-size:'.wenzel_mail_font_size_css().';line-height:'.$lineHeight.';color:#111429';
}

function wenzel_mail_signature_style(): string {
    $signatureSize = max(8.0, wenzel_mail_font_size_pt() - 1.0);
    $value = rtrim(rtrim(number_format($signatureSize, 1, '.', ''), '0'), '.').'pt';
    return 'margin-top:26px;padding-top:16px;border-top:1px solid #dfe5ec;font-family:Montserrat,Arial,sans-serif;color:#111429;font-size:'.$value.';line-height:1.45;';
}

function wenzel_offer_mail_template_signature_linebreaks(string $template, string $break): string {
    if ($template === '') { return $template; }
    return (string)preg_replace_callback('/(Freundliche\s+Grüße|Mit\s+freundlichen\s+Grüßen)\s*((?:\{\{[^}]+\}\})|(?:\{[^}]+\}))/u', static function (array $m) use ($break): string {
        $key = (string)($m[2] ?? '');
        if (preg_match('/(?:user|wenzel|signatur|signature)/iu', $key) !== 1) {
            return (string)$m[0];
        }
        return trim((string)$m[1]) . $break . $key;
    }, $template);
}

function wenzel_offer_mail_template_html(string $template, array $offer, array $user): string {
    $isEditorJson = function_exists('editorjs_is_json') && editorjs_is_json($template);
    $template = wenzel_offer_mail_template_signature_linebreaks($template, $isEditorJson ? '<br>' : "
");
    $template = strtr($template, wenzel_offer_mail_template_map($offer, $user));
    $body = wenzel_editorjs_to_html_mail($template);
    $html = '<div style="'.wenzel_mail_base_style().'">'.$body.'</div>';
    return wenzel_mail_apply_global_signature($html, $offer, $user);
}

function wenzel_offer_mail_mode_eyebrow(string $mailMode): string {
    return match ($mailMode) {
        'link' => wenzel_mail_template_eyebrow('offer_mail_link_eyebrow'),
        'internal' => wenzel_mail_template_eyebrow('offer_mail_internal_eyebrow'),
        default => wenzel_mail_template_eyebrow('offer_mail_default_eyebrow'),
    };
}


function wenzel_mail_signature_html(array $offer = [], array $user = []): string {
    $enabled = offer_setting_value('offer_mail_signature_enabled', '1') === '1';
    if (!$enabled) { return ''; }

    $textRaw = trim((string)offer_setting_value('offer_mail_signature_text', ''));
    $logoUrl = trim((string)offer_setting_value('offer_mail_signature_logo_url', ''));
    $companySignatureValues = wenzel_offer_company_signature_values($offer, []);
    if (trim((string)($companySignatureValues['logo_url'] ?? '')) !== '') {
        $logoUrl = trim((string)$companySignatureValues['logo_url']);
    }
    $logoHeight = max(20, min(180, (int)offer_setting_value('offer_mail_signature_logo_height', '52')));

    $textHtml = '';
    if ($textRaw !== '') {
        $textRaw = strtr($textRaw, wenzel_offer_mail_template_map($offer, $user));
        $textHtml = wenzel_editorjs_to_html_mail($textRaw);
    }

    if ($textHtml === '' && $logoUrl === '') { return ''; }

    $html = '<div class="w-mail-signature" style="'.wenzel_mail_signature_style().'">';
    if ($logoUrl !== '') {
        $html .= '<div style="margin:0 0 10px 0;"><img src="'.htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="Wenzel" style="height:'.(int)$logoHeight.'px;max-width:260px;width:auto;display:block;border:0;outline:none;text-decoration:none;"></div>';
    }
    if ($textHtml !== '') {
        $html .= '<div style="color:#111429;">'.$textHtml.'</div>';
    }
    $html .= '</div>';
    return $html;
}

function wenzel_mail_apply_global_signature(string $html, array $offer = [], array $user = []): string {
    $signature = wenzel_mail_signature_html($offer, $user);
    if ($signature === '') { return $html; }
    if (stripos($html, 'w-mail-signature') !== false) { return $html; }
    return rtrim($html) . $signature;
}

function wenzel_offer_mail_template_plain_from_html(string $html): string {
    return trim(html_entity_decode(strip_tags(str_replace(['<br>','<br/>','<br />','</p>','</li>'], ["\n","\n","\n","\n","\n"], $html)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

function wenzel_offer_mail_template(string $template, array $offer, array $user): string {
    $template = wenzel_editorjs_to_plain_text($template);
    $template = wenzel_offer_mail_template_signature_linebreaks($template, "
");
    return strtr($template, wenzel_offer_mail_template_map($offer, $user));
}

function wenzel_lead_mail_template_map(array $lead, array $user, string $comment = ''): array {
    $userName = (string)($user['name'] ?? $user['username'] ?? '');
    $userEmail = (string)($user['email'] ?? '');
    $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
    $responsibleName = (string)($lead['user_name'] ?? $lead['responsible_user_name'] ?? '');
    $responsibleEmail = (string)($lead['user_email'] ?? $lead['responsible_user_email'] ?? '');
    $leadId = (int)($lead['id'] ?? 0);
    $baseUrl = rtrim((string)offer_setting_value('app_base_url','https://weconnect.wenzel-logistics.com'), '/');
    $leadUrl = $leadId > 0 ? $baseUrl.'/admin/leads/show?id='.$leadId : $baseUrl.'/admin/leads';
    return [
        '{lead.id}' => (string)$leadId,
        '{lead.subject}' => (string)($lead['subject'] ?? ''),
        '{lead.type}' => wenzel_lead_type_label((string)($lead['lead_type_code'] ?? '')),
        '{lead.status}' => wenzel_lead_status_label((string)($lead['status_code'] ?? '')),
        '{lead.url}' => $leadUrl,
        '{lead.admin_url}' => $leadUrl,
        '{lead.comment}' => $comment,
        '{lead.change}' => $comment,
        '{customer.name}' => (string)($lead['customer_name'] ?? ''),
        '{customer.number}' => (string)($lead['main_customer_number'] ?? ''),
        '{customer.contact_name}' => (string)($lead['contact_name'] ?? ''),
        '{customer.email}' => (string)($lead['contact_email'] ?? ''),
        '{offer.number}' => (string)($lead['offer_number'] ?? ''),
        '{responsible.name}' => $responsibleName,
        '{responsible.email}' => $responsibleEmail,
        '{user.name}' => $userName,
        '{user.email}' => $userEmail,
        '{user.signature}' => $userSignature,
    ];
}

function wenzel_lead_mail_content_html(string $template, array $lead, array $user, string $comment = ''): string {
    $template = wenzel_editorjs_apply_template_map($template, wenzel_lead_mail_template_map($lead, $user, $comment));
    return wenzel_editorjs_to_html_mail($template);
}

function wenzel_lead_mail_template_html(string $template, array $lead, array $user, string $comment = ''): string {
    return '<div style="'.wenzel_mail_base_style().'">'.wenzel_lead_mail_content_html($template, $lead, $user, $comment).'</div>';
}


function wenzel_customer_contact_display_name(array $contact): string {
    $name = trim((string)(($contact['title'] ?? '') !== '' ? (string)$contact['title'].' ' : '') . (string)($contact['first_name'] ?? '') . ' ' . (string)($contact['last_name'] ?? ''));
    return $name !== '' ? $name : 'Kundenkontakt';
}

function wenzel_customer_contact_salutation_formal(array $contact): string {
    $last = trim((string)($contact['last_name'] ?? ''));
    $title = trim((string)($contact['title'] ?? ''));
    $salutation = strtolower(trim((string)($contact['salutation'] ?? '')));
    $name = trim(($title !== '' ? $title.' ' : '') . $last);
    if ($salutation === 'frau') { return 'Sehr geehrte Frau ' . ($name !== '' ? $name : wenzel_customer_contact_display_name($contact)); }
    if ($salutation === 'herr') { return 'Sehr geehrter Herr ' . ($name !== '' ? $name : wenzel_customer_contact_display_name($contact)); }
    return 'Sehr geehrte Damen und Herren';
}

function wenzel_customer_contact_introduction_template_map(array $contact, array $user): array {
    $baseUrl = rtrim((string)offer_setting_value('app_base_url','https://weconnect.wenzel-logistics.com'), '/');
    $contactId = (int)($contact['id'] ?? 0);
    $customerId = (int)($contact['customer_id'] ?? 0);
    $userName = (string)($user['name'] ?? $user['username'] ?? '');
    $userEmail = (string)($user['email'] ?? '');
    $userSignature = \App\Services\OfferSignatureService::effectiveUserPlain($user, \current_user_id());
    return [
        '{customer.name}' => (string)($contact['customer_name'] ?? ''),
        '{customer.number}' => (string)($contact['main_customer_number'] ?? ''),
        '{customer.city}' => (string)($contact['customer_city'] ?? ''),
        '{customer.url}' => $customerId > 0 ? $baseUrl.'/admin/customers/show?id='.$customerId : $baseUrl.'/admin/customers',
        '{contact.name}' => wenzel_customer_contact_display_name($contact),
        '{contact.first_name}' => (string)($contact['first_name'] ?? ''),
        '{contact.last_name}' => (string)($contact['last_name'] ?? ''),
        '{contact.email}' => (string)($contact['email'] ?? ''),
        '{contact.position}' => (string)($contact['position'] ?? ''),
        '{contact.department}' => (string)($contact['department'] ?? ''),
        '{contact.salutation_formal}' => wenzel_customer_contact_salutation_formal($contact),
        '{contact.url}' => $contactId > 0 ? $baseUrl.'/admin/customer-contact/edit?customer_id='.$customerId.'&id='.$contactId : $baseUrl.'/admin/customer-contacts',
        '{user.name}' => $userName,
        '{user.email}' => $userEmail,
        '{user.signature}' => $userSignature,
    ];
}

function wenzel_customer_contact_introduction_subject(string $template, array $contact, array $user): string {
    $subject = trim(strtr(wenzel_editorjs_to_plain_text($template), wenzel_customer_contact_introduction_template_map($contact, $user)));
    return $subject !== '' ? $subject : 'Vorstellung Wenzel Logistics';
}

function wenzel_customer_contact_introduction_body_html(string $template, array $contact, array $user): string {
    $template = wenzel_editorjs_apply_template_map($template, wenzel_customer_contact_introduction_template_map($contact, $user));
    $body = wenzel_editorjs_to_html_mail($template);
    $html = '<div style="'.wenzel_mail_base_style().'">'.$body.'</div>';
    return wenzel_mail_body_with_eyebrow(wenzel_mail_apply_global_signature($html, [], $user), wenzel_mail_template_eyebrow('lead_introduction_eyebrow'));
}

function wenzel_customer_contact_intro_defaults(): array {
    return [
        'subject' => 'Vorstellung Wenzel Logistics',
        'body' => "{contact.salutation_formal},\n\nmein Name ist {user.name}. Gerne möchte ich Ihnen Wenzel Logistics kurz vorstellen.\n\nWenzel Logistics unterstützt Unternehmen mit professionellen Logistiklösungen in den Bereichen Stückgut, Teil- und Komplettladungen sowie individuellen Transportkonzepten. Unser Ziel ist eine verlässliche, transparente und praxisnahe Betreuung Ihrer Transportanforderungen.\n\nIch freue mich, wenn wir bei Gelegenheit über mögliche Anforderungen und Optimierungspotenziale in Ihrer Logistik sprechen.\n\nFreundliche Grüße\n{user.name}",
    ];
}

function wenzel_customer_contact_send_introduction(PDO $pdo, int $contactId, string $subjectInput, string $bodyInput): array {
    wenzel_leads_schema_ensure($pdo);
    $st = $pdo->prepare('SELECT cc.*, c.name AS customer_name, c.main_customer_number, c.city AS customer_city FROM customer_contacts cc JOIN customers c ON c.id=cc.customer_id WHERE cc.id=:id LIMIT 1');
    $st->execute([':id'=>$contactId]);
    $contact = $st->fetch() ?: [];
    if (!$contact) { throw new RuntimeException('Kundenkontakt nicht gefunden.'); }
    $to = trim((string)($contact['email'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Beim Kundenkontakt ist keine gültige E-Mail-Adresse hinterlegt.'); }
    $user = Auth::user() ?: [];
    $userId = (int)(current_user_id() ?: 0);
    $subject = wenzel_customer_contact_introduction_subject($subjectInput, $contact, $user);
    $bodyHtml = wenzel_customer_contact_introduction_body_html($bodyInput, $contact, $user);
    [$fromEmail, $fromName, $replyTo] = wenzel_mail_sender_context($user);
    $bcc = trim((string)offer_setting_value('offer_mail_archive_bcc', ''));
    $status = 'failed';
    $error = '';
    try {
        if (!wenzel_send_mail_text($to, $subject, $bodyHtml, $fromEmail, $fromName, $replyTo, '', $bcc, true)) {
            throw new RuntimeException('Mail konnte nicht übergeben werden.');
        }
        $status = 'sent';
    } catch (Throwable $mailError) {
        $error = $mailError->getMessage();
        throw $mailError;
    } finally {
        // Lead und Versandlog trotzdem nur bei erfolgreichem Versand anlegen; Fehler werden im Audit protokolliert.
    }

    $pdo->beginTransaction();
    try {
        $leadSubject = 'Vorstellung Wenzel Logistics an ' . wenzel_customer_contact_display_name($contact);
        $leadCols = db_table_columns($pdo, 'leads');
        $sourceRef = 'intro-contact-'.$contactId.'-'.date('YmdHis').'-'.bin2hex(random_bytes(3));
        $insert = $pdo->prepare('INSERT INTO leads (customer_id,customer_contact_id,offer_id,responsible_user_id,created_by,updated_by,lead_type_code,status_code,subject,location,description,result_text,start_at,end_at,follow_up_at,completed_at,source,source_reference,metadata_json,created_at,updated_at) VALUES (:customer_id,:contact_id,NULL,:responsible_user_id,:created_by,:updated_by,:lead_type_code,:status_code,:subject,NULL,:description,:result_text,NOW(),NOW(),NULL,NOW(),:source,:source_reference,:metadata_json,NOW(),NOW())');
        $insert->execute([
            ':customer_id'=>(int)$contact['customer_id'],
            ':contact_id'=>(int)$contact['id'],
            ':responsible_user_id'=>$userId ?: 1,
            ':created_by'=>$userId ?: null,
            ':updated_by'=>$userId ?: null,
            ':lead_type_code'=>'introduction',
            ':status_code'=>'completed',
            ':subject'=>$leadSubject,
            ':description'=>'Vorstellungsmail an Kundenkontakt gesendet.',
            ':result_text'=>'Vorstellung gesendet',
            ':source'=>'customer_contact_introduction',
            ':source_reference'=>$sourceRef,
            ':metadata_json'=>json_encode(['contact_email'=>$to,'mail_subject'=>$subject], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
        ]);
        // Der Audit-Wrapper kann nach dem INSERT selbst Datensätze schreiben.
        // PDO::lastInsertId() kann dadurch die ID eines Audit-Datensatzes statt der Lead-ID liefern.
        // Die source_reference ist eindeutig und wird deshalb verbindlich zur Rückauflösung verwendet.
        $leadResolve = $pdo->prepare('SELECT id FROM leads WHERE source=:source AND source_reference=:source_reference LIMIT 1');
        $leadResolve->execute([':source'=>'customer_contact_introduction', ':source_reference'=>$sourceRef]);
        $leadId = (int)($leadResolve->fetchColumn() ?: 0);
        if ($leadId < 1) { throw new RuntimeException('Lead konnte nach Versand nicht eindeutig aufgelöst werden.'); }
        $entryText = "Vorstellungsmail an Kundenkontakt gesendet.\n\nAn: ".$to."\nBetreff: ".$subject;
        $entry = $pdo->prepare('INSERT INTO lead_entries (lead_id,user_id,entry_text,result_code,follow_up_at,created_at,updated_at) VALUES (:lead_id,:user_id,:entry_text,:result_code,NULL,NOW(),NOW())');
        $entry->execute([':lead_id'=>$leadId, ':user_id'=>$userId ?: null, ':entry_text'=>$entryText, ':result_code'=>'offer']);
        if (db_table_exists($pdo, 'lead_mail_log')) {
            $log = $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,created_at) VALUES (:lead_id,:sent_by,:to_email,:cc_email,:subject,:body,:attachments,:status,:error,NOW())');
            $log->execute([':lead_id'=>$leadId, ':sent_by'=>$userId ?: null, ':to_email'=>$to, ':cc_email'=>'', ':subject'=>$subject, ':body'=>wenzel_offer_mail_template_plain_from_html($bodyHtml), ':attachments'=>'', ':status'=>$status, ':error'=>$error]);
        }
        Audit::log('customer_contact.introduction.sent', $userId, 'lead', (string)$leadId, ['contact_id'=>$contactId,'to'=>$to]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['lead_id'=>$leadId, 'to'=>$to, 'subject'=>$subject];
}

function wenzel_lead_notify_responsible(PDO $pdo, int $leadId, ?int $actorId, string $changeText): void {
    try {
        $actorId = (int)($actorId ?: 0);
        if ($leadId < 1 || $actorId < 1) { return; }
        $lead = wenzel_lead_full($pdo, $leadId);
        $responsibleId = (int)($lead['responsible_user_id'] ?? 0);
        $responsibleEmail = trim((string)($lead['user_email'] ?? ''));
        if ($responsibleId < 1 || $responsibleId === $actorId || !filter_var($responsibleEmail, FILTER_VALIDATE_EMAIL)) { return; }

        $actor = Auth::user() ?: [];
        if ((int)($actor['id'] ?? 0) !== $actorId) {
            $actorStmt = $pdo->prepare('SELECT id,name,email,username FROM users WHERE id=:id LIMIT 1');
            $actorStmt->execute([':id'=>$actorId]);
            $actor = $actorStmt->fetch() ?: $actor;
        }

        $subjectTemplate = offer_setting_value('lead_responsible_update_subject', 'Neuerung bei Lead: {customer.name} · {lead.subject}');
        $bodyTemplate = offer_setting_value('lead_responsible_update_body', 'Hallo {responsible.name},

bei einem Lead, für den Sie verantwortlich sind, gibt es eine Neuerung.

Kunde: {customer.name}
Lead: {lead.subject}
Bearbeitet von: {user.name}
Änderung: {lead.change}

Lead im System: {lead.url}

Freundliche Grüße
Wenzel Kalkulation');

        $map = wenzel_lead_mail_template_map($lead, $actor, $changeText);
        $subject = trim(strtr(wenzel_editorjs_to_plain_text($subjectTemplate), $map));
        if ($subject === '') { $subject = 'Neuerung bei Lead: '.(string)($lead['subject'] ?? ('#'.$leadId)); }
        $body = wenzel_mail_body_with_eyebrow(wenzel_lead_mail_template_html($bodyTemplate, $lead, $actor, $changeText), wenzel_mail_template_eyebrow('lead_responsible_update_eyebrow'));
        $body = wenzel_offer_mail_template_plain_from_html($body);
        [$fromEmail, $fromName, $reply] = wenzel_mail_sender_context($actor);
        $bcc = trim((string)offer_setting_value('offer_mail_archive_bcc', ''));
        $status = 'failed';
        $error = '';
        try {
            if (!wenzel_send_mail_text($responsibleEmail, $subject, $body, $fromEmail, $fromName, $reply, '', $bcc, true)) {
                throw new RuntimeException('Mail konnte nicht übergeben werden.');
            }
            $status = 'sent';
            Audit::log('lead.responsible_notification.sent', $actorId, 'lead', (string)$leadId, ['to'=>$responsibleEmail,'change'=>$changeText]);
        } catch (Throwable $mailError) {
            $error = $mailError->getMessage();
            Audit::log('lead.responsible_notification.failed', $actorId, 'lead', (string)$leadId, ['to'=>$responsibleEmail,'error'=>$error]);
        }
        if (db_table_exists($pdo, 'lead_mail_log')) {
            $log = $pdo->prepare('INSERT INTO lead_mail_log (lead_id,sent_by,to_email,cc_email,subject,body,attachment_names,status,error_message,created_at) VALUES (:lead_id,:sent_by,:to_email,:cc_email,:subject,:body,:attachments,:status,:error,NOW())');
            $log->execute([':lead_id'=>$leadId,':sent_by'=>$actorId,':to_email'=>$responsibleEmail,':cc_email'=>'',':subject'=>$subject,':body'=>$bodyTemplate,':attachments'=>'',':status'=>$status,':error'=>$error]);
        }
    } catch (Throwable $ignored) {
        // Benachrichtigung darf den fachlichen Lead-Speichervorgang nie blockieren.
    }
}
function wenzel_mail_csv_merge(string ...$parts): string {
    $all = [];
    foreach ($parts as $part) {
        foreach (preg_split('/[,;]+/', (string)$part) ?: [] as $mail) {
            $mail = trim($mail);
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                $all[strtolower($mail)] = $mail;
            }
        }
    }
    return implode(', ', array_values($all));
}

function wenzel_user_mail_schema_ensure(PDO $pdo): void {
    if (!db_table_exists($pdo, 'users')) { return; }
    try {
        if (!db_column_exists('users', 'reply_to_email')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN reply_to_email VARCHAR(190) NULL AFTER email");
        }
    } catch (Throwable) {}
    try {
        if (!db_column_exists('users', 'send_as_email')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN send_as_email VARCHAR(190) NULL AFTER reply_to_email");
        }
    } catch (Throwable) {}
    try {
        if (!db_column_exists('users', 'send_as_name')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN send_as_name VARCHAR(190) NULL AFTER send_as_email");
        }
    } catch (Throwable) {}
}

function wenzel_signature_schema_ensure(PDO $pdo): void {
    if (!db_table_exists($pdo, 'users')) { return; }
    try {
        if (!db_column_exists('users', 'signature_text')) {
            $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name");
        }
    } catch (Throwable) {}
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_signature_values (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            field_key VARCHAR(80) NOT NULL,
            value_text TEXT NULL,
            pending_ad_value TEXT NULL,
            ad_status VARCHAR(40) NOT NULL DEFAULT 'local',
            ad_error_text TEXT NULL,
            updated_by INT NULL,
            updated_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uniq_user_signature_field (user_id, field_key),
            KEY idx_user_signature_status (ad_status),
            KEY idx_user_signature_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable) {}
    try {
        if (db_table_exists($pdo, 'user_signature_values') && !db_column_exists('user_signature_values', 'ad_error_text')) {
            $pdo->exec("ALTER TABLE user_signature_values ADD COLUMN ad_error_text TEXT NULL AFTER ad_status");
        }
    } catch (Throwable) {}
}

function wenzel_signature_field_definitions(): array {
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

function wenzel_signature_default_template_html(): string {
    return '<table cellpadding="0" cellspacing="0" border="0" style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.35;color:#111429;">
  <tr>
    <td style="padding:0;vertical-align:top;">
      <img src="{logo_url:70}" alt="Wenzel Logistics" height="70" style="display:block;height:70px;width:auto;max-width:none;border:0;margin:0 0 12px 0;">
      <div style="font-size:15px;font-weight:bold;color:#111429;">{name}</div>
      <div style="color:#657080;">{position}</div>
      <div style="margin-top:8px;color:#111429;">{company}</div>
      <div style="margin-top:8px;">
        <span style="color:#657080;">T</span> {phone}<br>
        <span style="color:#657080;">M</span> {mobile}<br>
        <span style="color:#657080;">E</span> <a href="mailto:{email}" style="color:#111429;text-decoration:none;">{email}</a><br>
        <span style="color:#657080;">W</span> <a href="{url}" style="color:#111429;text-decoration:none;">{website}</a>
      </div>
      <div style="margin-top:8px;color:#657080;">{office}</div>
      <div style="margin-top:8px;color:#657080;">{extra}</div>
    </td>
  </tr>
</table>';
}

function wenzel_signature_field_rules(): array {
    $defs = wenzel_signature_field_definitions();
    $stored = json_decode(offer_setting_value('signature_field_rules_json', ''), true);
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

function wenzel_signature_save_field_rules(array $input): void {
    $defs = wenzel_signature_field_definitions();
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
    wenzel_offer_setting_save('signature_field_rules_json', json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'json', 'Signatur Feldrechte', 'Bearbeitbarkeit und AD-Writeback je Signaturfeld.');
}

function wenzel_signature_logo_options(): array {
    $options = [
        '/admin/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo' => 'Design: Logo Standard',
        '/admin/asset?key=main_logo_dark&fallback=%2Fasset%2Fpublic-logo-dark' => 'Design: Logo dunkle Navbar',
        '/asset/portal-logo' => 'Design: Kundenportal-Logo',
        '/asset/public-logo' => 'Fallback: Public Logo',
        '/asset/public-logo-dark' => 'Fallback: Public Logo dunkel',
    ];
    $mailLogo = trim((string)offer_setting_value('offer_mail_signature_logo_url', ''));
    if ($mailLogo !== '') {
        $options[$mailLogo] = 'Maileinstellungen: Signaturlogo';
    }
    return $options;
}

function wenzel_signature_template_html(): string {
    return wenzel_signature_normalize_template_html(offer_setting_value('signature_template_html', wenzel_signature_default_template_html()));
}

function wenzel_signature_save_template_html(string $html): void {
    $html = trim($html);
    if ($html === '') { $html = wenzel_signature_default_template_html(); }
    wenzel_offer_setting_save('signature_template_html', wenzel_signature_normalize_template_html($html), 'text', 'Signatur HTML-Template', 'Outlook-kompatibles HTML-Template mit Platzhaltern.');
}

function wenzel_signature_style_attribute(string $attrs, string $appendStyle): string {
    if (preg_match('/\sstyle\s*=\s*"([^"]*)"/i', $attrs, $match)) {
        $style = rtrim(trim((string)$match[1]), ';');
        if (stripos($style, 'margin:0 0 8px 0') !== false || stripos($style, 'margin: 0 0 8px 0') !== false) {
            return $attrs;
        }
        return preg_replace('/\sstyle\s*=\s*"[^"]*"/i', ' style="'.$style.'; '.$appendStyle.'"', $attrs, 1) ?? $attrs;
    }
    if (preg_match("/\sstyle\s*=\s*'([^']*)'/i", $attrs, $match)) {
        $style = rtrim(trim((string)$match[1]), ';');
        if (stripos($style, 'margin:0 0 8px 0') !== false || stripos($style, 'margin: 0 0 8px 0') !== false) {
            return $attrs;
        }
        return preg_replace("/\sstyle\s*=\s*'[^']*'/i", ' style="'.$style.'; '.$appendStyle.'"', $attrs, 1) ?? $attrs;
    }
    return $attrs.' style="'.$appendStyle.'"';
}

function wenzel_signature_prepare_outlook_html(string $html): string {
    $html = trim($html);
    if ($html === '') { return ''; }
    $html = str_replace(["\r\n", "\r"], "\n", $html);
    $html = preg_replace('~<p\b([^>]*)>\s*(?:<br\s*/?>)?\s*</p>~i', '<div style="height:8px;line-height:8px;">&nbsp;</div>', $html) ?? $html;
    $html = preg_replace_callback('~<p\b([^>]*)>~i', static function(array $m): string {
        $attrs = wenzel_signature_style_attribute((string)$m[1], 'margin:0 0 8px 0; line-height:1.45;');
        return '<p'.$attrs.'>';
    }, $html) ?? $html;
    $html = preg_replace('~<hr\b[^>]*>~i', '<div style="height:1px;line-height:1px;border-top:1px solid #dfe5ec;margin:10px 0;">&nbsp;</div>', $html) ?? $html;
    $html = preg_replace('~(<br\s*/?>\s*){3,}~i', '<br><br>', $html) ?? $html;
    return trim($html);
}


function wenzel_signature_normalize_template_html(string $template): string {
    $template = trim($template);
    if ($template === '') { return wenzel_signature_default_template_html(); }
    $plainProbe = trim(strip_tags(str_replace(['&nbsp;', "\xc2\xa0"], ' ', $template)));
    preg_match_all('/\{([a-z0-9_]+)(?::\d{1,3})?\}/i', $template, $placeholderMatches);
    $placeholders = array_unique($placeholderMatches[1] ?? []);
    $contentPlaceholders = array_diff($placeholders, ['logo_url', 'photo_url']);
    if ($plainProbe === '' && !$contentPlaceholders) {
        return wenzel_signature_default_template_html();
    }
    if (function_exists('editorjs_is_json') && editorjs_is_json($template)) {
        $plain = \App\Services\OfferSignatureService::normalizeText(wenzel_editorjs_to_plain_text($template));
        return wenzel_signature_prepare_outlook_html('<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#111429;">'.nl2br(e($plain)).'</div>');
    }
    if ($template === strip_tags($template)) {
        $plain = \App\Services\OfferSignatureService::normalizeText($template);
        return wenzel_signature_prepare_outlook_html('<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#111429;">'.nl2br(e($plain)).'</div>');
    }
    return wenzel_signature_prepare_outlook_html($template);
}

function wenzel_signature_user_defaults(PDO $pdo, int $userId): array {
    $cols = db_table_columns($pdo, 'users');
    $select = ['id'];
    foreach (['name','email','m365_display_name'] as $col) {
        if (isset($cols[$col])) { $select[] = $col; }
    }
    $stmt = $pdo->prepare('SELECT '.implode(',', $select).' FROM users WHERE id=:id LIMIT 1');
    $stmt->execute([':id'=>$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $name = trim((string)($user['m365_display_name'] ?? '')) ?: trim((string)($user['name'] ?? ''));
    $email = trim((string)($user['email'] ?? ''));
    $website = wenzel_signature_website_values();
    return [
        'name' => $name,
        'position' => '',
        'email' => $email,
        'phone' => '',
        'mobile' => '',
        'office' => '',
        'company' => offer_setting_value('signature_company_name', offer_setting_value('offer_mail_from_name', 'Wenzel Logistics')),
        'website' => $website['website'],
        'url' => $website['url'],
        'logo_url' => offer_setting_value('signature_logo_url', '/admin/asset?key=main_logo&fallback=%2Fasset%2Fpublic-logo'),
        'extra' => '',
        'photo_url' => offer_setting_value('signature_default_photo_url', ''),
    ];
}

function wenzel_signature_user_values(PDO $pdo, int $userId): array {
    wenzel_signature_schema_ensure($pdo);
    if ($userId < 1 || !db_table_exists($pdo, 'user_signature_values')) { return []; }
    $stmt = $pdo->prepare('SELECT field_key,value_text,pending_ad_value,ad_status,ad_error_text FROM user_signature_values WHERE user_id=:user_id');
    $stmt->execute([':user_id'=>$userId]);
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
        $rows[(string)$row['field_key']] = $row;
    }
    return $rows;
}

function wenzel_signature_effective_values(PDO $pdo, int $userId): array {
    $values = wenzel_signature_user_defaults($pdo, $userId);
    foreach (wenzel_signature_user_values($pdo, $userId) as $key => $row) {
        $value = (string)($row['value_text'] ?? '');
        if ($value !== '') { $values[$key] = $value; }
    }
    return $values;
}

function wenzel_signature_save_user_values(PDO $pdo, int $userId, array $values, array $adRequests, int $actorId): void {
    wenzel_signature_schema_ensure($pdo);
    $rules = wenzel_signature_field_rules();
    $stmt = $pdo->prepare('INSERT INTO user_signature_values (user_id,field_key,value_text,pending_ad_value,ad_status,ad_error_text,updated_by,created_at,updated_at)
        VALUES (:user_id,:field_key,:value_text,:pending_ad_value,:ad_status,NULL,:updated_by,NOW(),NOW())
        ON DUPLICATE KEY UPDATE value_text=VALUES(value_text), pending_ad_value=VALUES(pending_ad_value), ad_status=VALUES(ad_status), ad_error_text=NULL, updated_by=VALUES(updated_by), updated_at=NOW()');
    foreach ($rules as $key => $rule) {
        if (empty($rule['editable'])) { continue; }
        $value = trim((string)($values[$key] ?? ''));
        $adRequested = !empty($adRequests[$key]) && !empty($rule['writeback']) && (string)($rule['ad_attribute'] ?? '') !== '';
        $stmt->execute([
            ':user_id'=>$userId,
            ':field_key'=>$key,
            ':value_text'=>$value,
            ':pending_ad_value'=>$adRequested ? $value : null,
            ':ad_status'=>$adRequested ? (!empty($rule['approval']) ? 'pending_approval' : 'pending_sync') : 'local',
            ':updated_by'=>$actorId ?: null,
        ]);
    }
    $plain = wenzel_signature_render_plain(wenzel_signature_effective_values($pdo, $userId));
    try {
        $pdo->prepare('UPDATE users SET signature_text=:signature_text WHERE id=:id')->execute([':signature_text'=>$plain, ':id'=>$userId]);
    } catch (Throwable) {}
}

function wenzel_signature_values_from_m365_profile(array $profile): array {
    $businessPhones = $profile['businessPhones'] ?? [];
    $phone = '';
    if (is_array($businessPhones)) {
        foreach ($businessPhones as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate !== '') { $phone = $candidate; break; }
        }
    } else {
        $phone = trim((string)$businessPhones);
    }
    return [
        'name' => trim((string)($profile['displayName'] ?? '')),
        'position' => trim((string)($profile['jobTitle'] ?? '')),
        'email' => trim((string)($profile['mail'] ?? $profile['userPrincipalName'] ?? '')),
        'phone' => $phone,
        'mobile' => trim((string)($profile['mobilePhone'] ?? '')),
        'office' => trim((string)($profile['officeLocation'] ?? '')),
        'company' => trim((string)($profile['companyName'] ?? '')),
    ];
}

function wenzel_signature_import_m365_profile(PDO $pdo, int $userId, array $profile, int $actorId): int {
    wenzel_signature_schema_ensure($pdo);
    $rules = wenzel_signature_field_rules();
    $values = wenzel_signature_values_from_m365_profile($profile);
    $stmt = $pdo->prepare('INSERT INTO user_signature_values (user_id,field_key,value_text,pending_ad_value,ad_status,ad_error_text,updated_by,created_at,updated_at)
        VALUES (:user_id,:field_key,:value_text,NULL,:ad_status,NULL,:updated_by,NOW(),NOW())
        ON DUPLICATE KEY UPDATE value_text=VALUES(value_text), ad_status=VALUES(ad_status), ad_error_text=NULL, updated_by=VALUES(updated_by), updated_at=NOW()');
    $count = 0;
    foreach ($values as $key => $value) {
        if ($value === '') { continue; }
        $rule = $rules[$key] ?? null;
        if (!$rule || (string)($rule['source'] ?? '') !== 'ad') { continue; }
        $stmt->execute([
            ':user_id'=>$userId,
            ':field_key'=>$key,
            ':value_text'=>$value,
            ':ad_status'=>'ad_imported',
            ':updated_by'=>$actorId ?: null,
        ]);
        $count++;
    }
    $plain = wenzel_signature_render_plain(wenzel_signature_effective_values($pdo, $userId));
    try {
        $pdo->prepare('UPDATE users SET signature_text=:signature_text WHERE id=:id')->execute([':signature_text'=>$plain, ':id'=>$userId]);
    } catch (Throwable) {}
    return $count;
}

function wenzel_signature_ad_writeback_attributes(): array {
    return [
        'jobTitle' => ['type' => 'string', 'roles' => ['User.ReadWrite.All','User.ReadUpdate.All','Directory.ReadWrite.All']],
        'businessPhones' => ['type' => 'string_array', 'roles' => ['User-Phone.ReadWrite.All','Directory.ReadWrite.All']],
        'mobilePhone' => ['type' => 'string', 'roles' => ['User-Phone.ReadWrite.All','Directory.ReadWrite.All']],
        'officeLocation' => ['type' => 'string', 'roles' => ['User.ReadWrite.All','User.ReadUpdate.All','Directory.ReadWrite.All']],
    ];
}

function wenzel_signature_ad_writeback_payload(string $attribute, string $value): array {
    $attributes = wenzel_signature_ad_writeback_attributes();
    if (!isset($attributes[$attribute])) {
        throw new RuntimeException('Das AD-Attribut '.$attribute.' ist fuer den Signatur-Writeback nicht freigegeben.');
    }
    $value = trim($value);
    if (($attributes[$attribute]['type'] ?? 'string') === 'string_array') {
        return [$attribute => $value !== '' ? [$value] : []];
    }
    return [$attribute => $value];
}

function wenzel_signature_graph_system_access_token(bool $forceRefresh = false): string {
    $token = (string)offer_setting_value('signature_graph_system_access_token', '');
    $expires = (int)offer_setting_value('signature_graph_system_token_expires_at', '0');
    if (!$forceRefresh && $token !== '' && $expires > time() + 60) { return $token; }
    $clientId = wenzel_lead_m365_client_id();
    $clientSecret = wenzel_lead_m365_client_secret();
    $tenant = trim(rawurldecode(wenzel_lead_m365_tenant()));
    if ($clientId === '' || $clientSecret === '') {
        throw new RuntimeException('Microsoft Client ID oder Client Secret fehlt.');
    }
    if ($tenant === '' || strcasecmp($tenant, 'common') === 0 || strcasecmp($tenant, 'organizations') === 0) {
        throw new RuntimeException('Fuer Client-Credentials muss eine konkrete Microsoft Tenant-ID konfiguriert sein.');
    }
    $response = wenzel_http_post_form('https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token', [
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'grant_type' => 'client_credentials',
        'scope' => 'https://graph.microsoft.com/.default',
    ]);
    $access = (string)($response['access_token'] ?? '');
    if ($access === '') { throw new RuntimeException('Microsoft hat kein System-Access-Token geliefert.'); }
    wenzel_offer_setting_save('signature_graph_system_access_token', $access, 'text', 'Signatur Graph System Token', 'Kurzlebiges Application-Access-Token fuer Signatur-Writeback.');
    wenzel_offer_setting_save('signature_graph_system_token_expires_at', (string)(time() + (int)($response['expires_in'] ?? 3600) - 120), 'number', 'Signatur Graph System Token Ablauf', 'Unix timestamp.');
    return $access;
}

function wenzel_signature_graph_system_roles(string $accessToken): array {
    $claims = wenzel_m365_token_claims($accessToken);
    $roles = $claims['roles'] ?? [];
    if (!is_array($roles)) { return []; }
    return array_values(array_filter(array_map('strval', $roles), static fn(string $role): bool => $role !== ''));
}

function wenzel_signature_graph_system_has_role(array $roles, array $allowed): bool {
    $lookup = array_fill_keys(array_map(static fn(string $role): string => mb_strtolower($role, 'UTF-8'), $roles), true);
    foreach ($allowed as $role) {
        if (isset($lookup[mb_strtolower((string)$role, 'UTF-8')])) { return true; }
    }
    return false;
}

function wenzel_signature_graph_user_identifier(PDO $pdo, int $userId): string {
    $connection = wenzel_m365_profile_connection($pdo, $userId);
    if ($connection) {
        $microsoftId = trim((string)($connection['microsoft_user_id'] ?? ''));
        if ($microsoftId !== '' && !str_starts_with($microsoftId, 'legacy:') && !str_starts_with($microsoftId, 'email:')) {
            return $microsoftId;
        }
        $mail = mb_strtolower(trim((string)($connection['microsoft_email'] ?? '')), 'UTF-8');
        if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) { return $mail; }
    }
    $cols = db_table_columns($pdo, 'users');
    if (isset($cols['email'])) {
        $stmt = $pdo->prepare('SELECT email FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $mail = mb_strtolower(trim((string)($stmt->fetchColumn() ?: '')), 'UTF-8');
        if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) { return $mail; }
    }
    throw new RuntimeException('Fuer diesen Benutzer wurde keine Microsoft-ID oder E-Mail-Adresse gefunden.');
}

function wenzel_signature_writeback_to_ad(PDO $pdo, int $userId, string $fieldKey, string $value, array $rule): array {
    wenzel_signature_schema_ensure($pdo);
    if ($userId < 1) { throw new RuntimeException('Ungueltiger Benutzer fuer AD-Writeback.'); }
    if (empty($rule['writeback'])) { throw new RuntimeException('AD-Writeback ist fuer dieses Feld nicht aktiviert.'); }
    $attribute = trim((string)($rule['ad_attribute'] ?? ''));
    if ($attribute === '') { throw new RuntimeException('Fuer dieses Feld ist kein AD-Attribut hinterlegt.'); }
    $payload = wenzel_signature_ad_writeback_payload($attribute, $value);
    $access = wenzel_signature_graph_system_access_token();
    $roles = wenzel_signature_graph_system_roles($access);
    $attributeInfo = wenzel_signature_ad_writeback_attributes()[$attribute] ?? [];
    $requiredRoles = is_array($attributeInfo['roles'] ?? null) ? $attributeInfo['roles'] : [];
    if ($roles && $requiredRoles && !wenzel_signature_graph_system_has_role($roles, $requiredRoles)) {
        $access = wenzel_signature_graph_system_access_token(true);
        $roles = wenzel_signature_graph_system_roles($access);
        if ($roles && !wenzel_signature_graph_system_has_role($roles, $requiredRoles)) {
            throw new RuntimeException('Dem Microsoft-Systemtoken fehlt eine passende Application Permission fuer '.$attribute.'. Erwartet: '.implode(', ', $requiredRoles).'.');
        }
    }
    $identifier = wenzel_signature_graph_user_identifier($pdo, $userId);
    wenzel_graph_request('PATCH', 'https://graph.microsoft.com/v1.0/users/'.rawurlencode($identifier), $access, $payload);
    return [
        'mode' => 'client_credentials',
        'target' => $identifier,
        'field_key' => $fieldKey,
        'attribute' => $attribute,
    ];
}

function wenzel_signature_render_html(array $values, ?string $template = null): string {
    $template = $template ?? wenzel_signature_template_html();
    $website = wenzel_signature_website_values((string)($values['url'] ?? $values['website'] ?? ''));
    $values['website'] = $website['website'];
    $values['url'] = $website['url'];
    $template = preg_replace('/href=("|\')\{website\}\1/i', 'href=$1{url}$1', $template) ?? $template;
    $logoUrl = e((string)($values['logo_url'] ?? ''));
    $template = preg_replace_callback(
        '~<img\b([^>]*?)src\s*=\s*(["\'])\{logo_url:(\d{1,3})\}\2([^>]*)>~i',
        static function(array $match) use ($logoUrl): string {
            $height = max(10, min(300, (int)$match[3]));
            $attrs = (string)$match[1].(string)$match[4];
            $attrs = preg_replace('~\s(?:width|height)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $attrs) ?? $attrs;
            $hasStyle = false;
            $attrs = preg_replace_callback('~\sstyle\s*=\s*(["\'])(.*?)\1~is', static function(array $styleMatch) use ($height, &$hasStyle): string {
                $hasStyle = true;
                $style = preg_replace('~(?:^|;)\s*(?:width|height|max-width)\s*:[^;]*~i', '', (string)$styleMatch[2]) ?? (string)$styleMatch[2];
                $style = trim($style, " ;\t\n\r\0\x0B");
                return ' style="'.($style !== '' ? $style.';' : '').'height:'.$height.'px;width:auto;max-width:none;"';
            }, $attrs, 1) ?? $attrs;
            if (!$hasStyle) {
                $attrs .= ' style="height:'.$height.'px;width:auto;max-width:none;"';
            }
            return '<img'.$attrs.' src="'.$logoUrl.'" height="'.$height.'">';
        },
        $template
    ) ?? $template;
    $template = preg_replace('/\{logo_url:\d{1,3}\}/i', $logoUrl, $template) ?? $template;
    $replace = [];
    foreach (wenzel_signature_field_definitions() as $key => $_def) {
        $replace['{'.$key.'}'] = e((string)($values[$key] ?? ''));
    }
    return strtr($template, $replace);
}

/** @return array{website:string,url:string} */
function wenzel_signature_website_values(string $configured = ''): array {
    $configured = trim($configured !== '' ? $configured : (string)offer_setting_value('signature_website_url', 'https://wenzel-logistics.com'));
    if (!preg_match('~^https?://~i', $configured)) { $configured = 'https://'.ltrim($configured, '/'); }
    $parts = parse_url($configured);
    $host = strtolower(trim((string)($parts['host'] ?? '')));
    $host = preg_replace('/^www\./i', '', $host) ?? $host;
    if ($host === '' || !filter_var('https://'.$host, FILTER_VALIDATE_URL)) { $host = 'wenzel-logistics.com'; }
    $path = (string)($parts['path'] ?? '');
    $path = $path === '/' ? '' : '/'.ltrim($path, '/');
    $query = isset($parts['query']) && (string)$parts['query'] !== '' ? '?'.(string)$parts['query'] : '';
    return ['website'=>$host, 'url'=>'https://'.$host.$path.$query];
}

function wenzel_signature_render_plain(array $values): string {
    $lines = [];
    foreach (['name','position','company','phone','mobile','email','website','office','extra'] as $key) {
        $value = trim((string)($values[$key] ?? ''));
        if ($value !== '') { $lines[] = $value; }
    }
    return \App\Services\OfferSignatureService::normalizeText(trim(implode("\n", $lines)));
}

function wenzel_offer_company_signature_values(array $offer, array $fallbackValues = []): array {
    $values = $fallbackValues;
    $offerId = (int)($offer['id'] ?? $offer['offer_id'] ?? 0);
    $companyId = (int)($offer['offer_company_id'] ?? 0);
    if ($companyId <= 0 && $offerId > 0) {
        try {
            $stmt = Database::pdo()->prepare('SELECT offer_company_id FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$offerId]);
            $companyId = (int)($stmt->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            error_log('Offer company lookup failed for signature of offer '.$offerId.': '.$e->getMessage());
        }
    }
    if ($companyId <= 0) { return $values; }

    try {
        $company = \App\Services\OfferCompanyService::find(Database::pdo(), $companyId);
        if (!$company) { return $values; }

        $companyName = trim((string)($company['name'] ?? ''));
        if ($companyName !== '') { $values['company'] = $companyName; }

        $websiteUrl = trim((string)($company['signature_website_url'] ?? ''));
        if ($websiteUrl !== '') {
            $website = wenzel_signature_website_values($websiteUrl);
            $values['website'] = $website['website'];
            $values['url'] = $website['url'];
        }

        $logoUrl = trim((string)($company['signature_logo_url'] ?? ''));
        if ($logoUrl !== '') {
            if (str_starts_with($logoUrl, '/')) {
                $logoUrl = rtrim(wenzel_public_base_url(), '/').'/'.ltrim($logoUrl, '/');
            }
            $values['logo_url'] = $logoUrl;
        }

        $address = trim((string)(($company['signature_address'] ?? '') ?: ($company['sender_address'] ?? '')));
        if ($address !== '') { $values['office'] = $address; }

        $extra = trim((string)($company['signature_extra'] ?? ''));
        if ($extra !== '') { $values['extra'] = $extra; }

        foreach ([
            'signature_phone'=>'company_phone',
            'signature_uid'=>'company_uid',
            'signature_company_register'=>'company_register',
            'signature_court'=>'company_court',
            'signature_legal_notes'=>'company_legal_notes',
            'signature_certifications'=>'company_certifications',
        ] as $column=>$key) {
            $value = trim((string)($company[$column] ?? ''));
            if ($value !== '') { $values[$key] = $value; }
        }
    } catch (Throwable $e) {
        error_log('Offer company signature resolution failed for company '.$companyId.': '.$e->getMessage());
    }
    return $values;
}

function wenzel_signature_ad_status_label(string $status): string {
    return [
        'local'=>'Nur lokale Signatur',
        'pending_approval'=>'AD-Änderung wartet auf Freigabe',
        'pending_sync'=>'AD-Sync vorgemerkt',
        'ad_imported'=>'Aus AD eingelesen',
        'synced'=>'Ins AD geschrieben',
        'failed'=>'AD-Sync fehlgeschlagen',
    ][$status] ?? $status;
}

function wenzel_valid_email_or_empty(string $email): string {
    $email = trim($email);
    return ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : '';
}

function wenzel_offer_default_reply_to(array $user): string {
    $mode = offer_setting_value('offer_mail_reply_to_mode', 'user');
    if ($mode === 'fixed') {
        return trim((string)offer_setting_value('offer_mail_reply_to_email', ''));
    }
    if ($mode === 'empty') {
        return '';
    }
    $userReply = wenzel_valid_email_or_empty((string)($user['reply_to_email'] ?? ''));
    if ($userReply !== '') { return $userReply; }
    return trim((string)($user['email'] ?? ''));
}

function wenzel_user_send_as_email(array $user): string {
    $transport = offer_setting_value('offer_mail_transport', 'php_mail');
    if (!in_array($transport, ['microsoft_graph_system','microsoft_graph_delegated'], true)) {
        return '';
    }
    return wenzel_valid_email_or_empty((string)($user['send_as_email'] ?? ''));
}

function wenzel_mail_sender_context(array $user = []): array {
    $systemEmail = trim((string)offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com'));
    $systemName = trim((string)offer_setting_value('offer_mail_from_name','Wenzel Logistics'));
    $sendAs = wenzel_user_send_as_email($user);
    if ($sendAs !== '') {
        $sendAsName = trim((string)($user['send_as_name'] ?? ''));
        return [$sendAs, ($sendAsName !== '' ? $sendAsName : (trim((string)($user['name'] ?? '')) ?: $systemName)), wenzel_offer_default_reply_to($user)];
    }
    return [$systemEmail, $systemName, wenzel_offer_default_reply_to($user)];
}

function wenzel_graph_apply_sender(array &$message, string $fromEmail, string $fromName, string $replyTo): void {
    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $message['replyTo'] = wenzel_graph_recipients($replyTo);
    }
    $connected = trim((string)offer_setting_value('offer_mail_m365_connected_email', ''));
    $fromEmail = wenzel_valid_email_or_empty($fromEmail);
    if ($fromEmail !== '' && ($connected === '' || strcasecmp($connected, $fromEmail) !== 0)) {
        $message['from'] = ['emailAddress' => ['address' => $fromEmail]];
        if (trim($fromName) !== '') { $message['from']['emailAddress']['name'] = trim($fromName); }
    }
}

function wenzel_offer_mail_transport_label(): string {
    return match (offer_setting_value('offer_mail_transport', 'php_mail')) {
        'smtp' => 'SMTP',
        'microsoft_graph_system' => 'Microsoft Graph OAuth / Systemmail-Adresse',
        'microsoft_graph_delegated' => 'Microsoft Graph OAuth / Systemmail-Adresse',
        'smtp_oauth' => 'SMTP OAuth vorbereitet',
        default => 'PHP mail() / Systemmail',
    };
}

function wenzel_offer_pdf_binary_for_mail(int $offerId): array {
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.name_addition AS customer_name_addition, c.main_customer_number, c.street, c.street_addition, c.zip, c.city, c.country_code, c.email, c.phone, c.customer_logo_path,
        cc.salutation AS contact_salutation, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.title AS contact_title, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile
        FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=:id');
    $stmt->execute([':id'=>$offerId]);
    $offer = $stmt->fetch();
    if (!$offer) { throw new RuntimeException('Angebot nicht gefunden.'); }
    \App\Services\OfferCompanyService::assertOfferBlocksAllowed($pdo, $offerId);
    $rows = \App\Services\OfferPdfDataService::rows($pdo, $offerId);
    $settings = [
        'margin_left'=>(float)offer_setting_value('pdf_margin_left_mm', '15'),
        'margin_right'=>(float)offer_setting_value('pdf_margin_right_mm', '15'),
        'margin_top'=>(float)offer_setting_value('pdf_margin_top_mm', '20'),
        'margin_bottom'=>(float)offer_setting_value('pdf_margin_bottom_mm', '20'),
        'font_family'=>offer_setting_value('pdf_font_family', 'Helvetica'),
        'font_size_base'=>(float)offer_setting_value('pdf_font_size_base', '10'),
        'font_size_heading'=>(float)offer_setting_value('pdf_font_size_heading', '16'),
    ];
    $letterheadPath = offer_setting_value('pdf_use_letterhead', '1') === '1' ? \App\Services\OfferCompanyService::letterheadPath($pdo, $offer) : null;
    if (!class_exists('\\Mpdf\\Mpdf')) { throw new RuntimeException('mPDF ist nicht verfügbar. Für den Mailversand mit PDF-Anhang wird mPDF benötigt.'); }
    $binary = \App\Services\OfferPdfGenerationService::render($pdo, $offer, $rows, $settings, $letterheadPath, current_user_id());
    $filename = 'angebot-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$offer['offer_number']) . '.pdf';
    return [$offer, $filename, $binary];
}


function wenzel_offer_pdf_archive_event_label(string $event): string {
    return match ($event) {
        'approved' => 'Freigabe',
        'sent' => 'Versand',
        'accepted' => 'Annahme durch Kunden',
        default => ucfirst($event),
    };
}

function wenzel_offer_pdf_archive_root(): string {
    return dirname(__DIR__).'/storage/offer_pdf_archive';
}

function wenzel_offer_archive_pdf_snapshot(PDO $pdo, int $offerId, string $event, ?string $pdfBinary = null, ?string $sourceFilename = null): array {
    $event = in_array($event, ['approved','sent','accepted'], true) ? $event : 'snapshot';
    if ($offerId <= 0) { throw new RuntimeException('Angebot für PDF-Archiv fehlt.'); }
    if ($pdfBinary === null) {
        [$offer, $sourceFilenameGenerated, $pdfBinary] = wenzel_offer_pdf_binary_for_mail($offerId);
        if ($sourceFilename === null || trim($sourceFilename) === '') { $sourceFilename = $sourceFilenameGenerated; }
    } else {
        $st = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
        $st->execute([':id'=>$offerId]);
        $offer = $st->fetch();
        if (!$offer) { throw new RuntimeException('Angebot für PDF-Archiv nicht gefunden.'); }
    }
    if (!is_string($pdfBinary) || !str_starts_with($pdfBinary, '%PDF')) { throw new RuntimeException('PDF-Archivstand ist ungültig.'); }
    if (!db_table_exists($pdo, 'offer_documents')) { throw new RuntimeException('Tabelle offer_documents fehlt. Migrationen ausführen.'); }

    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna'));
    $offerNo = preg_replace('/[^A-Za-z0-9_-]+/', '-', trim((string)($offer['offer_number'] ?? ('offer-'.$offerId)))) ?: ('offer-'.$offerId);
    $hash = hash('sha256', $pdfBinary);
    $dir = wenzel_offer_pdf_archive_root().'/'.$now->format('Y/m').'/'.$offerId;
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) { throw new RuntimeException('PDF-Archivverzeichnis konnte nicht angelegt werden.'); }
    // Zufälliger Suffix verhindert selbst bei identischem PDF und gleicher Sekunde ein Überschreiben.
    // Archivstände sind append-only; ein vorhandener Originalstand darf niemals ersetzt werden.
    $filename = $offerNo.'_'.$event.'_'.$now->format('Y-m-d_H-i-s').'_'.substr($hash, 0, 12).'_'.bin2hex(random_bytes(3)).'.pdf';
    $absolute = $dir.'/'.$filename;
    if (file_exists($absolute)) { throw new RuntimeException('PDF-Archivstand existiert bereits und wird nicht überschrieben.'); }
    $tmp = $absolute.'.tmp-'.bin2hex(random_bytes(5));
    if (@file_put_contents($tmp, $pdfBinary, LOCK_EX) !== strlen($pdfBinary)) { @unlink($tmp); throw new RuntimeException('PDF-Archivstand konnte nicht geschrieben werden.'); }
    @chmod($tmp, 0440);
    if (!@rename($tmp, $absolute)) { @unlink($tmp); throw new RuntimeException('PDF-Archivstand konnte nicht finalisiert werden.'); }

    $relative = 'storage/offer_pdf_archive/'.$now->format('Y/m').'/'.$offerId.'/'.$filename;
    try {
        $cols = db_table_columns($pdo, 'offer_documents');
        foreach (['archive_event','offer_status_snapshot','sha256','archived_at','is_immutable'] as $requiredArchiveColumn) {
            if (!isset($cols[$requiredArchiveColumn])) {
                throw new RuntimeException('Migration 174_offer_pdf_archives.sql wurde noch nicht vollständig ausgeführt.');
            }
        }
        $data = [
            'offer_id'=>$offerId,
            'document_type'=>'pdf',
            'file_name'=>$filename,
            'file_path'=>$relative,
            'mime_type'=>'application/pdf',
            'file_size'=>strlen($pdfBinary),
            'created_by'=>current_user_id(),
        ];
        if (isset($cols['archive_event'])) { $data['archive_event']=$event; }
        if (isset($cols['offer_status_snapshot'])) { $data['offer_status_snapshot']=(string)($offer['status'] ?? ''); }
        if (isset($cols['sha256'])) { $data['sha256']=$hash; }
        if (isset($cols['archived_at'])) { $data['archived_at']=$now->format('Y-m-d H:i:s'); }
        if (isset($cols['is_immutable'])) { $data['is_immutable']=1; }
        $keys = array_values(array_intersect(array_keys($data), array_keys($cols)));
        $sqlCols=[]; $sqlVals=[]; $params=[];
        foreach ($keys as $key) { $sqlCols[]='`'.$key.'`'; $sqlVals[]=':'.$key; $params[':'.$key]=$data[$key]; }
        if (isset($cols['created_at'])) { $sqlCols[]='`created_at`'; $sqlVals[]='NOW()'; }
        $pdo->prepare('INSERT INTO offer_documents ('.implode(',',$sqlCols).') VALUES ('.implode(',',$sqlVals).')')->execute($params);
        $documentId=(int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        @unlink($absolute);
        throw $e;
    }
    Audit::log('offer.pdf.archived', current_user_id(), 'offer', (string)$offerId, ['event'=>$event,'file'=>$relative,'sha256'=>$hash,'size'=>strlen($pdfBinary)]);
    return ['id'=>$documentId,'file_name'=>$filename,'file_path'=>$relative,'sha256'=>$hash,'size'=>strlen($pdfBinary),'event'=>$event,'archived_at'=>$now->format('Y-m-d H:i:s')];
}

function wenzel_offer_pdf_archives(PDO $pdo, int $offerId): array {
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_documents')) { return []; }
    try {
        $cols = db_table_columns($pdo, 'offer_documents');
        if (!isset($cols['archive_event'])) { return []; }
        $order = isset($cols['archived_at']) ? 'COALESCE(archived_at,created_at)' : 'created_at';
        $st=$pdo->prepare('SELECT * FROM offer_documents WHERE offer_id=:id AND document_type="pdf" AND archive_event IS NOT NULL ORDER BY '.$order.' DESC,id DESC');
        $st->execute([':id'=>$offerId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) { return []; }
}

function wenzel_offer_pdf_archive_count(PDO $pdo, int $offerId): int {
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_documents')) { return 0; }
    try {
        $cols = db_table_columns($pdo, 'offer_documents');
        if (!isset($cols['archive_event'])) { return 0; }
        $st = $pdo->prepare('SELECT COUNT(*) FROM offer_documents WHERE offer_id=:id AND document_type="pdf" AND archive_event IS NOT NULL');
        $st->execute([':id'=>$offerId]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function wenzel_mail_address_list(string $csv): array {
    $out = [];
    foreach (preg_split('/[,;]+/', $csv) ?: [] as $mail) {
        $mail = trim($mail);
        if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $out[strtolower($mail)] = $mail;
        }
    }
    return array_values($out);
}

function wenzel_mail_build_mime_message(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $filename, string $pdfBinary, string $cc = '', string $bcc = '', bool $includeHeaders = true, bool $html = false): array {
    $boundary = '=_wenzel_' . bin2hex(random_bytes(12));
    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'From: ' . mb_encode_mimeheader($fromName ?: $fromEmail, 'UTF-8') . ' <' . $fromEmail . '>';
    $headers[] = 'To: ' . $to;
    if ($replyTo !== '') { $headers[] = 'Reply-To: ' . $replyTo; }
    if ($cc !== '') { $headers[] = 'Cc: ' . $cc; }
    if ($bcc !== '' && $includeHeaders) { $headers[] = 'Bcc: ' . $bcc; }
    $headers[] = 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8');
    $headers[] = 'Date: ' . date('r');
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $message = '';
    if ($includeHeaders) {
        $message .= implode("\r\n", $headers) . "\r\n";
    } else {
        $bodyHeaders = $headers;
        $bodyHeaders = array_values(array_filter($bodyHeaders, static fn($h) => !str_starts_with($h, 'Bcc: ')));
        $message .= implode("\r\n", $bodyHeaders) . "\r\n";
    }
    $message .= "\r\n";
    $message .= '--'.$boundary."\r\n";
    $message .= 'Content-Type: '.($html ? 'text/html' : 'text/plain').'; charset=UTF-8'."\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$body."\r\n";
    $message .= '--'.$boundary."\r\n";
    $message .= 'Content-Type: application/pdf; name="'.addslashes($filename).'"' . "\r\n";
    $message .= 'Content-Transfer-Encoding: base64' . "\r\n";
    $message .= 'Content-Disposition: attachment; filename="'.addslashes($filename).'"' . "\r\n\r\n";
    $message .= chunk_split(base64_encode($pdfBinary)) . "\r\n";
    $message .= '--'.$boundary.'--' . "\r\n";
    return [$headers, $message];
}

function wenzel_smtp_read($socket): string {
    $data = '';
    while (!feof($socket)) {
        $line = fgets($socket, 2048);
        if ($line === false) { break; }
        $data .= $line;
        if (preg_match('/^\d{3}\s/', $line)) { break; }
    }
    return $data;
}

function wenzel_smtp_command($socket, string $command, array $expectedCodes = ['250']): string {
    fwrite($socket, $command . "\r\n");
    $response = wenzel_smtp_read($socket);
    $code = substr($response, 0, 3);
    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException('SMTP-Fehler bei "'.$command.'": '.trim($response));
    }
    return $response;
}

function wenzel_send_mail_smtp(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $filename, string $pdfBinary, string $cc = '', string $bcc = '', bool $html = false): bool {
    $host = trim((string)offer_setting_value('offer_mail_smtp_host', ''));
    $port = (int)offer_setting_value('offer_mail_smtp_port', '587');
    $encryption = trim((string)offer_setting_value('offer_mail_smtp_encryption', 'tls'));
    $username = trim((string)offer_setting_value('offer_mail_smtp_username', ''));
    $password = (string)offer_setting_value('offer_mail_smtp_password', '');
    $timeout = max(5, (int)offer_setting_value('offer_mail_smtp_timeout', '20'));
    $helo = trim((string)offer_setting_value('offer_mail_smtp_helo', 'wenzel.auxilium.at')) ?: 'localhost';

    if ($host === '') { throw new RuntimeException('SMTP-Host ist nicht gesetzt.'); }
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('SMTP-Absenderadresse ist ungültig.'); }

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0; $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$socket) { throw new RuntimeException('SMTP-Verbindung fehlgeschlagen: '.$errstr.' ('.$errno.')'); }
    stream_set_timeout($socket, $timeout);

    try {
        $greeting = wenzel_smtp_read($socket);
        if (substr($greeting, 0, 3) !== '220') { throw new RuntimeException('SMTP-Server meldet keinen 220-Gruß: '.trim($greeting)); }
        wenzel_smtp_command($socket, 'EHLO '.$helo, ['250']);
        if ($encryption === 'tls') {
            wenzel_smtp_command($socket, 'STARTTLS', ['220']);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP STARTTLS konnte nicht aktiviert werden.');
            }
            wenzel_smtp_command($socket, 'EHLO '.$helo, ['250']);
        }
        if ($username !== '' || $password !== '') {
            wenzel_smtp_command($socket, 'AUTH LOGIN', ['334']);
            wenzel_smtp_command($socket, base64_encode($username), ['334']);
            wenzel_smtp_command($socket, base64_encode($password), ['235']);
        }

        [, $message] = wenzel_mail_build_mime_message($to, $subject, $body, $fromEmail, $fromName, $replyTo, $filename, $pdfBinary, $cc, $bcc, false, $html);
        $recipients = array_merge(wenzel_mail_address_list($to), wenzel_mail_address_list($cc), wenzel_mail_address_list($bcc));
        $recipients = array_values(array_unique($recipients));
        if (!$recipients) { throw new RuntimeException('Keine gültigen SMTP-Empfänger.'); }

        wenzel_smtp_command($socket, 'MAIL FROM:<'.$fromEmail.'>', ['250']);
        foreach ($recipients as $recipient) {
            wenzel_smtp_command($socket, 'RCPT TO:<'.$recipient.'>', ['250','251']);
        }
        wenzel_smtp_command($socket, 'DATA', ['354']);
        $smtpMessage = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $message));
        $smtpMessage = str_replace("\n", "\r\n", $smtpMessage);
        fwrite($socket, $smtpMessage . "\r\n.\r\n");
        $response = wenzel_smtp_read($socket);
        if (!in_array(substr($response,0,3), ['250'], true)) {
            throw new RuntimeException('SMTP DATA wurde nicht angenommen: '.trim($response));
        }
        @wenzel_smtp_command($socket, 'QUIT', ['221','250']);
        fclose($socket);
        return true;
    } catch (Throwable $e) {
        @fwrite($socket, "QUIT\r\n");
        @fclose($socket);
        throw $e;
    }
}


function wenzel_offer_setting_type(string $type): string {
    $type = strtolower(trim($type));
    // Bestehende Installationen haben offer_settings.setting_type oft noch als ENUM('text','number','bool','json').
    // Deshalb niemals UI-Typen wie email/select/password/textarea/boolean direkt speichern.
    if ($type === 'boolean') { return 'bool'; }
    if (in_array($type, ['text','number','bool','json'], true)) { return $type; }
    return 'text';
}

function wenzel_offer_setting_save(string $key, string $value, string $type = 'text', string $label = '', string $description = ''): void {
    $pdo = Database::pdo();
    if (!db_table_exists($pdo, 'offer_settings')) { return; }
    $stmt = $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at)
        VALUES (:k,:v,:t,:l,:d,1,NOW(),NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), setting_type=VALUES(setting_type), label=VALUES(label), description=VALUES(description), updated_at=NOW()');
    $stmt->execute([':k'=>$key, ':v'=>$value, ':t'=>wenzel_offer_setting_type($type), ':l'=>($label ?: $key), ':d'=>$description]);
}

function wenzel_m365_tenant(): string {
    $tenant = trim((string)offer_setting_value('offer_mail_m365_tenant_hint', 'common'));
    return $tenant !== '' ? rawurlencode($tenant) : 'common';
}

function wenzel_m365_redirect_uri(): string {
    $base = trim((string)offer_setting_value('app_url', ''));
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base = $scheme . '://' . $host;
    }
    return rtrim($base, '/') . '/admin/settings/mail/oauth/callback';
}

function wenzel_m365_scope(): string {
    return 'openid email offline_access User.Read Mail.Send Mail.Send.Shared';
}

function wenzel_http_post_form(string $url, array $data): array {
    if (!function_exists('curl_init')) { throw new RuntimeException('PHP-cURL ist für Microsoft Graph OAuth erforderlich.'); }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT => 30,
    ]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    if ($body === false) { throw new RuntimeException('OAuth-HTTP-Fehler: '.$error); }
    $json = json_decode((string)$body, true);
    if (!is_array($json)) { throw new RuntimeException('OAuth-Antwort ist kein gültiges JSON: '.mb_substr((string)$body,0,500)); }
    if ($status < 200 || $status >= 300) {
        $msg = (string)($json['error_description'] ?? $json['error']['message'] ?? $json['error'] ?? 'Microsoft OAuth Fehler');
        throw new RuntimeException('Microsoft OAuth Fehler: '.$msg);
    }
    return $json;
}

function wenzel_graph_request(string $method, string $url, string $accessToken, ?array $payload = null): array {
    if (!function_exists('curl_init')) { throw new RuntimeException('PHP-cURL ist für Microsoft Graph erforderlich.'); }
    $timeout=30;
    $deadline=$GLOBALS['wenzel_graph_request_deadline']??null;
    if(is_numeric($deadline)){
        $remaining=(float)$deadline-microtime(true);
        if($remaining<=0)throw new RuntimeException('Zeitbudget des Kalender-Cronlaufs ausgeschöpft; Fortsetzung beim nächsten Lauf.');
        $timeout=max(1,min(30,(int)ceil($remaining)));
    }
    $headers = ['Authorization: Bearer '.$accessToken, 'Accept: application/json'];
    if (strpos($url, '/events') !== false || strpos($url, '/calendar') !== false || strpos($url, '/calendars') !== false) {
        $headers[] = 'Prefer: outlook.timezone="'.wenzel_lead_graph_timezone_name().'"';
    }
    static $ch = null;
    if ($ch === null) { $ch = curl_init(); } else { curl_reset($ch); }
    if ($ch === false) { $ch = null; throw new RuntimeException('Microsoft Graph konnte keine HTTP-Verbindung initialisieren.'); }
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => strtoupper($method), CURLOPT_CONNECTTIMEOUT => min(8,$timeout), CURLOPT_TIMEOUT => $timeout]);
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    if ($body === false) { throw new RuntimeException('Graph-HTTP-Fehler: '.$error); }
    if ($status < 200 || $status >= 300) {
        $json = json_decode((string)$body, true);
        $msg = is_array($json) ? (string)($json['error']['message'] ?? $json['error_description'] ?? $body) : (string)$body;
        throw new RuntimeException('Microsoft Graph Fehler: '.$msg);
    }
    if (trim((string)$body) === '') { return []; }
    $json = json_decode((string)$body, true);
    return is_array($json) ? $json : [];
}

function wenzel_graph_request_multi_get(array $urls, string $accessToken): array {
    if (!$urls) { return []; }
    if (!function_exists('curl_multi_init')) {
        $out = [];
        foreach ($urls as $key => $url) {
            try { $out[$key] = ['ok'=>true, 'data'=>wenzel_graph_request('GET', $url, $accessToken)]; }
            catch (Throwable $e) { $out[$key] = ['ok'=>false, 'error'=>$e->getMessage()]; }
        }
        return $out;
    }
    $headers = ['Authorization: Bearer '.$accessToken, 'Accept: application/json'];
    $mh = curl_multi_init();
    if ($mh === false) {
        $out = [];
        foreach ($urls as $key => $url) {
            try { $out[$key] = ['ok'=>true, 'data'=>wenzel_graph_request('GET', $url, $accessToken)]; }
            catch (Throwable $e) { $out[$key] = ['ok'=>false, 'error'=>$e->getMessage()]; }
        }
        return $out;
    }
    $handles = [];
    foreach ($urls as $key => $url) {
        $ch = curl_init($url);
        if ($ch === false) { $handles[$key] = null; continue; }
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPGET => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
    }
    $running = null;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) {
            $selected = curl_multi_select($mh, 1.0);
            if ($selected === -1) { usleep(1000); }
        }
    } while ($running > 0 && $status === CURLM_OK);
    $out = [];
    foreach ($handles as $key => $ch) {
        if ($ch === null) { $out[$key] = ['ok'=>false, 'error'=>'Microsoft Graph konnte keine parallele HTTP-Verbindung initialisieren.']; continue; }
        $body = curl_multi_getcontent($ch);
        $httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_multi_remove_handle($mh, $ch);
        if ($body === false || $body === null) { $out[$key] = ['ok'=>false, 'error'=>'Graph-HTTP-Fehler: '.$error]; continue; }
        if ($httpStatus < 200 || $httpStatus >= 300) {
            $json = json_decode((string)$body, true);
            $msg = is_array($json) ? (string)($json['error']['message'] ?? $json['error_description'] ?? $body) : (string)$body;
            $out[$key] = ['ok'=>false, 'error'=>'Microsoft Graph Fehler: '.$msg];
            continue;
        }
        $json = trim((string)$body) === '' ? [] : json_decode((string)$body, true);
        $out[$key] = ['ok'=>true, 'data'=>is_array($json) ? $json : []];
    }
    curl_multi_close($mh);
    return $out;
}

function wenzel_graph_request_raw(string $url, string $accessToken, string $accept='application/octet-stream'): string {
    if (!function_exists('curl_init')) { throw new RuntimeException('PHP-cURL ist für Microsoft Graph erforderlich.'); }
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPGET=>true,CURLOPT_TIMEOUT=>60,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$accessToken,'Accept: '.$accept]]);
    $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);
    if($body===false){throw new RuntimeException('Graph-HTTP-Fehler: '.$error);}
    if($status<200||$status>=300){throw new RuntimeException('Microsoft Graph MIME-Export fehlgeschlagen (HTTP '.$status.').');}
    if((string)$body===''){throw new RuntimeException('Microsoft Graph hat eine leere MIME-Datei geliefert.');}
    return (string)$body;
}

function wenzel_offer_store_source_mail(PDO $pdo,int $offerId,string $mime,string $subject=''): array {
    if($offerId<1||$mime===''){throw new RuntimeException('Originalmail kann nicht gespeichert werden.');}
    if(!db_table_exists($pdo,'offer_documents')){throw new RuntimeException('Tabelle offer_documents fehlt.');}
    $now=new DateTimeImmutable('now',new DateTimeZone('Europe/Vienna'));
    $safeSubject=preg_replace('/[^A-Za-z0-9ÄÖÜäöüß_-]+/u','-',trim($subject)) ?: 'Kundenmail';
    $safeSubject=trim(mb_substr($safeSubject,0,80,'UTF-8'),'-_');
    $hash=hash('sha256',$mime);$filename=$now->format('Ymd-His').'-'.$safeSubject.'-'.substr($hash,0,10).'.eml';
    $relative='storage/offer_mail_originals/'.$now->format('Y/m').'/'.$offerId.'/'.$filename;
    $absolute=dirname(__DIR__).'/'.$relative;$dir=dirname($absolute);
    if(!is_dir($dir)&&!@mkdir($dir,0770,true)&&!is_dir($dir)){throw new RuntimeException('Ablageordner für Originalmails konnte nicht erstellt werden.');}
    $tmp=$absolute.'.tmp-'.bin2hex(random_bytes(5));
    if(file_put_contents($tmp,$mime,LOCK_EX)!==strlen($mime)){@unlink($tmp);throw new RuntimeException('Originalmail konnte nicht vollständig geschrieben werden.');}
    if(!@rename($tmp,$absolute)){@unlink($tmp);throw new RuntimeException('Originalmail konnte nicht finalisiert werden.');}
    try{
        $cols=db_table_columns($pdo,'offer_documents');
        $data=['offer_id'=>$offerId,'document_type'=>'attachment','file_name'=>$filename,'file_path'=>$relative,'mime_type'=>'message/rfc822','file_size'=>strlen($mime),'sha256'=>$hash,'is_immutable'=>1,'created_by'=>(int)(current_user_id() ?: 0) ?: null];
        $keys=array_values(array_intersect(array_keys($data),array_keys($cols)));$sqlCols=[];$sqlVals=[];$params=[];
        foreach($keys as $key){$sqlCols[]='`'.$key.'`';$sqlVals[]=':'.$key;$params[':'.$key]=$data[$key];}
        if(isset($cols['created_at'])){$sqlCols[]='`created_at`';$sqlVals[]='NOW()';}
        $pdo->prepare('INSERT INTO offer_documents ('.implode(',',$sqlCols).') VALUES ('.implode(',',$sqlVals).')')->execute($params);
        return ['id'=>(int)$pdo->lastInsertId(),'file_name'=>$filename,'file_path'=>$relative,'sha256'=>$hash,'size'=>strlen($mime)];
    }catch(Throwable $e){@unlink($absolute);throw $e;}
}

function wenzel_m365_exchange_code(string $code): array {
    $clientId = trim((string)offer_setting_value('offer_mail_m365_client_id', ''));
    $clientSecret = wenzel_offer_mail_m365_client_secret();
    if ($clientId === '' || $clientSecret === '') { throw new RuntimeException('Client ID und Client Secret müssen gespeichert sein.'); }
    return wenzel_http_post_form('https://login.microsoftonline.com/'.wenzel_m365_tenant().'/oauth2/v2.0/token', [
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => wenzel_m365_redirect_uri(),
        'scope' => wenzel_m365_scope(),
    ]);
}

function wenzel_m365_refresh_token(): string {
    $clientId = trim((string)offer_setting_value('offer_mail_m365_client_id', ''));
    $clientSecret = wenzel_offer_mail_m365_client_secret();
    $refresh = (string)offer_setting_value('offer_mail_m365_refresh_token', '');
    if ($clientId === '' || $clientSecret === '' || $refresh === '') { throw new RuntimeException('Microsoft Graph OAuth ist nicht vollständig verbunden.'); }
    $token = wenzel_http_post_form('https://login.microsoftonline.com/'.wenzel_m365_tenant().'/oauth2/v2.0/token', [
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'grant_type' => 'refresh_token',
        'refresh_token' => $refresh,
        'scope' => wenzel_m365_scope(),
    ]);
    if (!empty($token['access_token'])) {
        wenzel_offer_setting_save('offer_mail_m365_access_token', (string)$token['access_token'], 'text', 'Microsoft Graph Access Token', 'Kurzlebiges Access Token.');
        wenzel_offer_setting_save('offer_mail_m365_token_expires_at', (string)(time() + (int)($token['expires_in'] ?? 3600) - 120), 'number', 'Microsoft Graph Token läuft ab', 'Unix timestamp.');
    }
    if (!empty($token['refresh_token'])) {
        wenzel_offer_setting_save('offer_mail_m365_refresh_token', (string)$token['refresh_token'], 'text', 'Microsoft Graph Refresh Token', 'Refresh Token für Systemmail-Adresse.');
    }
    return (string)($token['access_token'] ?? '');
}

function wenzel_m365_access_token(): string {
    $token = (string)offer_setting_value('offer_mail_m365_access_token', '');
    $expires = (int)offer_setting_value('offer_mail_m365_token_expires_at', '0');
    if ($token !== '' && $expires > time() + 60) { return $token; }
    return wenzel_m365_refresh_token();
}

function wenzel_graph_recipients(string $csv): array {
    $out = [];
    foreach (wenzel_mail_address_list($csv) as $email) {
        $out[] = ['emailAddress' => ['address' => $email]];
    }
    return $out;
}

function wenzel_send_mail_graph_text(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null): bool {
    $connected = trim((string)offer_setting_value('offer_mail_m365_connected_email', ''));
    if ($m365Sender === null && $connected === '') { throw new RuntimeException('Microsoft Graph ist nicht verbunden. Bitte Systemmail-Adresse verbinden.'); }
    $message = [
        'subject' => $subject,
        'body' => ['contentType' => ($html ? 'HTML' : 'Text'), 'content' => $body],
        'toRecipients' => wenzel_graph_recipients($to),
        'ccRecipients' => wenzel_graph_recipients($cc),
        'bccRecipients' => wenzel_graph_recipients($bcc),
    ];
    wenzel_graph_apply_sender($message, $fromEmail, $fromName, $replyTo);
    if($m365Sender!==null)return wenzel_m365_graph_send_message($message,$m365Sender);
    wenzel_graph_request('POST', 'https://graph.microsoft.com/v1.0/me/sendMail', wenzel_m365_access_token(), ['message'=>$message, 'saveToSentItems'=>true]);
    return true;
}

function wenzel_send_mail_graph_pdf(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $filename, string $pdfBinary, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null): bool {
    $connected = trim((string)offer_setting_value('offer_mail_m365_connected_email', ''));
    if ($m365Sender === null && $connected === '') { throw new RuntimeException('Microsoft Graph ist nicht verbunden. Bitte Systemmail-Adresse verbinden.'); }
    $message = [
        'subject' => $subject,
        'body' => ['contentType' => ($html ? 'HTML' : 'Text'), 'content' => $body],
        'toRecipients' => wenzel_graph_recipients($to),
        'ccRecipients' => wenzel_graph_recipients($cc),
        'bccRecipients' => wenzel_graph_recipients($bcc),
        'attachments' => [[
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'name' => $filename,
            'contentType' => 'application/pdf',
            'contentBytes' => base64_encode($pdfBinary),
        ]],
    ];
    wenzel_graph_apply_sender($message, $fromEmail, $fromName, $replyTo);
    if($m365Sender!==null)return wenzel_m365_graph_send_message($message,$m365Sender);
    wenzel_graph_request('POST', 'https://graph.microsoft.com/v1.0/me/sendMail', wenzel_m365_access_token(), ['message'=>$message, 'saveToSentItems'=>true]);
    return true;
}

function wenzel_send_mail_with_pdf(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $filename, string $pdfBinary, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null): bool {
    [$body, $html] = wenzel_prepare_system_mail_body($subject, $body, $html);
    $transport = offer_setting_value('offer_mail_transport', 'php_mail');
    if ($m365Sender !== null || $transport === 'microsoft_graph_system' || $transport === 'microsoft_graph_delegated') {
        return wenzel_send_mail_graph_pdf($to, $subject, $body, $fromEmail, $fromName, $replyTo, $filename, $pdfBinary, $cc, $bcc, $html, $m365Sender);
    }
    if ($transport === 'smtp') {
        return wenzel_send_mail_smtp($to, $subject, $body, $fromEmail, $fromName, $replyTo, $filename, $pdfBinary, $cc, $bcc, $html);
    }
    [$headers, $message] = wenzel_mail_build_mime_message($to, $subject, $body, $fromEmail, $fromName, $replyTo, $filename, $pdfBinary, $cc, $bcc, true, $html);
    // mail() bekommt Subject separat; Subject-Header wird daher entfernt, um Doppelheader zu vermeiden.
    $headers = array_values(array_filter($headers, static fn($h) => !str_starts_with($h, 'Subject: ') && !str_starts_with($h, 'To: ')));
    return mail($to, mb_encode_mimeheader($subject, 'UTF-8'), preg_replace('/^.*?\r\n\r\n/s', '', $message, 1), implode("\r\n", $headers));
}

function wenzel_mail_build_text_message(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $cc = '', string $bcc = '', bool $includeHeaders = true, bool $html = false): array {
    $headers = [];
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'From: ' . mb_encode_mimeheader($fromName ?: $fromEmail, 'UTF-8') . ' <' . $fromEmail . '>';
    $headers[] = 'To: ' . $to;
    if ($replyTo !== '') { $headers[] = 'Reply-To: ' . $replyTo; }
    if ($cc !== '') { $headers[] = 'Cc: ' . $cc; }
    if ($bcc !== '' && $includeHeaders) { $headers[] = 'Bcc: ' . $bcc; }
    $headers[] = 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8');
    $headers[] = 'Date: ' . date('r');
    $headers[] = 'Content-Type: '.($html ? 'text/html' : 'text/plain').'; charset=UTF-8';
    $headers[] = 'Content-Transfer-Encoding: 8bit';
    $message = ($includeHeaders ? implode("\r\n", $headers) . "\r\n\r\n" : implode("\r\n", array_values(array_filter($headers, static fn($h) => !str_starts_with($h, 'Bcc: ')))) . "\r\n\r\n") . $body . "\r\n";
    return [$headers, $message];
}

function wenzel_send_mail_smtp_text(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $cc = '', string $bcc = '', bool $html = false): bool {
    $host = trim((string)offer_setting_value('offer_mail_smtp_host', ''));
    $port = (int)offer_setting_value('offer_mail_smtp_port', '587');
    $encryption = trim((string)offer_setting_value('offer_mail_smtp_encryption', 'tls'));
    $username = trim((string)offer_setting_value('offer_mail_smtp_username', ''));
    $password = (string)offer_setting_value('offer_mail_smtp_password', '');
    $timeout = max(5, (int)offer_setting_value('offer_mail_smtp_timeout', '20'));
    $helo = trim((string)offer_setting_value('offer_mail_smtp_helo', 'wenzel.auxilium.at')) ?: 'localhost';

    if ($host === '') { throw new RuntimeException('SMTP-Host ist nicht gesetzt.'); }
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('SMTP-Absenderadresse ist ungültig.'); }

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0; $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$socket) { throw new RuntimeException('SMTP-Verbindung fehlgeschlagen: '.$errstr.' ('.$errno.')'); }
    stream_set_timeout($socket, $timeout);

    try {
        $greeting = wenzel_smtp_read($socket);
        if (substr($greeting, 0, 3) !== '220') { throw new RuntimeException('SMTP-Server meldet keinen 220-Gruß: '.trim($greeting)); }
        wenzel_smtp_command($socket, 'EHLO '.$helo, ['250']);
        if ($encryption === 'tls') {
            wenzel_smtp_command($socket, 'STARTTLS', ['220']);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP STARTTLS konnte nicht aktiviert werden.');
            }
            wenzel_smtp_command($socket, 'EHLO '.$helo, ['250']);
        }
        if ($username !== '' || $password !== '') {
            wenzel_smtp_command($socket, 'AUTH LOGIN', ['334']);
            wenzel_smtp_command($socket, base64_encode($username), ['334']);
            wenzel_smtp_command($socket, base64_encode($password), ['235']);
        }
        [, $message] = wenzel_mail_build_text_message($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, false, $html);
        $recipients = array_merge(wenzel_mail_address_list($to), wenzel_mail_address_list($cc), wenzel_mail_address_list($bcc));
        if (!$recipients) { throw new RuntimeException('Keine gültigen Empfänger für SMTP-Testmail.'); }
        wenzel_smtp_command($socket, 'MAIL FROM:<'.$fromEmail.'>', ['250']);
        foreach ($recipients as $recipient) {
            wenzel_smtp_command($socket, 'RCPT TO:<'.$recipient.'>', ['250','251']);
        }
        wenzel_smtp_command($socket, 'DATA', ['354']);
        $smtpMessage = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $message));
        $smtpMessage = str_replace("\n", "\r\n", $smtpMessage);
        fwrite($socket, $smtpMessage . "\r\n.\r\n");
        $response = wenzel_smtp_read($socket);
        if (!in_array(substr($response, 0, 3), ['250'], true)) { throw new RuntimeException('SMTP DATA fehlgeschlagen: '.trim($response)); }
        @wenzel_smtp_command($socket, 'QUIT', ['221','250']);
        fclose($socket);
        return true;
    } catch (Throwable $e) {
        @fclose($socket);
        throw $e;
    }
}

function wenzel_send_mail_text(string $to, string $subject, string $body, string $fromEmail, string $fromName, string $replyTo, string $cc = '', string $bcc = '', bool $html = false, ?array $m365Sender = null): bool {
    [$body, $html] = wenzel_prepare_system_mail_body($subject, $body, $html);
    $transport = offer_setting_value('offer_mail_transport', 'php_mail');
    if ($m365Sender !== null || $transport === 'microsoft_graph_system' || $transport === 'microsoft_graph_delegated') {
        return wenzel_send_mail_graph_text($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, $html, $m365Sender);
    }
    if ($transport === 'smtp') {
        return wenzel_send_mail_smtp_text($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, $html);
    }
    [$headers, $message] = wenzel_mail_build_text_message($to, $subject, $body, $fromEmail, $fromName, $replyTo, $cc, $bcc, true, $html);
    $headers = array_values(array_filter($headers, static fn($h) => !str_starts_with($h, 'Subject: ') && !str_starts_with($h, 'To: ')));
    return mail($to, mb_encode_mimeheader($subject, 'UTF-8'), preg_replace('/^.*?\r\n\r\n/s', '', $message, 1), implode("\r\n", $headers));
}


function wenzel_absolute_admin_url(string $path): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'weconnect.wenzel-logistics.com');
    return $scheme . '://' . $host . $path;
}

function wenzel_user_invitation_schema_ensure(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS user_invitation_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        created_by INT UNSIGNED NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        sent_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_user_invitation_tokens_hash (token_hash),
        KEY idx_user_invitation_tokens_user (user_id),
        KEY idx_user_invitation_tokens_expires (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function wenzel_user_invitation_subject(array $user): string {
    return strtr((string)offer_setting_value('user_invitation_mail_subject', 'Ihr Zugang zum Wenzel Angebots- und Kalkulationstool'), [
        '{user.name}' => (string)($user['name'] ?? ''),
        '{user.email}' => (string)($user['email'] ?? ''),
        '{user.username}' => (string)($user['username'] ?? ''),
        '{invite.expires_days}' => (string)wenzel_user_invitation_expires_days(),
    ]);
}

function wenzel_user_invitation_expires_days(): int {
    return max(1, min(30, (int)offer_setting_value('user_invitation_expires_days', '3')));
}

function wenzel_user_invitation_template_sanitize(string $template): string {
    $template = trim($template);
    if ($template === '') { return ''; }
    $template = (string)preg_replace('/\[[^\]]+\]\((https?:\/\/[^)\s]+\/admin\/login\/invite\?token=[A-Za-z0-9_\-=]+)\)/u', '{invite.link}', $template);
    $template = (string)preg_replace('~https?://[^\s<>()]+/admin/login/invite\?token=[A-Za-z0-9_\-=]+~u', '{invite.link}', $template);
    return trim($template);
}

function wenzel_user_invitation_template_map(array $user, string $link): array {
    $expiresDays = wenzel_user_invitation_expires_days();
    return [
        '{user.name}' => (string)($user['name'] ?? ''),
        '{user.email}' => (string)($user['email'] ?? ''),
        '{user.username}' => (string)($user['username'] ?? ''),
        '{invite.link}' => $link,
        '{invite.expires_days}' => (string)$expiresDays,
        '{system.name}' => 'Wenzel Angebots- und Kalkulationstool',
    ];
}

function wenzel_user_invitation_body_html(array $user, string $link): string {
    $template = wenzel_user_invitation_template_sanitize((string)offer_setting_value('user_invitation_mail_body', "Hallo {user.name},\n\nfür Sie wurde ein Zugang zum Wenzel Angebots- und Kalkulationstool angelegt.\n\nBitte öffnen Sie folgenden Link und legen Sie Ihr Passwort fest:\n{invite.link}\n\nDer Link ist {invite.expires_days} Tage gültig.\n\nFreundliche Grüße\nWenzel Logistics"));
    $template = str_replace('Der Link ist 7 Tage gültig.', 'Der Link ist {invite.expires_days} Tage gültig.', $template);
    $template = wenzel_editorjs_apply_template_map($template, wenzel_user_invitation_template_map($user, $link));
    return wenzel_mail_body_with_eyebrow('<div style="'.wenzel_mail_base_style().'">'.wenzel_editorjs_to_html_mail($template).'</div>', wenzel_mail_template_eyebrow('user_invitation_mail_eyebrow'));
}

function wenzel_user_invitation_body(array $user, string $link): string {
    return wenzel_offer_mail_template_plain_from_html(wenzel_user_invitation_body_html($user, $link));
}

function wenzel_send_user_invitation(PDO $pdo, int $userId): void {
    wenzel_user_invitation_schema_ensure($pdo);
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id LIMIT 1');
    $stmt->execute([':id'=>$userId]);
    $user = $stmt->fetch();
    if (!$user) { throw new RuntimeException('Benutzer wurde nicht gefunden.'); }
    $email = trim((string)($user['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Benutzer hat keine gültige E-Mail-Adresse.'); }

    $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $tokenHash = hash('sha256', $rawToken);
    $expiresDays = wenzel_user_invitation_expires_days();
    $expiresAt = (new DateTimeImmutable('+'.$expiresDays.' days'))->format('Y-m-d H:i:s');
    $pdo->prepare('UPDATE user_invitation_tokens SET used_at=COALESCE(used_at, NOW()), updated_at=NOW() WHERE user_id=:uid AND used_at IS NULL')
        ->execute([':uid'=>$userId]);
    $pdo->prepare('INSERT INTO user_invitation_tokens (user_id, token_hash, created_by, expires_at, sent_at, created_at, updated_at) VALUES (:uid,:hash,:created_by,:expires_at,NOW(),NOW(),NOW())')
        ->execute([':uid'=>$userId, ':hash'=>$tokenHash, ':created_by'=>current_user_id(), ':expires_at'=>$expiresAt]);

    if ((string)($user['status'] ?? '') !== 'active') {
        $pdo->prepare('UPDATE users SET status="invited", force_password_change=1, updated_at=NOW() WHERE id=:id')->execute([':id'=>$userId]);
    } else {
        $pdo->prepare('UPDATE users SET force_password_change=1, updated_at=NOW() WHERE id=:id')->execute([':id'=>$userId]);
    }

    $link = wenzel_absolute_admin_url('/admin/login/invite?token=' . rawurlencode($rawToken));
    $subject = wenzel_user_invitation_subject($user);
    $body = wenzel_user_invitation_body_html($user, $link);
    $fromEmail = trim((string)offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com'));
    $fromName = trim((string)offer_setting_value('offer_mail_from_name', 'Wenzel Logistics'));
    $replyTo = wenzel_offer_default_reply_to(Auth::user() ?: []);
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Technische Absenderadresse ist nicht korrekt gesetzt.'); }
    if (!wenzel_send_mail_text($email, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', true)) { throw new RuntimeException('Mailversand wurde nicht bestätigt.'); }
    Audit::log('user.invitation.sent', current_user_id(), 'user', (string)$userId, ['email'=>$email, 'expires_at'=>$expiresAt]);
}

/**
 * Best-effort OS/Browser-Erkennung aus dem User-Agent-String fuer die
 * Geraete-Uebersicht. Rein heuristisch (Substring-Matching auf bekannte
 * Muster) - der User-Agent kann grundsaetzlich gefaelscht sein, dient hier
 * nur als zusaetzlicher Kontext fuer die Admin-Einschaetzung, nicht als
 * Sicherheitsmerkmal.
 */
function wenzel_user_agent_label(?string $ua): string {
    $ua = (string)$ua;
    if ($ua === '') { return 'Unbekannt'; }

    if (preg_match('/iPhone/i', $ua)) { $os = 'iOS'; }
    elseif (preg_match('/iPad/i', $ua)) { $os = 'iPadOS'; }
    elseif (preg_match('/Android/i', $ua)) { $os = 'Android'; }
    elseif (preg_match('/Windows NT/i', $ua)) { $os = 'Windows'; }
    elseif (preg_match('/Macintosh|Mac OS X/i', $ua)) { $os = 'macOS'; }
    elseif (preg_match('/Linux/i', $ua)) { $os = 'Linux'; }
    else { $os = 'Unbekanntes OS'; }

    if (preg_match('/EdgA?\//i', $ua)) { $browser = 'Edge'; }
    elseif (preg_match('/OPR\/|Opera/i', $ua)) { $browser = 'Opera'; }
    elseif (preg_match('/CriOS\//i', $ua)) { $browser = 'Chrome'; }
    elseif (preg_match('/FxiOS\//i', $ua)) { $browser = 'Firefox'; }
    elseif (preg_match('/Chrome\//i', $ua)) { $browser = 'Chrome'; }
    elseif (preg_match('/Firefox\//i', $ua)) { $browser = 'Firefox'; }
    elseif (preg_match('/Version\/.*Safari\//i', $ua)) { $browser = 'Safari'; }
    else { $browser = 'unbekannter Browser'; }

    return $os . ' · ' . $browser;
}

function wenzel_device_pairing_schema_ensure(PDO $pdo): void {
    if (!db_column_exists('users', 'device_pairing_required')) {
        try { $pdo->exec('ALTER TABLE users ADD COLUMN device_pairing_required TINYINT(1) NOT NULL DEFAULT 0 AFTER force_two_factor_setup'); } catch (Throwable) {}
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS device_pairing_invites (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL,
        device_label VARCHAR(150) NULL,
        created_by INT UNSIGNED NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        revoked_at DATETIME NULL,
        revoked_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_device_pairing_invites_hash (token_hash),
        KEY idx_device_pairing_invites_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $extraColumns = [
        'aaguid' => "ALTER TABLE user_webauthn_credentials ADD COLUMN aaguid CHAR(36) NULL AFTER device_type",
        'authenticator_attachment' => "ALTER TABLE user_webauthn_credentials ADD COLUMN authenticator_attachment VARCHAR(20) NULL AFTER aaguid",
        'user_agent' => "ALTER TABLE user_webauthn_credentials ADD COLUMN user_agent TEXT NULL AFTER transports",
        'registered_ip' => "ALTER TABLE user_webauthn_credentials ADD COLUMN registered_ip VARCHAR(45) NULL AFTER user_agent",
    ];
    foreach ($extraColumns as $column => $ddl) {
        if (!db_column_exists('user_webauthn_credentials', $column)) {
            try { $pdo->exec($ddl); } catch (Throwable) {}
        }
    }
}

function wenzel_create_device_pairing_invite(PDO $pdo, int $userId, string $deviceLabel = ''): string {
    wenzel_device_pairing_schema_ensure($pdo);
    $rawToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $tokenHash = hash('sha256', $rawToken);
    $expiresAt = (new DateTimeImmutable('+24 hours'))->format('Y-m-d H:i:s');
    $pdo->prepare('UPDATE device_pairing_invites SET revoked_at=COALESCE(revoked_at, NOW()), updated_at=NOW() WHERE user_id=:uid AND used_at IS NULL AND revoked_at IS NULL')
        ->execute([':uid' => $userId]);
    $pdo->prepare('INSERT INTO device_pairing_invites (user_id, token_hash, device_label, created_by, expires_at, created_at, updated_at) VALUES (:uid,:hash,:label,:created_by,:expires_at,NOW(),NOW())')
        ->execute([':uid' => $userId, ':hash' => $tokenHash, ':label' => $deviceLabel !== '' ? $deviceLabel : null, ':created_by' => current_user_id(), ':expires_at' => $expiresAt]);
    Audit::log('device.pairing_invite_created', current_user_id(), 'user', (string)$userId, ['expires_at' => $expiresAt, 'device_label' => $deviceLabel]);
    return wenzel_absolute_admin_url('/admin/device-pairing?token=' . rawurlencode($rawToken));
}

function wenzel_offer_portal_ready(PDO $pdo): bool {
    return db_column_exists('offers', 'public_access_token') && db_table_exists($pdo, 'offer_customer_actions');
}

function wenzel_offer_public_token(int $offerId): string {
    $pdo = Database::pdo();
    if ($offerId <= 0 || !db_column_exists('offers', 'public_access_token')) { return ''; }
    $stmt = $pdo->prepare('SELECT public_access_token FROM offers WHERE id=:id LIMIT 1');
    $stmt->execute([':id'=>$offerId]);
    $token = trim((string)$stmt->fetchColumn());
    if ($token !== '') { return $token; }
    for ($i=0; $i<8; $i++) {
        $token = bin2hex(random_bytes(24));
        try {
            $pdo->prepare('UPDATE offers SET public_access_token=:token, public_access_enabled=1, public_access_created_at=COALESCE(public_access_created_at,NOW()), updated_at=NOW() WHERE id=:id')->execute([':token'=>$token, ':id'=>$offerId]);
            return $token;
        } catch (Throwable) {}
    }
    return '';
}

function wenzel_public_base_url(): string {
    $configured = trim((string)Env::get('APP_URL', ''));
    if ($configured !== '') { return rtrim($configured, '/'); }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

function wenzel_offer_portal_url(int $offerId): string {
    $token = wenzel_offer_public_token($offerId);
    return $token !== '' ? wenzel_public_base_url() . '/angebot?token=' . rawurlencode($token) : '';
}

function wenzel_offer_by_public_token(string $token): ?array {
    $token = trim($token);
    if ($token === '' || strlen($token) < 32) { return null; }
    $pdo = Database::pdo();
    if (!db_column_exists('offers', 'public_access_token')) { return null; }
    $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.email AS customer_email, c.phone AS customer_phone, c.main_customer_number, cc.salutation AS contact_salutation, cc.title AS contact_title, cc.first_name AS contact_first_name, cc.last_name AS contact_last_name, cc.position AS contact_position, cc.department AS contact_department, cc.email AS contact_email, cc.phone AS contact_phone, cc.mobile AS contact_mobile FROM offers o JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.public_access_token=:token AND COALESCE(o.public_access_enabled,1)=1 LIMIT 1');
    $stmt->execute([':token'=>$token]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Protokolliert einen erfolgreich erzeugten PDF-Abruf über den öffentlichen
 * Angebotslink. Sensible Header (Cookie, Authorization) und der Zugriffstoken
 * werden absichtlich nicht übernommen.
 */
function wenzel_track_offer_public_pdf_access(array $offer, string $filename, int $fileSize): void {
    $offerId = (int)($offer['id'] ?? 0);
    if ($offerId <= 0) { return; }

    $pdo = Database::pdo();
    $statusBefore = trim((string)($offer['status'] ?? ''));
    $statusKey = wenzel_offer_status_key($statusBefore);
    $protectedStatuses = ['accepted', 'rejected', 'change_requested', 'expired', 'cancelled', 'archived', 'viewed'];
    $statusAfter = in_array($statusKey, $protectedStatuses, true) ? $statusBefore : 'downloaded';

    $sets = ['status=:status', 'updated_at=NOW()'];
    $updateParams = [':status'=>$statusAfter, ':id'=>$offerId];
    if (db_column_exists('offers', 'sent_at')) { $sets[] = 'sent_at=COALESCE(sent_at,NOW())'; }
    if (db_column_exists('offers', 'delivered_at')) { $sets[] = 'delivered_at=COALESCE(delivered_at,NOW())'; }
    if (db_column_exists('offers', 'downloaded_at')) { $sets[] = 'downloaded_at=NOW()'; }
    $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute($updateParams);

    $limit = static function(mixed $value, int $length): string {
        $value = trim((string)$value);
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    };
    $validIp = static function(mixed $value): string {
        $value = trim((string)$value);
        return filter_var($value, FILTER_VALIDATE_IP) ? $value : '';
    };
    $rawReferrer = $limit($_SERVER['HTTP_REFERER'] ?? '', 4000);
    $referrer = '';
    if ($rawReferrer !== '') {
        $referrerParts = parse_url($rawReferrer);
        if (is_array($referrerParts)) {
            $referrer = (isset($referrerParts['scheme']) ? $referrerParts['scheme'].'://' : '')
                .(string)($referrerParts['host'] ?? '')
                .(isset($referrerParts['port']) ? ':'.(int)$referrerParts['port'] : '')
                .(string)($referrerParts['path'] ?? '');
        }
    }
    $requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/angebot/download'), PHP_URL_PATH) ?: '/angebot/download');
    $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
    $proxyIp = $validIp($_SERVER['REMOTE_ADDR'] ?? '');
    $cfCountry = strtoupper($limit($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '', 2));
    if (!preg_match('/^[A-Z]{2}$/', $cfCountry)) { $cfCountry = ''; }

    $metadata = [
        'accept' => $limit($_SERVER['HTTP_ACCEPT'] ?? '', 1000),
        'accept_encoding' => $limit($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 255),
        'sec_ch_ua' => $limit($_SERVER['HTTP_SEC_CH_UA'] ?? '', 500),
        'sec_ch_ua_mobile' => $limit($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? '', 20),
        'sec_ch_ua_platform' => $limit($_SERVER['HTTP_SEC_CH_UA_PLATFORM'] ?? '', 100),
        'sec_fetch_site' => $limit($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', 50),
        'sec_fetch_mode' => $limit($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '', 50),
        'sec_fetch_dest' => $limit($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '', 50),
        'dnt' => $limit($_SERVER['HTTP_DNT'] ?? '', 10),
        'server_protocol' => $limit($_SERVER['SERVER_PROTOCOL'] ?? '', 30),
    ];
    $metadata = array_filter($metadata, static fn(string $value): bool => $value !== '');

    if (db_table_exists($pdo, 'offer_public_pdf_access_log')) {
        $stmt = $pdo->prepare('INSERT INTO offer_public_pdf_access_log
            (offer_id,customer_id,customer_contact_id,client_ip,proxy_ip,user_agent,accept_language,referrer,request_method,request_path,cf_ray,cf_country,filename,file_size,status_before,status_after,metadata_json,created_at)
            VALUES
            (:offer_id,:customer_id,:customer_contact_id,:client_ip,:proxy_ip,:user_agent,:accept_language,:referrer,:request_method,:request_path,:cf_ray,:cf_country,:filename,:file_size,:status_before,:status_after,:metadata_json,NOW())');
        $stmt->execute([
            ':offer_id'=>$offerId,
            ':customer_id'=>(int)($offer['customer_id'] ?? 0) ?: null,
            ':customer_contact_id'=>(int)($offer['customer_contact_id'] ?? 0) ?: null,
            ':client_ip'=>$clientIp !== '' ? $clientIp : null,
            ':proxy_ip'=>$proxyIp !== '' ? $proxyIp : null,
            ':user_agent'=>$limit($_SERVER['HTTP_USER_AGENT'] ?? '', 1000) ?: null,
            ':accept_language'=>$limit($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', 255) ?: null,
            ':referrer'=>$limit($referrer, 1000) ?: null,
            ':request_method'=>$limit($_SERVER['REQUEST_METHOD'] ?? 'GET', 10) ?: 'GET',
            ':request_path'=>$limit($requestPath, 255) ?: '/angebot/download',
            ':cf_ray'=>$limit($_SERVER['HTTP_CF_RAY'] ?? '', 100) ?: null,
            ':cf_country'=>$cfCountry !== '' ? $cfCountry : null,
            ':filename'=>$limit($filename, 255) ?: null,
            ':file_size'=>max(0, $fileSize),
            ':status_before'=>$statusBefore !== '' ? $limit($statusBefore, 40) : null,
            ':status_after'=>$limit($statusAfter, 40),
            ':metadata_json'=>$metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
    }

    Audit::log('offer.public_pdf.opened', null, 'offer', (string)$offerId, [
        'client_ip'=>$clientIp,
        'status_before'=>$statusBefore,
        'status_after'=>$statusAfter,
        'filename'=>$filename,
        'file_size'=>max(0, $fileSize),
    ]);
    wenzel_schedule_offer_reminders($offerId);
}

function wenzel_offer_public_pdf_access_count(PDO $pdo, int $offerId): int {
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_public_pdf_access_log')) { return 0; }
    try {
        if (!db_column_exists('offer_public_pdf_access_log', 'offer_id')) { return 0; }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_public_pdf_access_log WHERE offer_id=:offer_id');
        $stmt->execute([':offer_id'=>$offerId]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('Offer public PDF access count failed: '.$e->getMessage());
        return 0;
    }
}

function wenzel_offer_public_pdf_access_rows(PDO $pdo, int $offerId, int $limit = 500): array {
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_public_pdf_access_log')) { return []; }
    $limit = max(1, min(1000, $limit));
    $stmt = $pdo->prepare('SELECT l.*,
            cc.title AS contact_title,
            cc.first_name AS contact_first_name,
            cc.last_name AS contact_last_name,
            cc.email AS contact_email
        FROM offer_public_pdf_access_log l
        LEFT JOIN customer_contacts cc ON cc.id=l.customer_contact_id
        WHERE l.offer_id=:offer_id
        ORDER BY l.created_at DESC, l.id DESC
        LIMIT '.$limit);
    $stmt->execute([':offer_id'=>$offerId]);
    return $stmt->fetchAll() ?: [];
}

function wenzel_offer_customer_contact_name(array $offer): string {
    return trim((string)(($offer['contact_title'] ?? '') ? $offer['contact_title'].' ' : '') . (string)($offer['contact_first_name'] ?? '') . ' ' . (string)($offer['contact_last_name'] ?? ''));
}

function wenzel_offer_portal_notify_recipients(int $offerId, string $action = ''): array {
    $recipients = [];
    $addEmail = static function(mixed $value) use (&$recipients): bool {
        $email = trim(is_scalar($value) ? (string)$value : '');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return false; }
        $recipients[mb_strtolower($email, 'UTF-8')] = $email;
        return true;
    };

    // Innendienst ist führend. Ist keiner hinterlegt, wird der tatsächliche
    // Verfasser des Angebots informiert.
    $processorAdded = false;
    try {
        $processor = \App\Services\OfferContactAssignmentService::visibleContactByRole($offerId, 'processor');
        $processorAdded = $addEmail($processor['email'] ?? '');
    } catch (Throwable) {}
    if (!$processorAdded) {
        try {
            $author = \App\Services\OfferContactDefaultService::authorContact($offerId);
            $addEmail($author['email'] ?? '');
        } catch (Throwable) {}
    }

    try {
        $sales = \App\Services\OfferContactAssignmentService::visibleContactByRole($offerId, 'sales');
        $addEmail($sales['email'] ?? '');
    } catch (Throwable) {}

    if ($action === 'accepted') {
        try {
            $pdo = Database::pdo();
            $dispatcherRows = wenzel_offer_spot_dispatcher_recipients($pdo, $offerId);
            foreach ($dispatcherRows as $dispatcher) { $addEmail($dispatcher['email'] ?? ''); }

            // Altangebote ohne neue Tagespreis-Zuordnung verwenden weiterhin
            // den angebotsbezogenen Disponenten aus den Ansprechpartnern.
            if (!$dispatcherRows) {
                foreach (\App\Services\OfferContactAssignmentService::contactsByRole($offerId, 'dispatcher') as $dispatcher) {
                    $addEmail($dispatcher['email'] ?? '');
                }
            }
        } catch (Throwable $e) { error_log('Offer acceptance dispatcher recipient failed: '.$e->getMessage()); }
    }
    return array_values($recipients);
}

function wenzel_offer_portal_action_label(string $action): string {
    return match($action) {
        'accepted' => 'Angebot angenommen',
        'rejected' => 'Angebot abgelehnt',
        'change_requested' => 'Änderung angefordert',
        default => $action,
    };
}

function wenzel_offer_portal_notify(array $offer, string $action, string $reason, string $customerName, string $customerEmail): void {
    $recipients = wenzel_offer_portal_notify_recipients((int)$offer['id'], $action);
    if (!$recipients) { return; }
    $fromEmail = offer_setting_value('offer_mail_from_email', 'angebote@wenzel-logistics.com');
    $fromName = offer_setting_value('offer_mail_from_name', 'Wenzel Logistics');
    $replyTo = filter_var($customerEmail, FILTER_VALIDATE_EMAIL) ? $customerEmail : $fromEmail;
    $offerTitle = trim((string)($offer['title'] ?? ''));
    $subjectParts = array_values(array_filter([
        trim((string)($offer['offer_number'] ?? '')),
        $offerTitle,
        trim((string)($offer['customer_name'] ?? '')),
    ], static fn(string $value): bool => $value !== ''));
    $subject = wenzel_offer_portal_action_label($action) . ': ' . implode(' · ', $subjectParts);
    $body = "Im Kundenportal wurde eine Aktion zu einem Angebot ausgeführt.\n\n";
    $body .= "Angebot: " . (string)$offer['offer_number'] . "\n";
    if ($offerTitle !== '') { $body .= "Angebotstitel: " . $offerTitle . "\n"; }
    $body .= "Kunde: " . (string)$offer['customer_name'] . "\n";
    $body .= "Aktion: " . wenzel_offer_portal_action_label($action) . "\n";
    $body .= "Name: " . ($customerName !== '' ? $customerName : '—') . "\n";
    $body .= "E-Mail: " . ($customerEmail !== '' ? $customerEmail : '—') . "\n\n";
    if ($reason !== '') { $body .= "Nachricht / Grund:\n" . $reason . "\n\n"; }
    $body .= "Direkt zum Angebot: " . wenzel_public_base_url() . '/admin/offers/show?id=' . (int)$offer['id'] . "\n";
    foreach ($recipients as $to) {
        try { wenzel_send_mail_text($to, $subject, $body, $fromEmail, $fromName, $replyTo); } catch (Throwable $e) { error_log('Offer portal notification failed: '.$e->getMessage()); }
    }
}

function wenzel_portal_color(string $key, string $default): string {
    $value = trim((string)offer_setting_value($key, $default));
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
        return strtoupper($value);
    }
    return strtoupper($default);
}

function wenzel_project_action_color(string $globalKey, string $legacyKey, string $default): string {
    $value = trim((string)offer_setting_value($globalKey, ''));
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
        $value = trim((string)offer_setting_value($legacyKey, $default));
    }
    return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : strtoupper($default);
}

function wenzel_portal_action_colors(): array {
    return [
        'accepted' => wenzel_project_action_color('project_action_color_accept', 'customer_portal_color_accept', '#82BC21'),
        'change_requested' => wenzel_project_action_color('project_action_color_change', 'customer_portal_color_change', '#FBBA02'),
        'rejected' => wenzel_project_action_color('project_action_color_reject', 'customer_portal_color_reject', '#D93025'),
    ];
}

function wenzel_customer_portal_logo_height(): int {
    $value = (int)offer_setting_value('customer_portal_logo_height', '76');
    if ($value < 32) { return 32; }
    if ($value > 220) { return 220; }
    return $value;
}

function wenzel_customer_portal_footer_text_clean(?string $value): string {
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

function wenzel_customer_portal_footer_settings(): array {
    $label = trim((string)offer_setting_value('customer_portal_footer_label', 'Wenzel Logistics'));
    $text = wenzel_customer_portal_footer_text_clean((string)offer_setting_value('customer_portal_footer_text', ''));
    $websiteLabel = trim((string)offer_setting_value('customer_portal_footer_website_label', 'Webseite'));
    $websiteUrl = trim((string)offer_setting_value('customer_portal_footer_website_url', 'https://www.wenzel-logistics.com'));
    $imprintLabel = trim((string)offer_setting_value('customer_portal_footer_imprint_label', 'Impressum'));
    $imprintUrl = trim((string)offer_setting_value('customer_portal_footer_imprint_url', ''));
    return [
        'label' => $label !== '' ? $label : 'Wenzel Logistics',
        'text' => $text,
        'website_label' => $websiteLabel !== '' ? $websiteLabel : 'Webseite',
        'website_url' => filter_var($websiteUrl, FILTER_VALIDATE_URL) ? $websiteUrl : '',
        'imprint_label' => $imprintLabel !== '' ? $imprintLabel : 'Impressum',
        'imprint_url' => filter_var($imprintUrl, FILTER_VALIDATE_URL) ? $imprintUrl : '',
    ];
}

function wenzel_offer_portal_status_label(string $status): string {
    $status = strtolower(trim($status));
    return match ($status) {
        'accepted' => 'Angenommen',
        'change_requested' => 'Änderung angefordert',
        'rejected' => 'Abgelehnt',
        'review' => 'In Prüfung',
        'sent' => 'Gesendet',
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

function wenzel_offer_portal_status_class(string $status): string {
    $status = strtolower(trim($status));
    return match ($status) {
        'accepted' => 'w-public-status-accepted',
        'change_requested', 'review' => 'w-public-status-change',
        'rejected', 'expired', 'cancelled', 'canceled' => 'w-public-status-rejected',
        default => 'w-public-status-neutral',
    };
}

function wenzel_offer_portal_public_head(string $title): void {
    $colors = wenzel_portal_action_colors();
    $logoHeight = wenzel_customer_portal_logo_height();
    $mobileLogoHeight = max(28, min(64, $logoHeight - 8));
    $portalNoindexNofollow = (bool)($GLOBALS['seoNoindexNofollow'] ?? true);
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).'</title>'.($portalNoindexNofollow ? '<meta name="robots" content="noindex,nofollow,noarchive,nosnippet">' : '').'<link rel="icon" href="/asset/favicon"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><style>:root{--w-portal-accept:'.e($colors['accepted']).';--w-portal-change:'.e($colors['change_requested']).';--w-portal-reject:'.e($colors['rejected']).';--w-portal-logo-height:'.(int)$logoHeight.'px;--w-portal-logo-height-mobile:'.(int)$mobileLogoHeight.'px;}body{background:#f4f5f7}.w-public-shell{max-width:1120px;margin:0 auto;padding:34px 18px 60px}.w-public-hero{background:#111429;color:#fff;border-radius:20px;padding:22px 26px;margin-bottom:22px}.w-public-hero-main{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:22px}.w-public-hero-content{min-width:0}.w-public-logo-wrap{display:flex;justify-content:flex-end;align-items:center}.w-public-logo{display:block;height:var(--w-portal-logo-height);width:auto;max-width:min(420px,34vw);object-fit:contain}.w-public-hero h1{color:#fff;margin:0}.w-public-hero .w-muted{color:rgba(255,255,255,.72)!important}.w-public-grid{display:grid;grid-template-columns:1.4fr .8fr;gap:18px}.w-public-action-card textarea{min-height:120px}.w-public-contact{border-left:4px solid #82BC21}.w-public-contact-person{display:flex;gap:14px;align-items:flex-start}.w-public-contact-photo{width:72px;height:72px;border-radius:50%;object-fit:cover;border:2px solid #e5e7eb;flex-shrink:0;background:#f4f5f7}.w-public-contact-placeholder{width:72px;height:72px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#eef1f5;color:#111429;font-weight:800;flex-shrink:0;border:2px solid #e5e7eb}.w-public-contact-body{min-width:0}.w-public-contact-role{display:inline-flex;margin-bottom:7px;padding:3px 8px;border-radius:999px;background:#eef8e5;color:#315f0d;font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.02em}.w-public-status{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}.w-public-status span{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.18);border-radius:999px;padding:7px 12px;font-size:.9rem}.w-public-status .w-public-status-badge{border:0;font-weight:800;color:#fff}.w-public-status .w-public-status-accepted{background:var(--w-portal-accept)}.w-public-status .w-public-status-change{background:var(--w-portal-change);color:#111429}.w-public-status .w-public-status-rejected{background:var(--w-portal-reject)}.w-public-status .w-public-status-neutral{background:rgba(255,255,255,.16)}.w-public-btn-row{display:flex;gap:10px;flex-wrap:wrap}.w-public-action-btn{color:#fff!important;border:0!important;font-weight:700;box-shadow:0 10px 22px rgba(17,20,41,.12);}.w-public-action-btn:hover{filter:brightness(.94);color:#fff!important}.w-public-action-accept{background:var(--w-portal-accept)!important}.w-public-action-change{background:var(--w-portal-change)!important;color:#111429!important}.w-public-action-change:hover{color:#111429!important}.w-public-action-reject{background:var(--w-portal-reject)!important}.w-public-footer{margin-top:22px;padding:18px 22px;border-radius:16px;background:#fff;border:1px solid rgba(17,20,41,.08);display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap}.w-public-footer-links{display:flex;gap:10px;flex-wrap:wrap}.w-public-footer-links a{font-weight:700;color:#111429}.w-public-contact-list{display:grid;gap:12px}@media(max-width:900px){.w-public-grid{grid-template-columns:1fr}.w-public-hero-main{grid-template-columns:1fr}.w-public-logo-wrap{justify-content:flex-start;order:-1}.w-public-logo{height:var(--w-portal-logo-height-mobile);max-width:240px}} </style></head><body><div class="w-public-shell">';
}

function wenzel_offer_portal_public_foot(): void {
    $footer = wenzel_customer_portal_footer_settings();
    $links = [];
    if ($footer['website_url'] !== '') { $links[] = '<a href="'.e($footer['website_url']).'" target="_blank" rel="noopener">'.e($footer['website_label']).'</a>'; }
    if ($footer['imprint_url'] !== '') { $links[] = '<a href="'.e($footer['imprint_url']).'" target="_blank" rel="noopener">'.e($footer['imprint_label']).'</a>'; }
    echo '<footer class="w-public-footer"><div><strong>'.e($footer['label']).'</strong>'.($footer['text'] !== '' ? '<div class="w-small w-muted">'.nl2br(e($footer['text'])).'</div>' : '').'</div>'.($links ? '<div class="w-public-footer-links">'.implode('', $links).'</div>' : '').'</footer>';
    echo '</div><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
}


function wenzel_offer_delivery_expr_sql(string $offerAlias = 'o'): string {
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', $offerAlias);
    if ($a === '') { $a = 'o'; }
    $parts = [];
    if (db_column_exists('offers', 'delivered_at')) { $parts[] = 'NULLIF('.$a.'.delivered_at,"")'; }
    if (db_column_exists('offers', 'sent_at')) { $parts[] = 'NULLIF('.$a.'.sent_at,"")'; }
    // v457: Fallback auf Versandprotokoll. In bestehenden Datenständen ist das Angebot oft korrekt protokolliert,
    // aber offers.sent_at/delivered_at fehlt oder wurde durch alte Statuslogik nicht gesetzt.
    if (db_table_exists(Database::pdo(), 'offer_mail_log')) {
        $parts[] = '(SELECT MIN(oml.created_at) FROM offer_mail_log oml WHERE oml.offer_id='.$a.'.id AND oml.status="sent")';
    }
    if (!$parts) { return 'NULL'; }
    return 'COALESCE('.implode(',', $parts).')';
}

function wenzel_offer_status_defaults(): array {
    return [
        ['draft','Entwurf',10,1,0,0,0],
        ['created','Angelegt',20,1,0,0,0],
        ['approval_pending','Warte auf Freigabe',25,1,0,0,0],
        ['approved','Freigegeben',28,1,0,0,0],
        ['sent','Gesendet',30,1,0,1,1],
        ['delivered','Zugestellt',40,1,0,1,1],
        ['downloaded','Heruntergeladen',50,1,0,1,1],
        ['viewed','Gesehen',60,1,0,1,1],
        ['change_requested','Änderung angefordert',70,1,0,0,1],
        ['accepted','Angenommen',80,1,1,0,0],
        ['rejected','Abgelehnt',90,1,1,0,0],
        ['expired','Abgelaufen',100,1,1,0,0],
        ['cancelled','Storniert',110,1,1,0,0],
        ['archived','Archiviert',120,1,1,0,0],
    ];
}

function wenzel_offer_status_key(string $value): string {
    $value = strtolower(trim($value));
    $map = [
        'angenommen'=>'accepted','accepted'=>'accepted',
        'abgelehnt'=>'rejected','rejected'=>'rejected',
        'abgelaufen'=>'expired','expired'=>'expired',
        'storniert'=>'cancelled','storno'=>'cancelled','cancelled'=>'cancelled','canceled'=>'cancelled',
        'archiviert'=>'archived','archived'=>'archived',
        'versendet'=>'sent','gesendet'=>'sent','sent'=>'sent','mail_sent'=>'sent','offer_sent'=>'sent',
        'freigegeben'=>'approved','freigabe'=>'approved','approved'=>'approved',
        'zugestellt'=>'delivered','delivered'=>'delivered',
        'heruntergeladen'=>'downloaded','downloaded'=>'downloaded',
        'gesehen'=>'viewed','viewed'=>'viewed',
        'entwurf'=>'draft','draft'=>'draft',
        'kalkulation'=>'calculation','calculation'=>'calculation',
        'prüfung'=>'review','pruefung'=>'review','review'=>'review',
        'angelegt'=>'created','created'=>'created',
        'warte auf freigabe'=>'approval_pending','warte_auf_freigabe'=>'approval_pending','approval_pending'=>'approval_pending','pending_approval'=>'approval_pending','waiting_approval'=>'approval_pending',
        'änderung_angefordert'=>'change_requested','aenderung_angefordert'=>'change_requested','change_requested'=>'change_requested',
    ];
    return $map[$value] ?? preg_replace('/[^a-z0-9_\-]+/', '_', $value);
}

function wenzel_ensure_offer_statuses_seeded(): void {
    $pdo = Database::pdo();
    if (!db_table_exists($pdo, 'offer_statuses')) { return; }
    try {
        $cnt = (int)$pdo->query('SELECT COUNT(*) FROM offer_statuses')->fetchColumn();
        if ($cnt > 0) { return; }
        $stmt = $pdo->prepare('INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at) VALUES (:k,:l,:s,:a,:f,:cr,:sr,NOW(),NOW())');
        foreach (wenzel_offer_status_defaults() as $r) {
            $stmt->execute([':k'=>$r[0],':l'=>$r[1],':s'=>$r[2],':a'=>$r[3],':f'=>$r[4],':cr'=>$r[5],':sr'=>$r[6]]);
        }
    } catch (Throwable $e) {}
}

function wenzel_offer_reminder_status_sql(string $reminderType, string $offerAlias = 'o'): string {
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', $offerAlias);
    if ($a === '') { $a = 'o'; }
    $fallback = wenzel_offer_is_reminder_open_status_sql($a);
    $pdo = Database::pdo();
    if (!db_table_exists($pdo, 'offer_statuses')) { return $fallback; }
    wenzel_ensure_offer_statuses_seeded();
    $column = $reminderType === 'customer' ? 'reminder_customer_enabled' : 'reminder_sales_enabled';
    try {
        // v459: Statuswerte im Bestand sind nicht zwingend sauber normalisiert.
        // Deshalb werden technischer Schlüssel, Bezeichnung und normalisierte Varianten akzeptiert.
        $rows = $pdo->query('SELECT status_key, label FROM offer_statuses WHERE is_active=1 AND is_final=0 AND '.$column.'=1 ORDER BY sort_order, label')->fetchAll();
        $values = [];
        foreach ($rows as $r) {
            foreach ([(string)($r['status_key'] ?? ''), (string)($r['label'] ?? '')] as $raw) {
                $rawLower = strtolower(trim($raw));
                if ($rawLower !== '') { $values[$rawLower] = true; }
                $norm = wenzel_offer_status_key($raw);
                if ($norm !== '') { $values[$norm] = true; }
            }
        }
        if (!$values) { return $fallback; }
        $quoted = [];
        foreach (array_keys($values) as $k) { $quoted[] = $pdo->quote($k); }
        return 'LOWER(TRIM(COALESCE('.$a.'.status,""))) IN ('.implode(',', $quoted).')';
    } catch (Throwable $e) { return $fallback; }
}

function wenzel_offer_is_reminder_open_status_sql(string $offerAlias = 'o'): string {
    $a = preg_replace('/[^a-zA-Z0-9_]/', '', $offerAlias);
    if ($a === '') { $a = 'o'; }
    // Fallback, wenn die zentrale Statusverwaltung noch nicht migriert ist.
    return 'LOWER(COALESCE('.$a.'.status,"")) NOT IN ("accepted","angenommen","rejected","abgelehnt","expired","abgelaufen","cancelled","canceled","storniert","archived","archiviert")';
}

function wenzel_sales_reminder_enabled(): bool {
    return offer_setting_value('offer_sales_reminder_enabled', '1') === '1';
}

function wenzel_customer_reminder_enabled(): bool {
    return offer_setting_value('offer_customer_reminder_enabled', '0') === '1';
}

function wenzel_sales_reminder_days_default(): int {
    if (!wenzel_sales_reminder_enabled()) { return 0; }
    return max(0, (int)offer_setting_value('offer_sales_reminder_default_days', '7'));
}

function wenzel_customer_reminder_days_default(): int {
    if (!wenzel_customer_reminder_enabled()) { return 0; }
    return max(0, (int)offer_setting_value('offer_customer_reminder_default_days', '5'));
}

function wenzel_sales_reminder_due_sql(int $days): string {
    return $days > 0 ? 'DATE_ADD(NOW(), INTERVAL '.(int)$days.' DAY)' : 'NULL';
}

function wenzel_offer_sales_reminder_template(string $template, array $offer, array $user = [], array $sales = []): string {
    $text = wenzel_offer_mail_template($template, $offer, $user);
    $map = [
        '{sales.name}' => (string)($sales['name'] ?? $offer['sales_name'] ?? ''),
        '{sales.email}' => (string)($sales['email'] ?? $offer['sales_email'] ?? ''),
        '{offer.sent_at}' => (string)($offer['sent_at'] ?? ''),
        '{offer.reminder_days}' => (string)($offer['sales_reminder_days'] ?? ''),
        '{offer.url}' => wenzel_offer_admin_url((int)($offer['id'] ?? 0)),
    ];
    return strtr($text, $map);
}

function wenzel_offer_admin_url(int $offerId): string {
    $base = trim((string)offer_setting_value('app_url', ''));
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base = $scheme . '://' . $host;
    }
    return rtrim($base, '/') . '/admin/offers/show?id=' . $offerId;
}

function wenzel_offer_customer_reminder_template(string $template, array $offer, array $user = []): string {
    $text = wenzel_offer_mail_template($template, $offer, $user);
    $map = [
        '{offer.sent_at}' => (string)($offer['sent_at'] ?? ''),
        '{offer.reminder_days}' => (string)($offer['customer_reminder_days'] ?? ''),
        '{offer.url}' => function_exists('wenzel_offer_portal_url') ? wenzel_offer_portal_url((int)($offer['id'] ?? 0)) : wenzel_offer_admin_url((int)($offer['id'] ?? 0)),
    ];
    return strtr($text, $map);
}

function wenzel_internal_reminder_is_weekend(?DateTimeInterface $at = null): bool {
    $timezone = new DateTimeZone('Europe/Vienna');
    $date = $at
        ? DateTimeImmutable::createFromInterface($at)->setTimezone($timezone)
        : new DateTimeImmutable('now', $timezone);
    return in_array((int)$date->format('N'), [6, 7], true);
}

function wenzel_internal_reminder_next_business_day(?DateTimeInterface $at = null): DateTimeImmutable {
    $timezone = new DateTimeZone('Europe/Vienna');
    $date = $at
        ? DateTimeImmutable::createFromInterface($at)->setTimezone($timezone)
        : new DateTimeImmutable('now', $timezone);
    while (in_array((int)$date->format('N'), [6, 7], true)) {
        $date = $date->modify('+1 day');
    }
    return $date;
}

function wenzel_internal_reminder_weekend_deferred_result(array $base = []): array {
    $next = wenzel_internal_reminder_next_business_day();
    return array_merge([
        'checked' => 0,
        'sent' => 0,
        'failed' => 0,
        'skipped' => 0,
        'deferred_weekend' => true,
        'next_dispatch_at' => $next->setTime(0, 0)->format('Y-m-d H:i:s'),
        'message' => 'Interne Reminder werden am Wochenende nicht versendet und am nächsten Werktag nachgeholt.',
    ], $base);
}

function wenzel_sales_reminder_repeat_days_default(): int {
    if (!wenzel_sales_reminder_enabled()) { return 0; }
    return max(0, (int)offer_setting_value('offer_sales_reminder_repeat_days', '0'));
}

function wenzel_customer_reminder_repeat_days_default(): int {
    if (!wenzel_customer_reminder_enabled()) { return 0; }
    return max(0, (int)offer_setting_value('offer_customer_reminder_repeat_days', '0'));
}

function wenzel_schedule_offer_sales_reminder(int $offerId): void {
    $pdo = Database::pdo();
    if (!db_column_exists('offers', 'sales_reminder_days') || !db_column_exists('offers', 'sales_reminder_due_at')) { return; }
    if (!wenzel_sales_reminder_enabled()) {
        $pdo->prepare('UPDATE offers SET sales_reminder_due_at=NULL, sales_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id')->execute([':id'=>$offerId]);
        return;
    }
    $hasDeliveredAt = db_column_exists('offers', 'delivered_at');
    $selectDelivered = $hasDeliveredAt ? 'COALESCE(NULLIF(delivered_at,""), sent_at)' : 'sent_at';
    $stmt = $pdo->prepare('SELECT sales_reminder_days, '.$selectDelivered.' AS delivered_at FROM offers WHERE id=:id');
    $stmt->execute([':id'=>$offerId]);
    $row = $stmt->fetch();
    if (!$row) { return; }
    // v455: Maileinstellung ist fuer noch nicht erinnerte Angebote fuehrend.
    // Alte Angebots-Snapshots duerfen die Reminder-Pruefung nicht blockieren.
    $days = wenzel_sales_reminder_days_default();
    $deliveredAt = trim((string)($row['delivered_at'] ?? ''));
    if ($days > 0 && $deliveredAt !== '') {
        $pdo->prepare('UPDATE offers SET sales_reminder_days=:days, sales_reminder_due_at=DATE_ADD(:delivered_at, INTERVAL '.(int)$days.' DAY), sales_reminder_sent_at=NULL, sales_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id')->execute([':days'=>$days, ':delivered_at'=>$deliveredAt, ':id'=>$offerId]);
    } else {
        $pdo->prepare('UPDATE offers SET sales_reminder_due_at=NULL, sales_reminder_sent_at=NULL, sales_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id')->execute([':id'=>$offerId]);
    }
}

function wenzel_schedule_offer_customer_reminder(int $offerId): void {
    $pdo = Database::pdo();
    if (!db_column_exists('offers', 'customer_reminder_days') || !db_column_exists('offers', 'customer_reminder_due_at')) { return; }
    if (!wenzel_customer_reminder_enabled()) {
        $pdo->prepare('UPDATE offers SET customer_reminder_due_at=NULL, customer_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id')->execute([':id'=>$offerId]);
        return;
    }
    $hasDeliveredAt = db_column_exists('offers', 'delivered_at');
    $selectDelivered = $hasDeliveredAt ? 'COALESCE(NULLIF(delivered_at,""), sent_at)' : 'sent_at';
    $stmt = $pdo->prepare('SELECT customer_reminder_days, '.$selectDelivered.' AS delivered_at FROM offers WHERE id=:id');
    $stmt->execute([':id'=>$offerId]);
    $row = $stmt->fetch();
    if (!$row) { return; }
    // v455: Maileinstellung ist fuer noch nicht erinnerte Angebote fuehrend.
    $days = wenzel_customer_reminder_days_default();
    $deliveredAt = trim((string)($row['delivered_at'] ?? ''));
    if ($days > 0 && $deliveredAt !== '') {
        $pdo->prepare('UPDATE offers SET customer_reminder_days=:days, customer_reminder_due_at=DATE_ADD(:delivered_at, INTERVAL '.(int)$days.' DAY), customer_reminder_sent_at=NULL, customer_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id')->execute([':days'=>$days, ':delivered_at'=>$deliveredAt, ':id'=>$offerId]);
    } else {
        $pdo->prepare('UPDATE offers SET customer_reminder_due_at=NULL, customer_reminder_sent_at=NULL, customer_reminder_last_error=NULL, updated_at=NOW() WHERE id=:id')->execute([':id'=>$offerId]);
    }
}

function wenzel_schedule_offer_reminders(int $offerId): void {
    wenzel_schedule_offer_sales_reminder($offerId);
    wenzel_schedule_offer_customer_reminder($offerId);
}

function wenzel_mark_offer_delivered(int $offerId): void {
    $pdo = Database::pdo();
    $hasDeliveredAt = db_column_exists('offers', 'delivered_at');
    if ($hasDeliveredAt) {
        $pdo->prepare('UPDATE offers SET status=IF(status="accepted",status,"sent"), delivered_at=COALESCE(delivered_at,NOW()), sent_at=COALESCE(sent_at,NOW()), updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>current_user_id(), ':id'=>$offerId]);
    } else {
        $pdo->prepare('UPDATE offers SET status=IF(status="accepted",status,"sent"), sent_at=COALESCE(sent_at,NOW()), updated_by=:uid, updated_at=NOW() WHERE id=:id')->execute([':uid'=>current_user_id(), ':id'=>$offerId]);
    }
    wenzel_schedule_offer_reminders($offerId);
}

function wenzel_mark_offer_pdf_downloaded(int $offerId): void {
    $pdo = Database::pdo();
    $hasDeliveredAt = db_column_exists('offers', 'delivered_at');
    $hasDownloadedAt = db_column_exists('offers', 'downloaded_at');
    $sets = ['status=IF(status="accepted",status,"sent")', 'sent_at=COALESCE(sent_at,NOW())', 'updated_by=:uid', 'updated_at=NOW()'];
    if ($hasDeliveredAt) { $sets[] = 'delivered_at=COALESCE(delivered_at,NOW())'; }
    if ($hasDownloadedAt) { $sets[] = 'downloaded_at=NOW()'; }
    $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute([':uid'=>current_user_id(), ':id'=>$offerId]);
    wenzel_schedule_offer_reminders($offerId);
}


function wenzel_offer_sales_contact_for_reminder(int $offerId): array {
    $pdo = Database::pdo();
    if ($offerId <= 0 || !db_table_exists($pdo, 'wenzel_contacts')) { return []; }
    if (db_table_exists($pdo, 'offer_contact_assignments')) {
        // Primaer: explizit dem Angebot als Außendienst zugeordneter Ansprechpartner.
        $stmt = $pdo->prepare('SELECT wc.id, wc.name, wc.email, wc.phone, wc.mobile
            FROM offer_contact_assignments oca
            JOIN wenzel_contacts wc ON wc.id=oca.contact_id
            WHERE oca.offer_id=:offer_id AND oca.assignment_role="sales" AND wc.is_active=1
            ORDER BY wc.sort_order, wc.name
            LIMIT 1');
        $stmt->execute([':offer_id'=>$offerId]);
        $row = $stmt->fetch();
        if ($row) { return $row; }

        // Fallback: zugeordneter Kontakt ist als Außendienst markiert, aber assignment_role wurde nicht sauber gesetzt.
        $stmt = $pdo->prepare('SELECT wc.id, wc.name, wc.email, wc.phone, wc.mobile
            FROM offer_contact_assignments oca
            JOIN wenzel_contacts wc ON wc.id=oca.contact_id
            WHERE oca.offer_id=:offer_id AND wc.is_active=1 AND COALESCE(wc.is_sales,0)=1
            ORDER BY wc.sort_order, wc.name
            LIMIT 1');
        $stmt->execute([':offer_id'=>$offerId]);
        $row = $stmt->fetch();
        if ($row) { return $row; }
    }
    return [];
}


function wenzel_offer_status_allowed_for_reminder_value(string $status, string $reminderType): bool {
    $statusRaw = trim($status);
    $statusLower = strtolower($statusRaw);
    $statusNorm = function_exists('wenzel_offer_status_key') ? wenzel_offer_status_key($statusRaw) : $statusLower;
    try {
        $pdo = Database::pdo();
        if (db_table_exists($pdo, 'offer_statuses')) {
            wenzel_ensure_offer_statuses_seeded();
            $column = $reminderType === 'customer' ? 'reminder_customer_enabled' : 'reminder_sales_enabled';
            $stmt = $pdo->query('SELECT status_key,label,'.$column.' AS reminder_enabled,is_active,is_final FROM offer_statuses ORDER BY sort_order,label');
            foreach (($stmt ? $stmt->fetchAll() : []) as $r) {
                $keys = [];
                foreach ([(string)($r['status_key'] ?? ''), (string)($r['label'] ?? '')] as $raw) {
                    $rawLower = strtolower(trim($raw));
                    if ($rawLower !== '') { $keys[$rawLower] = true; }
                    $norm = function_exists('wenzel_offer_status_key') ? wenzel_offer_status_key($raw) : $rawLower;
                    if ($norm !== '') { $keys[$norm] = true; }
                }
                if (($statusLower !== '' && isset($keys[$statusLower])) || ($statusNorm !== '' && isset($keys[$statusNorm]))) {
                    return (int)($r['is_active'] ?? 0) === 1 && (int)($r['is_final'] ?? 0) === 0 && (int)($r['reminder_enabled'] ?? 0) === 1;
                }
            }
        }
    } catch (Throwable $e) {}
    return !in_array($statusLower, ['accepted','angenommen','rejected','abgelehnt','expired','abgelaufen','cancelled','canceled','storniert','archived','archiviert'], true);
}

function wenzel_reminder_due_from_delivery(?string $deliveryAt, int $days): string {
    $deliveryAt = trim((string)$deliveryAt);
    if ($deliveryAt === '' || $days <= 0) { return ''; }
    try {
        $dt = new DateTime($deliveryAt);
        $dt->modify('+'.(int)$days.' days');
        return $dt->format('Y-m-d H:i:s');
    } catch (Throwable $e) { return ''; }
}

function wenzel_reminder_is_due(?string $dueAt): bool {
    $dueAt = trim((string)$dueAt);
    if ($dueAt === '') { return false; }
    try { return (new DateTime($dueAt)) <= new DateTime('now'); } catch (Throwable $e) { return false; }
}

function wenzel_offer_delivery_source_label(array $offer): string {
    if (trim((string)($offer['delivered_at'] ?? '')) !== '') { return 'delivered_at'; }
    if (trim((string)($offer['sent_at'] ?? '')) !== '') { return 'sent_at'; }
    if (trim((string)($offer['mail_log_sent_at'] ?? '')) !== '') { return 'Mailprotokoll'; }
    return 'fehlt';
}

function wenzel_customer_email_for_reminder_diagnostic(array $offer): string {
    $email = trim((string)($offer['customer_contact_email'] ?? ''));
    if ($email !== '') { return $email; }
    return trim((string)($offer['customer_email'] ?? ''));
}

function wenzel_reminder_check_type_for_offer(array $offer, string $type): array {
    $isCustomer = $type === 'customer';
    $enabled = $isCustomer ? wenzel_customer_reminder_enabled() : wenzel_sales_reminder_enabled();
    $days = $isCustomer ? wenzel_customer_reminder_days_default() : wenzel_sales_reminder_days_default();
    $repeatDays = $isCustomer ? wenzel_customer_reminder_repeat_days_default() : wenzel_sales_reminder_repeat_days_default();
    $statusAllowed = wenzel_offer_status_allowed_for_reminder_value((string)($offer['status'] ?? ''), $type);
    $deliveryAt = trim((string)($offer['effective_delivery_at'] ?? ''));
    $dueAt = $isCustomer ? trim((string)($offer['customer_reminder_due_at'] ?? '')) : trim((string)($offer['sales_reminder_due_at'] ?? ''));
    if ($dueAt === '') { $dueAt = wenzel_reminder_due_from_delivery($deliveryAt, $days); }
    $sentAt = $isCustomer ? trim((string)($offer['customer_reminder_sent_at'] ?? '')) : trim((string)($offer['sales_reminder_sent_at'] ?? ''));
    $lastError = $isCustomer ? trim((string)($offer['customer_reminder_last_error'] ?? '')) : trim((string)($offer['sales_reminder_last_error'] ?? ''));
    $recipient = '';
    if ($isCustomer) {
        $recipient = wenzel_customer_email_for_reminder_diagnostic($offer);
    } else {
        $sales = wenzel_offer_sales_contact_for_reminder((int)($offer['id'] ?? 0));
        $recipient = trim((string)($sales['email'] ?? ''));
    }
    $result = 'ausgeschlossen';
    $reason = '';
    $level = 'muted';
    if (!$enabled) { $reason = 'Reminder global deaktiviert'; }
    elseif ($days <= 0) { $reason = 'Tage = 0 / deaktiviert'; }
    elseif (!$statusAllowed) { $reason = 'Status nicht für Reminder freigegeben'; }
    elseif ($deliveryAt === '') { $reason = 'kein Versand-/Zustelldatum gefunden'; }
    elseif ($sentAt !== '' && $repeatDays <= 0) { $reason = 'Reminder bereits gesendet'; }
    elseif ($sentAt !== '' && $repeatDays > 0 && !wenzel_reminder_is_due($dueAt)) { $reason = 'Wiedererinnerung noch nicht fällig'; }
    elseif (!wenzel_reminder_is_due($dueAt)) { $reason = 'noch nicht fällig'; $result = 'bald fällig'; $level = 'warning'; }
    elseif ($recipient === '') { $reason = $isCustomer ? 'Kunden-E-Mail fehlt' : 'Außendienst-E-Mail fehlt'; $result = 'Fehler'; $level = 'danger'; }
    elseif (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) { $reason = 'Empfänger-E-Mail ungültig'; $result = 'Fehler'; $level = 'danger'; }
    else { $reason = 'versandbereit'; $result = 'fällig'; $level = 'success'; }
    if ($lastError !== '' && $result !== 'fällig') { $reason .= ' · letzter Fehler: '.$lastError; }
    return [
        'enabled'=>$enabled,
        'days'=>$days,
        'repeat_days'=>$repeatDays,
        'status_allowed'=>$statusAllowed,
        'delivery_at'=>$deliveryAt,
        'due_at'=>$dueAt,
        'sent_at'=>$sentAt,
        'recipient'=>$recipient,
        'result'=>$result,
        'reason'=>$reason,
        'level'=>$level,
    ];
}

function wenzel_reminder_diagnostics(int $limit = 50): array {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offers')) { return []; }
        $limit = max(1, min(200, $limit));
        $deliveryExpr = wenzel_offer_delivery_expr_sql('o');
        $selects = ['o.*', 'c.name AS customer_name', 'c.email AS customer_email', $deliveryExpr.' AS effective_delivery_at'];
        if (db_table_exists($pdo, 'offer_mail_log')) {
            $selects[] = '(SELECT MIN(oml.created_at) FROM offer_mail_log oml WHERE oml.offer_id=o.id AND oml.status="sent") AS mail_log_sent_at';
        } else {
            $selects[] = 'NULL AS mail_log_sent_at';
        }
        $joinContact = '';
        if (db_table_exists($pdo, 'customer_contacts') && db_column_exists('offers','customer_contact_id')) {
            $selects[] = 'cc.email AS customer_contact_email';
            $joinContact = ' LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id';
        } else {
            $selects[] = 'NULL AS customer_contact_email';
        }
        $sql = 'SELECT '.implode(',', $selects).' FROM offers o LEFT JOIN customers c ON c.id=o.customer_id'.$joinContact.' ORDER BY COALESCE('.$deliveryExpr.', o.updated_at, o.created_at) DESC, o.id DESC LIMIT '.$limit;
        $rows = $pdo->query($sql)->fetchAll();
        $out = [];
        foreach ($rows as $r) {
            $r['customer_check'] = wenzel_reminder_check_type_for_offer($r, 'customer');
            $r['sales_check'] = wenzel_reminder_check_type_for_offer($r, 'sales');
            $out[] = $r;
        }
        return $out;
    } catch (Throwable $e) {
        return [['id'=>0,'offer_number'=>'Diagnosefehler','title'=>'','status'=>'','customer_name'=>'','effective_delivery_at'=>'','mail_log_sent_at'=>'','customer_check'=>['result'=>'Fehler','reason'=>$e->getMessage(),'level'=>'danger','days'=>0,'due_at'=>'','recipient'=>''],'sales_check'=>['result'=>'Fehler','reason'=>$e->getMessage(),'level'=>'danger','days'=>0,'due_at'=>'','recipient'=>'']]];
    }
}

function wenzel_reminder_badge(array $check): string {
    $level = (string)($check['level'] ?? 'muted');
    $text = (string)($check['result'] ?? '');
    if ($level === 'success') { return '<span class="uk-label w-badge-active">'.e($text).'</span>'; }
    if ($level === 'danger') { return '<span class="uk-label uk-label-danger">'.e($text).'</span>'; }
    if ($level === 'warning') { return '<span class="uk-label uk-label-warning">'.e($text).'</span>'; }
    return '<span class="uk-label">'.e($text ?: 'ausgeschlossen').'</span>';
}

function wenzel_render_reminder_diagnostics_table(): void {
    $rows = wenzel_reminder_diagnostics(50);
    echo '<div class="uk-card uk-card-default w-card w-table-card uk-margin-large-top" id="reminder-diagnose"><div class="uk-card-header"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-grid-small" uk-grid><div><h3 class="w-card-title uk-margin-remove">Reminder-Prüftabelle</h3><div class="w-card-subtitle">Zeigt, warum Angebote fällig, bald fällig, ausgeschlossen oder fehlerhaft sind. Geprüft werden Status, Versanddatum, Tage, Fälligkeit und Empfänger.</div></div><div><a class="uk-button uk-button-default" href="/admin/settings/mail#reminder-diagnose">Tabelle aktualisieren</a></div></div></div>';
    echo '<div class="w-table-wrap"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Angebot</th><th>Kunde</th><th>Status</th><th>Versanddatum</th><th>Kunden-Reminder</th><th>Außendienst-Reminder</th><th>Grund / Diagnose</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $offerNumber = (string)($r['offer_number'] ?? ('#'.(int)($r['id'] ?? 0)));
        $title = (string)($r['title'] ?? '');
        $customer = (string)($r['customer_name'] ?? '');
        $status = (string)($r['status'] ?? '');
        $delivery = (string)($r['effective_delivery_at'] ?? '');
        $source = wenzel_offer_delivery_source_label($r);
        $cc = (array)($r['customer_check'] ?? []);
        $sc = (array)($r['sales_check'] ?? []);
        $offerLink = ((int)($r['id'] ?? 0) > 0) ? '<a href="/admin/offers/show?id='.(int)$r['id'].'">'.e($offerNumber).'</a>' : e($offerNumber);
        echo '<tr>';
        echo '<td><strong>'.$offerLink.'</strong><div class="w-small w-muted">'.e($title).'</div></td>';
        echo '<td>'.e($customer).'</td>';
        echo '<td><code>'.e($status).'</code><div class="w-small w-muted">normiert: '.e(function_exists('wenzel_offer_status_key') ? wenzel_offer_status_key($status) : strtolower($status)).'</div></td>';
        echo '<td>'.($delivery !== '' ? e($delivery) : '<span class="w-muted">fehlt</span>').'<div class="w-small w-muted">Quelle: '.e($source).'</div></td>';
        echo '<td>'.wenzel_reminder_badge($cc).'<div class="w-small">Tage: '.(int)($cc['days'] ?? 0).' · fällig ab: '.e((string)($cc['due_at'] ?? '')).'</div><div class="w-small w-muted">Empfänger: '.e((string)($cc['recipient'] ?? '')).'</div></td>';
        echo '<td>'.wenzel_reminder_badge($sc).'<div class="w-small">Tage: '.(int)($sc['days'] ?? 0).' · fällig ab: '.e((string)($sc['due_at'] ?? '')).'</div><div class="w-small w-muted">Empfänger: '.e((string)($sc['recipient'] ?? '')).'</div></td>';
        echo '<td><div><strong>Kunde:</strong> '.e((string)($cc['reason'] ?? '')).'</div><div><strong>Außendienst:</strong> '.e((string)($sc['reason'] ?? '')).'</div></td>';
        echo '</tr>';
    }
    if (!$rows) { echo '<tr><td colspan="7"><div class="w-empty">Keine Angebote für die Reminder-Diagnose gefunden.</div></td></tr>'; }
    echo '</tbody></table></div><div class="uk-card-footer"><div class="uk-alert-primary" uk-alert><strong>Lesart:</strong> Grün = sofort versandbereit, Gelb = noch nicht fällig, Rot = fachlicher Fehler wie fehlender Empfänger, Grau = bewusst ausgeschlossen. Wenn ein Angebot hier nicht grün wird, steht der konkrete Ausschlussgrund in der letzten Spalte.</div></div></div>';
}

function wenzel_process_due_sales_reminders(int $limit = 25): array {
    $pdo = Database::pdo();
    if (wenzel_internal_reminder_is_weekend()) {
        return wenzel_internal_reminder_weekend_deferred_result();
    }
    $result = ['checked'=>0, 'sent'=>0, 'failed'=>0, 'deferred_weekend'=>false];
    if (!wenzel_sales_reminder_enabled()) { return $result; }
    $limit = max(1, min(100, $limit));
    if (wenzel_sales_reminder_days_default() <= 0) { return $result; }

    // v461: Versandroutine und Prüftabelle verwenden dieselbe Logik.
    // Wenn die Diagnose "versandbereit" zeigt, muss genau dieses Angebot auch von "Reminder jetzt prüfen" verarbeitet werden.
    $diagnostics = wenzel_reminder_diagnostics($limit);
    $rows = [];
    foreach ($diagnostics as $offer) {
        $check = (array)($offer['sales_check'] ?? []);
        if ((string)($check['result'] ?? '') === 'fällig' && (string)($check['reason'] ?? '') === 'versandbereit') {
            $offer['sales_reminder_days'] = (int)($check['days'] ?? wenzel_sales_reminder_days_default());
            $offer['effective_sales_reminder_due_at'] = (string)($check['due_at'] ?? '');
            $offer['sales_email'] = (string)($check['recipient'] ?? '');
            $rows[] = $offer;
        }
    }
    $result['checked'] = count($rows);

    $fromEmail = offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com');
    $fromName = offer_setting_value('offer_mail_from_name','Wenzel Logistics');
    $replyTo = offer_setting_value('offer_mail_reply_to_email','');
    $subjectTemplate = offer_setting_value('offer_sales_reminder_subject', 'Reminder: Angebot {offer.number} nachfassen');
    $bodyTemplate = offer_setting_value('offer_sales_reminder_body', "Hallo {sales.name}\n\nbitte das Angebot {offer.number} für {customer.name} nachfassen.\n\nAngebot: {offer.url}\n\nFreundliche Grüße\nWenzel Kalkulation");

    foreach ($rows as $offer) {
        $offerId = (int)($offer['id'] ?? 0);
        $sales = wenzel_offer_sales_contact_for_reminder($offerId);
        $to = trim((string)(($sales['email'] ?? '') ?: ($offer['sales_email'] ?? '')));
        try {
            if ($offerId <= 0) { throw new RuntimeException('Angebots-ID fehlt.'); }
            if (!$sales && $to === '') { throw new RuntimeException('Kein Außendienst-Ansprechpartner dem Angebot zugeordnet.'); }
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Außendienst-E-Mail fehlt oder ist ungültig.'); }
            if (!$sales) { $sales = ['name'=>'Außendienst','email'=>$to]; }
            $subject = wenzel_offer_sales_reminder_template($subjectTemplate, $offer, [], $sales);
            $body = wenzel_mail_body_with_eyebrow(wenzel_offer_sales_reminder_template($bodyTemplate, $offer, [], $sales), wenzel_mail_template_eyebrow('offer_sales_reminder_eyebrow'));
            $ok = wenzel_send_mail_text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '');
            if (!$ok) { throw new RuntimeException('Mail konnte nicht übergeben werden.'); }

            // v462: Ab hier ist die Mail fachlich versendet.
            // Folgefehler beim Status-Update oder Mail-Log duerfen den erfolgreichen Versand nicht als Fehler zaehlen.
            $postSendWarnings = [];
            $repeatDays = wenzel_sales_reminder_repeat_days_default();
            try {
                $sets = ['sales_reminder_sent_at=NOW()', 'updated_at=NOW()'];
                if (db_column_exists('offers', 'sales_reminder_last_error')) { $sets[] = 'sales_reminder_last_error=NULL'; }
                if (db_column_exists('offers', 'sales_reminder_due_at')) {
                    $sets[] = $repeatDays > 0 ? 'sales_reminder_due_at=DATE_ADD(NOW(), INTERVAL '.(int)$repeatDays.' DAY)' : 'sales_reminder_due_at=NULL';
                }
                if (db_column_exists('offers', 'sales_reminder_days')) { $sets[] = 'sales_reminder_days='.(int)wenzel_sales_reminder_days_default(); }
                $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute([':id'=>$offerId]);
            } catch (Throwable $postSendError) {
                $postSendWarnings[] = 'Status-Update nach Versand fehlgeschlagen: '.$postSendError->getMessage();
            }
            try {
                if (db_table_exists($pdo, 'offer_mail_log')) {
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,NULL,:to_email,"","",:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([':offer_id'=>$offerId, ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$body]);
                }
            } catch (Throwable $postSendError) {
                $postSendWarnings[] = 'Mail-Log nach Versand fehlgeschlagen: '.$postSendError->getMessage();
            }
            if ($postSendWarnings && db_column_exists('offers', 'sales_reminder_last_error')) {
                try { $pdo->prepare('UPDATE offers SET sales_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>implode(' | ', $postSendWarnings), ':id'=>$offerId]); } catch (Throwable $ignore) {}
            }
            $result['sent']++;
        } catch (Throwable $e) {
            if ($offerId > 0 && db_column_exists('offers', 'sales_reminder_last_error')) {
                $pdo->prepare('UPDATE offers SET sales_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>$e->getMessage(), ':id'=>$offerId]);
            }
            if (db_table_exists($pdo, 'offer_mail_log')) {
                try { $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,NULL,:to_email,"","",:reply_to,:subject,"",NULL,"failed",:error,NOW())')->execute([':offer_id'=>$offerId, ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subjectTemplate, ':error'=>$e->getMessage()]); } catch (Throwable $ignore) {}
            }
            $result['failed']++;
        }
    }
    return $result;
}

function wenzel_process_due_customer_reminders(int $limit = 25): array {
    $pdo = Database::pdo();
    $result = ['checked'=>0, 'sent'=>0, 'failed'=>0];
    if (!wenzel_customer_reminder_enabled()) { return $result; }
    $limit = max(1, min(100, $limit));
    if (wenzel_customer_reminder_days_default() <= 0) { return $result; }

    // v461: identische Entscheidungslogik wie in der Prüftabelle.
    $diagnostics = wenzel_reminder_diagnostics($limit);
    $rows = [];
    foreach ($diagnostics as $offer) {
        $check = (array)($offer['customer_check'] ?? []);
        if ((string)($check['result'] ?? '') === 'fällig' && (string)($check['reason'] ?? '') === 'versandbereit') {
            $offer['customer_reminder_days'] = (int)($check['days'] ?? wenzel_customer_reminder_days_default());
            $offer['effective_customer_reminder_due_at'] = (string)($check['due_at'] ?? '');
            $offer['customer_email'] = (string)($check['recipient'] ?? ($offer['customer_email'] ?? ''));
            $rows[] = $offer;
        }
    }
    $result['checked'] = count($rows);

    $fromEmail = offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com');
    $fromName = offer_setting_value('offer_mail_from_name','Wenzel Logistics');
    $replyTo = offer_setting_value('offer_mail_reply_to_email','');
    $subjectTemplate = offer_setting_value('offer_customer_reminder_subject', 'Erinnerung: Angebot {offer.number}');
    $bodyTemplate = offer_setting_value('offer_customer_reminder_body', "Sehr geehrte Damen und Herren,\n\nwir möchten Sie freundlich an unser Angebot {offer.number} erinnern.\n\nSie können das Angebot hier abrufen und bearbeiten: {offer.url}\n\nFür Rückfragen stehen wir gerne zur Verfügung.\n\nFreundliche Grüße\nWenzel Logistics");

    foreach ($rows as $offer) {
        $offerId = (int)($offer['id'] ?? 0);
        $to = trim((string)($offer['customer_email'] ?? ''));
        try {
            if ($offerId <= 0) { throw new RuntimeException('Angebots-ID fehlt.'); }
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Kunden-E-Mail fehlt oder ist ungültig.'); }
            $subject = wenzel_offer_customer_reminder_template($subjectTemplate, $offer, []);
            $body = wenzel_mail_body_with_eyebrow(wenzel_offer_customer_reminder_template($bodyTemplate, $offer, []), wenzel_mail_template_eyebrow('offer_customer_reminder_eyebrow'));
            $ok = wenzel_send_mail_text($to, $subject, $body, $fromEmail, $fromName, $replyTo, '', '');
            if (!$ok) { throw new RuntimeException('Mail konnte nicht übergeben werden.'); }

            // v462: Mail wurde versendet; nachgelagerte Persistenzfehler nicht als Versandfehler zaehlen.
            $postSendWarnings = [];
            $repeatDays = wenzel_customer_reminder_repeat_days_default();
            try {
                $sets = ['customer_reminder_sent_at=NOW()', 'updated_at=NOW()'];
                if (db_column_exists('offers', 'customer_reminder_last_error')) { $sets[] = 'customer_reminder_last_error=NULL'; }
                if (db_column_exists('offers', 'customer_reminder_due_at')) {
                    $sets[] = $repeatDays > 0 ? 'customer_reminder_due_at=DATE_ADD(NOW(), INTERVAL '.(int)$repeatDays.' DAY)' : 'customer_reminder_due_at=NULL';
                }
                if (db_column_exists('offers', 'customer_reminder_days')) { $sets[] = 'customer_reminder_days='.(int)wenzel_customer_reminder_days_default(); }
                $pdo->prepare('UPDATE offers SET '.implode(',', $sets).' WHERE id=:id')->execute([':id'=>$offerId]);
            } catch (Throwable $postSendError) {
                $postSendWarnings[] = 'Status-Update nach Versand fehlgeschlagen: '.$postSendError->getMessage();
            }
            try {
                if (db_table_exists($pdo, 'offer_mail_log')) {
                    $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,NULL,:to_email,"","",:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([':offer_id'=>$offerId, ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$body]);
                }
            } catch (Throwable $postSendError) {
                $postSendWarnings[] = 'Mail-Log nach Versand fehlgeschlagen: '.$postSendError->getMessage();
            }
            if ($postSendWarnings && db_column_exists('offers', 'customer_reminder_last_error')) {
                try { $pdo->prepare('UPDATE offers SET customer_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>implode(' | ', $postSendWarnings), ':id'=>$offerId]); } catch (Throwable $ignore) {}
            }
            $result['sent']++;
        } catch (Throwable $e) {
            if ($offerId > 0 && db_column_exists('offers', 'customer_reminder_last_error')) {
                $pdo->prepare('UPDATE offers SET customer_reminder_last_error=:err, updated_at=NOW() WHERE id=:id')->execute([':err'=>$e->getMessage(), ':id'=>$offerId]);
            }
            $result['failed']++;
        }
    }
    return $result;
}

function wenzel_process_due_offer_reminders(int $limit = 25): array {
    $dailyPriceAutoReject = wenzel_auto_reject_stale_daily_price_offers(max(50, $limit));
    $customer = wenzel_process_due_customer_reminders($limit);
    $sales = wenzel_process_due_sales_reminders($limit);
    return ['daily_price_auto_reject'=>$dailyPriceAutoReject, 'customer'=>$customer, 'sales'=>$sales];
}

function wenzel_offer_final_status_keys(PDO $pdo): array {
    $final = [];
    foreach (wenzel_offer_status_defaults() as $status) {
        if ((int)($status[4] ?? 0) !== 1) { continue; }
        $key = wenzel_offer_status_key((string)($status[0] ?? ''));
        if ($key !== '') { $final[$key] = true; }
    }
    if (db_table_exists($pdo, 'offer_statuses')) {
        try {
            wenzel_ensure_offer_statuses_seeded();
            foreach ($pdo->query('SELECT status_key,label FROM offer_statuses WHERE is_final=1')->fetchAll() ?: [] as $status) {
                foreach ([(string)($status['status_key'] ?? ''), (string)($status['label'] ?? '')] as $value) {
                    $key = wenzel_offer_status_key($value);
                    if ($key !== '') { $final[$key] = true; }
                }
            }
        } catch (Throwable $e) {
            error_log('Final offer statuses could not be loaded for daily-price auto rejection: '.$e->getMessage());
        }
    }
    return $final;
}

function wenzel_daily_price_no_response_reason_id(PDO $pdo): int {
    wenzel_offer_rejection_schema_ensure($pdo);
    $label = 'Keine Rückmeldung';
    $stmt = $pdo->prepare('SELECT id FROM offer_rejection_reasons WHERE LOWER(TRIM(label))=LOWER(:label) ORDER BY is_active DESC,id LIMIT 1');
    $stmt->execute([':label'=>$label]);
    $id = (int)($stmt->fetchColumn() ?: 0);
    if ($id > 0) {
        $pdo->prepare('UPDATE offer_rejection_reasons SET is_active=1,updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
        return $id;
    }
    $insert = $pdo->prepare('INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at) VALUES (:label,35,1,NOW(),NOW())');
    $insert->execute([':label'=>$label]);
    $stmt->execute([':label'=>$label]);
    return (int)($stmt->fetchColumn() ?: 0);
}

function wenzel_auto_reject_stale_daily_price_offers(int $limit = 100): array {
    $result = ['checked'=>0, 'eligible'=>0, 'rejected'=>0, 'not_daily_price'=>0, 'already_final'=>0, 'conflicts'=>0, 'failed'=>0, 'errors'=>[]];
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offers') || !db_table_exists($pdo, 'offer_block_instances')) { return $result; }
        $limit = max(1, min(500, $limit));
        $deliveryExpr = wenzel_offer_delivery_expr_sql('o');
        if ($deliveryExpr === 'NULL') { return $result; }
        $finalStatuses = wenzel_offer_final_status_keys($pdo);
        $reasonId = 0;
        $update = null;
        $batchSize = max(100, min(500, $limit * 5));
        $offset = 0;
        while ($result['rejected'] < $limit) {
            // In Seiten lesen: Ein LIMIT vor der fachlichen Prüfung blockierte bisher
            // neuere Tagespreisangebote, sobald davor genügend finale oder andere
            // Angebotsarten lagen.
            $stmt = $pdo->query('SELECT o.id,o.offer_number,o.status,'.$deliveryExpr.' AS customer_delivery_at
                FROM offers o
                WHERE '.$deliveryExpr.' IS NOT NULL
                  AND '.$deliveryExpr.'<=DATE_SUB(NOW(),INTERVAL 2 DAY)
                ORDER BY customer_delivery_at,o.id
                LIMIT '.$batchSize.' OFFSET '.$offset);
            $candidates = $stmt ? ($stmt->fetchAll() ?: []) : [];
            if (!$candidates) { break; }
            $offset += count($candidates);
            foreach ($candidates as $offer) {
                if ($result['rejected'] >= $limit) { break; }
            $result['checked']++;
            $offerId = (int)($offer['id'] ?? 0);
            $oldStatus = (string)($offer['status'] ?? '');
            $statusKey = wenzel_offer_status_key($oldStatus);
            if (isset($finalStatuses[$statusKey])) {
                $result['already_final']++;
                continue;
            }
            if (!\App\Services\OfferContactRoleService::isPureDailyPriceOffer($pdo, $offerId)) {
                $result['not_daily_price']++;
                continue;
            }
            $result['eligible']++;
            try {
                if ($reasonId <= 0) { $reasonId = wenzel_daily_price_no_response_reason_id($pdo); }
                if ($reasonId <= 0) { throw new RuntimeException('Ablehnungsgrund „Keine Rückmeldung“ konnte nicht ermittelt werden.'); }
                if (!$update) {
                    $update = $pdo->prepare('UPDATE offers
                        SET status="rejected",
                            rejection_reason_id=:reason_id,
                            rejection_reason_label="Keine Rückmeldung",
                            rejection_note="Automatisch nach 2 Tagen ohne finalen Status.",
                            rejected_at=NOW(),
                            rejected_by=NULL,
                            updated_by=NULL,
                            updated_at=NOW()
                        WHERE id=:id AND status=:old_status');
                }
                $update->execute([':reason_id'=>$reasonId, ':id'=>$offerId, ':old_status'=>$oldStatus]);
                if ($update->rowCount() !== 1) {
                    $result['conflicts']++;
                    continue;
                }
                $result['rejected']++;
                Audit::log('offer.status.auto_rejected_no_response', null, 'offer', (string)$offerId, [
                    'from'=>$statusKey,
                    'to'=>'rejected',
                    'reason'=>'Keine Rückmeldung',
                    'customer_delivery_at'=>(string)($offer['customer_delivery_at'] ?? ''),
                    'threshold_days'=>2,
                    'pure_daily_price_offer'=>true,
                ]);
            } catch (Throwable $offerError) {
                $result['failed']++;
                $result['errors'][] = '#'.$offerId.': '.$offerError->getMessage();
            }
            }
            if (count($candidates) < $batchSize) { break; }
        }
    } catch (Throwable $e) {
        $result['failed']++;
        $result['errors'][] = $e->getMessage();
    }
    if (count($result['errors']) > 20) { $result['errors'] = array_slice($result['errors'], 0, 20); }
    return $result;
}

function wenzel_log_test_mail(?int $sentBy, string $to, string $subject, string $body, string $replyTo, string $status, string $error = ''): void {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_mail_log')) { return; }
        $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (NULL,:sent_by,:to_email,NULL,NULL,:reply_to,:subject,:body,NULL,:status,:error,NOW())')->execute([
            ':sent_by'=>$sentBy,
            ':to_email'=>$to,
            ':reply_to'=>$replyTo,
            ':subject'=>$subject,
            ':body'=>$body,
            ':status'=>$status,
            ':error'=>$error,
        ]);
    } catch (Throwable) {}
}

function wenzel_recent_test_mails(int $limit = 10): array {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_mail_log')) { return []; }
        $limit = max(1, min(25, $limit));
        $stmt = $pdo->query('SELECT * FROM offer_mail_log WHERE offer_id IS NULL ORDER BY created_at DESC LIMIT '.$limit);
        return $stmt ? $stmt->fetchAll() : [];
    } catch (Throwable) {
        return [];
    }
}

function wenzel_mail_transport_label(string $transport): string {
    return match ($transport) {
        'smtp' => 'SMTP',
        'php_mail' => 'PHP mail() / Systemmail',
        'microsoft_graph_delegated' => 'Microsoft Graph vorbereitet',
        'smtp_oauth' => 'SMTP OAuth vorbereitet',
        default => $transport,
    };
}


function wenzel_pdf_stream_clean(string $binary, string $filename, bool $inline = true): void {
    // Keine PHP-Warnings/HTML-Ausgaben vor dem PDF erlauben.
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!str_starts_with($binary, '%PDF')) {
        throw new RuntimeException('PDF-Ausgabe ist beschädigt oder enthält keine PDF-Signatur.');
    }
    header_remove();
    header('Content-Type: application/pdf');
    header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.addslashes($filename).'"');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: '.strlen($binary));
    echo $binary;
    exit;
}


function wenzel_offer_current_user_approval_contact_ids(PDO $pdo, array $user): array {
    $ids = [];
    $linked = (int)($user['wenzel_contact_id'] ?? 0);
    if ($linked > 0) { $ids[] = $linked; }
    if (db_table_exists($pdo, 'wenzel_contacts')) {
        $emails = [];
        foreach (['email','username'] as $field) {
            $value = trim((string)($user[$field] ?? ''));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) { $emails[] = mb_strtolower($value); }
        }
        $emails = array_values(array_unique($emails));
        if ($emails) {
            try {
                $ph = [];
                $params = [];
                foreach ($emails as $i => $email) { $key=':approval_email_'.$i; $ph[]=$key; $params[$key]=$email; }
                $stmt = $pdo->prepare('SELECT id FROM wenzel_contacts WHERE is_active=1 AND LOWER(email) IN ('.implode(',', $ph).')');
                $stmt->execute($params);
                foreach (($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) as $id) { $ids[] = (int)$id; }
            } catch (Throwable $e) {}
        }
    }
    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

function wenzel_offer_contact_labels(PDO $pdo, array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids || !db_table_exists($pdo, 'wenzel_contacts')) { return []; }
    try {
        $ph=[]; $params=[];
        foreach ($ids as $i=>$id) { $key=':contact_label_'.$i; $ph[]=$key; $params[$key]=$id; }
        $stmt=$pdo->prepare('SELECT id, name, email FROM wenzel_contacts WHERE id IN ('.implode(',', $ph).') ORDER BY name');
        $stmt->execute($params);
        $labels=[];
        foreach (($stmt->fetchAll() ?: []) as $row) {
            $label=trim((string)($row['name'] ?? ''));
            $email=trim((string)($row['email'] ?? ''));
            $labels[] = $label !== '' ? ($email !== '' ? $label.' · '.$email : $label) : ($email !== '' ? $email : ('Kontakt #'.(int)$row['id']));
        }
        return $labels;
    } catch (Throwable $e) { return []; }
}


/**
 * v1428: Serverseitige Livesuche für die Angebotsanlage.
 * Die Endpunkte liefern bewusst nur kleine, strukturierte Ergebnismengen.
 */


/**
 * v1335: Stellt die Angebotsstati fuer den Freigabeprozess technisch bereit.
 *
 * Bestehende ENUM-Werte werden aus dem aktuellen Schema ausgelesen und
 * unverändert übernommen; approval_pending und approved werden direkt vor sent ergänzt.
 * Bei VARCHAR-Spalten ist keine Strukturänderung erforderlich.
 */
function wenzel_offer_waiting_approval_status_schema_ensure(PDO $pdo): void {
    try {
        if (!db_table_exists($pdo, 'offers')) { return; }
        $columnStmt = $pdo->query("SHOW COLUMNS FROM offers LIKE 'status'");
        $column = $columnStmt ? $columnStmt->fetch() : null;
        $type = strtolower(trim((string)($column['Type'] ?? '')));
        if ($type !== '' && str_starts_with($type, 'enum(') && (!str_contains($type, "'approval_pending'") || !str_contains($type, "'approved'"))) {
            preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", (string)($column['Type'] ?? ''), $matches);
            $values = [];
            foreach (($matches[1] ?? []) as $rawValue) {
                $value = stripcslashes((string)$rawValue);
                if ($value !== '' && !in_array($value, $values, true)) { $values[] = $value; }
            }
            $sentIndex = array_search('sent', $values, true);
            $insertIndex = $sentIndex === false ? count($values) : (int)$sentIndex;
            foreach (['approval_pending', 'approved'] as $approvalStatus) {
                if (!in_array($approvalStatus, $values, true)) {
                    array_splice($values, $insertIndex, 0, [$approvalStatus]);
                    $insertIndex++;
                }
            }
            if ($values) {
                $enumSql = implode(',', array_map(static fn(string $value): string => "'".str_replace(["\\", "'"], ["\\\\", "\\'"], $value)."'", $values));
                $nullSql = strtoupper((string)($column['Null'] ?? 'NO')) === 'YES' ? ' NULL' : ' NOT NULL';
                $default = $column['Default'] ?? null;
                $defaultSql = $default === null ? '' : ' DEFAULT '.$pdo->quote((string)$default);
                $pdo->exec('ALTER TABLE offers MODIFY COLUMN status ENUM('.$enumSql.')'.$nullSql.$defaultSql);
            }
        }

        if (db_table_exists($pdo, 'offer_statuses')) {
            $pdo->exec("INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at)
                VALUES ('approval_pending','Warte auf Freigabe',25,1,0,0,0,NOW(),NOW())
                ON DUPLICATE KEY UPDATE label=VALUES(label), sort_order=VALUES(sort_order), is_active=1, is_final=0, reminder_customer_enabled=0, reminder_sales_enabled=0, updated_at=NOW()");
            $pdo->exec("INSERT INTO offer_statuses (status_key,label,sort_order,is_active,is_final,reminder_customer_enabled,reminder_sales_enabled,created_at,updated_at)
                VALUES ('approved','Freigegeben',28,1,0,0,0,NOW(),NOW())
                ON DUPLICATE KEY UPDATE label=VALUES(label), sort_order=VALUES(sort_order), is_active=1, is_final=0, reminder_customer_enabled=0, reminder_sales_enabled=0, updated_at=NOW()");
        }
    } catch (Throwable $e) {
        error_log('Offer waiting approval status schema ensure failed: '.$e->getMessage());
    }
}

function wenzel_offer_approval_schema_ensure(PDO $pdo): void {
    wenzel_offer_waiting_approval_status_schema_ensure($pdo);
    wenzel_offer_rejection_schema_ensure($pdo);
    try {
        if (!db_table_exists($pdo, 'offers')) { return; }
        if (!db_column_exists('offers','approval_status')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_status VARCHAR(40) NOT NULL DEFAULT 'not_requested' AFTER status"); }
        if (!db_column_exists('offers','approval_mode')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_mode ENUM('all','any') NOT NULL DEFAULT 'all' AFTER approval_status"); }
        if (!db_column_exists('offers','approval_responsible_contact_id')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_responsible_contact_id INT UNSIGNED NULL AFTER approval_status"); }
        if (!db_column_exists('offers','approval_requested_by')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_requested_by INT UNSIGNED NULL AFTER approval_responsible_contact_id"); }
        if (!db_column_exists('offers','approval_requested_at')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_requested_at DATETIME NULL AFTER approval_requested_by"); }
        if (!db_column_exists('offers','approval_decided_by')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_decided_by INT UNSIGNED NULL AFTER approval_requested_at"); }
        if (!db_column_exists('offers','approval_decided_at')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_decided_at DATETIME NULL AFTER approval_decided_by"); }
        if (!db_column_exists('offers','approval_note')) { $pdo->exec("ALTER TABLE offers ADD COLUMN approval_note TEXT NULL AFTER approval_decided_at"); }
        if (!db_table_exists($pdo, 'offer_approval_log')) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS offer_approval_log (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_id INT UNSIGNED NOT NULL,
                action VARCHAR(60) NOT NULL,
                responsible_contact_id INT UNSIGNED NULL,
                user_id INT UNSIGNED NULL,
                note TEXT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_offer_approval_log_offer (offer_id),
                INDEX idx_offer_approval_log_action (action)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if (!db_table_exists($pdo, 'offer_approvals')) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS offer_approvals (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_id INT UNSIGNED NOT NULL,
                approver_contact_id INT UNSIGNED NOT NULL,
                status ENUM('pending','approved','rejected','not_required') NOT NULL DEFAULT 'pending',
                decided_by_user_id INT UNSIGNED NULL,
                comment TEXT NULL,
                decided_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE KEY uq_offer_approver (offer_id, approver_contact_id),
                KEY idx_offer_approvals_contact (approver_contact_id, status),
                KEY idx_offer_approvals_offer (offer_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if (db_table_exists($pdo, 'offer_approvals')) {
            $pdo->exec("INSERT IGNORE INTO offer_approvals
                (offer_id,approver_contact_id,status,decided_by_user_id,comment,decided_at,created_at,updated_at)
                SELECT id,approval_responsible_contact_id,
                    CASE approval_status WHEN 'approved' THEN 'approved' WHEN 'rejected' THEN 'rejected' ELSE 'pending' END,
                    approval_decided_by,approval_note,approval_decided_at,
                    COALESCE(approval_requested_at,created_at,NOW()),
                    COALESCE(approval_decided_at,approval_requested_at,updated_at,NOW())
                FROM offers
                WHERE approval_responsible_contact_id IS NOT NULL
                  AND approval_responsible_contact_id>0
                  AND approval_status IN ('requested','approved','rejected')");
        }
    } catch (Throwable $e) {}
}

function wenzel_offer_approval_rows(PDO $pdo, int $offerId): array {
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_approvals')) { return []; }
    try {
        $stmt = $pdo->prepare('SELECT oa.*,wc.name AS approver_name,wc.email AS approver_email,u.name AS decided_by_name
            FROM offer_approvals oa
            LEFT JOIN wenzel_contacts wc ON wc.id=oa.approver_contact_id
            LEFT JOIN users u ON u.id=oa.decided_by_user_id
            WHERE oa.offer_id=:offer_id
            ORDER BY wc.name,oa.id');
        $stmt->execute([':offer_id'=>$offerId]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function wenzel_offer_approval_status_meta(string $status): array {
    return match ($status) {
        'requested' => ['label'=>'Freigabe angefordert','class'=>'uk-label-warning','icon'=>'clock','ok'=>false],
        'approved' => ['label'=>'Freigegeben','class'=>'w-badge-active','icon'=>'check','ok'=>true],
        'rejected' => ['label'=>'Abgelehnt','class'=>'uk-label-danger','icon'=>'ban','ok'=>false],
        default => ['label'=>'Nicht angefordert','class'=>'w-badge-disabled','icon'=>'lock','ok'=>false],
    };
}

function wenzel_offer_approval_status(array $offer): string {
    return trim((string)($offer['approval_status'] ?? '')) ?: 'not_requested';
}

function wenzel_offer_customer_send_allowed(array $offer): bool {
    // Die Bearbeitungssperre schützt ausschließlich den Angebotsinhalt und darf den Versand nicht blockieren.
    // Fachlich freigegebene Angebote dürfen gesendet werden. Ein bereits auf "Gesendet" stehendes Angebot
    // darf ebenfalls erneut versendet werden, auch wenn historische Datensätze keinen Approval-Status enthalten.
    $status = wenzel_offer_status_key((string)($offer['status'] ?? 'draft'));
    return wenzel_offer_approval_status($offer) === 'approved' || in_array($status, ['approved','sent'], true);
}

function wenzel_offer_approval_log(PDO $pdo, int $offerId, string $action, ?int $responsibleContactId = null, string $note = ''): void {
    try {
        if (!db_table_exists($pdo, 'offer_approval_log')) { return; }
        $pdo->prepare('INSERT INTO offer_approval_log (offer_id, action, responsible_contact_id, user_id, note, created_at) VALUES (:offer_id,:action,:responsible_contact_id,:user_id,:note,NOW())')->execute([
            ':offer_id'=>$offerId,
            ':action'=>$action,
            ':responsible_contact_id'=>$responsibleContactId,
            ':user_id'=>current_user_id(),
            ':note'=>$note,
        ]);
    } catch (Throwable $e) {}
}


function wenzel_offer_approval_url(int $offerId): string {
    return str_replace('/admin/offers/show?id=', '/admin/offers/approval?id=', wenzel_offer_admin_url($offerId));
}

function wenzel_offer_approval_request_mail(PDO $pdo, int $offerId, int $responsibleContactId, string $note = ''): array {
    $result = ['ok'=>false, 'to'=>'', 'error'=>''];
    try {
        if ($offerId <= 0 || $responsibleContactId <= 0) { throw new RuntimeException('Angebot oder Freigabeverantwortlicher fehlt.'); }
        $offerStmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.email AS customer_email, cc.email AS contact_email, cc.first_name, cc.last_name FROM offers o LEFT JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id WHERE o.id=:id LIMIT 1');
        $offerStmt->execute([':id'=>$offerId]);
        $offer = $offerStmt->fetch();
        if (!$offer) { throw new RuntimeException('Angebot für Freigabemail nicht gefunden.'); }
        if (!db_table_exists($pdo, 'wenzel_contacts')) { throw new RuntimeException('Ansprechpartner-Tabelle fehlt.'); }
        $contactStmt = $pdo->prepare('SELECT * FROM wenzel_contacts WHERE id=:id LIMIT 1');
        $contactStmt->execute([':id'=>$responsibleContactId]);
        $contact = $contactStmt->fetch();
        if (!$contact) { throw new RuntimeException('Freigabeverantwortlicher wurde nicht gefunden.'); }
        $to = trim((string)($contact['email'] ?? ''));
        $result['to'] = $to;
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Freigabeverantwortlicher hat keine gültige E-Mail-Adresse.'); }

        $user = Auth::user() ?: [];
        $fromEmail = trim((string)offer_setting_value('offer_mail_from_email','angebote@wenzel-logistics.com'));
        $fromName = trim((string)offer_setting_value('offer_mail_from_name','Wenzel Logistics'));
        $replyTo = wenzel_offer_default_reply_to($user);
        // Wichtig: Absender und Empfänger dürfen gleich sein. Kein Self-Send-Block.
        $approvalUrl = wenzel_offer_approval_url($offerId);
        $subjectTpl = offer_setting_value('offer_approval_request_subject', 'Freigabe erforderlich: Angebot {offer.number}');
        $bodyTpl = offer_setting_value('offer_approval_request_body', "Hallo,\n\nfür das Angebot {offer.number} ist eine Freigabe erforderlich.\n\nKunde: {customer.name}\nAngebot: {offer.title}\n\nFreigabeseite: {approval.url}\n\nNachricht:\n{approval.note}\n\nFreundliche Grüße\n{user.name}");
        $map = [
            '{approval.url}' => $approvalUrl,
            '{approval.note}' => $note !== '' ? $note : '—',
            '{approval.responsible.name}' => (string)($contact['name'] ?? ''),
            '{approval.responsible.email}' => $to,
        ];
        $subject = strtr(wenzel_offer_mail_template($subjectTpl, $offer, $user), $map);
        $bodyHtml = wenzel_mail_body_with_eyebrow(strtr(wenzel_offer_mail_template_html($bodyTpl, $offer, $user), $map), wenzel_mail_template_eyebrow('offer_approval_request_eyebrow'));
        $ok = wenzel_send_mail_text($to, $subject, $bodyHtml, $fromEmail, $fromName, $replyTo, '', '', true);
        if (!$ok) { throw new RuntimeException('Mail konnte nicht an den Freigabeverantwortlichen übergeben werden.'); }
        if (db_table_exists($pdo, 'offer_mail_log')) {
            try {
                $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,"","",:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([
                    ':offer_id'=>$offerId, ':sent_by'=>current_user_id(), ':to_email'=>$to, ':reply_to'=>$replyTo, ':subject'=>$subject, ':body'=>$bodyHtml
                ]);
            } catch (Throwable $ignore) {}
        }
        $result['ok'] = true;
        return $result;
    } catch (Throwable $e) {
        $result['error'] = $e->getMessage();
        if (db_table_exists($pdo, 'offer_mail_log')) {
            try {
                $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,"","","","Freigabeanforderung","",NULL,"failed",:error,NOW())')->execute([
                    ':offer_id'=>$offerId, ':sent_by'=>current_user_id(), ':to_email'=>$result['to'], ':error'=>$result['error']
                ]);
            } catch (Throwable $ignore) {}
        }
        return $result;
    }
}

/**
 * v1336: Informiert nach erteilter Freigabe den Anforderer und den im Angebot
 * zugeordneten Außendienst. Doppelte E-Mail-Adressen werden zusammengeführt.
 * Der Mailversand ist bewusst nachgelagert: Eine technische Mailstörung darf
 * die bereits fachlich erteilte Freigabe nicht zurücknehmen.
 */
function wenzel_offer_approval_granted_mail(PDO $pdo, int $offerId, string $note = ''): array {
    $result = ['ok'=>false, 'to'=>'', 'cc'=>'', 'recipients'=>[], 'error'=>''];
    try {
        if ($offerId <= 0) { throw new RuntimeException('Angebot fehlt.'); }

        $offerStmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.email AS customer_email, cc.email AS contact_email, cc.first_name, cc.last_name, req.name AS approval_requester_name, req.email AS approval_requester_email FROM offers o LEFT JOIN customers c ON c.id=o.customer_id LEFT JOIN customer_contacts cc ON cc.id=o.customer_contact_id LEFT JOIN users req ON req.id=o.approval_requested_by WHERE o.id=:id LIMIT 1');
        $offerStmt->execute([':id'=>$offerId]);
        $offer = $offerStmt->fetch();
        if (!$offer) { throw new RuntimeException('Angebot für Freigabebenachrichtigung nicht gefunden.'); }

        $recipients = [];
        $addRecipient = static function(string $email, string $name, string $role) use (&$recipients): void {
            $email = trim($email);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { return; }
            $key = strtolower($email);
            if (!isset($recipients[$key])) {
                $recipients[$key] = ['email'=>$email, 'name'=>trim($name), 'roles'=>[$role]];
                return;
            }
            if (!in_array($role, $recipients[$key]['roles'], true)) { $recipients[$key]['roles'][] = $role; }
            if ($recipients[$key]['name'] === '' && trim($name) !== '') { $recipients[$key]['name'] = trim($name); }
        };

        $requesterName = trim((string)($offer['approval_requester_name'] ?? ''));
        $requesterEmail = trim((string)($offer['approval_requester_email'] ?? ''));
        $addRecipient($requesterEmail, $requesterName, 'requester');

        $sales = \App\Services\OfferContactAssignmentService::contactByRole($offerId, 'sales');
        $salesName = trim((string)($sales['name'] ?? ''));
        $salesEmail = trim((string)($sales['email'] ?? ''));
        $addRecipient($salesEmail, $salesName, 'sales');

        if (!$recipients) {
            throw new RuntimeException('Weder der Anforderer noch der zugeordnete Außendienst hat eine gültige E-Mail-Adresse.');
        }

        $recipientRows = array_values($recipients);
        $to = (string)$recipientRows[0]['email'];
        $cc = implode(', ', array_map(static fn(array $row): string => (string)$row['email'], array_slice($recipientRows, 1)));
        $result['to'] = $to;
        $result['cc'] = $cc;
        $result['recipients'] = array_map(static fn(array $row): array => [
            'email'=>(string)$row['email'],
            'name'=>(string)$row['name'],
            'roles'=>array_values($row['roles']),
        ], $recipientRows);

        $approver = Auth::user() ?: [];
        [$fromEmail, $fromName, $replyTo] = wenzel_mail_sender_context($approver);
        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Technische Absenderadresse ist nicht korrekt gesetzt.');
        }
        $bcc = trim((string)offer_setting_value('offer_mail_archive_bcc', ''));
        $approvalUrl = wenzel_offer_approval_url($offerId);
        $subjectTpl = offer_setting_value('offer_approval_granted_subject', 'Freigabe erteilt: Angebot {offer.number}');
        $bodyTpl = offer_setting_value('offer_approval_granted_body', "Hallo,\n\ndas Angebot {offer.number} wurde freigegeben und kann nun an den Kunden versendet werden.\n\nKunde: {customer.name}\nAngebot: {offer.title}\nFreigegeben von: {approval.approved_by.name}\n\nFreigabekommentar:\n{approval.note}\n\nAngebot und Freigabe öffnen:\n{approval.url}\n\nFreundliche Grüße\nWenzel WeConnect");
        $map = [
            '{approval.url}' => $approvalUrl,
            '{approval.note}' => $note !== '' ? $note : '—',
            '{approval.approved_by.name}' => trim((string)($approver['name'] ?? $approver['username'] ?? '')),
            '{approval.approved_by.email}' => trim((string)($approver['email'] ?? '')),
            '{approval.requester.name}' => $requesterName,
            '{approval.requester.email}' => $requesterEmail,
            '{sales.name}' => $salesName,
            '{sales.email}' => $salesEmail,
        ];
        $subject = trim(strtr(wenzel_offer_mail_template($subjectTpl, $offer, $approver), $map));
        if ($subject === '') { $subject = 'Freigabe erteilt: Angebot '.(string)($offer['offer_number'] ?? ''); }
        $htmlMap = [];
        foreach ($map as $placeholder => $value) {
            $htmlMap[$placeholder] = $placeholder === '{approval.note}'
                ? nl2br(e((string)$value))
                : e((string)$value);
        }
        $bodyHtml = wenzel_mail_body_with_eyebrow(strtr(wenzel_offer_mail_template_html($bodyTpl, $offer, $approver), $htmlMap), wenzel_mail_template_eyebrow('offer_approval_granted_eyebrow'));

        if (!wenzel_send_mail_text($to, $subject, $bodyHtml, $fromEmail, $fromName, $replyTo, $cc, $bcc, true)) {
            throw new RuntimeException('Freigabebenachrichtigung konnte nicht an den Mailserver übergeben werden.');
        }

        if (db_table_exists($pdo, 'offer_mail_log')) {
            try {
                $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,:bcc_email,:reply_to,:subject,:body,NULL,"sent","",NOW())')->execute([
                    ':offer_id'=>$offerId,
                    ':sent_by'=>current_user_id(),
                    ':to_email'=>$to,
                    ':cc_email'=>$cc,
                    ':bcc_email'=>$bcc,
                    ':reply_to'=>$replyTo,
                    ':subject'=>$subject,
                    ':body'=>$bodyHtml,
                ]);
            } catch (Throwable $ignore) {}
        }

        $result['ok'] = true;
        return $result;
    } catch (Throwable $e) {
        $result['error'] = $e->getMessage();
        if (db_table_exists($pdo, 'offer_mail_log')) {
            try {
                $pdo->prepare('INSERT INTO offer_mail_log (offer_id,sent_by,to_email,cc_email,bcc_email,reply_to_email,subject,body,attachment_filename,status,error_message,created_at) VALUES (:offer_id,:sent_by,:to_email,:cc_email,"","","Freigabe erteilt","",NULL,"failed",:error,NOW())')->execute([
                    ':offer_id'=>$offerId,
                    ':sent_by'=>current_user_id(),
                    ':to_email'=>$result['to'],
                    ':cc_email'=>$result['cc'],
                    ':error'=>$result['error'],
                ]);
            } catch (Throwable $ignore) {}
        }
        return $result;
    }
}

function wenzel_offer_approval_contacts(PDO $pdo): array {
    try {
        if (!db_table_exists($pdo, 'wenzel_contacts')) { return []; }
        return $pdo->query('SELECT wc.*, COALESCE(ca.name,d.name,"Allgemein") AS area_name, cr.name AS role_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id WHERE wc.is_active=1 ORDER BY COALESCE(ca.sort_order,d.sort_order,999), COALESCE(ca.name,d.name,"Allgemein"), COALESCE(cr.sort_order,999), wc.name')->fetchAll() ?: [];
    } catch (Throwable $e) { return []; }
}

function wenzel_offer_has_customer_delivery(array $offer): bool {
    foreach (['delivered_at','sent_at','downloaded_at','customer_response_at'] as $col) {
        $v = trim((string)($offer[$col] ?? ''));
        if ($v !== '' && $v !== '0000-00-00 00:00:00') { return true; }
    }
    return in_array(strtolower((string)($offer['status'] ?? '')), ['sent','accepted','rejected','versendet','gesendet'], true);
}

function wenzel_sent_offer_edit_schema_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) { return; }
    try {
        if (!db_table_exists($pdo, 'offers')) { return; }
        if (!db_column_exists('offers', 'sent_edit_unlocked_at')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN sent_edit_unlocked_at DATETIME NULL AFTER updated_at');
        }
        if (!db_column_exists('offers', 'sent_edit_unlocked_by')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN sent_edit_unlocked_by INT NULL AFTER sent_edit_unlocked_at');
        }
    } catch (Throwable $e) {
        error_log('sent edit schema ensure failed: '.$e->getMessage());
    }
}

function wenzel_offer_customer_delivery_ts(array $offer): string {
    $max = '';
    foreach (['delivered_at','sent_at','downloaded_at','customer_response_at'] as $col) {
        $v = trim((string)($offer[$col] ?? ''));
        if ($v !== '' && $v !== '0000-00-00 00:00:00' && ($max === '' || strcmp($v, $max) > 0)) {
            $max = $v;
        }
    }
    return $max;
}

function wenzel_offer_sent_edit_is_unlocked(array $offer): bool {
    if (!wenzel_offer_has_customer_delivery($offer)) { return true; }
    $unlock = trim((string)($offer['sent_edit_unlocked_at'] ?? ''));
    if ($unlock === '' || $unlock === '0000-00-00 00:00:00') { return false; }
    $delivery = wenzel_offer_customer_delivery_ts($offer);
    if ($delivery === '') {
        return in_array(strtolower((string)($offer['status'] ?? '')), ['sent','accepted','rejected','versendet','gesendet'], true);
    }
    return strcmp($unlock, $delivery) >= 0;
}

function wenzel_offer_sent_edit_is_locked(array $offer): bool {
    return wenzel_offer_has_customer_delivery($offer) && !wenzel_offer_sent_edit_is_unlocked($offer);
}


function wenzel_offer_rejection_schema_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS offer_rejection_reasons (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            label VARCHAR(190) NOT NULL,
            sort_order INT NOT NULL DEFAULT 100,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_offer_rejection_reasons_active_sort (is_active, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        if (!db_column_exists('offers', 'rejection_reason_id')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN rejection_reason_id INT UNSIGNED NULL AFTER status');
        }
        if (!db_column_exists('offers', 'rejection_reason_label')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN rejection_reason_label VARCHAR(190) NULL AFTER rejection_reason_id');
        }
        if (!db_column_exists('offers', 'rejection_note')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN rejection_note TEXT NULL AFTER rejection_reason_label');
        }
        if (!db_column_exists('offers', 'rejected_at')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN rejected_at DATETIME NULL AFTER rejection_note');
        }
        if (!db_column_exists('offers', 'rejected_by')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN rejected_by INT NULL AFTER rejected_at');
        }
        $count=(int)$pdo->query('SELECT COUNT(*) FROM offer_rejection_reasons')->fetchColumn();
        if ($count === 0) {
            $seed=$pdo->prepare('INSERT INTO offer_rejection_reasons (label,sort_order,is_active,created_at,updated_at) VALUES (:label,:sort,1,NOW(),NOW())');
            foreach ([['Zu teuer',10],['Zu spät abgegeben',20],['Keine Rückmeldung des Kunden',30]] as $row) {
                $seed->execute([':label'=>$row[0],':sort'=>$row[1]]);
            }
        }
    } catch (Throwable $e) {
        error_log('offer rejection schema ensure failed: '.$e->getMessage());
    }
}

function wenzel_offer_rejection_reasons(PDO $pdo, bool $activeOnly=true): array {
    wenzel_offer_rejection_schema_ensure($pdo);
    try {
        $sql='SELECT id,label,sort_order,is_active FROM offer_rejection_reasons'.($activeOnly?' WHERE is_active=1':'').' ORDER BY sort_order,label,id';
        return $pdo->query($sql)->fetchAll() ?: [];
    } catch (Throwable $e) { return []; }
}

function wenzel_offer_status_options(PDO $pdo): array {
    $fallback = [
        'draft'=>'Entwurf',
        'calculation'=>'Kalkulation',
        'review'=>'Prüfung',
        'approval_pending'=>'Warte auf Freigabe',
        'sent'=>'Gesendet',
        'accepted'=>'Angenommen',
        'rejected'=>'Abgelehnt',
        'expired'=>'Abgelaufen',
        'cancelled'=>'Storniert',
        'archived'=>'Archiviert',
    ];
    try {
        if (db_table_exists($pdo, 'offer_statuses')) {
            wenzel_ensure_offer_statuses_seeded();
            $rows = $pdo->query('SELECT status_key,label FROM offer_statuses WHERE is_active=1 ORDER BY sort_order,label')->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $key = trim((string)($row['status_key'] ?? ''));
                if ($key !== '') { $out[$key] = trim((string)($row['label'] ?? $key)) ?: $key; }
            }
            if ($out) { return $out; }
        }
    } catch (Throwable $e) {}
    return $fallback;
}

function wenzel_offer_status_is_edit_locked(string $status): bool {
    $status = wenzel_offer_status_key($status);
    return !in_array($status, ['draft','calculation','review'], true);
}

function wenzel_offer_edit_lock_reason(array $offer): string {
    $status = wenzel_offer_status_key((string)($offer['status'] ?? 'draft'));
    if (wenzel_offer_status_is_edit_locked($status)) {
        $options = [
            'review'=>'Prüfung',
            'approval_pending'=>'Warte auf Freigabe',
            'sent'=>'Gesendet',
            'accepted'=>'Angenommen',
            'rejected'=>'Abgelehnt',
            'expired'=>'Abgelaufen',
            'cancelled'=>'Storniert',
            'archived'=>'Archiviert',
        ];
        return 'Status „'.($options[$status] ?? $status).'“';
    }
    if (wenzel_offer_sent_edit_is_locked($offer)) { return 'bereits an den Kunden übermittelt'; }
    return '';
}

function wenzel_offer_edit_is_locked(array $offer): bool {
    return wenzel_offer_status_is_edit_locked((string)($offer['status'] ?? 'draft')) || wenzel_offer_sent_edit_is_locked($offer);
}

function wenzel_offer_unlock_sent_edit(PDO $pdo, int $offerId): void {
    if ($offerId <= 0) { return; }
    wenzel_sent_offer_edit_schema_ensure($pdo);
    try {
        $sets = [];
        $params = [':id'=>$offerId];
        if (db_column_exists('offers', 'sent_edit_unlocked_at')) { $sets[] = 'sent_edit_unlocked_at=NOW()'; }
        if (db_column_exists('offers', 'sent_edit_unlocked_by')) { $sets[] = 'sent_edit_unlocked_by=:uid'; $params[':uid'] = current_user_id(); }
        if (db_column_exists('offers', 'updated_at')) { $sets[] = 'updated_at=NOW()'; }
        if (!$sets) { return; }
        $pdo->prepare('UPDATE offers SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
        Audit::log('offer.sent_edit_unlocked', current_user_id(), 'offer', (string)$offerId, ['until_next_customer_send'=>true]);
    } catch (Throwable $e) {
        error_log('sent edit unlock failed: '.$e->getMessage());
    }
}

function wenzel_sent_offer_edit_override(): bool {
    return (string)($_GET['confirm_sent_block_edit'] ?? $_POST['confirm_sent_block_edit'] ?? $_GET['confirm_sent_edit'] ?? $_POST['confirm_sent_edit'] ?? '') === '1';
}

function wenzel_current_url_with_param(string $key, string $value): string {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if ($uri === '') { $uri = '/admin/offers'; }
    $parts = parse_url($uri);
    $path = (string)($parts['path'] ?? '/admin/offers');
    $query = [];
    if (!empty($parts['query'])) { parse_str((string)$parts['query'], $query); }
    $query[$key] = $value;
    return $path . '?' . http_build_query($query);
}

function wenzel_current_url_without_sent_edit_params(): string {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if ($uri === '') { return '/admin/offers'; }
    $parts = parse_url($uri);
    $path = (string)($parts['path'] ?? '/admin/offers');
    $query = [];
    if (!empty($parts['query'])) { parse_str((string)$parts['query'], $query); }
    unset($query['confirm_sent_block_edit'], $query['confirm_sent_edit']);
    return $path . ($query ? ('?' . http_build_query($query)) : '');
}

function wenzel_handle_sent_edit_unlock_param(PDO $pdo, int $offerId): void {
    if ($offerId <= 0 || !wenzel_sent_offer_edit_override()) { return; }
    wenzel_offer_unlock_sent_edit($pdo, $offerId);
    redirect(wenzel_current_url_without_sent_edit_params());
}


function wenzel_offer_block_edit_locked(PDO $pdo, int $offerId): bool {
    if ($offerId <= 0) { return false; }
    try {
        wenzel_sent_offer_edit_schema_ensure($pdo);
        $stmt = $pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$offerId]);
        $offer = $stmt->fetch();
        return $offer ? wenzel_offer_edit_is_locked($offer) : false;
    } catch (Throwable $e) { return false; }
}

function wenzel_offer_block_lock_warning_html(int $offerId, bool $withActions = true): string {
    $offer = [];
    try { $pdo=Database::pdo(); $st=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1'); $st->execute([':id'=>$offerId]); $offer=$st->fetch() ?: []; } catch (Throwable $e) {}
    $statusLocked = $offer && wenzel_offer_status_is_edit_locked((string)($offer['status'] ?? 'draft'));
    $reason = $offer ? wenzel_offer_edit_lock_reason($offer) : 'gesperrter Status';
    $html = '<div class="uk-alert-warning w-sent-offer-block-lock" uk-alert><h3>Bearbeitung dieses Angebots ist gesperrt</h3><p>Grund: <strong>'.e($reason).'</strong>.</p><p>Für Änderungen den Status auf der Angebotsdetailseite bewusst auf <strong>Entwurf</strong> oder <strong>Kalkulation</strong> zurücksetzen. Alternativ eine neue Version anlegen.</p>';
    if ($withActions) {
        $html .= '<style>.w-sent-offer-lock-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.w-sent-offer-lock-actions .uk-button{display:inline-flex!important;align-items:center!important;justify-content:center!important;gap:6px;min-height:34px;line-height:1.15!important;padding-top:0!important;padding-bottom:0!important;vertical-align:middle}.w-sent-offer-lock-actions .uk-icon{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;margin:0!important}.w-sent-offer-lock-actions .w-button-label{display:inline-block;line-height:1.15;white-space:nowrap}</style>';
        $html .= '<div class="uk-margin-small-top w-sent-offer-lock-actions">';
        $html .= '<a class="uk-button uk-button-default uk-button-small" href="/admin/offers/show?id='.(int)$offerId.'"><span uk-icon="settings"></span><span class="w-button-label">Status ändern</span></a>';
        $html .= '<a class="uk-button w-primary uk-button-small" href="/admin/offers/create-version?source_id='.(int)$offerId.'"><span uk-icon="copy"></span><span class="w-button-label">Neue Version anlegen</span></a>';
        $html .= '<a class="uk-button uk-button-default uk-button-small" href="/admin/offers/duplicate?source_id='.(int)$offerId.'"><span uk-icon="copy"></span><span class="w-button-label">Duplizieren</span></a>';
        if (!$statusLocked && wenzel_offer_sent_edit_is_locked($offer)) {
            $html .= '<a class="uk-button uk-button-danger uk-button-small" href="'.e(wenzel_current_url_with_param('confirm_sent_block_edit','1')).'" onclick="return confirm(&quot;Wirklich trotzdem bearbeiten? Dadurch können Kundenstand und interner Stand voneinander abweichen.&quot;);"><span uk-icon="warning"></span><span class="w-button-label">Trotzdem bearbeiten</span></a>';
        }
        $html .= '</div>';
    }
    $html .= '</div>';
    return $html;
}

function wenzel_offer_block_lock_page(int $offerId): void {
    page_start('Bausteine gesperrt', 'Dieses Angebot wurde bereits an den Kunden gesendet.');
    echo wenzel_offer_block_lock_warning_html($offerId, true);
    echo '<p><a class="uk-button uk-button-default" href="/admin/offers/show?id='.(int)$offerId.'">Zurück zum Angebot</a></p>';
    page_end();
    exit;
}

function wenzel_offer_version_base_number(string $offerNumber): string {
    $offerNumber = trim($offerNumber);
    $base = preg_replace('/-V\d+$/i', '', $offerNumber);
    return trim((string)$base) !== '' ? trim((string)$base) : $offerNumber;
}

function wenzel_offer_clone_as_version(PDO $pdo, int $sourceId, string $mode = 'version'): int {
    \App\Services\OfferCustomerContactService::ensureSchema($pdo);
    $st=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
    $st->execute([':id'=>$sourceId]);
    $src=$st->fetch();
    if(!$src){ throw new RuntimeException('Ursprungsangebot nicht gefunden.'); }
    $cols = db_table_columns($pdo, 'offers');
    $hasVersionSchema = isset($cols['version_root_id'], $cols['version_number'], $cols['source_offer_id']);
    if ($mode === 'version' && !$hasVersionSchema) {
        throw new RuntimeException('Die Migration 177_offer_version_families.sql wurde noch nicht ausgeführt.');
    }

    $data=[];
    $copyCols = ['offer_company_id','customer_id','customer_address_id','customer_contact_id','template_id','project_name','currency','internal_note','customer_note','load_securing_mode','load_securing_requirements','show_load_securing','customer_reminder_days','sales_reminder_days'];
    foreach ($copyCols as $c) { if (isset($cols[$c])) { $data[$c]=$src[$c] ?? null; } }
    $data['title']=trim((string)($src['title'] ?? '')) . ($mode === 'duplicate' ? ' · Kopie' : '');
    if (isset($cols['status'])) { $data['status']='draft'; }
    if (isset($cols['approval_status'])) { $data['approval_status']='not_requested'; }
    if (isset($cols['offer_date'])) { $data['offer_date']=date('Y-m-d'); }
    if (isset($cols['valid_until'])) { $data['valid_until']=date('Y-m-d', strtotime('+'.(int)offer_setting('default_validity_days','14').' days')); }
    if (isset($cols['created_by'])) { $data['created_by']=current_user_id(); }
    if (isset($cols['updated_by'])) { $data['updated_by']=current_user_id(); }

    $startedTransaction = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $startedTransaction = true;
    }

    try {
        if ($mode === 'duplicate') {
            $companyPrefix = null;
            if (!empty($src['offer_company_id'])) {
                $company = \App\Services\OfferCompanyService::find($pdo, (int)$src['offer_company_id']);
                $companyPrefix = $company ? (string)$company['number_prefix'] : null;
            }
            $newNo = reserve_offer_number($pdo, $companyPrefix);
            if ($hasVersionSchema) {
                $data['version_root_id'] = null;
                $data['version_number'] = 1;
                $data['source_offer_id'] = $sourceId;
            }
        } else {
            $rootId = (int)($src['version_root_id'] ?? 0);
            if ($rootId <= 0) { $rootId = $sourceId; }

            $rootStmt = $pdo->prepare('SELECT id, offer_number, version_number FROM offers WHERE id=:id FOR UPDATE');
            $rootStmt->execute([':id'=>$rootId]);
            $root = $rootStmt->fetch();
            if (!$root) { throw new RuntimeException('Basisangebot der Versionsfamilie wurde nicht gefunden.'); }

            // Das ursprüngliche Angebot wird beim ersten Versionsvorgang als Version 1 markiert.
            $pdo->prepare('UPDATE offers SET version_root_id=:root_id, version_number=CASE WHEN COALESCE(version_number,0)<1 THEN 1 ELSE version_number END WHERE id=:id')
                ->execute([':root_id'=>$rootId, ':id'=>$rootId]);

            $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(version_number),1) FROM offers WHERE id=:root_offer_id OR version_root_id=:family_root_id FOR UPDATE');
            $maxStmt->execute([':root_offer_id'=>$rootId, ':family_root_id'=>$rootId]);
            $nextVersion = max(2, (int)$maxStmt->fetchColumn() + 1);
            $baseNumber = wenzel_offer_version_base_number((string)($root['offer_number'] ?? $src['offer_number'] ?? ''));
            if ($baseNumber === '') { throw new RuntimeException('Basis-Angebotsnummer ist leer.'); }

            do {
                $newNo = $baseNumber.'-V'.$nextVersion;
                $exists = $pdo->prepare('SELECT COUNT(*) FROM offers WHERE offer_number=:offer_number');
                $exists->execute([':offer_number'=>$newNo]);
                if ((int)$exists->fetchColumn() === 0) { break; }
                $nextVersion++;
            } while ($nextVersion < 1000);

            $data['version_root_id'] = $rootId;
            $data['version_number'] = $nextVersion;
            $data['source_offer_id'] = $sourceId;
        }

        $data['offer_number']=$newNo;
        $keys=array_values(array_intersect(array_keys($data), array_keys($cols)));
        $keys[]='created_at'; $keys[]='updated_at';
        $colSql=[]; $valSql=[]; $params=[];
        foreach($keys as $k){ $colSql[]='`'.$k.'`'; if($k==='created_at'||$k==='updated_at'){ $valSql[]='NOW()'; } else { $valSql[]=':'.$k; $params[':'.$k]=$data[$k]; } }

        $pdo->prepare('INSERT INTO offers ('.implode(',',$colSql).') VALUES ('.implode(',',$valSql).')')->execute($params);

        $resolve=$pdo->prepare('SELECT id FROM offers WHERE offer_number=:offer_number LIMIT 1');
        $resolve->execute([':offer_number'=>$newNo]);
        $newId=(int)$resolve->fetchColumn();
        if ($newId<=0) { throw new RuntimeException('Neues Angebot wurde angelegt, seine ID konnte aber nicht ermittelt werden.'); }

        if (db_table_exists($pdo, 'offer_customer_contacts')) {
            $copyCustomerContacts = $pdo->prepare('INSERT INTO offer_customer_contacts
                (offer_id, customer_contact_id, is_primary, receive_email, sort_order, created_at, updated_at)
                SELECT :new_offer_id, customer_contact_id, is_primary, receive_email, sort_order, NOW(), NOW()
                FROM offer_customer_contacts WHERE offer_id=:source_offer_id');
            $copyCustomerContacts->execute([':new_offer_id'=>$newId, ':source_offer_id'=>$sourceId]);
        }

        if (db_table_exists($pdo,'offer_block_instances')) {
            $biCols = db_table_columns($pdo,'offer_block_instances');
            $rows=$pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=:id ORDER BY sort_order,id');
            $rows->execute([':id'=>$sourceId]);
            foreach($rows->fetchAll() as $r){
                $copy=[];
                foreach(['block_id','block_code','group_code','display_number','document_sort_order','title','content','data_json','page_hint','sort_order','is_enabled','edit_status','required_hint','sector_code','text_align','page_break_mode'] as $c){ if(isset($biCols[$c])){ $copy[$c]=$r[$c] ?? null; } }
                $copy['offer_id']=$newId;
                if(isset($biCols['created_by'])){ $copy['created_by']=current_user_id(); }
                if(isset($biCols['updated_by'])){ $copy['updated_by']=current_user_id(); }
                $k2=array_values(array_intersect(array_keys($copy), array_keys($biCols)));
                $k2[]='created_at'; $k2[]='updated_at';
                $csql=[];$vsql=[];$p2=[];
                foreach($k2 as $k){ $csql[]='`'.$k.'`'; if($k==='created_at'||$k==='updated_at'){ $vsql[]='NOW()'; } else { $vsql[]=':'.$k; $p2[':'.$k]=$copy[$k]; } }
                $pdo->prepare('INSERT INTO offer_block_instances ('.implode(',',$csql).') VALUES ('.implode(',',$vsql).')')->execute($p2);
            }
        }

        if ($startedTransaction) { $pdo->commit(); }
    } catch (Throwable $e) {
        if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }

    Audit::log($mode === 'duplicate' ? 'offer.duplicated' : 'offer.version.created', current_user_id(), 'offer', (string)$newId, [
        'source_id'=>$sourceId,
        'offer_number'=>$newNo,
        'version_number'=>$mode === 'version' ? (int)($data['version_number'] ?? 1) : 1,
        'version_root_id'=>$mode === 'version' ? (int)($data['version_root_id'] ?? 0) : null,
    ]);
    return $newId;
}


function db_column_exists(string $table, string $column): bool {
    try {
        $stmt = Database::pdo()->query("SHOW COLUMNS FROM {$table} LIKE " . Database::pdo()->quote($column));
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}


















function wenzel_qr_svg_data_uri(string $value, int $size = 116): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    try {
        if (!class_exists('Endroid\\QrCode\\QrCode') || !class_exists('Endroid\\QrCode\\Writer\\SvgWriter')) { return ''; }
        $qrCodeClass = 'Endroid\\QrCode\\QrCode';
        $writerClass = 'Endroid\\QrCode\\Writer\\SvgWriter';
        $qrCode = new $qrCodeClass(data: $value, size: max(32, $size), margin: 6);
        $writer = new $writerClass();
        $result = $writer->write($qrCode);
        if (method_exists($result, 'getString')) {
            $svg = $result->getString();
            if (trim($svg) !== '') { return 'data:image/svg+xml;base64,' . base64_encode($svg); }
        }
    } catch (Throwable $e) {}
    return '';
}

















function offer_is_freight_matrix_block(array $block): bool {
    // v229: Die Erkennung darf nicht an einem einzigen technischen Code hängen.
    // In alten Angeboten/Bausteinen können Name, Titel, Gruppe oder Code unterschiedlich lauten.
    $detectedKind = \App\Services\OfferBlockEditorRegistry::kind($block);
    if ($detectedKind === 'destination' || $detectedKind === 'freight_spot') {
        return false;
    }

    $code = strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? '')));
    $blockType = strtolower(trim((string)($block['block_type'] ?? '')));
    $groupCode = strtolower(trim((string)($block['group_code'] ?? $block['library_group_code'] ?? '')));
    $libName = strtolower(trim((string)($block['library_name'] ?? '')));
    $title = strtolower(trim((string)($block['title'] ?? '')));
    $haystack = $code.' '.$blockType.' '.$groupCode.' '.$libName.' '.$title;

    foreach ([
        'freight.tariff_matrix',
        'freight.table',
        'freight.costs',
        'freight_costs',
        'freight_matrix',
        'tariff_matrix',
        'frachtkosten',
        'frachtmatrix',
        'fracht matrix',
        'transportkosten'
    ] as $needle) {
        if (str_contains($haystack, $needle)) {
            return true;
        }
    }

    if (str_contains($haystack, 'freight') && (str_contains($haystack, 'tariff') || str_contains($haystack, 'matrix') || str_contains($haystack, 'cost'))) {
        return true;
    }
    if (str_contains($haystack, 'fracht') && (str_contains($haystack, 'kosten') || str_contains($haystack, 'matrix') || str_contains($haystack, 'tarif'))) {
        return true;
    }

    return false;
}


function offer_structured_text_lines(string $text): array {
    $text = trim($text);
    if ($text === '') {
        return [];
    }

    // Strukturfelder dürfen nicht als Editor.js-JSON gespeichert/ausgegeben werden.
    // Falls ein älterer Stand das Feld trotzdem mit Editor.js befüllt hat,
    // werden die Absatzinhalte hier wieder in reine Textzeilen zurückgeführt.
    if (function_exists('editorjs_is_json') && editorjs_is_json($text)) {
        $plain = editorjs_plain_text($text);
        $lines = [];
        foreach (preg_split('/\R/u', $plain) as $line) {
            $line = trim((string)$line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    $lines = [];
    foreach (preg_split('/\R/u', $text) as $line) {
        $line = trim((string)$line);
        if ($line !== '') {
            $lines[] = $line;
        }
    }
    return $lines;
}

function offer_normalize_currency_token(string $value): string {
    $value = trim(strip_tags($value));
    $value = preg_replace('/\s+/u', ' ', $value) ?: $value;
    return trim($value);
}


function offer_scale_rows_from_text(string $text): array {
    return offer_scale_rows_from_lines(offer_structured_text_lines($text));
}

function offer_scale_rows_from_lines(array $lines): array {
    $rows = [];
    $buffer = [];

    foreach ($lines as $line) {
        $line = trim((string)$line);
        if ($line === '') {
            continue;
        }

        if (str_contains($line, '|')) {
            $rows[] = array_map('trim', explode('|', $line));
            continue;
        }

        $parts = array_values(array_filter(array_map('trim', preg_split('/\R/u', $line)), static fn($v) => $v !== ''));
        if (count($parts) > 1) {
            foreach ($parts as $part) {
                $buffer[] = $part;
            }
        } else {
            $buffer[] = $line;
        }

        // Typischer Treibstoffzuschlags-Import aus Editor.js:
        // € / 1,118 / € / 1,153 / 0%
        while (count($buffer) >= 5 && preg_match('/^(€|EUR)$/iu', offer_normalize_currency_token($buffer[0])) && preg_match('/^(€|EUR)$/iu', offer_normalize_currency_token($buffer[2]))) {
            $from = offer_normalize_currency_token($buffer[1]);
            $to = offer_normalize_currency_token($buffer[3]);
            $value = offer_normalize_currency_token($buffer[4]);
            $rows[] = ['€ ' . $from . ' bis € ' . $to, $value, ''];
            $buffer = array_slice($buffer, 5);
        }
    }

    if ($buffer) {
        // Allgemeiner Fallback: je 3 Werte als Staffel | Wert | Hinweis gruppieren.
        for ($i = 0; $i < count($buffer); $i += 3) {
            $row = array_slice($buffer, $i, 3);
            if ($row) {
                $rows[] = array_map('offer_normalize_currency_token', $row);
            }
        }
    }

    return $rows;
}

function parse_pipe_rows(string $text): array {
    return offer_scale_rows_from_lines(offer_structured_text_lines($text));
}

function pipe_rows_to_text(array $rows): string {
    $out = [];
    foreach ($rows as $row) {
        if (is_array($row)) {
            $out[] = implode(' | ', array_map('strval', $row));
        }
    }
    return implode("
", $out);
}

function parse_pipe_headers(string $text, array $fallback = ['Staffel', 'Wert', 'Hinweis']): array {
    $headers = array_values(array_filter(array_map('trim', explode('|', trim($text))), static fn($v) => $v !== ''));
    if (!$headers) {
        $headers = $fallback;
    }
    return array_values(array_slice($headers, 0, 6));
}


function offer_bool_from_post(string $name): bool {
    $value = $_POST[$name] ?? '0';
    if (is_array($value)) { $value = reset($value); }
    return in_array((string)$value, ['1','yes','ja','true','on'], true);
}


function offer_country_options_for_checkboxes(): array {
    try {
        $pdo = Database::pdo();
        if (function_exists('db_table_exists') && db_table_exists($pdo, 'freight_countries')) {
            $rows = $pdo->query('SELECT country_code, name FROM freight_countries WHERE is_active=1 ORDER BY sort_order,name,country_code')->fetchAll();
            $out = [];
            foreach ($rows as $row) {
                $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                if ($code === '') { continue; }
                $name = trim((string)($row['name'] ?? ''));
                $out[$code] = $name !== '' ? $name . ' (' . $code . ')' : $code;
            }
            if ($out) { return $out; }
        }
    } catch (Throwable) {}
    return [
        'AT' => 'Österreich (AT)',
        'DE' => 'Deutschland (DE)',
        'CH' => 'Schweiz (CH)',
        'IT' => 'Italien (IT)',
        'SI' => 'Slowenien (SI)',
        'HU' => 'Ungarn (HU)',
        'CZ' => 'Tschechien (CZ)',
        'SK' => 'Slowakei (SK)',
        'HR' => 'Kroatien (HR)',
        'PL' => 'Polen (PL)',
        'NL' => 'Niederlande (NL)',
        'BE' => 'Belgien (BE)',
        'FR' => 'Frankreich (FR)',
    ];
}















function offer_block_code_value(array $block): string {
    return strtolower(trim((string)($block['block_code'] ?? $block['code'] ?? '')));
}







































function wenzel_current_user_has_role(string $codeOrName): bool {
    $uid = (int)(current_user_id() ?: 0);
    if ($uid <= 0) { return false; }
    $needle = strtolower(trim($codeOrName));
    if ($needle === '') { return false; }
    try {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid AND (LOWER(r.code)=:needle OR LOWER(r.name)=:needle) LIMIT 1');
        $stmt->execute([':uid'=>$uid, ':needle'=>$needle]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) { return false; }
}


function wenzel_offer_spot_dispatcher_schema_ensure(PDO $pdo): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    if (!db_table_exists($pdo, 'offers')) { return; }
    try {
        if (!db_column_exists('offers', 'spot_dispatcher_user_id')) {
            $pdo->exec('ALTER TABLE offers ADD COLUMN spot_dispatcher_user_id INT UNSIGNED NULL');
        }
        $indexStmt = $pdo->query("SHOW INDEX FROM offers WHERE Key_name='idx_offers_spot_dispatcher_user'");
        if (!$indexStmt || !$indexStmt->fetchColumn()) {
            $pdo->exec('ALTER TABLE offers ADD INDEX idx_offers_spot_dispatcher_user (spot_dispatcher_user_id)');
        }
    } catch (Throwable $e) {
        error_log('Offer spot dispatcher schema ensure failed: '.$e->getMessage());
    }
}

function wenzel_offer_spot_dispatcher_user_id(PDO $pdo, int $offerId): int {
    if ($offerId <= 0) { return 0; }
    wenzel_offer_spot_dispatcher_schema_ensure($pdo);
    if (!db_column_exists('offers', 'spot_dispatcher_user_id')) { return 0; }
    try {
        $stmt = $pdo->prepare('SELECT spot_dispatcher_user_id FROM offers WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$offerId]);
        return max(0, (int)$stmt->fetchColumn());
    } catch (Throwable) { return 0; }
}

function wenzel_offer_spot_dispatcher_save(PDO $pdo, int $offerId, int $dispatcherUserId): void {
    if ($offerId <= 0) { return; }
    wenzel_offer_spot_dispatcher_schema_ensure($pdo);
    if (!db_column_exists('offers', 'spot_dispatcher_user_id')) { return; }
    $pdo->prepare('UPDATE offers SET spot_dispatcher_user_id=:dispatcher_user_id, updated_at=NOW() WHERE id=:id')->execute([
        ':dispatcher_user_id'=>$dispatcherUserId > 0 ? $dispatcherUserId : null,
        ':id'=>$offerId,
    ]);
}

/** Der Bearbeiter der Preisantwort ist führend; ältere Anfragen fallen auf ihre Disponentenliste zurück. */


function wenzel_offer_spot_dispatcher_recipients(PDO $pdo, int $offerId): array {
    if ($offerId <= 0) { return []; }
    $userIds = [];
    $storedUserId = wenzel_offer_spot_dispatcher_user_id($pdo, $offerId);
    if ($storedUserId > 0) { $userIds[$storedUserId] = true; }

    // Rückwärtskompatibilität für Bausteine, die bereits vor der angebotsweiten
    // Spalte gespeichert wurden oder während einer noch offenen Migration laufen.
    if (!$userIds && db_table_exists($pdo, 'offer_block_instances')) {
        try {
            $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE offer_id=:offer_id AND COALESCE(is_enabled,1)=1');
            $stmt->execute([':offer_id'=>$offerId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $raw) {
                $data = json_decode((string)$raw, true);
                $userId = is_array($data) ? (int)($data['spot_dispatcher_user_id'] ?? 0) : 0;
                if ($userId > 0) { $userIds[$userId] = true; }
            }
        } catch (Throwable $e) { error_log('Offer spot dispatcher block fallback failed: '.$e->getMessage()); }
    }
    if (!$userIds && db_table_exists($pdo, 'spot_price_requests')) {
        try {
            $stmt = $pdo->prepare('SELECT id, responded_by FROM spot_price_requests
                WHERE offer_id=:offer_id AND status_code="answered"
                ORDER BY responded_at DESC, updated_at DESC, id DESC LIMIT 1');
            $stmt->execute([':offer_id'=>$offerId]);
            $request = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $respondedBy = (int)($request['responded_by'] ?? 0);
            if ($respondedBy > 0) {
                $userIds[$respondedBy] = true;
            } elseif ((int)($request['id'] ?? 0) > 0 && db_table_exists($pdo, 'spot_price_request_dispatchers')) {
                $dispatcherStmt = $pdo->prepare('SELECT user_id FROM spot_price_request_dispatchers WHERE request_id=:request_id ORDER BY id LIMIT 1');
                $dispatcherStmt->execute([':request_id'=>(int)$request['id']]);
                $fallbackUserId = (int)$dispatcherStmt->fetchColumn();
                if ($fallbackUserId > 0) { $userIds[$fallbackUserId] = true; }
            }
        } catch (Throwable $e) { error_log('Offer spot dispatcher request fallback failed: '.$e->getMessage()); }
    }
    if (!$userIds) { return []; }

    try {
        $ids = array_map('intval', array_keys($userIds));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE id IN ('.$placeholders.') AND COALESCE(status,"active") IN ("active","invited")');
        $stmt->execute($ids);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('Offer spot dispatcher recipients failed: '.$e->getMessage());
        return [];
    }
}


function wenzel_yes_no_label(mixed $value): string { return ((string)$value === '1' || $value === 1 || $value === true || (string)$value === 'yes') ? 'Ja' : 'Nein'; }


function wenzel_ftl_loading_type_normalize(?string $value, string $default = 'side'): string {
    $normalized = strtolower(trim((string)$value));
    return match ($normalized) {
        'define', 'please_define', 'bitte definieren', 'nicht definiert', 'zu definieren', 'noch zu definieren' => 'define',
        'side', 'seitlich', 'seitliche beladung', 'seitenbeladung' => 'side',
        'rear', 'heck', 'heckbeladung' => 'rear',
        'side_rear', 'side-rear', 'both', 'seiten- und heckbeladung', 'seiten- und heckbeladung möglich', 'seiten- und heckbeladungsmöglich', 'seiten- und heckbeladung moeglich' => 'side_rear',
        'crane', 'kran', 'kranbeladung' => 'crane',
        'other', 'sonstige', 'sonstiges' => 'other',
        default => $default,
    };
}

function wenzel_ftl_loading_type_label(?string $value, ?string $otherDescription = null): string {
    return match (wenzel_ftl_loading_type_normalize($value)) {
        'define' => 'nicht definiert',
        'rear' => 'Heckbeladung',
        'side_rear' => 'Seiten- und Heckbeladung möglich',
        'crane' => 'Kranbeladung',
        'other' => trim((string)$otherDescription) !== '' ? 'Sonstiges: '.trim((string)$otherDescription) : 'Sonstiges',
        default => 'seitliche Beladung',
    };
}


function offer_loading_unit_labels(): array {
    try {
        $pdo = Database::pdo();
        if (db_table_exists($pdo, 'freight_pallet_types')) {
            $stmt = $pdo->query('SELECT code, name, length_cm, width_cm FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name LIMIT 1000');
            $out = [];
            foreach (($stmt ? $stmt->fetchAll() : []) as $row) {
                $code = trim((string)($row['code'] ?? ''));
                if ($code === '') { continue; }
                $label = trim((string)($row['name'] ?? $code));
                $len = trim((string)($row['length_cm'] ?? ''));
                $wid = trim((string)($row['width_cm'] ?? ''));
                if ($len !== '' && $wid !== '' && !str_contains($label, '×')) {
                    $label .= ' · '.rtrim(rtrim(number_format((float)$len, 2, ',', ''), '0'), ',').' × '.rtrim(rtrim(number_format((float)$wid, 2, ',', ''), '0'), ',').' cm';
                }
                $out[$code] = $label;
            }
            if ($out) { return $out; }
        }
    } catch (Throwable) {}
    return ['EUR_120x80'=>'Europalette 120 × 80 cm', 'EW_100X70'=>'Einwegpalette 100 × 70 cm'];
}




function slugify_offer_block_name(string $name): string {
    $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue'];
    $name = strtr($name, $map);
    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $name));
    $slug = trim((string)$slug, '_');
    return $slug !== '' ? $slug : 'baustein';
}



function offer_block_edit_status_options(): array {
    return [
        'open' => 'offen',
        'complete' => 'fertig',
        'skipped' => 'übersprungen',
    ];
}

function offer_block_normalize_edit_status(?string $status): string {
    $status = strtolower(trim((string)$status));
    return array_key_exists($status, offer_block_edit_status_options()) ? $status : 'open';
}

function offer_block_edit_status_label(?string $status): string {
    $status = offer_block_normalize_edit_status($status);
    return offer_block_edit_status_options()[$status] ?? 'offen';
}

function offer_block_default_edit_status(array $block): string {
    $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
    $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? $block['library_group_code'] ?? '')));
    $type = strtolower(trim((string)($block['block_type'] ?? '')));
    $name = strtolower(trim((string)(($block['library_name'] ?? '') . ' ' . ($block['name'] ?? '') . ' ' . ($block['title'] ?? ''))));
    $editor = method_exists(\App\Services\OfferBlockEditorRegistry::class, 'kind') ? \App\Services\OfferBlockEditorRegistry::kind($block) : strtolower(trim((string)(\App\Services\OfferBlockDataService::config($block)['editor'] ?? '')));

    if ($code === 'wenzel.contact_persons_placeholder' || in_array($group, ['contact_persons','ansprechpartner'], true) || str_contains($name, 'ansprechpartner')) {
        return 'open';
    }

    $data = \App\Services\OfferBlockDataService::defaultData($block);
    foreach (['default_edit_status','edit_status_default','edit_status'] as $key) {
        if (array_key_exists($key, $data) && trim((string)$data[$key]) !== '') {
            return offer_block_normalize_edit_status((string)$data[$key]);
        }
    }

    // System-/Rahmenbausteine werden in Angeboten nicht fachlich bearbeitet.
    // Sie gelten beim Laden als fertig, sofern in den Einstellungen nichts anderes definiert wurde.
    if (in_array($editor, ['contact_group','contact_placeholder','logistics_group'], true)) { return 'complete'; }
    if (in_array($code, ['cover.customer','terms.conditions','logistics.services','logistics.bundle','logistik.leistungen','logistics.payment_terms','wenzel.contact_group','wenzel.contact_placeholder','wenzel.booking_contact_placeholder'], true)) { return 'complete'; }
    if (str_starts_with($code, 'terms.')) { return 'complete'; }
    if ($type === 'terms') { return 'complete'; }
    if (in_array($group, ['cover','terms','bedingungen','conditions','contact','contacts','company_contact','booking_contact','contact_group','contacts_group','kontakt_gesamt','logistics_group','logistik_leistungen'], true)) { return 'complete'; }
    if (str_contains($name, 'deckblatt') || str_contains($name, 'kontakt') || str_contains($name, 'logistikbaustein') || str_contains($name, 'logistik-leistungen') || str_contains($name, 'übernahmebedingungen') || str_contains($name, 'uebernahmebedingungen') || str_contains($name, 'offert') || str_contains($name, 'bedingungen für tagespreise') || str_contains($name, 'bedingungen fuer tagespreise')) { return 'complete'; }

    return 'open';
}

function offer_block_edit_status_badge(?string $status): string {
    $status = offer_block_normalize_edit_status($status);
    return match ($status) {
        'complete' => '<span class="uk-label w-badge-active">fertig</span>',
        'skipped' => '<span class="uk-label w-badge-disabled">übersprungen</span>',
        default => '<span class="uk-label w-badge-locked">offen</span>',
    };
}

function offer_apply_default_edit_status_to_existing_offer_instances(int $blockId, string $status): int {
    $status = offer_block_normalize_edit_status($status);
    $pdo = Database::pdo();
    if ($blockId <= 0 || !db_table_exists($pdo, 'offer_block_instances') || !db_column_exists('offer_block_instances', 'edit_status')) {
        return 0;
    }
    $params = [':status' => $status, ':block_id' => $blockId, ':updated_by' => current_user_id()];
    $sql = 'UPDATE offer_block_instances SET edit_status=:status, updated_by=:updated_by, updated_at=NOW() WHERE block_id=:block_id AND is_enabled=1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->rowCount();
}









function offer_is_logistics_group_block(array $block): bool {
    return \App\Services\OfferBlockEditorRegistry::kind($block) === 'logistics_group';
}

function offer_is_destination_pdf_block(array $block): bool {
    return \App\Services\OfferBlockEditorRegistry::kind($block) === 'destination';
}

function offer_is_transit_time_pdf_block(array $block): bool {
    if (\App\Services\OfferBlockEditorRegistry::kind($block) !== 'service_options') { return false; }
    $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
    $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
    $name = strtolower(trim((string)(($block['library_name'] ?? '') . ' ' . ($block['title'] ?? ''))));
    if ($group === 'services_additioal' || $group === 'services_additional' || str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung') || str_contains($name, 'zusatzleistung')) { return false; }
    return in_array($code, ['surcharge.transit_time','transit_time'], true)
        || $group === 'timetable'
        || str_contains($code, 'transit_time')
        || str_contains($code, 'laufzeit')
        || str_contains($name, 'laufzeit');
}

function offer_is_additional_services_pdf_block(array $block): bool {
    $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
    $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
    $name = strtolower(trim((string)(($block['library_name'] ?? '') . ' ' . ($block['title'] ?? ''))));
    if ($group === 'services_additioal' || $group === 'services_additional') { return true; }
    if (in_array($code, ['surcharge.additional_services','additional_services'], true)) { return true; }
    if (str_contains($code, 'additional_services') || str_contains($code, 'zusatzleistung') || str_contains($name, 'zusatzleistung')) { return true; }
    return false;
}


function offer_logistics_child_type_label(array $block): string {
    $area = \App\Services\OfferStructureService::area($block);
    $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
    if ($area === 'logistics_payment_terms' || \App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) { return 'Zahlungsbedingungen'; }
    if ($area === 'road_destination' || offer_is_destination_pdf_block($block)) { return 'Destination'; }
    if ($area === 'road_freight' || offer_is_freight_matrix_block($block)) { return 'Frachtkosten'; }
    if (offer_is_freight_spot_pdf_block($block)) { return 'Frachtkosten Spot'; }
    if ($area === 'road_transit' || offer_is_transit_time_pdf_block($block)) { return 'Laufzeiten'; }
    if ($area === 'road_additional' || offer_is_additional_services_pdf_block($block)) { return 'Zusatzleistungen'; }
    if ($area === 'warehouse_logistics' || $kind === 'warehouse_logistics') { return 'Lagerlogistik'; }
    if ($area === 'intermodal_delivery' || $kind === 'intermodal_route') { return 'Intermodale Zustellung'; }
    $label = trim(\App\Services\OfferStructureService::childAreaLabel($area));
    if ($label !== '' && $label !== $area) { return $label; }
    return trim((string)($block['library_name'] ?? $block['title'] ?? 'Logistik-Baustein')) ?: 'Logistik-Baustein';
}

function offer_is_freight_spot_pdf_block(array $block): bool {
    $code = strtolower(trim((string)($block['block_code'] ?? $block['library_code'] ?? $block['code'] ?? '')));
    $group = strtolower(trim((string)($block['group_code'] ?? $block['resolved_group_code'] ?? '')));
    if ($code === 'freight.spot' || $code === 'freight_costs.spot' || str_contains($code, 'freight.spot')) { return true; }
    if ($group === 'freight_spot' || str_contains($group, 'freight_spot')) { return true; }
    if (method_exists(\App\Services\OfferBlockEditorRegistry::class, 'kind') && \App\Services\OfferBlockEditorRegistry::kind($block) === 'freight_spot') { return true; }
    return false;
}

function offer_logistics_group_child_ids(array $blocks): array {
    $ids = [];
    foreach ($blocks as $block) {
        $id = (int)($block['id'] ?? 0);
        if ($id <= 0) { continue; }
        if (\App\Services\OfferStructureService::parentAreaForChild(\App\Services\OfferStructureService::area($block)) === 'logistics_container') {
            $ids[$id] = true;
        }
    }
    return $ids;
}


function offer_logistics_group_child_ids_assigned_elsewhere(PDO $pdo, int $offerId, int $currentLogisticsBlockId = 0): array {
    // v522: Regelbasierte Struktur kennt keine konkurrierenden manuellen Zuweisungen mehr.
    return [];
}










































function insert_offer_block_instance_safe(array $block, int $offerId, int $sort, ?string $pageHint = null): void {
    $pdo = Database::pdo();

    $baseColumns = [
        'offer_id' => ':offer_id',
        'block_id' => ':block_id',
        'block_code' => ':block_code',
        'title' => ':title',
        'content' => ':content',
        'data_json' => ':data_json',
        'page_hint' => ':page_hint',
        'sort_order' => ':sort_order',
        'is_enabled' => '1',
        'created_by' => ':created_by',
        'updated_by' => ':updated_by',
        'created_at' => 'NOW()',
        'updated_at' => 'NOW()',
    ];

    $instanceDefaultData = \App\Services\OfferBlockDataService::defaultData($block);
    $instanceContent = $block['default_content'] ?? null;
    if (\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block)) {
        $instanceContent = \App\Services\OfferPaymentTermsService::contentTemplate();
        $instanceDefaultData = array_replace($instanceDefaultData, [
            'editor'=>'free_text',
            'system_content'=>'customer_payment_terms',
            'content_mode'=>'variables',
            'default_edit_status'=>'complete',
            'loaded_from_block'=>true,
        ]);
    }
    if (\App\Services\OfferContactBlockService::isGroup($block)) {
        $instanceDefaultData['editor'] = 'contact_group';
        $instanceDefaultData['loaded_from_block'] = true;
        $instanceDefaultData['contact_child_ids'] = $instanceDefaultData['contact_child_ids'] ?? [];
        $instanceDefaultData['contact_child_ids_touched'] = !empty($instanceDefaultData['contact_child_ids_touched']);
    }
    if (\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($block)) {
        $instanceDefaultData['editor'] = 'contact_placeholder';
        $instanceDefaultData['is_locked'] = true;
        $instanceDefaultData['placeholder_source'] = $instanceDefaultData['placeholder_source'] ?? \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource($block);
        $instanceDefaultData['loaded_from_block'] = true;
    }
    if (!isset($instanceDefaultData['text_align'])) {
        $instanceDefaultData['text_align'] = \App\Services\OfferTextAlignmentService::normalize($block['default_text_align'] ?? 'left');
    }
    if (!isset($instanceDefaultData['page_break_mode'])) {
        $before = !empty($block['default_page_break_before']);
        $after = !empty($block['default_page_break_after']);
        $instanceDefaultData['page_break_mode'] = $before && $after ? 'before_after' : ($before ? 'before' : ($after ? 'after' : 'none'));
    }
    if (!isset($instanceDefaultData['keep_together'])) {
        $instanceDefaultData['keep_together'] = \App\Services\OfferBlockPageFlowService::defaultKeepTogether($block);
    }
    $params = [
        ':offer_id' => $offerId,
        ':block_id' => (int)$block['id'],
        ':block_code' => (string)$block['code'],
        ':title' => ($block['default_title'] ?: $block['name']),
        ':content' => $instanceContent,
        ':data_json' => json_encode($instanceDefaultData, JSON_UNESCAPED_UNICODE),
        ':page_hint' => $pageHint,
        ':sort_order' => $sort,
        ':created_by' => current_user_id(),
        ':updated_by' => current_user_id(),
    ];

    if (db_column_exists('offer_block_instances', 'structure_area')) {
        $baseColumns['structure_area'] = ':structure_area';
        $params[':structure_area'] = \App\Services\OfferStructureService::area($block);
    }
    if (db_column_exists('offer_block_instances', 'group_code')) {
        $baseColumns['group_code'] = ':group_code';
        $params[':group_code'] = $block['group_code'] ?? null;
    }
    if (db_column_exists('offer_block_instances', 'sector_code')) {
        $baseColumns['sector_code'] = ':sector_code';
        $params[':sector_code'] = $block['sector_code'] ?? 'general';
    }
    if (db_column_exists('offer_block_instances', 'display_number')) {
        $baseColumns['display_number'] = ':display_number';
        $params[':display_number'] = $block['default_display_number'] ?? null;
    }
    if (db_column_exists('offer_block_instances', 'document_sort_order')) {
        $baseColumns['document_sort_order'] = ':document_sort_order';
        $params[':document_sort_order'] = (int)($block['sort_order'] ?? $sort);
    }
    if (db_column_exists('offer_block_instances', 'edit_status')) {
        $baseColumns['edit_status'] = ':edit_status';
        $params[':edit_status'] = offer_block_default_edit_status($block);
    }
    if (db_column_exists('offer_block_instances', 'page_break_before')) {
        $baseColumns['page_break_before'] = ':page_break_before';
        $params[':page_break_before'] = (int)($block['default_page_break_before'] ?? 0);
    }
    if (db_column_exists('offer_block_instances', 'page_break_after')) {
        $baseColumns['page_break_after'] = ':page_break_after';
        $params[':page_break_after'] = (int)($block['default_page_break_after'] ?? 0);
    }

    $columns = array_keys($baseColumns);
    $values = array_values($baseColumns);
    $sql = 'INSERT INTO offer_block_instances (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')';
    $pdo->prepare($sql)->execute($params);
}







function offer_block_template_sets_ready(): bool {
    $pdo = Database::pdo();
    return db_table_exists($pdo, 'offer_block_template_sets') && db_table_exists($pdo, 'offer_block_template_items');
}

/** @return list<string> */
function wenzel_offer_mandatory_template_block_codes(): array {
    // Zahlungsbedingungen stammen direkt aus dem Kundenstamm und werden per
    // Variable in die Offertbedingungen eingebettet; ein eigener Baustein ist nicht nötig.
    return ['logistics.services'];
}

/** @param list<array<string,mixed>> $blocks @return list<array<string,mixed>> */
function wenzel_offer_template_with_mandatory_blocks(PDO $pdo, array $blocks): array {
    $present = [];
    foreach ($blocks as $block) { $present[(string)($block['code'] ?? $block['library_code'] ?? '')] = true; }
    $missing = array_values(array_filter(wenzel_offer_mandatory_template_block_codes(), static fn(string $code): bool => empty($present[$code])));
    if (!$missing || !db_table_exists($pdo, 'offer_blocks')) { return $blocks; }
    $placeholders = implode(',', array_fill(0, count($missing), '?'));
    $stmt = $pdo->prepare('SELECT * FROM offer_blocks WHERE code IN ('.$placeholders.') AND is_active=1');
    $stmt->execute($missing);
    foreach ($stmt->fetchAll() ?: [] as $block) { $blocks[] = $block; }
    return $blocks;
}


function ensure_default_offer_blocks(int $offerId): void {
    if (!offer_blocks_ready()) {
        return;
    }
    $pdo = Database::pdo();
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM offer_block_instances WHERE offer_id=:id');
    $stmt->execute([':id'=>$offerId]);
    if ((int)$stmt->fetchColumn() > 0) {
        return;
    }

    $blocks = $pdo->query('SELECT * FROM offer_blocks WHERE is_required=1 AND is_active=1 ORDER BY sort_order')->fetchAll();
    $sort = 10;
    foreach ($blocks as $block) {
        $config = \App\Services\OfferBlockDataService::config($block);
        $pageHint = isset($config['page']) ? 'Seite '.$config['page'] : (isset($config['page_from']) ? 'ab Seite '.$config['page_from'] : null);
        insert_offer_block_instance_safe($block, $offerId, $sort, $pageHint);
        $sort += 10;
    }
}


/**
 * v522: Strukturregelbasierte Angebots-Engine
 *
 * Diese Engine ist die verbindliche Quelle für:
 * - Bereichserkennung
 * - Parent/Child-Zuordnung
 * - Sortierung/Reihenfolge
 * - Nummerierung
 * - PDF-Gruppierung
 * - Prüfung
 *
 * Gespeicherte Child-IDs bleiben nur noch als Legacy-Information erhalten,
 * steuern aber nicht mehr primär die Angebotsstruktur.
 */

function wenzel_approval_note_plain(?string $value): string {
    $raw = trim((string)$value);
    if ($raw === '') { return ''; }
    if (function_exists('editorjs_is_json') && editorjs_is_json($raw)) {
        $plain = trim(editorjs_plain_text($raw));
        return $plain;
    }
    return $raw;
}

function wenzel_approval_note_html(?string $value): string {
    $plain = wenzel_approval_note_plain($value);
    if ($plain === '') { return ''; }
    return nl2br(e($plain));
}








function wenzel_mail_settings_storage_ready(): array {
    $result = [
        'offer_settings' => false,
        'offer_mail_log' => false,
        'offer_mail_log_nullable_offer_id' => false,
        'messages' => [],
    ];
    try {
        $pdo = Database::pdo();
        $result['offer_settings'] = db_table_exists($pdo, 'offer_settings');
        $result['offer_mail_log'] = db_table_exists($pdo, 'offer_mail_log');
        if ($result['offer_mail_log']) {
            $stmt = $pdo->query("SHOW COLUMNS FROM offer_mail_log LIKE 'offer_id'");
            $col = $stmt ? $stmt->fetch() : null;
            $result['offer_mail_log_nullable_offer_id'] = $col && strtoupper((string)($col['Null'] ?? '')) === 'YES';
        }
    } catch (Throwable $e) {
        $result['messages'][] = $e->getMessage();
    }
    if (!$result['offer_settings']) {
        $result['messages'][] = 'Tabelle offer_settings fehlt oder ist nicht erreichbar.';
    }
    if (!$result['offer_mail_log']) {
        $result['messages'][] = 'Tabelle offer_mail_log fehlt; Mailprotokollierung ist nicht aktiv.';
    }
    if ($result['offer_mail_log'] && !$result['offer_mail_log_nullable_offer_id']) {
        $result['messages'][] = 'offer_mail_log.offer_id ist noch NOT NULL; Testmails ohne Angebot können nicht protokolliert werden. Migration 052/053 ausführen.';
    }
    return $result;
}

function wenzel_mail_settings_status_box(): void {
    $status = wenzel_mail_settings_storage_ready();
    $transport = offer_setting_value('offer_mail_transport', 'php_mail');
    $from = trim((string)offer_setting_value('offer_mail_from_email', ''));
    $smtpHost = trim((string)offer_setting_value('offer_mail_smtp_host', ''));
    $smtpPort = trim((string)offer_setting_value('offer_mail_smtp_port', '587'));
    $smtpEnc = trim((string)offer_setting_value('offer_mail_smtp_encryption', 'tls'));

    $problems = $status['messages'];
    if ($transport === 'smtp' && $smtpHost === '') {
        $problems[] = 'SMTP ist gewählt, aber kein SMTP-Host eingetragen.';
    }
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $problems[] = 'Die technische Absenderadresse fehlt oder ist ungültig.';
    }

    if ($problems) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Maileinstellungen prüfen</strong><ul class="uk-margin-small-top">';
        foreach ($problems as $problem) { echo '<li>'.e((string)$problem).'</li>'; }
        echo '</ul><div class="w-small">Bitte die Migrationen <code>050</code>, <code>051</code> und <code>052/053</code> prüfen und danach die Einstellungen speichern.</div></div>';
    } else {
        echo '<div class="uk-alert-success" uk-alert><strong>Mail-Grundkonfiguration geladen.</strong><br>Aktiver Versandweg: <code>'.e($transport).'</code>'.($transport === 'smtp' ? ' · SMTP: <code>'.e($smtpHost.':'.$smtpPort.' / '.$smtpEnc).'</code>' : '').'</div>';
    }
}

function wenzel_require_mail_credentials_superadmin(): void {
    if (current_user_is_superadmin()) { return; }
    http_response_code(403);
    exit('Keine Berechtigung für Mail-Zugangsdaten.');
}

function wenzel_mail_smtp_credentials_change_requested(): bool {
    if (trim((string)($_POST['offer_mail_m365_client_secret'] ?? '')) !== ''
        || trim((string)($_POST['offer_mail_smtp_password'] ?? '')) !== '') {
        return true;
    }
    foreach ([
        'offer_mail_smtp_host', 'offer_mail_smtp_port', 'offer_mail_smtp_encryption',
        'offer_mail_smtp_username', 'offer_mail_smtp_helo', 'offer_mail_smtp_timeout',
    ] as $key) {
        if (array_key_exists($key, $_POST)
            && trim((string)$_POST[$key]) !== trim(offer_setting_value($key, ''))) {
            return true;
        }
    }
    return false;
}


function wenzel_mail_template_textarea_value(string $value): string {
    $value = trim($value);
    if ($value === '') { return ''; }
    $decoded = json_decode($value, true);
    if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return $value;
}


function wenzel_smtp_connection_test(): array {
    $started = microtime(true);
    $host = trim((string)offer_setting_value('offer_mail_smtp_host', ''));
    $port = (int)offer_setting_value('offer_mail_smtp_port', '587');
    $encryption = trim((string)offer_setting_value('offer_mail_smtp_encryption', 'tls'));
    $username = trim((string)offer_setting_value('offer_mail_smtp_username', ''));
    $password = (string)offer_setting_value('offer_mail_smtp_password', '');
    $timeout = max(5, (int)offer_setting_value('offer_mail_smtp_timeout', '20'));
    $helo = trim((string)offer_setting_value('offer_mail_smtp_helo', 'wenzel.auxilium.at')) ?: 'localhost';

    if ($host === '') { throw new RuntimeException('SMTP-Host ist nicht gesetzt.'); }
    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0; $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
    if (!$socket) { throw new RuntimeException('SMTP-Verbindung fehlgeschlagen: '.$errstr.' ('.$errno.')'); }
    stream_set_timeout($socket, $timeout);

    $steps = [];
    try {
        $greeting = wenzel_smtp_read($socket);
        $steps[] = 'Server-Gruß: '.trim($greeting);
        if (substr($greeting, 0, 3) !== '220') { throw new RuntimeException('SMTP-Server meldet keinen 220-Gruß: '.trim($greeting)); }

        $ehlo = wenzel_smtp_command($socket, 'EHLO '.$helo, ['250']);
        $steps[] = 'EHLO OK';

        if ($encryption === 'tls') {
            wenzel_smtp_command($socket, 'STARTTLS', ['220']);
            $steps[] = 'STARTTLS OK';
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP STARTTLS konnte nicht aktiviert werden.');
            }
            wenzel_smtp_command($socket, 'EHLO '.$helo, ['250']);
            $steps[] = 'EHLO nach STARTTLS OK';
        }

        if ($username !== '' || $password !== '') {
            wenzel_smtp_command($socket, 'AUTH LOGIN', ['334']);
            wenzel_smtp_command($socket, base64_encode($username), ['334']);
            wenzel_smtp_command($socket, base64_encode($password), ['235']);
            $steps[] = 'SMTP AUTH OK';
        } else {
            $steps[] = 'Keine SMTP-Authentifizierung konfiguriert.';
        }

        @wenzel_smtp_command($socket, 'QUIT', ['221','250']);
        @fclose($socket);

        return [
            'ok' => true,
            'message' => 'SMTP-Verbindung erfolgreich geprüft.',
            'duration_ms' => (int)round((microtime(true) - $started) * 1000),
            'steps' => $steps,
        ];
    } catch (Throwable $e) {
        @fclose($socket);
        throw $e;
    }
}


function offer_blocks_ready(): bool {
    try {
        $pdo = Database::pdo();
        foreach (['offer_block_categories','offer_blocks','offer_block_instances','offer_locations','offer_surcharge_types','wenzel_contact_departments','wenzel_contacts','offer_contact_assignments'] as $table) {
            $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
            if (!$stmt || !$stmt->fetchColumn()) {
                return false;
            }
        }
        return true;
    } catch (Throwable) {
        return false;
    }
}

function require_offer_blocks_ready(): void {
    if (offer_blocks_ready()) {
        return;
    }
    page_start('Angebotsbausteine noch nicht installiert', 'Die Datenbanktabellen für Angebotsbausteine fehlen noch.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt</h3><p>Bitte zuerst die Baustein-Migration ausführen.</p></div>';
    echo '<div class="w-form-panel"><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/007_offer_document_blocks.sql</pre></div>';
    page_end();
    exit;
}


function ensure_contact_group_block_seed(): void {
    // v475: Runtime-Upsert, damit der neue Gesamtbaustein "Kontakt" auch auf
    // bestehenden Installationen ohne manuelles Ausführen einzelner Migrationen sofort im Picker vorhanden ist.
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_blocks') || !db_table_exists($pdo, 'offer_block_categories')) { return; }

        if (db_table_exists($pdo, 'offer_block_groups')) {
            $stmt = $pdo->prepare('SELECT id FROM offer_block_groups WHERE code=:code LIMIT 1');
            $stmt->execute([':code' => 'contact_group']);
            $groupId = (int)$stmt->fetchColumn();
            if ($groupId) {
                $upd = $pdo->prepare('UPDATE offer_block_groups SET name=:name, description=:description, is_active=1, updated_at=NOW() WHERE id=:id');
                $upd->execute([':name'=>'Kontakt', ':description'=>'Gesamtbaustein fuer Unternehmen, Ansprechpartner und Auftragskontakt.', ':id'=>$groupId]);
            } else {
                $cols = db_table_columns($pdo, 'offer_block_groups');
                $data = ['code'=>'contact_group','name'=>'Kontakt','description'=>'Gesamtbaustein fuer Unternehmen, Ansprechpartner und Auftragskontakt.','sort_order'=>260,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')];
                if (isset($cols['default_number_prefix'])) { $data['default_number_prefix'] = ''; }
                if (isset($cols['is_required_offer'])) { $data['is_required_offer'] = 0; }
                if (isset($cols['is_required_pdf'])) { $data['is_required_pdf'] = 0; }
                if (isset($cols['is_validation_relevant'])) { $data['is_validation_relevant'] = 0; }
                $keys = array_values(array_intersect(array_keys($data), array_keys($cols)));
                if ($keys) {
                    $sql = 'INSERT INTO offer_block_groups (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')';
                    $params=[]; foreach($keys as $k){ $params[':'.$k]=$data[$k]; }
                    $pdo->prepare($sql)->execute($params);
                }
            }
        }

        $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='contact' LIMIT 1");
        $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
        if (!$categoryId) {
            $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1");
            $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
        }
        if (!$categoryId) {
            $catStmt = $pdo->query('SELECT MIN(id) FROM offer_block_categories');
            $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
        }
        if (!$categoryId) { return; }

        $stmt = $pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1');
        $stmt->execute([':code' => 'wenzel.contact_group']);
        $blockId = (int)$stmt->fetchColumn();
        $defaultData = json_encode(['editor'=>'contact_group','loaded_from_block'=>true,'contact_child_ids'=>[],'contact_child_ids_touched'=>false], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $config = json_encode(['editor'=>'contact_group','combines'=>['company_contact','contact_persons','booking_contact']], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if ($blockId) {
            $cols = db_table_columns($pdo, 'offer_blocks');
            $sets = [];
            $params = [':id'=>$blockId];
            $assign = [
                'category_id'=>$categoryId,
                'name'=>'Kontakt',
                'description'=>'Gesamtbaustein: buendelt Unternehmen, Ansprechpartner und Auftragskontakt in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
                'block_type'=>'custom',
                'group_code'=>'contact_group',
                'default_display_number'=>'18',
                'default_title'=>'Kontakt',
                'default_content'=>'',
                'default_data_json'=>$defaultData,
                'config_json'=>$config,
                'is_required'=>0,
                'is_repeatable'=>0,
                'sort_order'=>260,
                'is_active'=>1,
                'updated_at'=>date('Y-m-d H:i:s'),
            ];
            foreach ($assign as $col=>$val) {
                if (isset($cols[$col])) { $sets[] = '`'.$col.'`=:' . $col; $params[':'.$col] = $val; }
            }
            if ($sets) { $pdo->prepare('UPDATE offer_blocks SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
            return;
        }

        $cols = db_table_columns($pdo, 'offer_blocks');
        $data = [
            'category_id'=>$categoryId,
            'code'=>'wenzel.contact_group',
            'name'=>'Kontakt',
            'description'=>'Gesamtbaustein: buendelt Unternehmen, Ansprechpartner und Auftragskontakt in der PDF-Ausgabe unter einem gemeinsamen Punkt.',
            'block_type'=>'custom',
            'group_code'=>'contact_group',
            'default_display_number'=>'18',
            'default_title'=>'Kontakt',
            'default_content'=>'',
            'default_data_json'=>$defaultData,
            'config_json'=>$config,
            'is_required'=>0,
            'is_repeatable'=>0,
            'sort_order'=>260,
            'is_active'=>1,
            'created_at'=>date('Y-m-d H:i:s'),
            'updated_at'=>date('Y-m-d H:i:s'),
        ];
        $keys = array_values(array_intersect(array_keys($data), array_keys($cols)));
        if ($keys) {
            $sql = 'INSERT INTO offer_blocks (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')';
            $params=[]; foreach($keys as $k){ $params[':'.$k]=$data[$k]; }
            $pdo->prepare($sql)->execute($params);
        }
    } catch (Throwable $e) {
        // Darf die Angebotsseite nie blockieren. Falls nötig, ist der Fehler über die bestehende Diagnose sichtbar.
    }
}


function ensure_booking_contact_placeholder_block_seed(): void {
    try {
        $pdo = Database::pdo();
        if (!db_table_exists($pdo, 'offer_blocks') || !db_table_exists($pdo, 'offer_block_categories')) { return; }
        $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='contact' LIMIT 1");
        $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0);
        if (!$categoryId) { $catStmt = $pdo->query("SELECT id FROM offer_block_categories WHERE code='terms' LIMIT 1"); $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0); }
        if (!$categoryId) { $catStmt = $pdo->query('SELECT MIN(id) FROM offer_block_categories'); $categoryId = (int)($catStmt ? $catStmt->fetchColumn() : 0); }
        if (!$categoryId) { return; }
        if (db_table_exists($pdo, 'offer_block_groups')) {
            $cols = db_table_columns($pdo, 'offer_block_groups');
            $data = ['code'=>'booking_contact','name'=>'Auftragskontakt','description'=>'Allgemeine Telefon- und Mailadresse fuer Auftragsbuchungen je Bereich.','sort_order'=>263,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')];
            if (isset($cols['default_number_prefix'])) { $data['default_number_prefix']=''; }
            if (isset($cols['is_required_offer'])) { $data['is_required_offer']=0; }
            if (isset($cols['is_required_pdf'])) { $data['is_required_pdf']=0; }
            if (isset($cols['is_validation_relevant'])) { $data['is_validation_relevant']=0; }
            $st=$pdo->prepare('SELECT id FROM offer_block_groups WHERE code=:code LIMIT 1'); $st->execute([':code'=>'booking_contact']); $gid=(int)$st->fetchColumn();
            if ($gid) {
                $sets=[]; $params=[':id'=>$gid]; foreach($data as $k=>$v){ if($k!=='code' && isset($cols[$k])){ $sets[]='`'.$k.'`=:'.$k; $params[':'.$k]=$v; } }
                if($sets){ $pdo->prepare('UPDATE offer_block_groups SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
            } else {
                $keys=array_values(array_intersect(array_keys($data), array_keys($cols))); if($keys){ $params=[]; foreach($keys as $k){$params[':'.$k]=$data[$k];} $pdo->prepare('INSERT INTO offer_block_groups (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')')->execute($params); }
            }
        }
        $defaultData = json_encode([
            'editor'=>'contact_placeholder','is_locked'=>true,'placeholder_source'=>'booking_contact','loaded_from_block'=>true,
            'booking_headline'=>'Auftragsabwicklung',
            'booking_intro_text'=>'Für Abrufe, Transportaufträge und Sendungsanmeldungen verwenden Sie bitte ausschließlich folgende Kontaktdaten.',
            'booking_footer_text'=>'Diese Angaben dienen der eindeutigen und schnellen Zuordnung Ihrer Aufträge.'
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $config = json_encode(['editor'=>'contact_placeholder','locked'=>true,'source'=>'booking_contact','placeholder_source'=>'booking_contact','texts_from_block'=>true,'qr_prepared'=>true], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $data = ['category_id'=>$categoryId,'code'=>'wenzel.booking_contact_placeholder','name'=>'Auftragskontakt','description'=>'Gesperrter Platzhalter-Baustein. Die Ausgabe kommt aus den allgemeinen Buchungskontakten je Bereich. Texte sind im Baustein wartbar.','block_type'=>'contact','group_code'=>'booking_contact','default_display_number'=>'','default_title'=>'Auftragskontakt','default_content'=>'','default_data_json'=>$defaultData,'config_json'=>$config,'is_required'=>0,'is_repeatable'=>0,'sort_order'=>263,'is_active'=>1,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')];
        $cols = db_table_columns($pdo, 'offer_blocks');
        $st=$pdo->prepare('SELECT id FROM offer_blocks WHERE code=:code LIMIT 1'); $st->execute([':code'=>'wenzel.booking_contact_placeholder']); $bid=(int)$st->fetchColumn();
        if ($bid) {
            $sets=[]; $params=[':id'=>$bid]; foreach($data as $k=>$v){ if($k!=='code' && isset($cols[$k])){ $sets[]='`'.$k.'`=:'.$k; $params[':'.$k]=$v; } }
            if($sets){ $pdo->prepare('UPDATE offer_blocks SET '.implode(',', $sets).' WHERE id=:id')->execute($params); }
        } else {
            $keys=array_values(array_intersect(array_keys($data), array_keys($cols))); if($keys){ $params=[]; foreach($keys as $k){$params[':'.$k]=$data[$k];} $pdo->prepare('INSERT INTO offer_blocks (`'.implode('`,`',$keys).'`) VALUES (:'.implode(',:',$keys).')')->execute($params); }
        }
    } catch (Throwable $e) {}
}

function ensure_contact_group_child_blocks_for_offer(int $offerId): void {
    try {
        if ($offerId <= 0) { return; }
        $pdo = Database::pdo();
        ensure_contact_group_block_seed();
        ensure_booking_contact_placeholder_block_seed();
        $groupStmt=$pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND is_enabled=1 ORDER BY id DESC LIMIT 1');
        $groupStmt->execute([':offer_id'=>$offerId]); $group=$groupStmt->fetch();
        if (!$group) { return; }
        $groupId=(int)$group['id'];
        $codes=['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'];
        $data=json_decode((string)($group['data_json']??''),true); if(!is_array($data)){$data=[];}
        $suppressedSources=array_map('strval', (array)($data['contact_child_suppressed_sources'] ?? []));
        $childIds=[];
        foreach($codes as $code){
            $source=\App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource(['code'=>$code, 'block_code'=>$code]);
            if ($source !== '' && in_array($source, $suppressedSources, true)) { continue; }
            $st=$pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND is_enabled=1 ORDER BY id ASC LIMIT 1');
            $st->execute([':offer_id'=>$offerId, ':code'=>$code]); $iid=(int)$st->fetchColumn();
            if(!$iid){
                // Wenn ein Child-Baustein bereits deaktiviert ist, wurde er im Angebot
                // bewusst entfernt. Die PDF-/Struktur-Sicherung darf ihn nicht wieder
                // automatisch anlegen.
                $disabled=$pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND COALESCE(is_enabled,1)=0 ORDER BY updated_at DESC, id DESC LIMIT 1');
                $disabled->execute([':offer_id'=>$offerId, ':code'=>$code]);
                if ((int)$disabled->fetchColumn() > 0) { continue; }

                $b=$pdo->prepare('SELECT * FROM offer_blocks WHERE code=:code AND is_active=1 LIMIT 1'); $b->execute([':code'=>$code]); $block=$b->fetch();
                if($block){ $mx=$pdo->prepare('SELECT COALESCE(MAX(sort_order),0)+10 FROM offer_block_instances WHERE offer_id=:offer_id'); $mx->execute([':offer_id'=>$offerId]); insert_offer_block_instance_safe($block,$offerId,(int)$mx->fetchColumn(),null); $st->execute([':offer_id'=>$offerId, ':code'=>$code]); $iid=(int)$st->fetchColumn(); }
            }
            if($iid){ $childIds[]=$iid; }
        }
        $data['editor']='contact_group'; $data['loaded_from_block']=true; $data['contact_child_ids']=array_values(array_unique($childIds)); $data['contact_child_ids_touched']=true; $data['contact_child_suppressed_sources']=$suppressedSources;
        $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id')->execute([':j'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>$groupId]);
    } catch (Throwable $e) {}
}

function offer_contact_group_apply_template_child_selection(PDO $pdo, int $offerId, array $templateBlocks): void {
    if ($offerId <= 0 || !db_table_exists($pdo, 'offer_block_instances')) { return; }

    $hasContactGroup = false;
    $includedSources = [];
    foreach ($templateBlocks as $block) {
        $code = (string)($block['code'] ?? $block['block_code'] ?? '');
        if ($code === 'wenzel.contact_group') { $hasContactGroup = true; }
        if (in_array($code, ['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'], true)) {
            $src = \App\Services\OfferBlockEditorRegistry::contactPlaceholderDefaultSource(['code'=>$code, 'block_code'=>$code]);
            if ($src !== '') { $includedSources[$src] = true; }
        }
    }
    if (!$hasContactGroup) { return; }

    $groupStmt = $pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND COALESCE(is_enabled,1)=1 ORDER BY id DESC LIMIT 1');
    $groupStmt->execute([':offer_id'=>$offerId]);
    $group = $groupStmt->fetch() ?: [];
    if (!$group) { return; }

    $sourceCodes = [
        'company_contact' => 'wenzel.contact_placeholder',
        'contact_persons' => 'wenzel.contact_persons_placeholder',
        'booking_contact' => 'wenzel.booking_contact_placeholder',
    ];
    $childIds = [];
    foreach ($sourceCodes as $source => $code) {
        if (empty($includedSources[$source])) { continue; }
        $st = $pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=:offer_id AND block_code=:code AND COALESCE(is_enabled,1)=1 ORDER BY id ASC LIMIT 1');
        $st->execute([':offer_id'=>$offerId, ':code'=>$code]);
        $childId = (int)$st->fetchColumn();
        if ($childId > 0) { $childIds[] = $childId; }
    }
    $suppressed = [];
    foreach (array_keys($sourceCodes) as $source) {
        if (empty($includedSources[$source])) { $suppressed[] = $source; }
    }

    $data = json_decode((string)($group['data_json'] ?? ''), true);
    if (!is_array($data)) { $data = []; }
    $data['editor'] = 'contact_group';
    $data['loaded_from_block'] = true;
    $data['contact_child_ids'] = array_values(array_unique($childIds));
    $data['contact_child_ids_touched'] = true;
    $data['contact_child_suppressed_sources'] = array_values(array_unique($suppressed));

    $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id')
        ->execute([':j'=>json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>(int)$group['id']]);
}

function offer_block_editor_ready(): bool {
    try {
        $pdo = Database::pdo();

        $stmt = $pdo->query("SHOW TABLES LIKE " . $pdo->quote('offer_block_groups'));
        if (!$stmt || !$stmt->fetchColumn()) {
            return false;
        }

        foreach ([
            'offer_blocks' => ['group_code','default_display_number'],
            'offer_block_instances' => ['group_code','display_number','document_sort_order','edit_status','required_hint'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $stmt = $pdo->query("SHOW COLUMNS FROM {$table} LIKE " . $pdo->quote($column));
                if (!$stmt || !$stmt->fetchColumn()) {
                    return false;
                }
            }
        }

        return true;
    } catch (Throwable) {
        return false;
    }
}

function require_offer_block_editor_ready(): void {
    if (offer_block_editor_ready()) {
        return;
    }

    page_start('Baustein-Editor noch nicht installiert', 'Die Baustein-Bearbeitung benötigt ein Datenbankupdate.');
    echo '<div class="uk-alert-danger" uk-alert><h3>Migration fehlt oder wurde unvollständig ausgeführt</h3><p>Bitte die Fix-Migration ausführen. Danach funktionieren Baustein laden und Baustein bearbeiten.</p></div>';
    echo '<div class="w-form-panel"><h2 class="w-card-title">Auszuführender Befehl</h2><pre class="w-debug">mysql -u wenzel_u -p wenzel_db &lt; database/migrations/014_fix_offer_block_editor.sql</pre></div>';
    page_end();
    exit;
}


function svs_scale_ready(): bool {
    try {
        $stmt = Database::pdo()->query("SHOW TABLES LIKE " . Database::pdo()->quote('offer_svs_insurance_scale'));
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}









































http_response_code(404); view_header('Nicht gefunden'); echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-warning" uk-alert>Seite nicht gefunden.</div><a href="/admin">Zum Admin-Bereich</a></main>'; view_footer();
