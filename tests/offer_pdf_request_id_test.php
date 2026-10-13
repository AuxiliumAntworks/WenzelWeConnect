<?php
declare(strict_types=1);

function pdfIdRequest(array $input): array {
    $process = proc_open([PHP_BINARY, __DIR__.'/support/offer_pdf_request_id_worker.php'], [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes);
    fwrite($pipes[0], json_encode($input, JSON_THROW_ON_ERROR)); fclose($pipes[0]);
    $body = stream_get_contents($pipes[1]); $metadata = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0) { throw new RuntimeException('Worker failed: '.$metadata); }
    return json_decode($metadata, true, 512, JSON_THROW_ON_ERROR) + ['body'=>$body];
}
function pdfIdAssert(bool $value, string $message): void { if (!$value) { throw new RuntimeException($message); } }

$invalid = [[], ['id'=>null], ['id'=>''], ['id'=>'0'], ['id'=>0], ['id'=>'-1'], ['id'=>'text'],
    ['id'=>'695junk'], ['id'=>'695.5'], ['id'=>[]], ['id'=>['695']], ['id'=>str_repeat('9', 40)]];
foreach ($invalid as $query) {
    $result = pdfIdRequest(['get'=>$query]);
    pdfIdAssert($result['status'] === 404 && $result['body'] === 'Angebot nicht gefunden', 'Invalid ID must retain the existing 404 response: '.json_encode($query));
    pdfIdAssert($result['stages'] === [], 'Invalid ID must not enter PDF diagnostics: '.json_encode($query));
    pdfIdAssert($result['events'] === ['login','offers.view','ready'], 'Invalid ID must stop after access checks, before data preparation');
}
foreach (['695', 695, '1', (string)PHP_INT_MAX] as $id) {
    $result = pdfIdRequest(['get'=>['id'=>$id]]);
    pdfIdAssert($result['status'] === 200 && $result['body'] === "%PDF-1.4\nsynthetic regression fixture\n%%EOF", 'Valid ID must retain PDF output');
    pdfIdAssert($result['params'] === [':id'=>(int)$id], 'Original ID must reach the offer query');
    pdfIdAssert(in_array(['offer_access',(int)$id], $result['events'], true), 'Existing offer access check must run');
    pdfIdAssert(in_array(['render',(int)$id,42], $result['events'], true), 'Offer and actor must reach rendering');
    pdfIdAssert(in_array('Content-Type: application/pdf', $result['headers'], true), 'PDF response headers must remain');
    foreach ($result['stages'] as [$loggedId]) { pdfIdAssert($loggedId === (int)$id, 'Diagnostics must retain the real ID'); }
}
$missing = pdfIdRequest(['get'=>['id'=>'695'], 'exists'=>false]);
pdfIdAssert($missing['status'] === 404 && $missing['body'] === 'Angebot nicht gefunden', 'Unknown positive offer must remain 404');
foreach (['logged_in'=>401, 'allowed'=>403, 'ready'=>503] as $flag=>$status) {
    foreach ([[], ['id'=>'695']] as $query) {
        $result = pdfIdRequest(['get'=>$query, $flag=>false]);
        pdfIdAssert($result['status'] === $status && $result['stages'] === [] && !in_array('database', $result['events'], true), 'Existing access/module gates must precede ID handling: '.$flag);
    }
}
echo "offer PDF request ID test passed (23 cases)\n";
