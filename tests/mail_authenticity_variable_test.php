<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{AuthenticityRegistry, AuthenticityService, MailAuthenticityVariableService, MailEditorService, MailFooterService, MailLogService, MailMessage, OfferMailTemplateService, TenderSubmissionMessage};

$pdo = mailFixture();
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER);
    INSERT INTO app_tenants VALUES(11,'wenzel','Wenzel Test','wenzel.example.test',1),(22,'other','Andere Firma','other.example.test',1),(33,'blocked','Gesperrt','blocked.example.test',0)");
$root = realpath(dirname($mailLogTestDirectory)).'/'.basename($mailLogTestDirectory);
$service = new AuthenticityService($pdo, new AuthenticityRegistry($root.'/proofs'));
$rows = [];
$log = new MailLogService(indexWriter:static function(array $row) use (&$rows): void {$rows[]=$row;}, authenticity:$service);
$template = json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Ihre Prüfziffer: {mail.pruefziffer} / {{mail.pruefziffer}}. {customer.name}']]]], JSON_UNESCAPED_UNICODE);
$bodies = [
    ['plain', MailEditorService::plain(MailEditorService::applyMap($template, ['{customer.name}'=>'Testkunde'])), false],
    ['offer', OfferMailTemplateService::renderHtml($template, ['{customer.name}'=>'Testkunde']), true],
    ['tender', TenderSubmissionMessage::render('Betreff', $template, ['{customer.name}'=>'Testkunde'], 11, $pdo)['body'], true],
    ['footer', MailFooterService::render($template, ['{customer.name}'=>'Testkunde'])['html'], true],
];
$codes = [];
foreach ($bodies as [$kind,$body,$html]) {
    mailCheck(str_contains($body, '{mail.pruefziffer}'), $kind.' retains token until send');
    $mail = new MailMessage('to@example.test', 'Betreff', $body, 'sender@example.test', 'Sender', 'reply@example.test', 'cc@example.test', 'bcc@example.test', $html,
        [['name'=>'test.bin','content'=>"binary\0\xff"]], 'attachments', 22);
    $sent = null;
    $log->send($mail, 'fixture', static function(MailMessage $prepared) use (&$sent):bool {$sent=$prepared; return true;});
    preg_match('/[A-F0-9]{4}(?:-[A-F0-9]{4}){7}/', $sent->body, $match);
    $code = $match[0] ?? '';
    mailCheck($code !== '' && substr_count($sent->body, $code) === 2, $kind.' two variable occurrences share one code without automatic footer');
    mailCheck(!str_contains($sent->body, '{mail.pruefziffer}') && !str_contains($sent->body, '{{'), $kind.' both brace forms fully resolved');
    mailSame($sent->body, end($rows)['message']['body'], $kind.' archive matches actual send');
    mailCheck($service->checkMail($code, 'other.example.test', $log) !== null, $kind.' actual code verifies');
    mailSame(null, $service->checkMail($code, 'wenzel.example.test', $log), $kind.' correct tenant boundary');
    foreach (['to','subject','fromEmail','fromName','replyTo','cc','bcc','html','attachments','format','tenantId'] as $field) mailSame($mail->$field, $sent->$field, $kind.' preserves '.$field);
    $codes[]=$code;
}
mailSame(count($codes), count(array_unique($codes)), 'Each send gets its own code');

foreach (['Text','HTML'] as $type) {
    $graph=['subject'=>'Graph', 'body'=>['contentType'=>$type,'content'=>'Prüfziffer: {mail.pruefziffer} / {{mail.pruefziffer}}'], 'toRecipients'=>[['emailAddress'=>['address'=>'to@example.test']]], 'attachments'=>[]];
    $sent=null;
    $log->sendGraph($graph, 'sender@example.test', static function(array $prepared) use (&$sent):bool {$sent=$prepared; return true;}, 11);
    preg_match('/[A-F0-9]{4}(?:-[A-F0-9]{4}){7}/', $sent['body']['content'], $match);
    mailSame(2, substr_count($sent['body']['content'], $match[0]), 'Graph '.$type.' uses reserved code everywhere');
    mailSame($sent['body']['content'], end($rows)['message']['body'], 'Graph archive matches send');
    mailCheck($service->checkMail($match[0], 'wenzel.example.test', $log)!==null, 'Graph code verifies');
}

$_ENV['AUTHENTICITY_CHECK_ENABLED']='0';
$noProofLog = new MailLogService(indexWriter:static fn()=>null);
foreach ([$noProofLog, $log] as $logger) {
    $mail=new MailMessage('to@example.test','Betreff','Vorher {mail.pruefziffer} / {{mail.pruefziffer}} nachher','sender@example.test','','',tenantId:33);
    $logger->send($mail, 'fixture', static function(MailMessage $prepared):bool {mailSame('Vorher  /  nachher',$prepared->body,'Disabled check/tenant leaves no literal token or fake code');return true;});
    $logger->sendGraph(['subject'=>'Graph','body'=>['contentType'=>'Text','content'=>'Vorher {mail.pruefziffer} nachher']], 'sender@example.test', static function(array $prepared):bool {mailSame('Vorher  nachher',$prepared['body']['content'],'Graph without proof clears token');return true;}, 33);
}
// Register failure must keep the existing send behavior and never send a placeholder as a code.
file_put_contents($root.'/blocked', 'not a directory');
$broken = new MailLogService(indexWriter:static fn()=>null, authenticity:new AuthenticityService($pdo,new AuthenticityRegistry($root.'/blocked')));
$broken->send(new MailMessage('to@example.test','Betreff','Code: {mail.pruefziffer}','sender@example.test','','',tenantId:11), 'fixture', static function(MailMessage $prepared):bool {mailSame('Code: ', $prepared->body, 'Register failure clears token without blocking mail');return true;});
mailSame('Unverändert {andere.variable}', MailAuthenticityVariableService::replace('Unverändert {andere.variable}', null), 'Other tokens and content untouched');
echo "Mail authenticity variable: templates, HTML/text, footers, Graph, actual payload/archive/proof, tenant isolation and unavailable proof passed.\n";
