<?php
declare(strict_types=1);

// Local scheduler only; intentionally independent of the HTTP bootstrap and DB cron key.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');
try { $pdo=\App\Core\Database::pdo(); } catch (Throwable) { $pdo=null; }
try {
    $result=\App\Services\SystemErrorNotificationService::process($pdo);
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (Throwable $error) {
    // Do not generate another notification about a notification failure.
    fwrite(STDERR,\App\Core\ServerErrorMonitor::redact($error->getMessage()).PHP_EOL);
    exit(1);
}
