<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{MailDeliveryService, MailMessage, MailTransport, MailTransportFactory, PhpMailTransport, SmtpMailTransport, SmtpConnection, GraphMailTransport, GraphClient};

$GLOBALS['mail_settings'] = ['system_mail_template_enabled'=>'0'];
$captured = new class implements MailTransport {
    public array $messages = [];
    public function send(MailMessage $message): bool { $this->messages[] = $message; return true; }
};
mailCheck(MailDeliveryService::text('to@example.test', 'Größe & Süd', "Österreich\nGrüße", 'from@example.test', 'Jörg Müller', 'reply@example.test', 'cc@example.test', 'bcc@example.test', false, null, $captured), 'Text delivery through injected transport');
MailDeliveryService::pdf('to@example.test', 'PDF', 'Body', 'from@example.test', 'Jörg', '', 'Größe.pdf', "%PDF-1.4\x00binary", '', '', false, null, $captured);
MailDeliveryService::attachments('to@example.test', "Größe\r\nBetreff", '<img src="data:image/png;base64,YmluYXJ5">', 'from@example.test', 'Jörg', '', [['name'=>'Datei.txt','mime'=>'text/plain','content'=>'ÄÖÜß']], '', '', true, null, $captured);
mailSame(['text','pdf','attachments'], array_map(fn($m)=>$m->format, $captured->messages), 'All public delivery variants share transport contract');
mailSame("Österreich\nGrüße", $captured->messages[0]->body, 'Plain body preserved');
mailSame("%PDF-1.4\x00binary", $captured->messages[1]->attachments[0]['content'], 'PDF bytes preserved');
mailSame('GrößeBetreff', $captured->messages[2]->subject, 'Attachment header normalization retained');
mailSame(2, count($captured->messages[2]->attachments), 'Inline data image becomes an attachment');
mailCheck(str_contains($captured->messages[2]->body, 'cid:'), 'Inline image refers to CID');
foreach ($captured->messages as $message) {
    $calls = [];
    $transport = new PhpMailTransport(function (...$args) use (&$calls): bool { $calls[] = $args; return false; });
    mailSame(false, $transport->send($message), 'PHP mail failure propagates');
    [$to, $subject, $body, $headers] = $calls[0];
    mailSame($message->to, $to, 'PHP mail recipient');
    mailSame($message->subject, mb_decode_mimeheader($subject), 'UTF-8 subject header');
    mailCheck(!str_contains($headers, "\r\nSubject:") && !str_contains($headers, "\r\nTo:"), 'No duplicate Subject/To headers');
    if ($message->bcc !== '') { mailCheck(str_contains($headers, 'Bcc: '.$message->bcc), 'PHP mail receives BCC envelope header'); }
    if ($message->format === 'pdf') { mailCheck(str_contains($body, base64_encode($message->attachments[0]['content'])), 'PDF is base64 encoded'); }
}
mailCheck(MailTransportFactory::create('smtp') instanceof SmtpMailTransport, 'SMTP selection');
mailCheck(MailTransportFactory::create('php_mail') instanceof PhpMailTransport, 'PHP mail selection');
mailCheck(MailTransportFactory::create('microsoft_graph_delegated') instanceof GraphMailTransport, 'Legacy Graph setting');
mailCheck(MailTransportFactory::create('smtp', ['id'=>1]) instanceof GraphMailTransport, 'Explicit personal sender selects Graph');

final class ScriptedSmtpConnection implements SmtpConnection {
    public array $writes = [];
    public bool $closed = false;
    public bool $tls = false;
    public bool $tlsResult = true;
    public function __construct(public array $responses) {}
    public function read(): string { return array_shift($this->responses) ?? ''; }
    public function write(string $data): void { $this->writes[] = $data; }
    public function startTls(): bool { $this->tls = true; return $this->tlsResult; }
    public function close(): void { $this->closed = true; }
}
$settings = ['host'=>'isolated.test', 'port'=>587, 'encryption'=>'tls', 'username'=>'test-user', 'password'=>'test-password', 'helo'=>'weconnect.test', 'timeout'=>5];
$responses = ["220 hello\r\n", "250-one\r\n250 two\r\n", '220 tls', '250 ehlo', '334 username', '334 password', '235 authenticated', '250 from', '250 to', '251 cc', '250 bcc', '354 data', '250 accepted', '221 bye'];
$smtp = new ScriptedSmtpConnection($responses);
$transport = new SmtpMailTransport(fn()=>$smtp, $settings);
$mail = new MailMessage('to@example.test', 'Österreich', ".Erste Zeile\n.Zweite", 'from@example.test', 'Jörg', 'reply@example.test', 'cc@example.test;to@example.test', 'bcc@example.test');
mailCheck($transport->send($mail), 'SMTP send succeeds');
mailCheck($smtp->tls && $smtp->closed, 'TLS and cleanup performed');
mailSame(3, count(array_filter($smtp->writes, fn($line)=>str_starts_with($line, 'RCPT TO:'))), 'To/CC/BCC deduplicated in SMTP envelope');
$data = $smtp->writes[count($smtp->writes)-2];
mailCheck(!str_contains($data, 'Bcc:'), 'BCC absent from transmitted MIME');
mailCheck(str_contains($data, "\r\n..Erste Zeile\r\n..Zweite"), 'SMTP dot-stuffing and CRLF');
mailCheck(str_contains($data, 'Reply-To: reply@example.test'), 'Reply-To retained');
mailSame('QUIT'."\r\n", end($smtp->writes), 'SMTP closes with QUIT');
$broken = new ScriptedSmtpConnection(['220 hello','250 ehlo','220 tls']); $broken->tlsResult = false;
mailThrows(fn()=>(new SmtpMailTransport(fn()=>$broken, $settings))->send($mail), 'STARTTLS');
mailCheck($broken->closed, 'TLS failure closes connection');
$rejected = new ScriptedSmtpConnection(['220 hello','250 ehlo','250 from','550 recipient rejected']);
mailThrows(fn()=>(new SmtpMailTransport(fn()=>$rejected, array_replace($settings,['encryption'=>'','username'=>'','password'=>''])))->send($mail), 'recipient rejected');
mailCheck($rejected->closed, 'RCPT failure closes connection');
mailCheck(!in_array("DATA\r\n", $rejected->writes, true), 'No DATA after rejected recipient');
$probe = new ScriptedSmtpConnection(['220 hello','250 ehlo','221 bye']);
$result = SmtpMailTransport::connectionTest(fn()=>$probe, array_replace($settings,['encryption'=>'','username'=>'','password'=>'']));
mailCheck($result['ok'] && $probe->closed, 'Connection diagnostic uses the same handshake');
mailCheck(!str_contains(implode('', $probe->writes), 'MAIL FROM'), 'Connection diagnostic sends no message');
echo "mail transport services test passed\n";
