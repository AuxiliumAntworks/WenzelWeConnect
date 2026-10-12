<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Core\Audit;

$source = '/cron/monthly-vat-check?key=top-secret&limit=25&access_token=oauth-secret';
$redacted = Audit::redactUrl($source);
if (str_contains($redacted, 'top-secret') || str_contains($redacted, 'oauth-secret')) {
    fwrite(STDERR, "Sensitive URL parameters were not redacted.\n");
    exit(1);
}
if (!str_contains($redacted, 'limit=25') || substr_count($redacted, '%5BREDACTED%5D') !== 2) {
    fwrite(STDERR, "Non-sensitive URL parameters or redaction markers are incorrect.\n");
    exit(1);
}

$auditSource = file_get_contents(dirname(__DIR__).'/app/Core/Audit.php');
$controllerSource = file_get_contents(dirname(__DIR__).'/app/Http/Controller/SystemAdministrationController.php');
$viewSource = file_get_contents(dirname(__DIR__).'/app/Views/system/logging.php');
$pageSource = (is_string($controllerSource) ? $controllerSource : '').(is_string($viewSource) ? $viewSource : '');
if (!is_string($auditSource) || !str_contains($auditSource, "CompactChangeLog::write(")) {
    fwrite(STDERR, "Audit persistence must use the compact writer without URLs.\n");
    exit(1);
}
if (!is_string($pageSource) || substr_count($pageSource, '$safeAuditUrl(') < 1) {
    fwrite(STDERR, "Logging UI must redact existing stored URLs.\n");
    exit(1);
}

fwrite(STDOUT, "audit URL redaction tests passed\n");
