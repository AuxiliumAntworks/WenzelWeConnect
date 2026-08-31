<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();
    if (!current_user_is_sysadmin()) { http_response_code(403); exit('Nur Sysadmins dürfen den Build-Check öffnen.'); }
    $opcacheMessage = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'invalidate_opcache') {
        csrf_check();
        if (function_exists('opcache_invalidate')) {
            $opcacheFiles = [
                'public/index.php' => dirname(__DIR__, 3).'/public/index.php',
                'app/External/MssqlContacts.php' => dirname(__DIR__, 3).'/app/External/MssqlContacts.php',
            ];
            $opcacheResults = [];
            foreach ($opcacheFiles as $label => $opcacheFile) {
                $opcacheResults[] = $label.': '.(opcache_invalidate($opcacheFile, true) ? 'invalidiert' : 'nicht im Cache/kein Erfolg');
            }
            $opcacheMessage = 'OPcache-Prüfung abgeschlossen: '.implode(' · ', $opcacheResults).'.';
        } else {
            $opcacheMessage = 'OPcache-Invalidierung ist auf diesem PHP nicht verfügbar.';
        }
    }
    $file = dirname(__DIR__, 3).'/public/index.php';
    $line22233 = 'nicht verfügbar';
    $line22345 = 'nicht verfügbar';
    $line22385 = 'nicht verfügbar';
    $containsDashboardCronMarker = false;
    $containsDashboardStatusId = false;
    $containsDashboardTopStatus = false;
    $containsCronHeartbeat = false;
    $dashboardMarkerLines = [];
    $dashboardStatusIdLines = [];
    $dashboardTopStatusLines = [];
    $cronHeartbeatLines = [];
    $opcacheEnabled = function_exists('opcache_get_status') ? (bool)((opcache_get_status(false)['opcache_enabled'] ?? false)) : false;
    $opcacheCached = false;
    try {
        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if (is_array($lines)) {
            $line22233 = (string)($lines[22232] ?? 'nicht vorhanden');
            $line22345 = (string)($lines[22344] ?? 'nicht vorhanden');
            $line22385 = (string)($lines[22384] ?? 'nicht vorhanden');
            foreach ($lines as $idx => $line) {
                $lineNo = $idx + 1;
                if (strpos($line, 'WENZEL_DASHBOARD_IMPORT_UID_STATUS:v1') !== false) { $dashboardMarkerLines[] = $lineNo; }
                if (strpos($line, 'dashboard-import-uid-status') !== false) { $dashboardStatusIdLines[] = $lineNo; }
                if (strpos($line, 'dashboard-cron-status-top') !== false) { $dashboardTopStatusLines[] = $lineNo; }
                if (strpos($line, 'wenzel_cron_status_record') !== false) { $cronHeartbeatLines[] = $lineNo; }
            }
            $containsDashboardCronMarker = (bool)array_filter($dashboardMarkerLines, static fn(int $lineNo): bool => $lineNo > 6800);
            $containsDashboardStatusId = (bool)array_filter($dashboardStatusIdLines, static fn(int $lineNo): bool => $lineNo > 6800);
            $containsDashboardTopStatus = (bool)array_filter($dashboardTopStatusLines, static fn(int $lineNo): bool => $lineNo > 6800);
            $containsCronHeartbeat = (bool)array_filter($cronHeartbeatLines, static fn(int $lineNo): bool => $lineNo > 6500 || $lineNo < 2000);
        }
    } catch (Throwable $e) {}
    if (function_exists('opcache_is_script_cached')) {
        try { $opcacheCached = (bool)opcache_is_script_cached($file); } catch (Throwable) {}
    }
    page_start('Build-Check', 'Prüft, welcher public/index.php-Stand tatsächlich ausgeführt wird.');
    if ($opcacheMessage !== '') {
        echo '<div class="uk-alert-primary" uk-alert>'.e($opcacheMessage).'</div>';
    }
    echo '<div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">Aktiver Build</h2>';
    echo '<table class="uk-table uk-table-divider"><tbody>';
    echo '<tr><th>Build-ID</th><td><code>'.e((string)(defined('WENZEL_BUILD_ID') ? WENZEL_BUILD_ID : 'nicht definiert')).'</code></td></tr>';
    echo '<tr><th>Ausgeführte Datei</th><td><code>'.e($file).'</code></td></tr>';
    echo '<tr><th>Dateizeit</th><td><code>'.e(@date('Y-m-d H:i:s', (int)@filemtime($file))).'</code></td></tr>';
    echo '<tr><th>SHA1</th><td><code>'.e((string)@sha1_file($file)).'</code></td></tr>';
    echo '<tr><th>PHP SAPI</th><td><code>'.e(PHP_SAPI).'</code></td></tr>';
    echo '<tr><th>OPcache aktiv</th><td>'.($opcacheEnabled ? '<span class="uk-label uk-label-warning">Ja</span>' : '<span class="uk-label w-badge-inactive">Nein/Unbekannt</span>').'</td></tr>';
    echo '<tr><th>Diese Datei im OPcache</th><td>'.($opcacheCached ? '<span class="uk-label uk-label-warning">Ja</span>' : '<span class="uk-label w-badge-inactive">Nein/Unbekannt</span>').'</td></tr>';
    echo '<tr><th>Dashboard-Cron-Marker im Dashboard-Block</th><td>'.($containsDashboardCronMarker ? '<span class="uk-label w-badge-active">Ja</span>' : '<span class="uk-label uk-label-danger">Nein</span>').' <span class="w-small w-muted">Zeilen: '.e(implode(', ', $dashboardMarkerLines) ?: 'keine').'</span></td></tr>';
    echo '<tr><th>Dashboard-Status-ID im Dashboard-Block</th><td>'.($containsDashboardStatusId ? '<span class="uk-label w-badge-active">Ja</span>' : '<span class="uk-label uk-label-danger">Nein</span>').' <span class="w-small w-muted">Zeilen: '.e(implode(', ', $dashboardStatusIdLines) ?: 'keine').'</span></td></tr>';
    echo '<tr><th>Obere Cron-Statusbox im Dashboard-Block</th><td>'.($containsDashboardTopStatus ? '<span class="uk-label w-badge-active">Ja</span>' : '<span class="uk-label uk-label-danger">Nein</span>').' <span class="w-small w-muted">Zeilen: '.e(implode(', ', $dashboardTopStatusLines) ?: 'keine').'</span></td></tr>';
    echo '<tr><th>Cron-Heartbeat-Code vorhanden</th><td>'.($containsCronHeartbeat ? '<span class="uk-label w-badge-active">Ja</span>' : '<span class="uk-label uk-label-danger">Nein</span>').' <span class="w-small w-muted">Zeilen: '.e(implode(', ', $cronHeartbeatLines) ?: 'keine').'</span></td></tr>';
    echo '<tr><th>Zeile 22233</th><td><code>'.e($line22233).'</code></td></tr>';
    echo '<tr><th>Zeile 22345</th><td><code>'.e($line22345).'</code></td></tr>';
    echo '<tr><th>Zeile 22385</th><td><code>'.e($line22385).'</code></td></tr>';
    echo '</tbody></table>';
    echo '<form method="post" class="uk-margin-top">'.csrf_field().'<input type="hidden" name="action" value="invalidate_opcache"><button class="uk-button uk-button-default"><span uk-icon="refresh"></span> OPcache für Anwendungsdateien invalidieren</button></form>';
    echo '<p class="w-muted">Wenn Dashboard-Cron-Marker oder Status-ID hier auf „Nein“ stehen, wurde nicht die aktive Datei <code>/httpdocs/public/index.php</code> ersetzt. Wenn sie hier auf „Ja“ stehen, aber am Dashboard fehlen, ist OPcache/PHP-FPM oder ein anderer Frontcontroller im Spiel.</p>';
    echo '</div>';
    page_end();
    exit;

};
