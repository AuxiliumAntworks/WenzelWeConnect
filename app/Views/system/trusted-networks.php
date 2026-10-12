<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

page_start('Wenzel Standort-IP-Adressen', 'Standort-IP-Adressen speichern, bei denen keine Geräte-Authentifizierung notwendig ist.'); alert_saved();
    if (isset($_GET['deleted'])) { echo '<div class="uk-alert-success" uk-alert>IP-Regel wurde gelöscht.</div>'; }
    if (isset($_GET['test_access_revoked'])) { echo '<div class="uk-alert-success" uk-alert>Browser-Testzugang wurde widerrufen.</div>'; }
    $error = (string)($_GET['error'] ?? '');
    if ($error !== '') {
        $messages = ['name'=>'Bitte einen Namen vergeben.', 'address'=>'Bitte Einzel-IP oder CIDR-Netz erfassen.', 'ip'=>'Die Einzel-IP ist ungültig.', 'cidr'=>'Das CIDR-Netz ist ungültig.', 'test_access_ip'=>'Für den Browser-Testzugang konnte keine gültige Client-IP ermittelt werden.', 'test_access_create'=>'Der Browser-Testzugang konnte technisch nicht erstellt werden.'];
        echo '<div class="uk-alert-danger" uk-alert>'.e($messages[$error] ?? 'Die IP-Regel konnte nicht gespeichert werden.').'</div>';
    }
    $r=$edit ?: ['id'=>0,'name'=>'','ip_address'=>'','cidr_range'=>'','location_name'=>'','description'=>'','is_active'=>1];
    $currentUser = Auth::user() ?: [];
    $remoteAddr = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $clientIp = TrustedNetworkService::resolveClientIp($_SERVER);
    $trustedRemote = $clientIp !== '' && TrustedNetworkService::isTrusted($clientIp);
    $connectionValue = static function (mixed $value): string {
        if (is_bool($value)) return $value ? 'true' : 'false';
        if (is_scalar($value) || $value === null) return trim((string)$value);
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    };
    $connectionValues = [
        'Ermittelte Client-IP (für Geräte-Ausnahme)' => $clientIp,
        'Standort-IP-Regel aktiv für Client-IP' => $trustedRemote ? 'Ja' : 'Nein',
        'REMOTE_ADDR (verbundener Proxy/Webserver)' => $remoteAddr,
        'HTTP_X_FORWARDED_FOR' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        'HTTP_X_REAL_IP' => $_SERVER['HTTP_X_REAL_IP'] ?? '',
        'HTTP_CF_CONNECTING_IP' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        'HTTP_TRUE_CLIENT_IP' => $_SERVER['HTTP_TRUE_CLIENT_IP'] ?? '',
        'HTTP_FORWARDED' => $_SERVER['HTTP_FORWARDED'] ?? '',
        'HTTP_CLIENT_IP' => $_SERVER['HTTP_CLIENT_IP'] ?? '',
        'HTTP_X_CLUSTER_CLIENT_IP' => $_SERVER['HTTP_X_CLUSTER_CLIENT_IP'] ?? '',
        'HTTP_HOST' => $_SERVER['HTTP_HOST'] ?? '',
        'SERVER_NAME' => $_SERVER['SERVER_NAME'] ?? '',
        'SERVER_ADDR' => $_SERVER['SERVER_ADDR'] ?? '',
        'SERVER_PORT' => $_SERVER['SERVER_PORT'] ?? '',
        'REQUEST_SCHEME' => $_SERVER['REQUEST_SCHEME'] ?? '',
        'HTTPS' => $_SERVER['HTTPS'] ?? '',
        'REQUEST_METHOD' => $_SERVER['REQUEST_METHOD'] ?? '',
        'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? '',
        'HTTP_USER_AGENT' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        'HTTP_ACCEPT_LANGUAGE' => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '',
        'REQUEST_TIME' => isset($_SERVER['REQUEST_TIME']) ? date('Y-m-d H:i:s', (int)$_SERVER['REQUEST_TIME']) : '',
        'Aktueller Benutzer' => trim((string)($currentUser['name'] ?? $currentUser['username'] ?? '')) . ' (#' . (int)(current_user_id() ?: 0) . ')',
        'Benutzer E-Mail' => $currentUser['email'] ?? '',
        'Session Standort-IP-Ausnahme' => $_SESSION['device_trusted_network_ip'] ?? '',
    ];
    $sensitiveServerKeys = ['HTTP_COOKIE', 'HTTP_AUTHORIZATION', 'PHP_AUTH_PW', 'PHP_AUTH_DIGEST', 'REDIRECT_HTTP_AUTHORIZATION'];
    $serverValues = [];
    foreach ($_SERVER as $serverKey => $serverValue) {
        if (!is_string($serverKey)) continue;
        if (!str_starts_with($serverKey, 'HTTP_') && !in_array($serverKey, ['REMOTE_ADDR','REMOTE_PORT','SERVER_ADDR','SERVER_NAME','SERVER_PORT','REQUEST_SCHEME','HTTPS','REQUEST_METHOD','REQUEST_URI','QUERY_STRING','SCRIPT_NAME','SERVER_PROTOCOL','REQUEST_TIME','REQUEST_TIME_FLOAT'], true)) continue;
        $serverValues[$serverKey] = in_array($serverKey, $sensitiveServerKeys, true) ? '[aus Sicherheitsgründen ausgeblendet]' : $connectionValue($serverValue);
    }
    ksort($serverValues);
    echo '<div class="uk-alert-primary" uk-alert><strong>Geräte-Authentifizierung:</strong> Meldet sich ein Benutzer von einer aktiven Wenzel Standort-IP an, wird die zusätzliche Geräteprüfung übersprungen. Die Anmeldung erfolgt über Microsoft 365 (O365). Bei aktivierter Sysadmin-Gerätepflicht gelten für Sysadmins keine Geräteausnahmen. Für andere Benutzer gelten außerhalb des Firmennetzwerks die jeweiligen Benutzereinstellungen; eine zusätzliche TOTP-2FA entfällt.</div>';
    require __DIR__.'/sysadmin-device-policy.php';
    echo '<div id="browser-test-access" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Sicherer Browser-Testzugang</h2><p class="w-card-subtitle">Für eingebettete Entwicklungsbrowser ohne Geräte-Authentifizierung. Der Zugang gilt ausschließlich für Ihr eigenes Konto und die aktuell ermittelte Client-IP.</p></div><form method="post">'.csrf_field().'<input type="hidden" name="action" value="create_browser_test_access"><button class="uk-button w-primary" type="submit"'.($clientIp==='' || (($sysadminDeviceRequired ?? true) && Auth::isSysadmin())?' disabled':'').'><span uk-icon="link"></span> Testlink erstellen</button></form></div>';
    echo '<div class="uk-alert-warning uk-margin-top" uk-alert>Der Link ist <strong>'.BrowserTestAccessService::TOKEN_TTL_MINUTES.' Minuten</strong> und nur einmal gültig. Die Test-Sitzung endet nach <strong>'.(int)(BrowserTestAccessService::SESSION_TTL_SECONDS/60).' Minuten</strong>, bleibt an <code>'.e($clientIp ?: 'keine IP ermittelt').'</code> gebunden und besitzt Ihre normalen Berechtigungen.</div>';
    if ($testAccessCreated) {
        echo '<div class="uk-alert-success" uk-alert><strong>Testlink wurde erstellt.</strong> Er wird aus Sicherheitsgründen nur jetzt vollständig angezeigt. Kopieren Sie ihn in den eingebetteten Browser; öffnen Sie ihn nicht in dieser normalen Browsersitzung.<div class="uk-margin-small-top uk-flex uk-flex-middle" style="gap:8px"><input id="browser-test-access-url" class="uk-input" readonly value="'.e((string)$testAccessCreated['url']).'"><button class="uk-button uk-button-default" type="button" onclick="navigator.clipboard.writeText(document.getElementById(\'browser-test-access-url\').value);this.textContent=\'Kopiert\';">Kopieren</button></div><div class="w-small uk-margin-small-top">Gültig bis '.e((string)$testAccessCreated['expires_at']).' für '.e((string)$testAccessCreated['bound_ip']).'.</div></div>';
    }
    echo '<div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Erstellt</th><th>IP-Adresse</th><th>Ablauf</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($testAccessRows as $testAccessRow) {
        $revoked=!empty($testAccessRow['revoked_at']);
        $used=!empty($testAccessRow['used_at']);
        $expired=strtotime((string)$testAccessRow['expires_at']) < time();
        $status=$revoked?'widerrufen':($used?'verwendet':($expired?'abgelaufen':'bereit'));
        $badge=(!$revoked && !$expired)?'w-badge-active':'w-badge-inactive';
        echo '<tr><td>'.e((string)$testAccessRow['created_at']).'</td><td><code>'.e((string)$testAccessRow['bound_ip']).'</code></td><td>'.e((string)$testAccessRow['expires_at']).'</td><td><span class="uk-label '.$badge.'">'.e($status).'</span>'.($used?'<div class="w-small w-muted">Sitzung gestartet: '.e((string)$testAccessRow['used_at']).'</div>':'').'</td><td class="uk-text-right">';
        if (!$revoked && !$expired) echo '<form method="post" class="uk-display-inline" onsubmit="return confirm(&quot;Diesen Browser-Testzugang und eine eventuell laufende Testsitzung wirklich widerrufen?&quot;);">'.csrf_field().'<input type="hidden" name="action" value="revoke_browser_test_access"><input type="hidden" name="id" value="'.(int)$testAccessRow['id'].'"><button class="uk-button uk-button-danger uk-button-small" type="submit">Widerrufen</button></form>';
        else echo '<span class="w-muted">—</span>';
        echo '</td></tr>';
    }
    if (!$testAccessRows) echo '<tr><td colspan="5"><div class="w-empty">Noch keine Browser-Testzugänge erstellt.</div></td></tr>';
    echo '</tbody></table></div></div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Aktuelle Verbindung</h2><p class="w-card-subtitle">Hinter Cloudflare wird die echte Client-IP aus <code>CF-Connecting-IP</code> übernommen, jedoch nur wenn <code>REMOTE_ADDR</code> nachweislich zu einem offiziellen Cloudflare-Netz gehört.</p></div><span class="uk-label '.($trustedRemote?'w-badge-active':'w-badge-inactive').'">'.($trustedRemote?'Standort-IP aktiv':'nicht hinterlegt').'</span></div>';
    echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><tbody>';
    foreach($connectionValues as $label=>$value){$display=$connectionValue($value);echo '<tr><th class="uk-width-1-3">'.e($label).'</th><td>'.($display!==''?'<code>'.e($display).'</code>':'<span class="w-muted">nicht vorhanden</span>').'</td></tr>';}
    echo '</tbody></table></div>';
    echo '<details class="uk-margin-top"><summary>Alle verfügbaren HTTP-/Server-Werte anzeigen</summary><div class="uk-overflow-auto uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><tbody>';
    foreach($serverValues as $label=>$value){echo '<tr><th class="uk-width-1-3"><code>'.e($label).'</code></th><td>'.($value!==''?'<code>'.e($value).'</code>':'<span class="w-muted">leer</span>').'</td></tr>';}
    if (!$serverValues) echo '<tr><td><div class="w-empty">Keine Serverwerte verfügbar.</div></td></tr>';
    echo '</tbody></table></div></details></div>';
    echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-3@m"><form method="post" class="w-form-panel">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$r['id'].'"><h2 class="w-card-title">'.($edit?'Standort-IP bearbeiten':'Standort-IP anlegen').'</h2><p class="w-card-subtitle">Eine Regel kann als Einzel-IP oder CIDR-Netz erfasst werden.</p>';
    foreach(['name'=>'Name *','ip_address'=>'Einzel-IP','cidr_range'=>'CIDR-Netz','location_name'=>'Standort'] as $n=>$l){echo '<div class="uk-margin"><label>'.e($l).'</label><input class="uk-input" name="'.e($n).'" value="'.e($r[$n]).'" '.($n==='name'?'required':'').'></div>';}
    echo '<div class="uk-margin"><label>Beschreibung</label><textarea class="uk-textarea" name="description" rows="4">'.e($r['description']).'</textarea></div>';
    echo '<label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$r['is_active']).'> aktiv</label><div class="uk-margin"><button class="uk-button w-primary uk-width-1-1">Speichern</button>'.($edit?'<a class="uk-button uk-button-default uk-width-1-1 uk-margin-small-top" href="'.$networkBasePath.'">Neue Regel</a>':'').'</div></form></div>';
    echo '<div class="uk-width-2-3@m"><div class="w-actionbar"><div><h2 class="w-card-title">Wenzel Standort-IP-Adressen</h2><p class="w-card-subtitle">Aktive Regeln erlauben Geräteausnahmen für diese Standortnetze. Eine aktivierte Sysadmin-Gerätepflicht hat Vorrang.</p></div></div><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Name</th><th>IP/CIDR</th><th>Standort</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach($rows as $n) echo '<tr><td><strong>'.e($n['name']).'</strong><div class="w-small w-muted">'.e(editorjs_plain_text($n['description'])).'</div></td><td><code>'.e($n['ip_address'] ?: $n['cidr_range']).'</code></td><td>'.e($n['location_name'] ?: '—').'</td><td>'.($n['is_active']?'<span class="uk-label w-badge-active">aktiv</span>':'<span class="uk-label w-badge-inactive">inaktiv</span>').'</td><td><div class="w-table-actions"><a class="uk-button uk-button-default uk-button-small" href="'.$networkBasePath.'?edit='.(int)$n['id'].'"><span uk-icon="pencil"></span> Bearbeiten</a><form method="post" class="uk-display-inline" onsubmit="return confirm(&quot;IP-Regel wirklich löschen? Benutzer von dieser Standort-IP benötigen danach wieder die Geräte-Authentifizierung.&quot;);">'.csrf_field().'<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.(int)$n['id'].'"><button class="uk-button uk-button-danger uk-button-small" type="submit" title="IP-Adresse löschen" uk-tooltip><span uk-icon="trash"></span></button></form></div></td></tr>';
    if (!$rows) echo '<tr><td colspan="5"><div class="w-empty">Noch keine IP-Regeln vorhanden.</div></td></tr>';
    echo '</tbody></table></div></div></div>';
    page_end();
