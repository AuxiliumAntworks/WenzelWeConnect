<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$root = dirname(__DIR__);
require_once $root.'/app/Core/Env.php';
require_once $root.'/app/Core/CompactChangeLog.php';
require_once $root.'/app/Services/ChangeLogMaintenance.php';

use App\Core\Env;
use App\Services\ChangeLogMaintenance;

$options = ['apply'=>false, 'compact-existing'=>false, 'after-id'=>0, 'through-id'=>null, 'batches'=>10, 'batch-size'=>100];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--help') {
        echo "Preview: php tools/change-log-maintenance.php\n";
        echo "Retention: --apply [--batches=10] [--batch-size=100]\n";
        echo "Compact recent legacy records: --apply --compact-existing [--after-id=0] [--through-id=N] [--batches=10] [--batch-size=100]\n";
        echo "Repeat with the returned after_id/through_id until compact_done=true. No table rebuild is performed.\n";
        exit(0);
    }
    if (in_array($argument, ['--apply','--compact-existing'], true)) { $options[substr($argument,2)] = true; continue; }
    if (preg_match('/^--(after-id|through-id|batches|batch-size)=(\d+)$/D', $argument, $match)
        && strlen($match[2]) < 19) { $options[$match[1]] = (int)$match[2]; continue; }
    fwrite(STDERR, "Unknown or invalid option. See --help.\n"); exit(2);
}
if ($options['batch-size']<1 || $options['batch-size']>500 || $options['batches']<1 || $options['batches']>100 || ($options['through-id']!==null && $options['through-id']<$options['after-id'])) {
    fwrite(STDERR, "Invalid batch/cursor range.\n"); exit(2);
}

try {
    Env::load($root.'/.env');
    // Plain PDO: no application bootstrap, schema repair, secondary audit or mail effects.
    $pdo = new PDO('mysql:host='.Env::get('DB_HOST','localhost').';port='.Env::get('DB_PORT','3306').';dbname='.Env::get('DB_DATABASE','').';charset=utf8mb4', (string)Env::get('DB_USERNAME',''), (string)Env::get('DB_PASSWORD',''), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT=>5, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $timezone = new DateTimeZone((string)Env::get('APP_TIMEZONE','Europe/Vienna'));
    $pdo->exec('SET SESSION time_zone='.$pdo->quote((new DateTimeImmutable('now',$timezone))->format('P')));
    $pdo->exec('SET SESSION innodb_lock_wait_timeout=2');
    $pdo->exec('SET SESSION max_statement_time=5');
    // Prevent overlapping cron/one-off cleanup processes; lock released on disconnect.
    $lockName = 'wc_change_logs_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,32);
    $lock = $pdo->prepare('SELECT GET_LOCK(:name,0)'); $lock->execute([':name'=>$lockName]);
    if ((int)$lock->fetchColumn()!==1) { echo "Another change-log maintenance process is active.\n"; exit(0); }
    $service = new ChangeLogMaintenance($pdo);
    $cutoff = $service->cutoff();
    $throughId = $options['through-id'] ?? (int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM change_logs')->fetchColumn();
    $metadata = $pdo->query("SELECT TABLE_ROWS AS estimated_rows,DATA_LENGTH,INDEX_LENGTH,DATA_FREE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='change_logs'")->fetch();
    $expired = $pdo->prepare('SELECT id FROM change_logs WHERE created_at<:cutoff ORDER BY created_at,id LIMIT 1');
    $expired->execute([':cutoff'=>$cutoff]);
    $state = ['apply'=>$options['apply'], 'cutoff'=>$cutoff, 'through_id'=>$throughId, 'after_id'=>$options['after-id'], 'deleted'=>0, 'compacted'=>0, 'expired_remaining'=>(bool)$expired->fetchColumn(), 'compact_done'=>false, 'metadata'=>$metadata];
    if ($options['apply']) {
        $deadline = microtime(true)+20;
        for ($batch=0; $batch<$options['batches'] && microtime(true)<$deadline; $batch++) {
            if ($options['compact-existing']) {
                $result = $service->compactBatch($state['after_id'],$throughId,$cutoff,min(50,$options['batch-size']));
                $state['after_id']=$result['after_id']; $state['compacted']+=$result['processed']; $state['compact_done']=$result['done'];
                // Emit each committed cursor so a killed process can resume without guessing.
                echo json_encode(['checkpoint'=>$state['after_id'], 'through_id'=>$throughId]).PHP_EOL;
                if ($result['done']) { break; }
            } else {
                $deleted=$service->deleteExpiredBatch($cutoff,$options['batch-size']); $state['deleted']+=$deleted;
                if ($deleted<$options['batch-size']) { break; }
            }
            usleep(100000);
        }
        $expired->execute([':cutoff'=>$cutoff]); $state['expired_remaining']=(bool)$expired->fetchColumn();
    }
    echo json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $error) {
    // Never print database credentials or historical field contents in cron output.
    fwrite(STDERR, 'Change-log maintenance failed ('.get_class($error).', code '.$error->getCode()."). Last printed checkpoint remains valid.\n");
    exit(1);
}
