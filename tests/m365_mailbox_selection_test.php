<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{M365MailboxService, M365SelectionService, M365SenderService, M365ConnectionService, LeadMailAccountService, GraphClient};

$pdo = mailFixture();
$connection = mailConnection($pdo, 7, 'User.Read Mail.Read Mail.Send Mail.Read.Shared Mail.Send.Shared');
$foreign = mailConnection($pdo, 8);
LeadMailAccountService::addMailbox($pdo, 7, ['connection_id'=>$connection, 'mailbox_address'=>'shared@example.test', 'display_name'=>'Österreich', 'can_send'=>1, 'send_mode'=>'send_on_behalf']);
$shared = $pdo->query("SELECT * FROM user_m365_mailboxes WHERE mailbox_address='shared@example.test'")->fetch();
mailSame(0, (int)$shared['can_read'], 'Send-only shared mailbox does not acquire read access');
mailSame('send_on_behalf', $shared['send_mode'], 'Existing send mode retained');
mailSame(null, M365MailboxService::find($pdo, 8, (int)$shared['id']), 'Mailbox ownership enforced');
mailThrows(fn()=>LeadMailAccountService::addMailbox($pdo, 8, ['connection_id'=>$connection,'mailbox_address'=>'foreign@example.test','can_send'=>1]), 'nicht gefunden');
LeadMailAccountService::removeMailbox($pdo, 8, ['mailbox_id'=>$shared['id']]);
mailCheck(M365MailboxService::find($pdo, 7, (int)$shared['id']) !== null, 'Another user cannot remove mailbox');
mailThrows(fn()=>LeadMailAccountService::setDefault($pdo, 7, ['connection_id'=>$connection,'mailbox_id'=>$shared['id']]), 'Ungültige Standardauswahl');
LeadMailAccountService::setDefaultSender($pdo, 7, ['mailbox_id'=>$shared['id']]);
mailSame((int)$shared['id'], (int)M365SenderService::selection($pdo,7)['id'], 'Default sender independent of readable mailbox');
$selection = M365SelectionService::selection($pdo, 7, $foreign, 2);
mailSame($connection, (int)$selection['connection_id'], 'Foreign inbox selection falls back to own readable connection');
mailSame('personal', $selection['mailbox']['mailbox_type'], 'Send-only shared mailbox is not readable');
M365SelectionService::saveLast($pdo,7,$connection,(int)$selection['mailbox_id'],'custom-folder','Größe');
mailSame('custom-folder', M365SelectionService::selection($pdo,7)['folder_id'], 'Last folder retained');
LeadMailAccountService::setDefault($pdo,7,['connection_id'=>$connection,'mailbox_id'=>$selection['mailbox_id']]);
mailSame('inbox', M365SelectionService::selection($pdo,7)['folder_id'], 'Default inbox resets last folder');

$http = new MailGraphAdapter();
$http->handler = static fn()=>['status'=>403,'body'=>'{"error":{"message":"Read denied"}}','content_type'=>'application/json'];
GraphClient::usingTransport($http, fn()=>LeadMailAccountService::updateMailbox($pdo,7,['mailbox_id'=>$shared['id'],'can_read'=>1,'can_send'=>1]));
$shared = M365MailboxService::find($pdo,7,(int)$shared['id']);
mailSame(0, (int)$shared['can_read'], 'Read failure preserves explicitly configured send-only operation');
mailSame(1, (int)$shared['can_send'], 'Read failure does not remove send access');
mailCheck(str_starts_with($shared['last_error'], 'Lesen deaktiviert:'), 'Read verification failure visible in settings');
GraphClient::usingTransport($http, fn()=>mailThrows(fn()=>LeadMailAccountService::updateMailbox($pdo,7,['mailbox_id'=>$shared['id'],'can_read'=>1]), 'Mail-Store'));
mailSame(1, (int)M365MailboxService::find($pdo,7,(int)$shared['id'])['can_send'], 'Failed read-only update leaves stored permissions intact');
$renew = M365ConnectionService::reconnectProfile($pdo,7,$connection);
mailCheck(str_contains($renew['scope'], 'Mail.Send.Shared'), 'Reconnect collects shared send requirement');
LeadMailAccountService::disconnect($pdo,8,['connection_id'=>$connection]);
mailCheck(M365ConnectionService::find($pdo,7,$connection)!==null, 'Disconnect enforces ownership');
LeadMailAccountService::disconnect($pdo,7,['connection_id'=>$connection]);
mailSame(null, M365ConnectionService::find($pdo,7,$connection), 'Own disconnect removes connection');
mailSame([], M365MailboxService::all($pdo,7), 'Own disconnect removes associated mailboxes');
mailCheck(M365ConnectionService::find($pdo,8,$foreign)!==null, 'Other user connection survives disconnect');
echo "m365 mailbox selection test passed\n";
