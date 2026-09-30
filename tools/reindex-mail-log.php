<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');

use App\Core\Database;
use App\Services\MailLogService;

$options = getopt('', ['since-days:']);
$days = isset($options['since-days']) ? max(1, (int)$options['since-days']) : null;
$log = new MailLogService();
$pdo = Database::pdo();
$count = 0; $errors = 0;
if (is_dir($log->root())) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($log->root(), FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->isLink() || !preg_match('/^([0-9]{6}-[a-f0-9]{32})\.json$/D', $file->getFilename(), $match)) { continue; }
        if ($days !== null && $file->getMTime() < time() - $days * 86400) { continue; }
        try { MailLogService::store($pdo, $log->read($match[1])); $count++; }
        catch (Throwable) { $errors++; }
    }
}
echo "Mail-Log: $count Einträge abgeglichen, $errors Fehler.\n";
exit($errors > 0 ? 1 : 0);
