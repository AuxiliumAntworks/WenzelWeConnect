<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur fuer die CLI gedacht.\n");
}

$root = dirname(__DIR__);
$file = $root.'/public/index.php';
$source = file_get_contents($file);
if (!is_string($source)) {
    fwrite(STDERR, "public/index.php konnte nicht gelesen werden.\n");
    exit(1);
}

// Bewusste Login-only-Ausnahmen. Jede Ausnahme braucht eine konkrete fachliche
// Begründung; neue Einträge werden im Security-Review einzeln geprüft.
$loginOnlyExceptions = [
    '/admin/improvement-suggestions/create' => 'Jeder eingeloggte Benutzer darf eigenes Feedback einreichen; Datensatz wird dem aktuellen Benutzer zugeordnet.',
    '/admin/system/impersonate/stop' => 'Notausstieg aus einer laufenden Impersonation muss für das übernommene Konto erreichbar bleiben.',
    '/admin/leads/microsoft/connect' => 'Benutzer verbindet ausschließlich sein eigenes Microsoft-Konto; OAuth-State bindet den Callback an die Session.',
    '/admin/leads/microsoft/callback' => 'Sessiongebundener OAuth-Callback für das eigene Microsoft-Konto.',
    '/admin/leads/microsoft/disconnect' => 'Benutzer trennt ausschließlich seine eigene Microsoft-Verbindung.',
    '/admin/settings/shippingnet-company-import' => 'Route ist dauerhaft deaktiviert und antwortet vor dem Legacy-Code mit HTTP 404.',
    '/admin/tools/european-holidays' => 'Reine Leseliste allgemeiner Feiertage für alle eingeloggten Benutzer.',
    '/admin/profile/microsoft-photo' => 'Liefert nur das Profilbild der eigenen, benutzergebundenen Microsoft-Verbindung.',
    '/admin/profile' => 'Persönliche Profilseite; alle Schreib- und Lesezugriffe sind an current_user_id() gebunden.',
];

$blockAt = static function (string $code, int $openBrace): string {
    $depth = 0;
    $length = strlen($code);
    $quote = null;
    $lineComment = false;
    $blockComment = false;
    for ($i = $openBrace; $i < $length; $i++) {
        $char = $code[$i];
        $next = $i + 1 < $length ? $code[$i + 1] : '';
        if ($lineComment) {
            if ($char === "\n") { $lineComment = false; }
            continue;
        }
        if ($blockComment) {
            if ($char === '*' && $next === '/') { $blockComment = false; $i++; }
            continue;
        }
        if ($quote !== null) {
            if ($char === '\\') { $i++; continue; }
            if ($char === $quote) { $quote = null; }
            continue;
        }
        if ($char === '/' && $next === '/') { $lineComment = true; $i++; continue; }
        if ($char === '/' && $next === '*') { $blockComment = true; $i++; continue; }
        if ($char === "'" || $char === '"') { $quote = $char; continue; }
        if ($char === '{') { $depth++; continue; }
        if ($char === '}') {
            $depth--;
            if ($depth === 0) { return substr($code, $openBrace, $i - $openBrace + 1); }
        }
    }
    return '';
};

$errors = [];
$checked = 0;
$pattern = '/if\s*\(\s*\$path\s*===\s*([\'\"])(\/admin\/[^\'\"]+)\1\s*\)\s*\{/';
if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE)) {
    foreach ($matches[2] as $index => [$path, $pathOffset]) {
        $matchOffset = $matches[0][$index][1];
        $openBrace = strpos($source, '{', $matchOffset);
        if ($openBrace === false) { continue; }
        $block = $blockAt($source, $openBrace);
        if ($block === '') {
            $errors[] = $path.': Route-Block konnte nicht geparst werden.';
            continue;
        }
        if (!str_contains($block, 'require_login();')) { continue; }
        $checked++;
        $hasPermission = str_contains($block, 'Auth::requirePermission(');
        $hasRoleGuard = str_contains($block, 'current_user_is_superadmin()')
            || str_contains($block, 'current_user_is_sysadmin()');
        if ($hasPermission || $hasRoleGuard) { continue; }
        $reason = trim((string)($loginOnlyExceptions[$path] ?? ''));
        if ($reason === '') {
            $line = substr_count(substr($source, 0, $pathOffset), "\n") + 1;
            $errors[] = $path.' (Zeile '.$line.'): Login-Guard ohne Permission oder dokumentierte Ausnahme.';
        }
    }
}

if (str_contains($source, 'require_admin(')) {
    $errors[] = 'Veralteter Funktionsname require_admin() ist noch vorhanden.';
}
foreach ($loginOnlyExceptions as $path => $reason) {
    if (trim((string)$reason) === '') { $errors[] = $path.': Ausnahme ohne Begründung.'; }
    if (!preg_match('/\$path\s*===\s*([\'\"])'.preg_quote($path, '/').'\1/', $source)) {
        $errors[] = $path.': Veraltete Ausnahme ohne Route.';
    }
}

if ($errors) {
    fwrite(STDERR, "Legacy-Permission-Lint fehlgeschlagen:\n- ".implode("\n- ", $errors)."\n");
    exit(1);
}

fwrite(STDOUT, 'Legacy-Permission-Lint erfolgreich: '.$checked." Login-Routen geprüft, ".count($loginOnlyExceptions)." bewusste Ausnahme(n).\n");
