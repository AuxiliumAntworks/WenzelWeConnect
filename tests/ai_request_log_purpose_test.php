<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';

use App\Services\AiRequestLogService;
use App\Views\ViewRenderer;

function page_start(...$args): void {}
function page_end(): void {}
function checkPurpose(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

$operations = AiRequestLogService::OPERATIONS;
$rows = [];
$log = new AiRequestLogService(static function (array $row) use (&$rows): void {
    $rows[] = $row + ['id'=>count($rows) + 1, 'user_name'=>null];
});
foreach ($operations as $operation=>$label) {
    $log->run($operation, '', static function ($context) use ($operation): void {
        if ($operation !== 'openai_costs') {
            $context->response(['usage'=>['input_tokens'=>12, 'output_tokens'=>0, 'total_tokens'=>12]]);
        }
    });
}
try {
    $log->run('contact_signature', '', static function ($context): void {
        $context->response(['usage'=>['input_tokens'=>20, 'output_tokens'=>8, 'total_tokens'=>28]]);
        throw new RuntimeException('Sensitive rejected output', 502);
    });
} catch (RuntimeException) {}
$log->run('unrecognized-purpose', '', static fn()=>null);
checkPurpose(end($rows)['operation'] === 'unknown', 'Unknown operation must remain unknown');
checkPurpose($rows[count($operations)]['status'] === 'error' && $rows[count($operations)]['total_tokens'] === 28, 'Failed response usage lost');

$data = ['error'=>'', 'operations'=>$operations, 'rows'=>$rows, 'operation'=>'', 'status'=>'',
    'summary'=>['user_count'=>0, 'request_count'=>7, 'average_tokens'=>15.2],
    'userId'=>0, 'tenantId'=>0, 'hasMore'=>false, 'nextBeforeId'=>0];
$html = (new ViewRenderer())->render('system/ai-request-log', $data);
$doc = new DOMDocument();
@$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
$xpath = new DOMXPath($doc);
$tableRows = $xpath->query('//tbody/tr');
checkPurpose($tableRows->length === count($rows), 'Every request needs a row');
foreach ($rows as $index=>$row) {
    $cells = $xpath->query('./td', $tableRows->item($index));
    $purpose = AiRequestLogService::tokenPurpose($row['operation']);
    checkPurpose(str_contains($cells->item(2)->textContent, $purpose), 'Purpose missing on request '.$index);
    if (isset($operations[$row['operation']])) {
        checkPurpose($purpose !== 'Verwendungszweck nicht bekannt.', 'Known operation missing a purpose');
    }
}
checkPurpose(str_contains($tableRows->item(array_search('openai_costs', array_keys($operations), true))->textContent, 'kein Tokenverbrauch'), 'Costs need an explicit no-token explanation');
checkPurpose(str_contains($tableRows->item(0)->textContent, '12 / 0 / 12'), 'Zero output tokens must remain zero');
checkPurpose(str_contains($tableRows->item(count($rows) - 1)->textContent, '— / — / —'), 'Unknown usage must remain unknown');
checkPurpose(!str_contains($html, 'Sensitive rejected output'), 'Rejected content leaked');
checkPurpose(str_contains($html, 'gesamte Anfrage, nicht für einzelne Felder'), 'Token granularity missing');
checkPurpose(str_contains($html, 'Frei vergebene Zwecke sind keine unterstützte Gruppierung'), 'Usage limit missing');
checkPurpose(str_contains($html, 'href="https://platform.openai.com/usage"'), 'Usage link missing');

// Historical/unknown identifiers and provider names must never become HTML.
$data['rows'] = [array_replace($rows[0], ['operation'=>'<script>unknown</script>', 'model'=>'<img src=x onerror=alert(1)>'])];
$html = (new ViewRenderer())->render('system/ai-request-log', $data);
checkPurpose(str_contains($html, '&lt;script&gt;unknown&lt;/script&gt;') && !str_contains($html, '<script>unknown'), 'Operation escaping');
checkPurpose(str_contains($html, '&lt;img') && !str_contains($html, '<img src=x'), 'Model escaping');
checkPurpose(str_contains($html, 'Verwendungszweck nicht bekannt.'), 'Unknown purpose fallback');
echo "AI log purpose: all operations, historical rows, failed usage, zero/unknown tokens and escaping passed.\n";
