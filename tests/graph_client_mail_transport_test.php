<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{GraphClient, GraphMailTransport, MailMessage, M365SystemConnectionService, OfferSettingStore};

$pdo = mailFixture();
mailConnection($pdo, 7, 'User.Read Mail.Read Mail.Send Mail.Send.Shared');
$sender = $pdo->query('SELECT m.*,c.granted_scopes FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id')->fetch();
$sender['access_token'] = 'isolated-access';
$sender['mailbox_type'] = 'shared';
$sender['mailbox_address'] = 'shared@example.test';
$http = new MailGraphAdapter();
$http->responses = [['status'=>202,'body'=>'']];
$mail = new MailMessage('to@example.test;TO@example.test', 'Größe & Süd', '<p>ÄÖÜß</p>', 'shared@example.test', 'Jörg', 'reply@example.test', 'cc@example.test', 'bcc@example.test', true,
    [['name'=>'Größe.pdf','mime'=>'application/pdf','content'=>"%PDF-1.4\0"],['name'=>'logo.png','mime'=>'image/png','content'=>'png-bytes','inline'=>true,'content_id'=>'logo-1']], 'attachments');
GraphClient::usingTransport($http, fn()=>mailCheck((new GraphMailTransport($sender))->send($mail), 'Shared sender Graph send'));
$request = $http->requests[0]; $payload = json_decode($request['body'], true); $message = $payload['message'];
mailSame('https://graph.microsoft.com/v1.0/me/sendMail', $request['url'], 'Delegated Graph send path retained');
mailSame(true, $payload['saveToSentItems'], 'Save to sent items retained');
mailSame('Größe & Süd', $message['subject'], 'Unicode subject preserved');
mailSame(1, count($message['toRecipients']), 'Graph recipients deduplicated case insensitively');
mailSame('bcc@example.test', $message['bccRecipients'][0]['emailAddress']['address'], 'Graph BCC');
mailSame('reply@example.test', $message['replyTo'][0]['emailAddress']['address'], 'Graph Reply-To');
mailSame('shared@example.test', $message['from']['emailAddress']['address'], 'Shared mailbox from');
mailSame("%PDF-1.4\0", base64_decode($message['attachments'][0]['contentBytes']), 'Graph PDF bytes');
mailSame('logo-1', $message['attachments'][1]['contentId'], 'Graph inline CID');
mailCheck($message['attachments'][1]['isInline'], 'Graph inline flag');
mailSame(null, $pdo->query('SELECT last_send_error FROM user_m365_mailboxes WHERE id=1')->fetchColumn(), 'Send status cleared');
$http->responses = [['status'=>403,'body'=>'{"error":{"message":"SendAsDenied"}}']];
GraphClient::usingTransport($http, fn()=>mailThrows(fn()=>(new GraphMailTransport($sender))->send($mail), 'SendAsDenied'));
mailCheck(str_contains($pdo->query('SELECT last_send_error FROM user_m365_mailboxes WHERE id=1')->fetchColumn(), 'SendAsDenied'), 'Graph failure logged to chosen mailbox');
$noScope = array_replace($sender, ['granted_scopes'=>'Mail.Send.Shared']);
mailThrows(fn()=>(new GraphMailTransport($noScope))->send($mail), 'Mail.Send');
$noShared = array_replace($sender, ['granted_scopes'=>'Mail.Send']);
mailThrows(fn()=>(new GraphMailTransport($noShared))->send($mail), 'Mail.Send.Shared');
mailSame(2, count($http->requests), 'Denied scopes never access network');

$GLOBALS['mail_settings'] = ['offer_mail_m365_client_id'=>'system-id', 'offer_mail_m365_client_secret'=>'system-secret'];
foreach ($GLOBALS['mail_settings'] as $key=>$value) OfferSettingStore::save($pdo,$key,$value);
OfferSettingStore::save($pdo, 'offer_mail_m365_refresh_token', 'system-refresh');
$http->responses = [['body'=>'{"access_token":"system-access","refresh_token":"system-refresh-new","expires_in":3600}']];
GraphClient::usingTransport($http, fn()=>mailSame('system-access', M365SystemConnectionService::accessToken($pdo), 'System token refresh'));
parse_str(end($http->requests)['body'], $systemForm);
mailSame('system-refresh', $systemForm['refresh_token'], 'System token separate from user token');
mailSame(M365SystemConnectionService::scope(), $systemForm['scope'], 'System refresh consent unchanged');
mailSame('system-refresh-new', OfferSettingStore::get($pdo,'offer_mail_m365_refresh_token'), 'System rotated refresh token saved');

$http->responses = [['body'=>'{"value":[{"id":"one"}]}'], ['status'=>404,'body'=>'{"error":{"message":"missing"}}'], new RuntimeException('offline')];
GraphClient::usingTransport($http, function () use ($http): void {
    $batch = GraphClient::multiGet(['one'=>'https://graph.test/one', 'two'=>'https://graph.test/two', 'three'=>'https://graph.test/three'], 'token');
    mailSame(['one','two','three'], array_keys($batch), 'Parallel result keys preserved');
    mailSame('one', $batch['one']['data']['value'][0]['id'], 'Parallel success decoded');
    mailCheck(!$batch['two']['ok'] && !$batch['three']['ok'], 'Mixed batch errors isolated');
});
$http->responses = [['body'=>'raw'.chr(0).'bytes','content_type'=>'image/png'], ['body'=>'mime-bytes']];
GraphClient::usingTransport($http, function (): void {
    mailSame('image/png', GraphClient::binary('https://graph.test/photo','token')['content_type'], 'Photo content type');
    mailSame('mime-bytes', GraphClient::raw('https://graph.test/message','token'), 'Raw MIME preserved');
});
GraphClient::setDeadline(microtime(true)-1);
GraphClient::usingTransport($http, fn()=>mailThrows(fn()=>GraphClient::request('GET', 'https://graph.test/events','token'), 'Zeitbudget'));
GraphClient::setDeadline(microtime(true)+2);
$http->responses = [['body'=>'']];
GraphClient::usingTransport($http, fn()=>GraphClient::request('GET', 'https://graph.test/events','token'));
mailCheck(end($http->requests)['timeout'] <= 2, 'Deadline restricts request timeout');
mailCheck(in_array('Prefer: outlook.timezone="W. Europe Standard Time"', end($http->requests)['headers'], true), 'Calendar time zone retained');
GraphClient::setDeadline(null);
echo "graph client mail transport test passed\n";
