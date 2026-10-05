<?php
declare(strict_types=1);
require __DIR__.'/../app/Services/M365ScopeService.php';
require __DIR__.'/../app/Services/M365MailboxService.php';
require __DIR__.'/../app/Services/WeMailMailboxNavigation.php';
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function check(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); }
use App\Services\WeMailMailboxNavigation;
$personal = ['id'=>13,'connection_id'=>7,'connection_status'=>'connected','is_enabled'=>1,'can_read'=>1,'granted_scopes'=>'Mail.Read Mail.Read.Shared','mailbox_type'=>'personal','mailbox_address'=>'person@example.test','display_name'=>'Person'];
$shared = array_replace($personal, ['id'=>220,'mailbox_type'=>'shared','mailbox_address'=>'sales@example.test','display_name'=>'Sales <Team>','connection_email'=>'person@example.test']);
$second = array_replace($shared, ['id'=>221,'connection_id'=>8,'connection_email'=>'second@example.test']);
$selection = ['connection_id'=>7,'mailbox_id'=>220,'mailboxes'=>[$personal,$shared,$second]];
$mailboxChoices = WeMailMailboxNavigation::choices($selection);
check(count($mailboxChoices) === 3, 'Multiple accounts and shared mailbox retained');
check(array_column($mailboxChoices,'selected') === [false,true,false], 'Exact current mailbox selected');
parse_str(parse_url($mailboxChoices[2]['url'],PHP_URL_QUERY),$query);
check($query === ['connection_id'=>'8','mailbox_id'=>'221','folder_id'=>'inbox'], 'Switch uses matching account and resets stale folder/message/search/pagination');
foreach ([['can_read'=>0],['is_enabled'=>0],['connection_status'=>'disconnected'],['granted_scopes'=>'Mail.Read Mail.Send.Shared'],['id'=>0],['connection_id'=>0]] as $denied) {
 check(WeMailMailboxNavigation::choices(['mailboxes'=>[array_replace($shared,$denied)]]) === [], 'Unavailable mailbox omitted: '.json_encode($denied));
}
check(WeMailMailboxNavigation::choices([]) === [], 'Missing mailboxes handled');
ob_start();require __DIR__.'/../app/Views/mail/mailbox-switcher.php';$html=ob_get_clean();
check(str_contains($html,'Sales &lt;Team&gt;'), 'Labels escaped');
check(str_contains($html,'aria-describedby="weMailMailboxSwitchHint"'), 'Navigation effect announced');
check(str_contains($html,'<noscript>') && str_contains($html,'aria-current="page"'), 'Native links without JavaScript');
check(str_contains($html,substr(hash_file('sha256',__DIR__.'/../public/assets/admin/wemail-mailbox-switcher.js'),0,16)), 'Script uses content version');
foreach ([[],[$mailboxChoices[0]]] as $mailboxChoices) {
 ob_start();require __DIR__.'/../app/Views/mail/mailbox-switcher.php';check(ob_get_clean()==='', 'No redundant switch with fewer than two mailboxes');
}
echo "WeMail mailbox navigation tests passed\n";
