<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\AiRequestLogService as Log;
function aiDbCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$uid = posix_geteuid(); $runtime = '/private/tmp/weconnect-mariadb-'.$uid;
aiDbCheck(!is_link($runtime) && is_dir($runtime) && fileowner($runtime) === $uid, 'Local runtime ownership');
aiDbCheck(trim(file_get_contents($runtime.'/instance-marker')) === 'weconnect-local-synthetic-only-v1', 'Synthetic instance marker');
$pdo = new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server = $pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
aiDbCheck(realpath($server['datadir']) === realpath($runtime.'/data') && (int)$server['socket_only'] === 1 && $server['events'] === 'OFF', 'Wrong database instance');
$database = 'weconnect_ai_log_test_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO users VALUES(42,'<script>fixture</script>')");
    $migration = file_get_contents(__DIR__.'/../_database/migrations/357_ai_request_logs.sql');
    foreach ([1,2] as $_) { foreach (App\Database\MigrationRunner::splitStatements($migration) as $sql) { $pdo->exec($sql); } }
    $logger = new Log(static fn(array $row)=>Log::store($pdo, $row));
    $_SESSION = ['user_id'=>42,'tenant_workspace'=>['actor'=>42,'tenant'=>7]];
    for ($i=0; $i<55; $i++) { $logger->run('contact_signature','test-model',static fn()=>true); }
    $_SESSION = ['user_id'=>43,'tenant_workspace'=>['actor'=>43,'tenant'=>8]];
    $logger->run('offer_loading','test-model',static fn()=>true);
    try { $logger->run('openai_costs','',static function () { throw new RuntimeException('secret',429); }); } catch (RuntimeException) {}
    $data = $logger->pageData($pdo, []);
    aiDbCheck(count($data['rows']) === 50 && $data['hasMore'] && $data['nextBeforeId'] === 8, 'First page');
    aiDbCheck($data['summary'] === ['user_count'=>2,'request_count'=>57,'average_tokens'=>null], 'MariaDB summary');
    $second = $logger->pageData($pdo, ['before_id'=>(string)$data['nextBeforeId']]);
    aiDbCheck(count($second['rows']) === 7 && !$second['hasMore'], 'Second page');
    aiDbCheck($second['summary'] === $data['summary'], 'Summary must span all pages');
    aiDbCheck(count(array_unique(array_column([...$data['rows'],...$second['rows']], 'id'))) === 57, 'Pagination overlap');
    $filtered = $logger->pageData($pdo, ['operation'=>'contact_signature', 'status'=>'success','user_id'=>'42','tenant_id'=>'7']);
    aiDbCheck(count($filtered['rows']) === 50 && $filtered['hasMore'] && $filtered['rows'][0]['user_name'] === '<script>fixture</script>', 'Combined filters');
    aiDbCheck($filtered['summary']['user_count'] === 1 && $filtered['summary']['request_count'] === 55, 'Filtered summary');
    aiDbCheck(count($logger->pageData($pdo, ['status'=>'error'])['rows']) === 1, 'Error filter');
    aiDbCheck(!$logger->pageData($pdo, ['tenant_id'=>'8','user_id'=>'42'])['rows'], 'Tenant/user filters crossed');
    aiDbCheck(count($logger->pageData($pdo, ['operation'=>"' OR 1=1 --", 'status'=>[], 'before_id'=>[], 'user_id'=>[]])['rows']) === 50, 'Malformed filters');
    function page_start(...$args): void {}
    function page_end(): void {}
    $html = (new App\Views\ViewRenderer())->render('system/ai-request-log',$filtered+['error'=>'']);
    aiDbCheck(!str_contains($html,'<script>fixture</script>') && str_contains($html,'&lt;script&gt;fixture&lt;/script&gt;'), 'Unescaped log metadata');
    aiDbCheck(str_contains($html,'before_id=') && str_contains($html,'tenant_id=7'), 'Pagination lost filters');
    $pdo->exec('UPDATE ai_request_logs SET total_tokens=CASE id WHEN 1 THEN 0 WHEN 2 THEN 11 END WHERE id IN (1,2)');
    aiDbCheck($logger->pageData($pdo, [])['summary']['average_tokens'] === 5.5, 'MariaDB average must include zero and exclude unknown usage');
    $pdo->exec('DELETE FROM users WHERE id=42');
    aiDbCheck(count($logger->pageData($pdo,['user_id'=>'42'])['rows']) === 50, 'Deleted user removed historical records');
    // The production default logger uses AuditedPDO without duplicating entries into change_logs.
    $audited = new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $databaseProperty = new ReflectionProperty(App\Core\Database::class,'pdo');
    $databaseProperty->setValue(null,$audited);
    (new Log())->run('contact_signature','test-model',static fn()=>true);
    aiDbCheck((int)$pdo->query('SELECT COUNT(*) FROM ai_request_logs')->fetchColumn() === 58 && $audited->auditEnabled(), 'Default persistence/audit restoration');
    $fallbackDirectory = sys_get_temp_dir().'/ai-log-transaction-'.bin2hex(random_bytes(6));
    $audited->beginTransaction();
    (new Log(fallbackDirectory:$fallbackDirectory))->run('offer_loading','test-model',static fn()=>true);
    $audited->rollBack();
    aiDbCheck(count(glob($fallbackDirectory.'/*.jsonl')) === 1 && (int)$pdo->query('SELECT COUNT(*) FROM ai_request_logs')->fetchColumn() === 58, 'Transaction fallback lost log');
    foreach (glob($fallbackDirectory.'/*') as $file) unlink($file);
    rmdir($fallbackDirectory);
    $databaseProperty->setValue(null,null);
    echo "AI log MariaDB: migration, storage, filters, pagination, escaping, deleted users and transaction fallback passed.\n";
} finally { if ($pdo->inTransaction()) $pdo->rollBack(); $pdo->exec('DROP DATABASE `'.$database.'`'); }
