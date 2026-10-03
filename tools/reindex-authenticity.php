<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/app/bootstrap.php';
\App\Core\Env::load(dirname(__DIR__).'/.env');

use App\Core\{Database, Env};
use App\Services\{AuthenticityFileIndexer, AuthenticityRegistry, AuthenticityService, MailLogService};

$options = getopt('', ['apply','include-existing','from:','source:','after:','limit:','mail-logs','new-only','since-days:']);
$apply = isset($options['apply']);
$registry = new AuthenticityRegistry();
$service = new AuthenticityService(Database::pdo(), $registry);
$errors = 0;
try {
    if (isset($options['mail-logs'])) {
        $log = new MailLogService(); $count = 0;
        $days = isset($options['since-days']) ? filter_var($options['since-days'], FILTER_VALIDATE_INT) : null;
        if ($days !== null && ($days === false || $days < 1)) { throw new InvalidArgumentException('Ungültiges Zeitfenster.'); }
        if (is_dir($log->root())) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($log->root(), FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->isLink() || !preg_match('/^([0-9]{6}-[a-f0-9]{32})\.json$/D', $file->getFilename(), $match)) { continue; }
                if ($days !== null && $file->getMTime() < time() - $days * 86400) { continue; }
                try {
                    $row = $log->read($match[1]);
                    if (!isset($row['authenticity'])) { continue; }
                    if ($apply) { $service->publish($row); }
                    $count++;
                } catch (Throwable) { $errors++; }
            }
        }
        echo json_encode(['mode'=>$apply?'apply':'dry-run', 'mail_proofs'=>$count, 'errors'=>$errors], JSON_THROW_ON_ERROR)."\n";
    } else {
        $from = isset($options['include-existing']) ? null : (string)($options['from'] ?? Env::get('AUTHENTICITY_FILES_FROM', ''));
        if ($from === '') { throw new InvalidArgumentException('Startzeit --from="YYYY-MM-DD HH:MM:SS" oder ausdrücklich --include-existing angeben.'); }
        $sources = isset($options['source']) ? [$options['source']] : AuthenticityFileIndexer::SOURCES;
        $indexer = new AuthenticityFileIndexer(Database::pdo(), dirname(__DIR__), $service);
        foreach ($sources as $source) {
            $after = filter_var($options['after'] ?? 0, FILTER_VALIDATE_INT);
            $limit = filter_var($options['limit'] ?? 250, FILTER_VALIDATE_INT);
            if ($after === false || $limit === false) { throw new InvalidArgumentException('Ungültige Stapelgrenze.'); }
            do {
                $result = $indexer->batch($source, $after, $limit, $from, $apply, isset($options['new-only']));
                echo json_encode(['mode'=>$apply?'apply':'dry-run', 'source'=>$source] + $result, JSON_THROW_ON_ERROR)."\n";
                $errors += $result['invalid']; $after = $result['after'];
            } while ($result['more'] && !isset($options['after']));
        }
    }
} catch (Throwable $error) { fwrite(STDERR, 'Echtheitsregister: Lauf nicht abgeschlossen ('.get_class($error)."). Konfiguration, Quelle und Dateirechte prüfen.\n"); exit(1); }
exit($errors ? 1 : 0);
