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

/**
 * Liefert ein Lead-Datum in der verbindlichen Anwendungszeitzone.
 *
 * Outlook-E-Mails wurden bis v1332 durch die Hosting-Standardzeitzone teilweise
 * als UTC-Uhrzeit ohne Zeitzoneninformation gespeichert. Neue Importe tragen
 * datetime_schema_version=2 und sind bereits als Europe/Vienna normalisiert.
 */

/**
 * Erstellt eine einzelne PDF mit Leadbericht und allen gespeicherten Dokumenten.
 * PDF-Dokumente werden als Seiten angefügt; sämtliche Originaldateien werden
 * zusätzlich als eingebettete Dateien in die Ergebnis-PDF aufgenommen.
 */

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

/**
 * Stellt sicher, dass bestehende Installationen den Adresstyp `branch` speichern können.
 * Die Migration 156 ist der reguläre Deploy-Weg; die Laufzeitprüfung verhindert jedoch
 * einen Fehler, wenn der Anwendungscode vor der Migration ausgerollt wird.
 */

/** Für Angebote auswählbare Niederlassungen eines Unternehmens. */

/** Überschreibt die Empfängeranschrift eines Angebots mit seiner Niederlassung. */

/**
 * Shipping.net-Nummern werden je konkreter interner Adresse gespeichert.
 * customer_address_id = NULL bezeichnet die Hauptadresse aus dem Kundenstamm.
 */

/**
 * Translogica-Nummern werden wie die Shipping.net-Nummern je interner Adresse gespeichert.
 * customer_address_id = NULL bezeichnet die Hauptadresse aus dem Kundenstamm.
 */

/**
 * v1332: Gesellschaftsbeziehungen als schlanke Parent-Child-Hierarchie.
 * Gespeichert wird nur die direkte Muttergesellschaft. Alle weiteren Beziehungen
 * (Schwester, Enkel, Konzernobergesellschaft usw.) werden daraus abgeleitet.
 */

/** Liefert eine verständliche Fehlermeldung oder null bei gültiger Zuordnung. */

