<?php
declare(strict_types=1);

// Rejected template saves stay on the form (HTTP 422) with input kept and the field marked.
// Isolated synthetic MariaDB only: tools/local-test MariaDB runtime "-servicegroups" must run.
function tfAssert(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }

$root = dirname(__DIR__);
$uid = posix_geteuid();
$runtime = '/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
tfAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid
    && trim((string)@file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Isolierte Datenbank erforderlich.');

passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/tests/offer_service_groups_mariadb_test.php').' --ui > /dev/null', $setupCode);
tfAssert($setupCode === 0, 'Synthetische Vorlagendatenbank konnte nicht vorbereitet werden.');
$db = trim((string)file_get_contents($runtime.'/ui-database'));
tfAssert((bool)preg_match('/^weconnect_servicegroups_[a-f0-9]+$/D', $db), 'Keine Testdatenbank.');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4', posix_getpwuid($uid)['name'], '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
tfAssert((int)$pdo->query('SELECT @@skip_networking')->fetchColumn() === 1, 'Keine Socket-Testinstanz.');

$port = random_int(20000, 40000);
$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $root.'/public', $root.'/tests/support/offer_service_groups_router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
$base = 'http://127.0.0.1:'.$port;
$cookie = tempnam(sys_get_temp_dir(), 'tf');
$request = static function (string $method, string $path, array $post = []) use ($base, $cookie): array {
    $curl = curl_init($base.$path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $cookie, CURLOPT_COOKIEFILE => $cookie, CURLOPT_FOLLOWLOCATION => false]);
    if ($method === 'POST') { curl_setopt($curl, CURLOPT_POST, true); curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $body = (string)curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $location = (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL);
    return [$status, $body, $location];
};
$form = static function (string $html): array {
    preg_match('/name="csrf" value="([^"]+)"/', $html, $c);
    preg_match('/name="service_template_revision" value="([^"]+)"/', $html, $r);
    return ['csrf' => $c[1] ?? '', 'revision' => $r[1] ?? ''];
};
$count = static fn(): int => (int)$pdo->query('SELECT COUNT(*) FROM offer_block_template_sets')->fetchColumn();

try {
    for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) usleep(100000);
    [$status, $html] = $request('GET', '/system/settings/block-templates');
    tfAssert($status === 200, 'Vorlagenseite nicht erreichbar.');
    $tokens = $form($html);
    tfAssert(str_contains($html, 'data-template-field-error="service_groups"') && str_contains($html, 'data-template-field-error="service_groups" role="alert" hidden'), 'Fehlerplatz der Leistungsgruppen fehlt oder ist sichtbar.');
    $before = $count();
    $newTemplate = ['csrf' => $tokens['csrf'], 'action' => 'save_template', 'id' => 0, 'service_groups_present' => 1,
        'service_template_revision' => $tokens['revision'], 'name' => 'Feldfehler <Vorlage>', 'code' => 'feldfehler_vorlage',
        'description' => 'Beschreibung bleibt', 'sort_order' => 250, 'is_active' => 1, 'block_ids' => [2, 5]];

    // 1. New template without any service group (reported production case).
    [$status, $html] = $request('POST', '/system/settings/block-templates', $newTemplate);
    tfAssert($status === 422, 'Fehlende Leistungsgruppe liefert nicht 422: '.$status);
    tfAssert(!str_contains($html, 'Datenbankfehler') && str_contains($html, '<title>Angebotsvorlagen'), 'Fehlende Leistungsgruppe führt weiter auf die Fehlerseite.');
    tfAssert(str_contains($html, 'role="alert">Die Vorlage enthält keine Leistungsgruppe.</p>') && str_contains($html, 'wc-card uk-margin-bottom is-invalid'), 'Leistungsgruppen nicht als fehlerhaft markiert.');
    tfAssert(str_contains($html, 'data-add-template-group aria-describedby="template-groups-error"'), 'Fehlermeldung nicht mit der Aktion verknüpft.');
    tfAssert(str_contains($html, 'value="Feldfehler &lt;Vorlage&gt;"') && str_contains($html, 'Beschreibung bleibt') && str_contains($html, 'name="sort_order" value="250"') && str_contains($html, 'value="feldfehler_vorlage"'), 'Eingaben gingen verloren oder sind nicht escaped.');
    tfAssert((bool)preg_match('/name="block_ids\[\]"[^>]*value="2" checked/', $html) && (bool)preg_match('/name="block_ids\[\]"[^>]*value="5" checked/', $html) && !preg_match('/name="block_ids\[\]"[^>]*value="6" checked/', $html), 'Bausteinauswahl nicht erhalten.');
    tfAssert($count() === $before, 'Abgelehnte Vorlage wurde gespeichert.');

    // 2. Group present, but a selected block is not assigned: groups, titles and order values stay.
    $partial = $newTemplate + ['service_groups' => [3 => ['kind' => 'warehouse', 'title' => 'Mein Lager']], 'service_membership' => [2 => [3]], 'service_order' => [2 => [3 => 70]]];
    $partial['block_ids'] = [2, 5];
    [$status, $html] = $request('POST', '/system/settings/block-templates', $partial);
    tfAssert($status === 422 && str_contains($html, 'Jeder ausgewählte Leistungsbaustein muss mindestens einer Vorlagengruppe zugeordnet sein.'), 'Unvollständige Zuordnung nicht am Formular gemeldet.');
    tfAssert(str_contains($html, 'name="service_groups[3][title]" value="Mein Lager"') && (bool)preg_match('/name="service_groups\[3\]\[kind\]".*?<option value="warehouse" selected>/s', $html), 'Leistungsgruppe nicht erhalten.');
    tfAssert((bool)preg_match('/name="service_membership\[2\]\[\]" value="3" checked/', $html) && str_contains($html, 'name="service_order[2][3]" value="70"'), 'Zuordnung/Reihenfolge nicht erhalten.');
    tfAssert($count() === $before, 'Unvollständige Vorlage wurde gespeichert.');

    // 3. Valid new template is saved unchanged as before.
    $valid = $partial;
    $valid['service_membership'] = [2 => [3], 5 => [3]];
    [$status, , $location] = $request('POST', '/system/settings/block-templates', $valid);
    tfAssert($status === 302 && str_contains($location, 'saved=1'), 'Gültige Vorlage wurde nicht gespeichert: '.$status);
    $saved = $pdo->query("SELECT * FROM offer_block_template_sets WHERE code='feldfehler_vorlage'")->fetch();
    tfAssert($saved && $saved['name'] === 'Feldfehler <Vorlage>' && str_contains((string)$saved['service_groups_json'], '"Mein Lager"'), 'Gespeicherte Vorlage weicht ab.');
    tfAssert($count() === $before + 1, 'Vorlagenanzahl nach Speichern falsch.');

    // 4. Duplicate active name marks the name field.
    [, $html] = $request('GET', '/system/settings/block-templates');
    $duplicate = $valid;
    $duplicate['csrf'] = $form($html)['csrf'];
    $duplicate['code'] = 'feldfehler_zwei';
    [$status, $html] = $request('POST', '/system/settings/block-templates', $duplicate);
    tfAssert($status === 422 && str_contains($html, 'aria-invalid="true" aria-describedby="template-name-error"') && str_contains($html, 'id="template-name-error" data-template-field-error="name">Eine aktive Vorlage mit diesem Namen existiert bereits.'), 'Doppelter Name nicht am Namensfeld gemeldet.');
    tfAssert($count() === $before + 1, 'Doppelte Vorlage wurde gespeichert.');

    // 5. Existing template: rejected change keeps stored data and a current revision.
    $id = (int)$saved['id'];
    [, $html] = $request('GET', '/system/settings/block-templates?edit='.$id);
    $editTokens = $form($html);
    $storedBefore = $pdo->query('SELECT * FROM offer_block_template_sets WHERE id='.$id)->fetch();
    $itemsBefore = $pdo->query('SELECT block_id,sort_order FROM offer_block_template_items WHERE template_id='.$id.' ORDER BY id')->fetchAll();
    $edit = ['csrf' => $editTokens['csrf'], 'action' => 'save_template', 'id' => $id, 'service_groups_present' => 1, 'service_template_revision' => $editTokens['revision'],
        'name' => 'Geänderter Name', 'description' => 'Neu', 'sort_order' => 5, 'is_active' => 1, 'block_ids' => [2]];
    [$status, $html] = $request('POST', '/system/settings/block-templates', $edit);
    tfAssert($status === 422 && str_contains($html, 'value="Geänderter Name"') && str_contains($html, 'name="id" value="'.$id.'"') && str_contains($html, 'value="feldfehler_vorlage" readonly'), 'Bearbeitung nicht am Formular abgelehnt.');
    tfAssert($form($html)['revision'] === $editTokens['revision'], 'Revision nach Ablehnung verändert.');
    tfAssert($pdo->query('SELECT * FROM offer_block_template_sets WHERE id='.$id)->fetch() == $storedBefore && $pdo->query('SELECT block_id,sort_order FROM offer_block_template_items WHERE template_id='.$id.' ORDER BY id')->fetchAll() == $itemsBefore, 'Abgelehnte Bearbeitung hat Daten verändert.');

    // 6. Concurrency conflicts keep the existing error page.
    $stale = $edit; $stale['service_template_revision'] = str_repeat('0', 64);
    [$status, $html] = $request('POST', '/system/settings/block-templates', $stale);
    tfAssert($status === 200 && str_contains($html, 'Vorlage konnte nicht gespeichert werden') && str_contains($html, 'Die Vorlage wurde inzwischen geändert.'), 'Revisionskonflikt verhält sich anders als bisher.');

    echo "offer_block_template_field_errors_mariadb_test: OK (fehlende Gruppe, unvollständige Zuordnung, gültiges Speichern, doppelter Name, Bearbeitung ohne Datenänderung, Revisionskonflikt)\n";
} finally {
    proc_terminate($server);
    @unlink($cookie);
    $pdo->exec('DROP DATABASE `'.$db.'`');
    @unlink($runtime.'/ui-database');
}
