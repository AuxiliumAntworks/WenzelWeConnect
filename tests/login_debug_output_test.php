<?php

declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/admin/login/password/index.php');
if ($source === false) {
    fwrite(STDERR, "password login source could not be read\n");
    exit(1);
}

foreach (['$debugMessage', 'class="w-debug"'] as $forbidden) {
    if (str_contains($source, $forbidden)) {
        fwrite(STDERR, "unauthenticated debug output remains: {$forbidden}\n");
        exit(1);
    }
}

foreach ([
    "error_log(sprintf(",
    '$e->getMessage()',
    '$e->getFile()',
    '$e->getLine()',
    "\$error = 'Technischer Fehler im Login.';",
] as $required) {
    if (!str_contains($source, $required)) {
        fwrite(STDERR, "required safe login error handling is missing: {$required}\n");
        exit(1);
    }
}

$genericErrorPosition = strpos($source, "\$error = 'Technischer Fehler im Login.';");
$htmlStartPosition = strpos($source, "direct_admin_html_start('Admin Login');");
if ($genericErrorPosition === false || $htmlStartPosition === false || $genericErrorPosition > $htmlStartPosition) {
    fwrite(STDERR, "generic error must be prepared before the response is rendered\n");
    exit(1);
}

fwrite(STDOUT, "login debug output test passed\n");