/**
 * Lädt Untergesellschaften ebenenweise. Dadurch entsteht höchstens eine Abfrage
 * pro Hierarchieebene statt einer Abfrage pro Gesellschaft.
 */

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
        $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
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
        if (!\App\Services\MailDeliveryService::text($recipient, $subject, $mailBody, $fromEmail, $fromName, $replyTo, '', $bcc, true)) {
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
        $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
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
        if (!\App\Services\MailDeliveryService::text($recipientText, $mailSubject, $mailBody, $fromEmail, $fromName, $replyTo, '', '', true)) {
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
        $mailBody = '<div style="'.\App\Services\MailStyleService::base('1.55').';max-width:760px">'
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
        if (!\App\Services\MailDeliveryService::text($recipient, $mailSubject, $mailBody, $fromEmail, $fromName, $replyTo, '', '', true)) {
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
    return \App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.wenzel_auth_m365_tenant().'/oauth2/v2.0/token', [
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
        $mailStatus = \App\Services\M365SelectionService::status(Database::pdo(), $userId, true);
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
    return hash('sha256', \App\Services\CustomerAccessCipher::key(\App\Core\Database::pdo()).'|wenzel-hmrc-vat-v1', true);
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
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), $key, '', 'text', 'HMRC VAT Token-Cache', 'Interner, automatisch verwalteter OAuth-Token-Cache. Nicht manuell ändern.');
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
    \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_access_token_encrypted', wenzel_hmrc_vat_encrypt($token), 'text', 'HMRC VAT Access Token', 'Verschlüsselter, automatisch erneuerter OAuth-Token. Nicht manuell ändern.');
    \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_access_token_expires_at', (string)$expiresAt, 'number', 'HMRC VAT Token gültig bis', 'Interner Ablaufzeitpunkt des OAuth-Tokens.');
    \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(), 'hmrc_vat_access_token_client_hash', $cacheKey, 'text', 'HMRC VAT Token-Konfiguration', 'Interner Fingerprint der zugehörigen HMRC-Konfiguration.');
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

// LEAD-005 / LEAD-006: benutzerspezifische Microsoft-365-Kalenderverbindung

/**
 * Liefert einen stabilen Vergleichswert für jene Lead-Daten, die den
 * Outlook-Termin und damit mögliche Teilnehmer-E-Mails tatsächlich ändern.
 * Status, Ergebnis, Wiedervorlage und interne Bearbeitungsdaten gehören
 * ausdrücklich nicht dazu.
 */

// v1352: mehrere Microsoft-Konten und lesbare Postfächer je WeConnect-Benutzer.
// Kalenderverbindungen bleiben aus Rückwärtskompatibilitätsgründen in
// user_m365_calendar_connections. Der Mailimport verwendet das getrennte Modell.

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

function wenzel_contact_display_name(array $row): string {
    return trim((string)($row['name'] ?? '')) ?: trim((string)($row['title'] ?? '').' '.(string)($row['first_name'] ?? '').' '.(string)($row['last_name'] ?? ''));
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
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(),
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
        \App\Services\OfferSettingStore::save(\App\Core\Database::pdo(),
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
    return hash('sha256', \App\Services\CustomerAccessCipher::key(\App\Core\Database::pdo()).'|wenzel-dashboard-greeting-ai-v1', true);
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

/** @return array{website:string,url:string} */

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
    $template = \App\Services\MailEditorService::applyMap($template, wenzel_user_invitation_template_map($user, $link));
    return \App\Services\MailBadgeService::withBadge('<div style="'.\App\Services\MailStyleService::base().'">'.\App\Services\MailEditorService::html($template).'</div>', \App\Services\MailBadgeService::value('user_invitation_mail_eyebrow'));
}

function wenzel_user_invitation_body(array $user, string $link): string {
    return \App\Services\MailEditorService::plainFromHtml(wenzel_user_invitation_body_html($user, $link));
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
    $replyTo = \App\Services\MailSenderService::replyTo(Auth::user() ?: []);
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Technische Absenderadresse ist nicht korrekt gesetzt.'); }
    if (!\App\Services\MailDeliveryService::text($email, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', true)) { throw new RuntimeException('Mailversand wurde nicht bestätigt.'); }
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

function wenzel_public_base_url(): string {
    $configured = trim((string)Env::get('APP_URL', ''));
    if ($configured !== '') { return rtrim($configured, '/'); }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

/**
 * Protokolliert einen erfolgreich erzeugten PDF-Abruf über den öffentlichen
 * Angebotslink. Sensible Header (Cookie, Authorization) und der Zugriffstoken
 * werden absichtlich nicht übernommen.
 */

function wenzel_offer_admin_url(int $offerId): string {
    $base = trim((string)offer_setting_value('app_url', ''));
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        $base = $scheme . '://' . $host;
    }
    return rtrim($base, '/') . '/admin/offers/show?id=' . $offerId;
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

/**
 * v1336: Informiert nach erteilter Freigabe den Anforderer und den im Angebot
 * zugeordneten Außendienst. Doppelte E-Mail-Adressen werden zusammengeführt.
 * Der Mailversand ist bewusst nachgelagert: Eine technische Mailstörung darf
 * die bereits fachlich erteilte Freigabe nicht zurücknehmen.
 */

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

/** Der Bearbeiter der Preisantwort ist führend; ältere Anfragen fallen auf ihre Disponentenliste zurück. */

function wenzel_yes_no_label(mixed $value): string { return ((string)$value === '1' || $value === 1 || $value === true || (string)$value === 'yes') ? 'Ja' : 'Nein'; }

function slugify_offer_block_name(string $name): string {
    $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue'];
    $name = strtr($name, $map);
    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $name));
    $slug = trim((string)$slug, '_');
    return $slug !== '' ? $slug : 'baustein';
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

function svs_scale_ready(): bool {
    try {
        $stmt = Database::pdo()->query("SHOW TABLES LIKE " . Database::pdo()->quote('offer_svs_insurance_scale'));
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

http_response_code(404); view_header('Nicht gefunden'); echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-warning" uk-alert>Seite nicht gefunden.</div><a href="/admin">Zum Admin-Bereich</a></main>'; view_footer();
