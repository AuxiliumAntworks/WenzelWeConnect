<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

/**
 * Prüft neue UI-Dateien auf Abweichungen vom WeConnect Design-System.
 *
 * Verwendung:
 *   php tools/design-system-audit.php
 *   php tools/design-system-audit.php --strict path/to/file.php path/to/file.css
 *
 * Ohne Pfadangaben werden ausschließlich die zentralen Design-System-Dateien geprüft.
 * Bestehender Legacy-Code wird bewusst nicht pauschal blockiert.
 */

$root = dirname(__DIR__);
$args = array_slice($argv, 1);
$strict = false;
$paths = [];
foreach ($args as $arg) {
    if ($arg === '--strict') { $strict = true; continue; }
    $paths[] = $arg;
}

if ($paths === []) {
    $paths = [
        'public/assets/design-system/wc-design-system.css',
        'app/Admin/Ui.php',
        'public/admin/settings/design-system/index.php',
    ];
}

$violations = [];
foreach ($paths as $relative) {
    $file = str_starts_with($relative, '/') ? $relative : $root . '/' . $relative;
    if (!is_file($file)) {
        $violations[] = [$relative, 0, 'Datei nicht gefunden'];
        continue;
    }
    $content = (string)file_get_contents($file);
    $lines = preg_split('/\R/', $content) ?: [];
    $isTokenFile = str_ends_with($file, 'wc-design-system.css');
    foreach ($lines as $index => $line) {
        $number = $index + 1;
        if (preg_match('/\sstyle\s*=\s*["\']/i', $line)) {
            $violations[] = [$relative, $number, 'Inline-Style gefunden'];
        }
        if (!$isTokenFile && preg_match('/#[0-9a-fA-F]{3,8}\b/', $line)) {
            $violations[] = [$relative, $number, 'Direkte Hex-Farbe außerhalb der Token-Datei'];
        }
        if (!$isTokenFile && preg_match('/\b(?:border-radius|box-shadow|font-family)\s*:/i', $line)) {
            $violations[] = [$relative, $number, 'Direkter Designwert statt Design-Token'];
        }
    }
}

if ($violations === []) {
    fwrite(STDOUT, "Design-System-Prüfung erfolgreich.\n");
    exit(0);
}

foreach ($violations as [$file, $line, $message]) {
    fwrite(STDERR, sprintf("%s:%d %s\n", $file, $line, $message));
}

fwrite(STDERR, sprintf("%d Abweichung(en) gefunden.\n", count($violations)));
exit($strict ? 1 : 0);
