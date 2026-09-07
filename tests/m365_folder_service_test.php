<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{M365FolderService, M365MailboxService, GraphClient};

$pdo = mailFixture(); mailConnection($pdo);
$mailbox = M365MailboxService::find($pdo,7,1);
$_SESSION = [];
$http = new MailGraphAdapter();
$http->handler = static function(array $request): array {
    $url = $request['url'];
    $data = match (true) {
        str_contains($url, '/mailFolders/inbox?')=>['id'=>'inbox-id','displayName'=>'Posteingang','childFolderCount'=>1],
        str_contains($url, '/inbox-id/childFolders?')=>['value'=>[['id'=>'child/id','displayName'=>'Änderungen','childFolderCount'=>1]]],
        str_contains($url, '/child%2Fid/childFolders?')=>['value'=>[['id'=>'inbox-id','displayName'=>'Cycle','childFolderCount'=>1]]],
        str_contains($url, '/mailFolders?')=>['value'=>[['id'=>'inbox-id','displayName'=>'Posteingang'],['id'=>'z','displayName'=>'Z'],['id'=>'a','displayName'=>'A']], '@odata.nextLink'=>'https://graph.test/second-page'],
        $url==='https://graph.test/second-page'=>['value'=>[['id'=>'b','displayName'=>'B']]],
        default=>throw new RuntimeException('Unexpected folder request '.$url),
    };
    return ['status'=>200,'body'=>json_encode($data, JSON_UNESCAPED_UNICODE),'content_type'=>'application/json'];
};
GraphClient::usingTransport($http, function () use ($pdo,$mailbox,$http): void {
    $folders = M365FolderService::folders($pdo,7,$mailbox);
    mailSame(['inbox','child/id','inbox-id','a','b','z'], array_column($folders,'id'), 'Inbox children, cycle guard, pagination and sorting');
    mailSame('Posteingang / Änderungen', $folders[1]['displayName'], 'Hierarchical labels preserve umlauts');
    $count = count($http->requests);
    mailSame($folders, M365FolderService::folders($pdo,7,$mailbox), 'Folder cache content');
    mailSame($count, count($http->requests), 'Fresh cache performs no HTTP');
    M365FolderService::folders($pdo,7,$mailbox,true);
    mailSame(2*$count, count($http->requests), 'Forced refresh bypasses cache');
    M365FolderService::invalidateCache(1);
    mailCheck(!isset($_SESSION['wemail_folder_cache'][1]), 'Invalidation removes mailbox cache');
});
$loop = new MailGraphAdapter();
$loop->handler = static fn()=>['status'=>200,'body'=>'{"value":[],"@odata.nextLink":"https://graph.test/loop"}','content_type'=>'application/json'];
GraphClient::usingTransport($loop, fn()=>mailSame([], M365FolderService::pageValues('https://graph.test/loop','token'), 'Endless nextLink guarded'));
mailSame(20, count($loop->requests), 'Pagination request bound preserved');
$escaped = App\Views\M365MailboxRenderer::senderSelect([array_replace($mailbox,['display_name'=>'<Größe>'])], $mailbox);
mailCheck(str_contains($escaped, '&lt;Größe&gt;'), 'Mailbox renderer escapes labels');
echo "m365 folder service test passed\n";
