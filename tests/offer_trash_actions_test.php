<?php
declare(strict_types=1);
require __DIR__.'/support/offer_trash_bootstrap.php';

function trashRequest(array $request): array {
    $process = proc_open([PHP_BINARY, __DIR__.'/support/offer_trash_request.php'], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Could not start isolated request'); }
    fwrite($pipes[0], json_encode($request)); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    trashSame(0, proc_close($process), 'Request process: '.$err);
    return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
}
$related = trashRelated(trashFixture());
foreach (['hide','restore'] as $action) {
    $base = ['path'=>'/system/offers/'.$action.'/','hidden'=>$action === 'restore','post'=>['_csrf'=>'request-token','offer_id'=>11,'hidden_reason'=>' Größe & Süd ']];
    $result = trashRequest($base);
    trashSame(302, $result['status'], 'Successful '.$action.' redirects');
    trashSame($action === 'hide' ? '/system/offers?hidden=1' : '/system/offers/show?id=11&restored=1', $result['redirect'], 'Existing success destination');
    trashSame($action === 'hide' ? '2026-09-06 12:34:56' : null, $result['offer']['hidden_at'], 'Actual HTTP action updates visibility');
    trashSame(7, $result['offer'][$action === 'hide' ? 'hidden_by' : 'restored_by'], 'HTTP actor supplied to service');
    trashSame($action === 'hide' ? 'Größe & Süd' : null, $result['offer']['hidden_reason'], 'Reason through HTTP boundary');
    trashSame(1, count($result['audit']), 'One successful audit event');
    trashSame(['offers.view'], $result['permissions'], 'Legacy handler retains offers.view behind the login-only tenant dispatcher');
    trashSame($related, $result['related'], 'HTTP action preserves related data');

    $noop = $base; $noop['hidden'] = $action !== 'restore'; $result = trashRequest($noop);
    trashSame(302, $result['status'], 'Repeated action still redirects successfully');
    trashSame([], $result['audit'], 'Repeated HTTP action emits no extra event');
    foreach (['logged_in'=>401, 'allowed'=>403] as $flag=>$status) {
        $denied = $base; $denied[$flag] = false; $result = trashRequest($denied);
        trashSame($status, $result['status'], 'Access rejection: '.$flag);
        trashSame([], $result['queries'], 'Access rejected before DB operations');
        trashSame([], $result['audit'], 'Access rejection emits no success event');
    }
    foreach (['wrong',null] as $token) {
        $csrf = $base; $csrf['post']['_csrf'] = $token; $result = trashRequest($csrf);
        trashSame(419, $result['status'], 'Actual CSRF helper rejects invalid/missing token');
        trashSame([], $result['queries'], 'CSRF rejected before DB operations');
    }
    foreach ([0=>'Keine gültige Angebots-ID übergeben.',999=>'Angebot wurde nicht gefunden.'] as $id=>$message) {
        $invalid = $base; $invalid['post']['offer_id'] = $id; $result = trashRequest($invalid);
        trashSame(true, str_contains($result['body'], $message), 'Existing error page: '.$message);
        trashSame(false, isset($result['redirect']), 'Error does not issue success redirect');
        trashSame([], $result['audit'], 'Invalid offer emits no success audit');
    }
    $failed = $base; $failed['failure'] = 'UPDATE offers SET'; $result = trashRequest($failed);
    trashSame(true, str_contains($result['body'], 'Test database failure'), 'Storage failure renders error view');
    trashSame($base['hidden'] ? '2026-09-01 10:00:00' : null, $result['offer']['hidden_at'], 'Storage failure preserves visibility');
    trashSame([], $result['audit'], 'Storage failure emits no success audit');
    $get = $base; $get['method'] = 'GET'; $result = trashRequest($get);
    trashSame(false, $result['matched'], 'Write action only registered for POST');
    trashSame([], $result['queries'], 'GET does not perform write/schema work');
}
$show = ['path'=>'/system/offers/hide','post'=>['_csrf'=>'request-token','offer_id'=>11,'return_to'=>'show']];
trashSame('/system/offers/trash?hidden=1', trashRequest($show)['redirect'], 'Hide from detail returns to trash');

$list = ['path'=>'/system/offers/trash/','method'=>'GET','hidden'=>true,'many'=>true];
foreach ([['page'=>2,'per_page'=>25], ['page'=>999,'per_page'=>50], ['page'=>-2,'per_page'=>3], ['page'=>1,'per_page'=>100]] as $get) {
    $request = $list; $request['get'] = $get; $result = trashRequest($request);
    $size = in_array($get['per_page'], [25,50,100], true) ? $get['per_page'] : 25;
    $pages = (int)ceil(61 / $size); $page = min($pages, max(1, $get['page']));
    trashSame(['total'=>61,'per_page'=>$size,'page'=>$page,'pages'=>$pages,'offset'=>($page-1)*$size,'allowed'=>[25,50,100]], $result['pagination'], 'Actual shared pagination state');
    trashSame(min($size, 61-($page-1)*$size), substr_count($result['body'], 'action="/system/offers/restore"'), 'Controller applies page bounds to service query');
    trashSame([], $result['audit'], 'List is read-only');
}
$search = $list; $search['get'] = ['q'=>' Straße ','status'=>' draft ','hidden'=>'1']; $result = trashRequest($search);
trashSame(1, $result['pagination']['total'], 'HTTP trims and combines filters');
trashSame(true, str_contains($result['body'], 'A-Ö-001') && str_contains($result['body'], 'Prüfung Süd'), 'UTF-8 across controller, service and view');
$search['get']['status'] = 'sent'; $result = trashRequest($search);
trashSame(true, str_contains($result['body'], 'Der Papierkorb ist leer.'), 'Empty filtered list');
foreach (['logged_in'=>401,'allowed'=>403] as $flag=>$status) {
    $denied = $list; $denied[$flag] = false; $result = trashRequest($denied);
    trashSame($status, $result['status'], 'List access: '.$flag);
    trashSame([], $result['queries'], 'List access rejected before DB operations');
}
echo "offer trash actions test passed\n";
