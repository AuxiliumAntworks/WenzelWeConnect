<?php
declare(strict_types=1);
// Schutz vor abgeschnittenen Formularen (Nutzerauftrag 13.11.2026): Erkennung und Ablehnung vor CSRF/Routing.

$root = dirname(__DIR__);

// Fixture-Modus: wird vom eingebauten PHP-Server mit niedriger max_input_vars aufgerufen.
if (PHP_SAPI === 'cli-server') {
    $_SESSION = ['user_id' => 17, '_csrf' => 'tok'];
    require $root.'/app/Helpers/helpers.php';
    verify_csrf();
    echo 'saved:'.count($_POST, COUNT_RECURSIVE);
    exit;
}

require $root.'/app/Security/InputLimitGuard.php';
use App\Security\InputLimitGuard as G;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'OK   ' : 'FAIL ').$label."\n";
    if (!$ok) { $failures++; }
};
$stream = static function (string $body) {
    $h = fopen('php://memory', 'w+b'); fwrite($h, $body); rewind($h); return $h;
};
$url = ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8'];
$multi = ['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'multipart/form-data; boundary=x'];
$pairs = static fn(int $n): string => implode('&', array_map(static fn($i) => 'a[]='.$i, range(1, $n)));

// Einheitsfälle
$check(!G::truncated(['REQUEST_METHOD' => 'GET'], [], [], 10, null, null), 'GET wird nie geprüft');
$check(!G::truncated(['REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json'], [], [], 10, ['message' => G::STARTUP_MARKER.' 10'], null), 'JSON wird nicht geprüft');
$check(!G::truncated($url, [], [], 0, ['message' => G::STARTUP_MARKER], null), 'Grenze 0 = keine Prüfung');
$check(G::truncated($url, [], [], 10, ['message' => 'PHP Request Startup: '.G::STARTUP_MARKER.' 10.'], $stream('')), 'Startwarnung erkannt');
$check(!G::truncated($url, [], [], 10, null, $stream($pairs(10))), 'urlencoded genau an der Grenze ok');
$check(G::truncated($url, [], [], 10, null, $stream($pairs(11))), 'urlencoded über der Grenze erkannt (ohne Warnung)');
$check(!G::truncated($url, [], [], 10, null, $stream('a=1&&b=2&&&c=3&')), 'leere Abschnitte zählen nicht');
$check(G::pairCount($stream('a=1&&b=2&&&c=3&'), 100) === 3, 'Paarzählung wie PHP');
$big = str_repeat('x', 70000).'&'.$pairs(3);
$check(G::pairCount($stream($big), 100) === 4, 'Paarzählung über Blockgrenzen');
$check(G::truncated($url, ['x' => '1'], [], 10, ['message' => 'Deprecated: irgendwas'], $stream($pairs(12))), 'andere letzte Warnung verdeckt Rohzählung nicht');
$check(!G::truncated($multi, ['a' => array_fill(0, 9, '1')], [], 10, null, null), 'multipart unter der Grenze ok');
$check(G::truncated($multi, ['a' => array_fill(0, 9, '1')], ['f' => ['name' => 'x.pdf']], 10, null, null), 'multipart: Werte + Dateien erreichen Grenze');
$check(G::truncated($multi, [], [], 10, ['message' => G::STARTUP_MARKER], null), 'multipart: Startwarnung erkannt');
$check(str_contains(G::message(10000), '10.000') && str_contains(G::message(10000), 'nichts gespeichert'), 'Meldung nennt Grenze und Folge');

// Ende-zu-Ende über den eingebauten PHP-Server mit max_input_vars=20
$port = 18000 + random_int(0, 999);
$cmd = [PHP_BINARY, '-d', 'max_input_vars=20', '-d', 'display_errors=0', '-d', 'log_errors=0', '-S', '127.0.0.1:'.$port, __FILE__];
$proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pp);
$post = static function (string $body, string $type) use ($port): array {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => 'Content-Type: '.$type, 'content' => $body, 'ignore_errors' => true, 'timeout' => 5]]);
    $out = @file_get_contents('http://127.0.0.1:'.$port.'/', false, $ctx);
    $status = 0;
    foreach ($http_response_header ?? [] as $h) { if (preg_match('~^HTTP/\S+ (\d+)~', $h, $m)) { $status = (int)$m[1]; } }
    return [$status, (string)$out];
};
for ($i = 0; $i < 50; $i++) { usleep(100000); if (@fsockopen('127.0.0.1', $port)) { break; } }
[$s, $o] = $post('_csrf=tok&'.$pairs(19), 'application/x-www-form-urlencoded');
$check($s === 200 && str_starts_with($o, 'saved:'), 'HTTP: 20 Werte werden verarbeitet');
[$s, $o] = $post('_csrf=tok&'.$pairs(25), 'application/x-www-form-urlencoded');
$check($s === 413 && str_contains($o, 'nichts gespeichert') && !str_contains($o, 'saved:'), 'HTTP: abgeschnittenes Formular abgelehnt, nichts verarbeitet');
[$s, $o] = $post($pairs(25).'&_csrf=tok', 'application/x-www-form-urlencoded');
$check($s === 413 && str_contains($o, 'Felder'), 'HTTP: CSRF-Feld am Ende abgeschnitten → Größen- statt Sitzungsmeldung');
$mp = "--x\r\n".'Content-Disposition: form-data; name="_csrf"'."\r\n\r\ntok\r\n";
for ($i = 0; $i < 25; $i++) { $mp .= "--x\r\n".'Content-Disposition: form-data; name="f'.$i.'"'."\r\n\r\nv\r\n"; }
$mp .= "--x--\r\n";
[$s, $o] = $post($mp, 'multipart/form-data; boundary=x');
$check($s === 413, 'HTTP: abgeschnittenes multipart-Formular abgelehnt');
proc_terminate($proc); proc_close($proc);

// Browserprüfung über das Layout eingebunden, mit Inhaltsversion und Servergrenze
$layout = (string)file_get_contents($root.'/app/Admin/Layout.php');
$check(str_contains($layout, "staticAssetVersion('assets/admin/input-limit-guard.js'") && str_contains($layout, "data-max-input-vars=\"' . max(0, (int)ini_get('max_input_vars'))"), 'Layout lädt input-limit-guard.js versioniert mit Grenze');
$helpers = (string)file_get_contents($root.'/app/Helpers/helpers.php');
$check(strpos($helpers, 'InputLimitGuard::verifyRequest()') < strpos($helpers, 'Csrf::verifyRequest()'), 'Größenprüfung vor CSRF-Prüfung');

echo $failures === 0 ? "Alle Prüfungen bestanden.\n" : "$failures Prüfung(en) fehlgeschlagen.\n";
exit($failures === 0 ? 0 : 1);
