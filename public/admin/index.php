<?php
use App\Core\Database;
use App\Core\Env;
use App\Admin\SuperadminDataDashboard;
use App\Auth\Auth;
use App\Services\EuropeanHolidayService;

require __DIR__ . '/_direct_bootstrap.php';

function direct_current_user(): ?array
{
    return Auth::user();
}


function direct_dashboard_offer_scope(PDO $pdo, array $user, callable $tableExists, callable $hasColumn, string $offerAlias = 'o'): array
{
    $userId = (int)($user['id'] ?? 0);
    $contactId = (int)($user['wenzel_contact_id'] ?? 0);
    $info = ['where'=>[], 'params'=>[], 'contact'=>null, 'label'=>'Benutzerbezug', 'description'=>'erstellt oder zuletzt bearbeitet', 'mode'=>'user'];
    if ($contactId > 0 && $tableExists('wenzel_contacts') && $tableExists('offer_contact_assignments')) {
        try {
            $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id WHERE wc.id=:id AND wc.is_active=1 LIMIT 1');
            $stmt->execute([':id'=>$contactId]);
            $contact = $stmt->fetch();
            if ($contact) {
                $roles=[]; $dept=strtolower((string)($contact['department_name'] ?? ''));
                if (!empty($contact['is_sales']) || str_contains($dept, 'außen') || str_contains($dept, 'aussen')) { $roles[]='sales'; }
                if (!empty($contact['is_processor']) || str_contains($dept, 'innen')) { $roles[]='processor'; }
                if (!$roles) { $roles=['processor','sales','contact','signature']; }
                $ph=[];
                foreach(array_values(array_unique($roles)) as $i=>$role){ $k=':dash_role_'.$i; $ph[]=$k; $info['params'][$k]=$role; }
                $a=preg_replace('/[^A-Za-z0-9_]/','',$offerAlias) ?: 'o';
                $info['params'][':dash_contact_id']=(int)$contact['id'];
                $info['where'][]='EXISTS (SELECT 1 FROM offer_contact_assignments oca_dash WHERE oca_dash.offer_id='.$a.'.id AND oca_dash.contact_id=:dash_contact_id AND oca_dash.assignment_role IN ('.implode(',',$ph).'))';
                $names=[]; if(in_array('sales',$roles,true)) $names[]='Außendienst'; if(in_array('processor',$roles,true)) $names[]='Innendienst'; if(!$names) $names[]='Ansprechpartner';
                $info['label']=implode(' / ', array_unique($names));
                $info['description']='zugeordnet als '.strtolower($info['label']);
                $info['contact']=$contact; $info['mode']='contact';
                return $info;
            }
        } catch (Throwable) {}
    }
    if ($hasColumn('offers','created_by')) { $info['where'][]=$offerAlias.'.created_by = :dash_uid'; }
    if ($hasColumn('offers','updated_by')) { $info['where'][]=$offerAlias.'.updated_by = :dash_uid'; }
    if (!$info['where']) { $info['where'][]='1=0'; }
    $info['params'][':dash_uid']=$userId;
    return $info;
}

function direct_setting(string $key, string $default): string
{
    try {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM design_settings WHERE setting_key = :k AND is_active = 1 LIMIT 1');
        $stmt->execute([':k' => $key]);
        $value = $stmt->fetchColumn();
        return $value !== false && $value !== null && $value !== '' ? (string)$value : $default;
    } catch (Throwable) {
        return $default;
    }
}

