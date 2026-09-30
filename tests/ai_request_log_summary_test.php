<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\AiRequestLogService;

function checkSummary(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}
function page_start(...$args): void {}
function page_end(): void {}

$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec('CREATE TABLE ai_request_logs (id INTEGER PRIMARY KEY, created_at TEXT, user_id INTEGER, tenant_id INTEGER, operation TEXT, model TEXT, status TEXT, error_code INTEGER, duration_ms INTEGER, http_status INTEGER, input_tokens INTEGER, output_tokens INTEGER, total_tokens INTEGER)');
$pdo->exec("INSERT INTO users VALUES (1, 'Same name'), (2, 'Same name')");
$log = new AiRequestLogService(static fn(array $row)=>AiRequestLogService::store($pdo, $row));
$_SESSION = ['user_id'=>1, 'tenant_workspace'=>['actor'=>1,'tenant'=>7]];
for ($i=0; $i<55; $i++) {
    $log->run('contact_signature', 'test-model', static fn()=>true);
}
$log->run('contact_signature', 'test-model', static fn($context)=>$context->response(['usage'=>['total_tokens'=>0]]));
$_SESSION = ['user_id'=>2, 'tenant_workspace'=>['actor'=>2,'tenant'=>8]];
try {
    $log->run('offer_loading', 'test-model', static function ($context): void {
        $context->response(['usage'=>['total_tokens'=>11]]);
        throw new RuntimeException('synthetic failure');
    });
} catch (RuntimeException) {}
$log->run('openai_costs', '', static fn()=>true);
$_SESSION = [];
$log->run('dashboard_greetings', 'test-model', static fn($context)=>$context->response(['usage'=>['total_tokens'=>10]]));
$data = $log->pageData($pdo, []);
checkSummary($data['summary'] === ['user_count'=>2,'request_count'=>59,'average_tokens'=>7.0], 'Distinct IDs, system calls, costs, unknown and zero tokens');
checkSummary(count($data['rows']) === 50 && $data['hasMore'], 'Pagination fixture');
$next = $log->pageData($pdo, ['before_id'=>(string)$data['nextBeforeId']]);
checkSummary(count($next['rows']) === 9 && $next['summary'] === $data['summary'], 'Summary must ignore pagination');
$filtered = $log->pageData($pdo, ['operation'=>'offer_loading','status'=>'error','user_id'=>'2','tenant_id'=>'8']);
checkSummary($filtered['summary'] === ['user_count'=>1,'request_count'=>1,'average_tokens'=>11.0], 'All filters and failed usage');
checkSummary($log->pageData($pdo, ['user_id'=>'1'])['summary']['average_tokens'] === 0.0, 'Measured zero must remain zero');
checkSummary($log->pageData($pdo, ['status'=>'success'])['summary']['request_count'] === 58, 'Status filter');
checkSummary($log->pageData($pdo, ['tenant_id'=>'8'])['summary']['request_count'] === 2, 'Tenant filter');
checkSummary($log->pageData($pdo, ['operation'=>'openai_costs'])['summary']['average_tokens'] === null, 'Unknown tokens must remain unknown');
$empty = $log->pageData($pdo, ['user_id'=>'99']);
checkSummary($empty['summary'] === ['user_count'=>0,'request_count'=>0,'average_tokens'=>null], 'Empty selection');
$malformed = $log->pageData($pdo, ['operation'=>"' OR 1=1 --",'status'=>[],'user_id'=>[],'tenant_id'=>[]]);
checkSummary($malformed['summary'] === $data['summary'], 'Malformed filters normalized consistently');
$pdo->exec('DELETE FROM users WHERE id=2');
checkSummary($log->pageData($pdo, [])['summary'] === $data['summary'], 'Deleted user still counts historically');

$renderer = new App\Views\ViewRenderer();
$html = $renderer->render('system/ai-request-log', $empty + ['error'=>'']);
checkSummary(str_contains($html, 'Keine KI-Anfragen') && str_contains($html, '>—</dd>'), 'Empty view');
$data['summary'] = ['user_count'=>123456789, 'request_count'=>1234567890, 'average_tokens'=>2345.67];
$html = $renderer->render('system/ai-request-log', $data + ['error'=>'']);
foreach (['123.456.789','1.234.567.890','2.345,7'] as $value) {
    checkSummary(str_contains($html, '>'.$value.'</dd>'), 'German formatting: '.$value);
}
echo "AI log summary: filters, all pages, distinct/deleted users, system/cost/error calls, unknown/zero tokens and empty view passed.\n";
