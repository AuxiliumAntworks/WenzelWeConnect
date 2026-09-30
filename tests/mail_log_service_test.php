<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
require __DIR__.'/support/mail_log_isolation.php';
use App\Services\{MailLogService, MailMessage, PhpMailTransport};
function logCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
$rows = [];
$log = new MailLogService(indexWriter: static function (array $row) use (&$rows): void { $rows[] = $row; });
$_SESSION = ['user_id'=>42,'tenant_workspace'=>['actor'=>42,'tenant'=>7]];
$message = new MailMessage('A <a@example.test>, b@example.test','Grüße <script>bad()</script>',str_repeat('Österreich & Inhalt ', 10000),
    'from@example.test','Absender','reply@example.test','cc@example.test','hidden@example.test',true,
    [['name'=>'binär.pdf','mime'=>'application/pdf','content'=>"%PDF\0\xff\x01",'inline'=>true,'content_id'=>'image-id']], 'attachments', 9);
$called = 0;
$native = new PhpMailTransport(static function () use (&$called, &$rows, $log): bool {
    $called++;
    logCheck($rows[0]['status'] === 'pending' && $log->read($rows[0]['log_key'])['status'] === 'pending','Must archive before invoking transport');
    return true;
}, $log);
logCheck($native->send($message) && $called === 1, 'One native send');
$entry = $log->read($rows[0]['log_key']);
logCheck(count($rows) === 2 && $entry['status'] === 'accepted', 'One entry with final status');
logCheck($entry['message']['body'] === $message->body && $entry['message']['bcc'] === $message->bcc, 'Full body and BCC');
logCheck(base64_decode($entry['message']['attachments'][0]['content_base64'], true) === "%PDF\0\xff\x01", 'Exact binary attachment');
logCheck($entry['tenant_id'] === 9 && $entry['user_id'] === 42,'Explicit tenant overrides workspace');
logCheck((fileperms(glob($log->root().'/*/*.json')[0]) & 0777) === 0600, 'Private archive file permissions');
$log->send($message,'php_mail',static fn(): bool => false);
logCheck(end($rows)['status'] === 'rejected','Negative result');
$error = new RuntimeException('AUTH secret-token base64-password', 535);
try { $log->send($message,'smtp',static function () use ($error): bool { throw $error; }); }
catch (Throwable $caught) { logCheck($caught === $error, 'Original transport error propagates'); }
logCheck(end($rows)['status'] === 'uncertain' && end($rows)['error_code'] === 535, 'Uncertain error recorded');
logCheck(!str_contains(json_encode($rows),'secret-token'), 'Transport secrets never recorded');
$unindexed = new MailLogService(indexWriter: static function (): void { throw new RuntimeException('index down'); });
logCheck($unindexed->send($message,'smtp',static fn(): bool => true),'Index failure cannot change send result');
logCheck(count(glob($log->root().'/*/*.json')) === 4,'All attempts preserved without index');
$blockingFile = $log->root().'/blocked'; file_put_contents($blockingFile, 'file');
$blocked = new MailLogService($blockingFile, static fn()=>null);
$reached = false;
try { $blocked->send($message,'smtp',static function () use (&$reached): bool { $reached=true; return true; }); }
catch (RuntimeException) {}
logCheck(!$reached,'Archive failure must prevent unlogged send');
try { $log->read('../../.env'); throw new LogicException('Traversal accepted'); } catch (RuntimeException) {}
// A failed completion write must not invite duplicate delivery.
$completion = new MailLogService($log->root().'/completion', static fn()=>null);
logCheck($completion->send($message,'smtp',static function () use ($completion): bool {
    rename($completion->root(), $completion->root().'-saved'); file_put_contents($completion->root(), 'blocked'); return true;
}), 'Completion failure changed accepted result');
logCheck(json_decode(file_get_contents(glob($completion->root().'-saved/*/*.json')[0]),true)['status'] === 'pending','Incomplete status retains original snapshot');
echo "Mail log service: snapshots, recipients, binary attachments, statuses, persistence failures and credentials passed.\n";