function direct_dashboard_greeting_schema_ready(PDO $pdo): bool
{
    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'dashboard_greeting_quotes'");
        return $stmt && (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function direct_dashboard_greeting_timezone(): DateTimeZone
{
    $timezone = defined('WENZEL_APP_TIMEZONE') ? (string)WENZEL_APP_TIMEZONE : 'Europe/Vienna';
    try {
        return new DateTimeZone($timezone);
    } catch (Throwable) {
        return new DateTimeZone('Europe/Vienna');
    }
}

function direct_dashboard_greeting_time_scope(?DateTimeInterface $now = null): string
{
    $now = $now ?: new DateTimeImmutable('now', direct_dashboard_greeting_timezone());
    $hour = (int)$now->format('G');
    if ($hour >= 5 && $hour < 10) { return 'morning'; }
    if ($hour >= 10 && $hour < 14) { return 'midday'; }
    if ($hour >= 14 && $hour < 18) { return 'afternoon'; }
    return 'evening';
}

function direct_dashboard_greeting_label(string $scope): string
{
    return match ($scope) {
        'morning' => 'Guten Morgen',
        'midday' => 'Guten Tag',
        'afternoon' => 'Schönen Nachmittag',
        'evening' => 'Guten Abend',
        default => 'Willkommen',
    };
}

function direct_dashboard_greeting_scope_label(string $scope): string
{
    return match ($scope) {
        'morning' => 'Morgen',
        'midday' => 'Mittag',
        'afternoon' => 'Nachmittag',
        'evening' => 'Abend',
        default => 'Immer',
    };
}

function direct_dashboard_greeting_pick(PDO $pdo, int $userId, string $scope): ?array
{
    if (!direct_dashboard_greeting_schema_ready($pdo)) { return null; }
    try {
        $today = new DateTimeImmutable('now', direct_dashboard_greeting_timezone());
        $seed = (int)($today->format('Ymd') . substr((string)max(0, $userId), -2));
        $stmt = $pdo->prepare("SELECT * FROM dashboard_greeting_quotes WHERE is_active=1 AND time_scope IN (:scope,'all') ORDER BY CASE WHEN time_scope=:scope_rank THEN 0 ELSE 1 END, RAND(:seed) LIMIT 1");
        $stmt->execute([':scope'=>$scope, ':scope_rank'=>$scope, ':seed'=>$seed]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

function direct_dashboard_greeting_render(PDO $pdo, array $user): void
{
    $now = new DateTimeImmutable('now', direct_dashboard_greeting_timezone());
    $scope = direct_dashboard_greeting_time_scope($now);
    $name = trim((string)($user['name'] ?? $user['username'] ?? ''));
    $firstName = trim((string)preg_split('/\s+/u', $name)[0]);
    $greeting = direct_dashboard_greeting_label($scope) . ($firstName !== '' ? ', ' . $firstName : '');
    $quote = direct_dashboard_greeting_pick($pdo, (int)($user['id'] ?? 0), $scope);
    $quoteText = trim((string)($quote['quote_text'] ?? ''));
    if ($quoteText === '') {
        $quoteText = 'Heute ist ein guter Tag, um Dinge klarer, schneller und besser zu machen.';
    }
    echo '<section class="uk-card uk-card-default uk-card-body w-card w-dashboard-greeting uk-margin-bottom">';
    echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap" style="gap:16px">';
    echo '<div><div class="w-small w-muted">' . e($now->format('d.m.Y H:i')) . ' · ' . e(direct_dashboard_greeting_scope_label($scope)) . '</div><h2 class="uk-margin-small-top uk-margin-remove-bottom">' . e($greeting) . '</h2><p class="uk-text-lead uk-margin-small-top uk-margin-remove-bottom">' . e($quoteText) . '</p></div>';
    echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/settings/dashboard-greetings"><span uk-icon="settings"></span> Begrüßungen</a>';
    echo '</div></section>';
}

function direct_dashboard_european_holidays_render(PDO $pdo): void
{
    if (!EuropeanHolidayService::tableReady($pdo)) {
        return;
    }
    $rows = EuropeanHolidayService::upcoming($pdo, 30, 14);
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
        echo '<tr><td><strong>' . e($dateLabel) . '</strong></td><td>' . e((string)$row['holiday_name']) . '</td><td><span class="uk-label w-badge-inactive">' . e($codes) . '</span></td></tr>';
    }
    echo '</tbody></table></div></section>';
}


function direct_current_user_is_superadmin(PDO $pdo, array $user): bool
{
    $uid = (int)($user['id'] ?? 0);
    if ($uid <= 0) { return false; }
    try {
        $stmt = $pdo->prepare('SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid AND (LOWER(r.code)=\'superadmin\' OR LOWER(r.name)=\'superadmin\') LIMIT 1');
        $stmt->execute([':uid' => $uid]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable) {
        return false;
    }
}

function direct_parse_bmwet_fuel_price_number(string $value): float
{
    $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/[^0-9,\.\-]/u', '', $value) ?? '';
    if (str_contains($value, ',') && str_contains($value, '.')) { $value = str_replace('.', '', $value); }
    $value = str_replace(',', '.', $value);
    return is_numeric($value) ? (float)$value : 0.0;
}

function direct_format_fuel_price(mixed $value): string
{
    $number = is_numeric($value) ? (float)$value : direct_parse_bmwet_fuel_price_number((string)$value);
    return number_format($number, 3, ',', '.') . ' EUR';
}

function direct_fetch_bmwet_fuel_prices(string $sourceUrl): array
{
    $context = stream_context_create([
        'http' => [
            'timeout' => 8,
            'header' => "User-Agent: WenzelOfferDashboard/1.0\r\nAccept: text/html,application/xhtml+xml\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $html = @file_get_contents($sourceUrl, false, $context);
    if (!is_string($html) || trim($html) === '') {
        throw new RuntimeException('BMWET-Seite konnte nicht geladen werden.');
    }
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    $pos = mb_stripos($text, 'Treibstoffpreise aktuell');
    if ($pos === false) { $pos = mb_stripos($text, 'Treibstoffpreise'); }
    if ($pos !== false) { $text = mb_substr($text, $pos, 6000); }
    $pattern = '/(\d{1,2}\.\d{1,2}\.\d{4})\s+([0-9]+(?:[\.,][0-9]+)?)\s+([0-9]+(?:[\.,][0-9]+)?)\s+([0-9]+(?:[\.,][0-9]+)?)\s+([0-9]+(?:[\.,][0-9]+)?)\s+([0-9]+(?:[\.,][0-9]+)?)/u';
    if (!preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
        throw new RuntimeException('BMWET-Treibstoffpreistabelle konnte nicht erkannt werden.');
    }
    $rows = [];
    foreach ($matches as $match) {
        $rows[] = [
            'date' => $match[1],
            'diesel' => direct_parse_bmwet_fuel_price_number($match[2]),
            'eurosuper' => direct_parse_bmwet_fuel_price_number($match[3]),
            'super_plus' => direct_parse_bmwet_fuel_price_number($match[4]),
            'heating_oil_2000' => direct_parse_bmwet_fuel_price_number($match[5]),
            'heating_oil_station' => direct_parse_bmwet_fuel_price_number($match[6]),
        ];
        if (count($rows) >= 12) { break; }
    }
    if (!$rows) { throw new RuntimeException('Keine Treibstoffpreise auf der BMWET-Seite gefunden.'); }
    return $rows;
}

function direct_ensure_dashboard_fuel_price_cache(PDO $pdo): void
{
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
    } catch (Throwable) {}
}

function direct_dashboard_fuel_prices(PDO $pdo, bool $forceRefresh = false): array
{
    direct_ensure_dashboard_fuel_price_cache($pdo);
    $sourceUrl = 'https://www.bmwet.gv.at/Themen/Energie/kosten.html';
    $cacheKey = 'bmwet_fuel_prices_current';
    $cached = null;
    try {
        $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:k LIMIT 1');
        $stmt->execute([':k' => $cacheKey]);
        $cached = $stmt->fetch() ?: null;
        if ($cached && !$forceRefresh) {
            $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
            if ($fetchedTs > 0 && (time() - $fetchedTs) < 3600) {
                return [
                    'rows' => json_decode((string)$cached['payload_json'], true) ?: [],
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => false,
                    'error' => (string)($cached['error_message'] ?? ''),
                ];
            }
        }
    } catch (Throwable) {}

    try {
        $rows = direct_fetch_bmwet_fuel_prices($sourceUrl);
        $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key, source_url, fetched_at, status, error_message, payload_json, created_at, updated_at) VALUES (:k,:u,NOW(),'ok',NULL,:p,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url), fetched_at=VALUES(fetched_at), status='ok', error_message=NULL, payload_json=VALUES(payload_json), updated_at=NOW()");
        $stmt->execute([':k'=>$cacheKey, ':u'=>$sourceUrl, ':p'=>json_encode($rows, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        return ['rows'=>$rows, 'source_url'=>$sourceUrl, 'fetched_at'=>date('Y-m-d H:i:s'), 'is_stale'=>false, 'error'=>''];
    } catch (Throwable $e) {
        if ($cached) {
            try {
                $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error', error_message=:err, updated_at=NOW() WHERE cache_key=:k");
                $stmt->execute([':err'=>$e->getMessage(), ':k'=>$cacheKey]);
            } catch (Throwable) {}
            return [
                'rows' => json_decode((string)$cached['payload_json'], true) ?: [],
                'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                'is_stale' => true,
                'error' => $e->getMessage(),
            ];
        }
        return ['rows'=>[], 'source_url'=>$sourceUrl, 'fetched_at'=>'', 'is_stale'=>true, 'error'=>$e->getMessage()];
    }
}


function direct_parse_ecb_decimal(mixed $value): float
{
    $raw = trim((string)$value);
    $raw = str_replace(',', '.', $raw);
    return is_numeric($raw) ? (float)$raw : 0.0;
}

function direct_format_exchange_rate(mixed $value, int $decimals = 4): string
{
    $number = is_numeric($value) ? (float)$value : direct_parse_ecb_decimal($value);
    if ($number <= 0) { return '—'; }
    return number_format($number, $decimals, ',', '.');
}

function direct_fetch_ecb_usd_eur_rate(string $sourceUrl): array
{
    $context = stream_context_create([
        'http' => [
            'timeout' => 8,
            'header' => "User-Agent: WenzelOfferDashboard/1.0\r\nAccept: application/xml,text/xml,*/*\r\n",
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
    if (!preg_match('/<Cube[^>]+currency=["\']USD["\'][^>]+rate=["\']([^"\']+)["\']/i', $xml, $rateMatch)) {
        throw new RuntimeException('USD-Kurs konnte in der EZB-Datei nicht erkannt werden.');
    }
    $eurToUsd = direct_parse_ecb_decimal($rateMatch[1]);
    if ($eurToUsd <= 0) {
        throw new RuntimeException('USD-Kurs aus der EZB-Datei ist ungültig.');
    }
    return [
        'date' => (string)$dateMatch[1],
        'eur_to_usd' => $eurToUsd,
        'usd_to_eur' => 1 / $eurToUsd,
    ];
}

function direct_dashboard_usd_eur_rate(PDO $pdo, bool $forceRefresh = false): array
{
    direct_ensure_dashboard_fuel_price_cache($pdo);
    $sourceUrl = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    $cacheKey = 'ecb_usd_eur_rate';
    $cached = null;
    try {
        $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:k LIMIT 1');
        $stmt->execute([':k' => $cacheKey]);
        $cached = $stmt->fetch() ?: null;
        if ($cached && !$forceRefresh) {
            $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            $cachedRate = is_array($payload) && isset($payload['rate']) && is_array($payload['rate']) ? $payload['rate'] : $payload;
            if ($fetchedTs > 0 && (time() - $fetchedTs) < 21600 && is_array($cachedRate) && !empty($cachedRate['eur_to_usd'])) {
                return [
                    'rate' => $cachedRate,
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => false,
                    'error' => (string)($cached['error_message'] ?? ''),
                ];
            }
        }
    } catch (Throwable) {}

    try {
        $rate = direct_fetch_ecb_usd_eur_rate($sourceUrl);
        $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key, source_url, fetched_at, status, error_message, payload_json, created_at, updated_at) VALUES (:k,:u,NOW(),'ok',NULL,:p,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url), fetched_at=VALUES(fetched_at), status='ok', error_message=NULL, payload_json=VALUES(payload_json), updated_at=NOW()");
        $stmt->execute([':k' => $cacheKey, ':u' => $sourceUrl, ':p' => json_encode(['rate' => $rate], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        return ['rate' => $rate, 'source_url' => $sourceUrl, 'fetched_at' => date('Y-m-d H:i:s'), 'is_stale' => false, 'error' => ''];
    } catch (Throwable $e) {
        if ($cached) {
            try {
                $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error', error_message=:err, updated_at=NOW() WHERE cache_key=:k");
                $stmt->execute([':err' => mb_substr($e->getMessage(), 0, 500), ':k' => $cacheKey]);
            } catch (Throwable) {}
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            $cachedRate = is_array($payload) && isset($payload['rate']) && is_array($payload['rate']) ? $payload['rate'] : $payload;
            if (is_array($cachedRate) && !empty($cachedRate['eur_to_usd'])) {
                return [
                    'rate' => $cachedRate,
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => true,
                    'error' => $e->getMessage(),
                ];
            }
        }
        return ['rate' => [], 'source_url' => $sourceUrl, 'fetched_at' => '', 'is_stale' => true, 'error' => $e->getMessage()];
    }
}

function direct_render_dashboard_usd_eur_strip(array $rateData, bool $canRefresh = false): void
{
    $rate = is_array($rateData['rate'] ?? null) ? $rateData['rate'] : [];
    $sourceUrl = (string)($rateData['source_url'] ?? 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml');
    $fetchedAt = trim((string)($rateData['fetched_at'] ?? ''));
    $error = trim((string)($rateData['error'] ?? ''));
    $date = trim((string)($rate['date'] ?? ''));
    $eurToUsd = $rate['eur_to_usd'] ?? null;
    $usdToEur = $rate['usd_to_eur'] ?? null;
    $dateLabel = $date !== '' ? date('d.m.Y', strtotime($date) ?: time()) : '—';
    $fetchedLabel = $fetchedAt !== '' ? date('d.m.Y H:i', strtotime($fetchedAt) ?: time()) . ' Uhr' : '—';
    $meta = [];
    $meta[] = 'Quelle: Europäische Zentralbank (EZB)';
    $meta[] = 'Info vom: ' . $dateLabel;
    $meta[] = 'Zuletzt eingelesen: ' . $fetchedLabel;
    $meta[] = !empty($rateData['is_stale']) ? 'Fallback/Cache' : 'tagesaktuell gecacht';
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom w-dashboard-fx-strip" id="dollarkurs-eur">';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:14px">';
    echo '<div><div class="w-kpi-label">Dollarkurs</div><h2 class="uk-margin-remove">EUR / USD</h2><div class="w-small w-muted"><strong>Quelle:</strong> Europäische Zentralbank (EZB) · <strong>Info vom:</strong> ' . e($dateLabel) . '</div></div>';
    echo '<div class="uk-flex uk-flex-middle uk-flex-wrap" style="gap:10px">';
    echo '<div class="w-soft uk-padding-small"><div class="w-small w-muted">1 EUR</div><div class="w-kpi-value">' . e(direct_format_exchange_rate($eurToUsd, 4)) . ' USD</div></div>';
    echo '<div class="w-soft uk-padding-small"><div class="w-small w-muted">1 USD</div><div class="w-kpi-value">' . e(direct_format_exchange_rate($usdToEur, 4)) . ' EUR</div></div>';
    echo '<div class="w-actions">';
    if ($canRefresh) { echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/?fx_refresh=1#dollarkurs-eur"><span uk-icon="refresh"></span> Aktualisieren</a>'; }
    echo '<a class="uk-button uk-button-default uk-button-small" href="' . e($sourceUrl) . '" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>';
    echo '</div></div></div>';
    echo '<div class="w-small w-muted uk-margin-small-top"><strong>Nachweis:</strong> ' . e(implode(' · ', $meta)) . '</div>';
    if ($error !== '') { echo '<div class="uk-alert-warning uk-margin-small-top uk-margin-remove-bottom" uk-alert><strong>Hinweis:</strong> ' . e($error) . ($rate ? '<br>Es wird der zuletzt gespeicherte Kurs angezeigt.' : '') . '</div>'; }
    if (!$rate) { echo '<div class="w-empty uk-margin-small-top">Noch kein Dollarkurs geladen. Die Karte bleibt sichtbar; beim nächsten Aufruf oder über Aktualisieren wird erneut eingelesen.</div>'; }
    echo '</div>';
}

function direct_render_dashboard_fuel_price_table(array $fuelData, bool $canRefresh = false): void
{
    $rows = is_array($fuelData['rows'] ?? null) ? $fuelData['rows'] : [];
    $sourceUrl = (string)($fuelData['source_url'] ?? 'https://www.bmwet.gv.at/Themen/Energie/kosten.html');
    $fetchedAt = trim((string)($fuelData['fetched_at'] ?? ''));
    $isStale = !empty($fuelData['is_stale']);
    $error = trim((string)($fuelData['error'] ?? ''));
    echo '<div class="uk-margin-large-top" id="treibstoffpreise">';
    echo '<div class="w-section-head"><div><h2 class="uk-margin-remove">Treibstoffpreise aktuell</h2><div class="w-muted">BMWET-Daten · letzte 5 Wochen auf dem Dashboard</div></div><div class="w-actions">';
    if ($canRefresh) { echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/?fuel_refresh=1#treibstoffpreise"><span uk-icon="refresh"></span> Aktualisieren</a>'; }
    echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/tools/fuel-table"><span uk-icon="table"></span> Alle Treibstoffpreise</a>';
    echo '<a class="uk-button uk-button-default uk-button-small" href="' . e($sourceUrl) . '" target="_blank" rel="noopener"><span uk-icon="link"></span> Quelle</a>';
    echo '</div></div><div class="uk-card uk-card-default w-card w-table-card">';
    if ($error !== '') { echo '<div class="uk-alert-warning uk-margin-remove-bottom" uk-alert><strong>Hinweis:</strong> ' . e($error) . ($rows ? '<br>Es werden die zuletzt gespeicherten Werte angezeigt.' : '') . '</div>'; }
    if (!$rows) { echo '<div class="w-empty">Noch keine Treibstoffpreise im Cache vorhanden. Beim nächsten Dashboard-Aufruf wird erneut eingelesen.</div></div></div>'; return; }
    $meta = [];
    if ($fetchedAt !== '') { $meta[] = 'Zuletzt eingelesen: ' . date('d.m.Y H:i', strtotime($fetchedAt) ?: time()) . ' Uhr'; }
    $meta[] = $isStale ? 'Cache älter als 1 Stunde / Fallback' : 'Cache aktuell';
    echo '<div class="uk-card-header"><div class="w-small w-muted">' . e(implode(' · ', $meta)) . '</div></div>';
    echo '<div class="w-table-wrap"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Stichtag</th><th class="uk-text-right">Diesel</th><th class="uk-text-right">Eurosuper 95</th><th class="uk-text-right">Super Plus</th><th class="uk-text-right">Heizöl Extraleicht<br><span class="w-small w-muted">ab 2.000 Liter</span></th><th class="uk-text-right">Heizöl Extraleicht<br><span class="w-small w-muted">Tankstelle</span></th></tr></thead><tbody>';
    $count = 0;
    foreach ($rows as $row) {
        if ($count++ >= 5) { break; }
        echo '<tr><td><strong>' . e((string)($row['date'] ?? '')) . '</strong></td><td class="uk-text-right">' . e(direct_format_fuel_price($row['diesel'] ?? 0)) . '</td><td class="uk-text-right">' . e(direct_format_fuel_price($row['eurosuper'] ?? 0)) . '</td><td class="uk-text-right">' . e(direct_format_fuel_price($row['super_plus'] ?? 0)) . '</td><td class="uk-text-right">' . e(direct_format_fuel_price($row['heating_oil_2000'] ?? 0)) . '</td><td class="uk-text-right">' . e(direct_format_fuel_price($row['heating_oil_station'] ?? 0)) . '</td></tr>';
    }
    echo '</tbody></table></div><div class="uk-card-footer w-small w-muted">Quelle: Bundesministerium für Wirtschaft, Energie und Tourismus · Werte werden serverseitig gecacht und frühestens nach 60 Minuten erneut eingelesen.</div></div></div>';
}


Auth::requireLogin();

try {
    $user = direct_current_user();
    if (!$user) {
        $_SESSION = [];
        direct_redirect('/admin/login/');
    }

    $pdo = Database::pdo();
    $userId = (int)$user['id'];
    $isSuperAdmin = direct_current_user_is_superadmin($pdo, $user);
    $dataDashboard = $isSuperAdmin
        ? SuperadminDataDashboard::snapshot($pdo, isset($_GET['data_refresh']))
        : null;
    $fuelPriceData = direct_dashboard_fuel_prices($pdo, isset($_GET['fuel_refresh']) && $isSuperAdmin);
    $usdEurRateData = direct_dashboard_usd_eur_rate($pdo, isset($_GET['fx_refresh']) && $isSuperAdmin);

    $tableExists = static function (string $table) use ($pdo): bool {
        try { $stmt = $pdo->query('SHOW TABLES LIKE ' . $pdo->quote($table)); return $stmt && (bool)$stmt->fetchColumn(); } catch (Throwable) { return false; }
    };
    $hasColumn = static function (string $table, string $column) use ($pdo): bool {
        try { $stmt = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`','``',$table) . '` LIKE ' . $pdo->quote($column)); return $stmt && (bool)$stmt->fetchColumn(); } catch (Throwable) { return false; }
    };
    $offerStatusLabel = static function (string $status): string {
        $labels = [
            'draft'=>'Entwurf','calculation'=>'Kalkulation','review'=>'Prüfung','approval_pending'=>'Warte auf Freigabe','sent'=>'Gesendet','accepted'=>'Angenommen',
            'rejected'=>'Abgelehnt','expired'=>'Abgelaufen','cancelled'=>'Storniert','archived'=>'Archiviert'
        ];
        $class = match($status) {
            'accepted' => 'w-badge-active',
            'sent','approval_pending','review','calculation' => 'w-badge-locked',
            'rejected','expired','cancelled','archived' => 'w-badge-disabled',
            default => 'w-badge-inactive',
        };
        return '<span class="uk-label ' . $class . '">' . e($labels[$status] ?? $status) . '</span>';
    };

    $stats = ['my_offers'=>0,'my_customers'=>0,'open_offers'=>0,'sent_offers'=>0,'accepted_offers'=>0];
    $myOffers = [];
    $myCustomers = [];
    $statusCounts = [];
    $offersReady = $tableExists('offers') && $tableExists('customers');

    if ($offersReady) {
        $offerScope = direct_dashboard_offer_scope($pdo, $user, $tableExists, $hasColumn, 'o');
        $offerUserWhere = $offerScope['where'];
        $myOfferFilter = '(' . implode(' OR ', $offerUserWhere) . ')';
        $params = $offerScope['params'];

        foreach ([
            'my_offers' => ['SELECT COUNT(*) FROM offers o WHERE ' . $myOfferFilter, []],
            'open_offers' => ['SELECT COUNT(*) FROM offers o WHERE ' . $myOfferFilter . " AND o.status IN ('draft','calculation','review','approval_pending')", []],
            'sent_offers' => ['SELECT COUNT(*) FROM offers o WHERE ' . $myOfferFilter . " AND o.status = 'sent'", []],
            'accepted_offers' => ['SELECT COUNT(*) FROM offers o WHERE ' . $myOfferFilter . " AND o.status = 'accepted'", []],
        ] as $key => [$sql]) {
            try { $stmt = $pdo->prepare($sql); $stmt->execute($params); $stats[$key] = (int)$stmt->fetchColumn(); } catch (Throwable) {}
        }
        try { $stmt = $pdo->prepare('SELECT o.status, COUNT(*) AS cnt FROM offers o WHERE ' . $myOfferFilter . ' GROUP BY o.status ORDER BY cnt DESC'); $stmt->execute($params); foreach ($stmt->fetchAll() as $row) { $statusCounts[(string)$row['status']] = (int)$row['cnt']; } } catch (Throwable) {}
        try { $stmt = $pdo->prepare('SELECT o.*, c.name AS customer_name, c.main_customer_number, c.city AS customer_city FROM offers o JOIN customers c ON c.id=o.customer_id WHERE ' . $myOfferFilter . ' ORDER BY COALESCE(o.updated_at, o.created_at) DESC LIMIT 10'); $stmt->execute($params); $myOffers = $stmt->fetchAll(); } catch (Throwable) {}

        $customerWhere = [];
        if (($offerScope['mode'] ?? '') !== 'contact') {
            if ($hasColumn('customers', 'responsible_user_id')) { $customerWhere[] = 'c.responsible_user_id = :dash_uid'; }
            if ($hasColumn('customers', 'created_by')) { $customerWhere[] = 'c.created_by = :dash_uid'; }
        }
        $customerWhere[] = 'EXISTS (SELECT 1 FROM offers o2 WHERE o2.customer_id = c.id AND ' . str_replace('o.', 'o2.', $myOfferFilter) . ')';
        $myCustomerFilter = '(' . implode(' OR ', $customerWhere) . ')';
        try { $stmt = $pdo->prepare('SELECT COUNT(DISTINCT c.id) FROM customers c WHERE ' . $myCustomerFilter); $stmt->execute($params); $stats['my_customers'] = (int)$stmt->fetchColumn(); } catch (Throwable) {}
        try { $stmt = $pdo->prepare('SELECT c.id, c.name, c.main_customer_number, c.city, c.email, c.phone, c.status, COUNT(DISTINCT o.id) AS offer_count, MAX(o.updated_at) AS last_offer_at FROM customers c LEFT JOIN offers o ON o.customer_id=c.id WHERE ' . $myCustomerFilter . ' GROUP BY c.id ORDER BY COALESCE(MAX(o.updated_at), c.updated_at, c.created_at) DESC LIMIT 10'); $stmt->execute($params); $myCustomers = $stmt->fetchAll(); } catch (Throwable) {}
    }

    $dashboardUserName = trim((string)($user['name'] ?? $user['username'] ?? ''));
    $dashboardTitle = 'Dashboard' . ($dashboardUserName !== '' ? ' ' . $dashboardUserName : '');
    direct_admin_html_start($dashboardTitle);
    direct_admin_nav($user);
    echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom">';
    echo '<section class="w-page-hero">';
    echo '<div class="w-page-kicker">Persönlicher Arbeitsbereich</div>';
    echo '<h1 class="w-page-title">' . e($dashboardTitle) . '</h1>';
    $scopeLabel = isset($offerScope) ? (string)($offerScope['label'] ?? 'Benutzerbezug') : 'Benutzerbezug';
    echo '<p class="w-page-subtitle">Eigene Angebote, zugehörige Kunden und nächste Arbeitsschritte für ' . e((string)($user['name'] ?? $user['username'] ?? 'den aktuellen Benutzer')) . '. Gefiltert nach Funktion: ' . e($scopeLabel) . '.</p>';
    echo '</section>';
    echo '<!-- WENZEL_BUILD:v1236_dashboard_fx_bottom_source_date -->';
    direct_dashboard_greeting_render($pdo, $user);
    if (isset($offerScope) && ($offerScope['mode'] ?? '') !== 'contact') { echo '<div class="uk-alert-warning" uk-alert><strong>Dashboard-Fallback:</strong> Kein aktiver Ansprechpartner mit Funktion verknüpft. Angezeigt werden Angebote nach Benutzerbezug: erstellt oder zuletzt bearbeitet.</div>'; }

    if (!$offersReady) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Angebotsmodul noch nicht vollständig aktiv.</strong><br>Die Tabellen <code>offers</code> und <code>customers</code> werden benötigt.</div>';
    }

    echo '<div class="uk-grid-small uk-child-width-1-5@l uk-child-width-1-2@s" uk-grid>';
    foreach ([
        ['Meine<br>Angebote',$stats['my_offers'],'/admin/offers/?scope=mine','file-text','Nach meiner Ansprechpartner-Funktion gefilterte Angebote'],
        ['Offene<br>Angebote',$stats['open_offers'],'/admin/offers/?status=draft','clock','Entwurf, Kalkulation oder Prüfung'],
        ['Gesendete<br>Angebote',$stats['sent_offers'],'/admin/offers/?status=sent','mail','Aktuell versendete Angebote'],
        ['Angenommene<br>Angebote',$stats['accepted_offers'],'/admin/offers/?status=accepted','check','Erfolgreich angenommene Angebote'],
        ['Meine<br>Kunden',$stats['my_customers'],'/admin/customers/','users','Kunden mit Angeboten aus meinem Funktionsbereich'],
    ] as $kpi) {
        echo '<div><a class="uk-card uk-card-default uk-card-body uk-display-block w-card w-kpi" style="text-decoration:none" href="' . e($kpi[2]) . '"><div class="uk-flex uk-flex-between uk-flex-middle"><div><div class="w-kpi-label">' . $kpi[0] . '</div><div class="w-kpi-value">' . (int)$kpi[1] . '</div></div><span uk-icon="icon:' . e($kpi[3]) . '; ratio:1.35" class="w-muted"></span></div><div class="w-small w-muted uk-margin-small-top">' . e($kpi[4]) . '</div></a></div>';
    }
    echo '</div>';
    direct_dashboard_european_holidays_render($pdo);

    if ($isSuperAdmin && is_array($dataDashboard)) {
        SuperadminDataDashboard::render($dataDashboard, '/admin/?data_refresh=1#datendashboard');
    }

    echo '<div class="uk-grid-large uk-child-width-1-2@l uk-margin-large-top w-dashboard-lists" uk-grid>';
    echo '<div><div class="w-section-head"><div><h2 class="uk-margin-remove">Meine letzten Angebote</h2><div class="w-muted">Nach letzter Änderung sortiert · Funktionsfilter</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/?scope=mine">Meine Angebote</a></div><div class="uk-card uk-card-default w-card w-dashboard-list-card">';
    if ($myOffers) {
        echo '<div class="w-dashboard-list">';
        foreach ($myOffers as $o) {
            echo '<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong>' . e($o['offer_number']) . '</strong><div class="w-small w-muted">' . e($o['title'] ?: ($o['project_name'] ?? '')) . '</div><div class="w-small w-muted">' . e($o['customer_name']) . ' · ' . e($o['main_customer_number'] ?: ($o['customer_city'] ?? '')) . '</div></div><div class="w-dashboard-list-status">' . $offerStatusLabel((string)$o['status']) . '</div><div class="w-dashboard-list-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/show/?id=' . (int)$o['id'] . '">Details</a><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/edit/?id=' . (int)$o['id'] . '"><span uk-icon="pencil"></span></a></div></div>';
        }
        echo '</div>';
    } else { echo '<div class="w-empty">Noch keine eigenen Angebote gefunden.</div>'; }
    echo '</div></div>';

    echo '<div><div class="w-section-head"><div><h2 class="uk-margin-remove">Meine Kunden</h2><div class="w-muted">Verantwortung, Anlage oder Angebotsbezug</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/customers/">Alle Kunden</a></div><div class="uk-card uk-card-default w-card w-dashboard-list-card">';
    if ($myCustomers) {
        echo '<div class="w-dashboard-list">';
        foreach ($myCustomers as $c) {
            $contact = trim((string)($c['email'] ?? '')) !== '' ? (string)$c['email'] : (trim((string)($c['phone'] ?? '')) !== '' ? (string)$c['phone'] : '—');
            echo '<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong>' . e($c['name']) . '</strong><div class="w-small w-muted">' . e(($c['main_customer_number'] ?? '') . (($c['city'] ?? '') !== '' ? ' · '.$c['city'] : '')) . '</div><div class="w-small w-muted">' . e($contact) . '</div></div><div class="w-dashboard-list-status"><span class="uk-label w-badge-inactive">' . (int)($c['offer_count'] ?? 0) . ' Angebote</span></div><div class="w-dashboard-list-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/customers/show/?id=' . (int)$c['id'] . '">Details</a><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/create/?customer_id=' . (int)$c['id'] . '"><span uk-icon="plus"></span> Angebot</a></div></div>';
        }
        echo '</div>';
    } else { echo '<div class="w-empty">Noch keine eigenen Kunden gefunden.</div>'; }
    echo '</div></div></div>';

    echo '<div class="uk-grid-small uk-child-width-1-2@m uk-child-width-1-4@xl uk-margin-large-top" uk-grid>';
    foreach ([['Neues Angebot','Direkt ein neues Angebot für einen Kunden anlegen.','/admin/offers/create/','plus-circle'],['Kundenverwaltung','Kunden suchen, Ansprechpartner prüfen oder neuen Kunden anlegen.','/admin/customers/','database'],['Bausteine laden','Standardisierte Text- und Kalkulationsbausteine verwalten.','/admin/offers/blocks/','list'],['Anfrageformular','Öffentliches Transportanfrage-Formular öffnen und Link prüfen.','/anfrage','file-edit']] as $card) {
        echo '<div><a class="uk-card uk-card-default uk-card-body uk-display-block w-card w-dashboard-card" href="' . e($card[2]) . '"><div class="uk-flex uk-flex-middle uk-margin-small-bottom"><span uk-icon="icon:' . e($card[3]) . '; ratio:1.2" class="uk-margin-small-right"></span><h3 class="uk-margin-remove">' . e($card[0]) . '</h3></div><p class="w-muted">' . e($card[1]) . '</p><span class="uk-button uk-button-text">Öffnen</span></a></div>';
    }
    echo '</div>';
    direct_render_dashboard_fuel_price_table($fuelPriceData ?? ['rows'=>[]], $isSuperAdmin);
    echo '<div class="uk-margin-large-top">';
    direct_render_dashboard_usd_eur_strip($usdEurRateData ?? ['rate'=>[]], $isSuperAdmin);
    echo '</div>';
    echo '<div class="uk-margin-large-top w-footer-note">Direkte Admin-Dashboard-Route aktiv</div>';
    echo '</main>';
    direct_admin_html_end();
} catch (Throwable $e) {
    error_log('Direct admin dashboard failed: ' . $e->getMessage());
    http_response_code(500);
    direct_admin_html_start('Dashboard Fehler');
    echo '<main class="uk-container uk-margin-large-top"><div class="uk-alert-danger" uk-alert><h3>Fehler nach dem Login</h3><p>Das Dashboard konnte nicht geladen werden.</p></div>';
    echo '<p><a class="uk-button uk-button-default" href="/admin/logout/">Logout</a></p></main>';
    direct_admin_html_end();
}
