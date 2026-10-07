<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{TenderSubmissionMessage,EditorVariableCatalogService};
$GLOBALS['mail_settings']['system_mail_template_enabled']='0';
$values=TenderSubmissionMessage::values(
    ['id'=>42,'title'=>'Größe & <Wien>','submission_deadline'=>'2026-10-09 12:00:00'],
    ['name'=>'Kunde "Süd"','main_customer_number'=>'123'],
    ['first_name'=>'Anna','last_name'=>'Beispiel','email'=>'anna@example.invalid','salutation'=>'Frau'],
    ['name'=>'Eva','email'=>'eva@example.invalid','signature_text'=>"Eva\nLogistik"],
    [['original_name'=>'Preise.xlsx']]
);
foreach(EditorVariableCatalogService::items('tender-submission') as $item) {
    if(in_array($item['token'],['{mail.pruefziffer}','{mail.pruefhinweis}'],true)){
        $reserved=TenderSubmissionMessage::render('Test',$item['token'],$values);
        mailCheck(str_contains($reserved['body'],$item['token']),'Transport variable remains reserved until send');
    }elseif(str_ends_with($item['token'],'.cl}')){
        $cleared=TenderSubmissionMessage::render('Test','Telefon: '.$item['token'], $values);
        mailCheck(!str_contains($cleared['body'],'Telefon:') && !str_contains($cleared['body'],'.cl}'),'Empty phone line clears in submission mail');
    }else mailCheck(array_key_exists($item['token'],$values),'Every offered variable resolves: '.$item['token']);
}
$body=json_encode(['blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'<b>{tender.title}</b><img src=x onerror=alert(1)>']],
    ['type'=>'list','data'=>['style'=>'ordered','items'=>[['content'=>'{{contact.email}}','items'=>[]]]]],
    ['type'=>'paragraph','data'=>['text'=>'{user.signature}']],
]],JSON_THROW_ON_ERROR);
$result=TenderSubmissionMessage::render('{tender.title} / {{customer.number}}',$body,$values);
mailSame('Größe & <Wien> / 123',$result['subject'],'Subject remains text');
mailCheck($result['html']&&str_contains($result['body'],'<b>Größe &amp; &lt;Wien&gt;</b>'),'Rich formatting and escaped values');
mailCheck(str_contains($result['body'],'anna@example.invalid')&&!str_contains($result['body'],'onerror')&&!str_contains($result['body'],'<img'),'Safe rich output');
mailCheck(!str_contains($result['body'],'"blocks"')&&!str_contains($result['body'],'{user.signature}'),'No source JSON or unresolved signature');
$result=TenderSubmissionMessage::render('Alt','<nicht HTML> {contact.first_name}',$values);
mailSame(false,$result['html'],'Existing plain-text submissions stay plain');
mailSame('<nicht HTML> Anna',$result['body'],'Plain values resolved');
mailThrows(fn()=>TenderSubmissionMessage::render('{tender.title}','', ['{tender.title}'=>"Titel\r\nBcc: other@example.invalid"]),'Betreff');
mailThrows(fn()=>TenderSubmissionMessage::render('{tender.title}','', ['{tender.title}'=>str_repeat('a',256)]),'Betreff');
echo "Tender submission message tests passed.\n";

$url='https://customer.example.invalid/tender/package?link=42#token='.str_repeat('a',64);
$linkValues=TenderSubmissionMessage::values([],[],[],[],[],['url'=>$url,'expires_at'=>'16.10.2026 12:00']);
foreach(['{download.url}','{{download.url}}','{download.expires_at}','{{download.expires_at}}'] as $token)mailCheck(TenderSubmissionMessage::needsDownload('Test',$token),'Link variable not detected');
mailCheck(!TenderSubmissionMessage::needsDownload('Test','Existing attachment-only message'),'Unexpected link for existing message');
$rich=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{download.url} / {{download.expires_at}}']],['type'=>'paragraph','data'=>['text'=>'{{download.url}}']]]],JSON_THROW_ON_ERROR);
$result=TenderSubmissionMessage::render('Test',$rich,$linkValues);
$dom=Dom\HTMLDocument::createFromString($result['body'],LIBXML_NOERROR);$anchors=$dom->getElementsByTagName('a');
mailSame(2,$anchors->length,'Both brace aliases retained as buttons');
foreach($anchors as $a){mailSame($url,$a->getAttribute('href'),'Button URL changed');mailCheck(str_contains($a->getAttribute('style'),'display:inline-block'),'Mail button style missing');}
mailSame('Ergebnisdokumente öffnen',$anchors->item(0)->textContent,'Bare URL needs label');
mailSame('Ergebnisdokumente öffnen',$anchors->item(1)->textContent,'Double-brace URL needs label');
mailCheck(str_contains($result['body'],'16.10.2026 12:00'),'Expiry unresolved');
$result=TenderSubmissionMessage::render('Test','{download.url} bis {download.expires_at}',$linkValues);
mailCheck(!$result['html']&&str_contains($result['body'],$url),'Plain mail URL lost');
echo "Tender download variables: aliases, editor links, button labels, expiry and plain URLs passed.\n";

mailThrows(fn()=>TenderSubmissionMessage::render('{download.url}','Text',$linkValues),'Nachrichtentext');
mailCheck(TenderSubmissionMessage::needsDownload('Test',str_replace('{download.url}',chr(92).'u007bdownload.url'.chr(92).'u007d',$rich)),'Encoded editor variable not detected');

// Both editor and legacy messages use the configured common frame when enabled.
$GLOBALS['mail_settings'] = [
    'system_mail_template_logo_url'=>'https://example.invalid/logo.png',
    'system_mail_template_eyebrow'=>'Ausschreibung',
    'system_mail_template_footer'=>'Konfigurierte Fußzeile',
    'system_mail_template_primary'=>'#123456',
];
foreach ([$rich, "<nicht HTML> & Grüße\n\n{download.url} bis {download.expires_at}"] as $input) {
    $result=TenderSubmissionMessage::render('Ergebnisse & Unterlagen',$input,$linkValues);
    mailCheck($result['html'],'Standard design needs an HTML message');
    $dom=Dom\HTMLDocument::createFromString($result['body'],LIBXML_NOERROR);
    mailSame(1,$dom->getElementsByTagName('h1')->length,'Exactly one mail heading');
    mailSame('Ergebnisse & Unterlagen',$dom->getElementsByTagName('h1')->item(0)->textContent,'Subject heading preserved');
    mailSame('https://example.invalid/logo.png',$dom->getElementsByTagName('img')->item(0)->getAttribute('src'),'Configured logo missing');
    mailCheck(str_contains($result['body'],'Konfigurierte Fußzeile')&&str_contains($result['body'],'Ausschreibung'),'Configured badge/footer missing');
    foreach ($dom->getElementsByTagName('a') as $anchor) {
        mailSame($url,$anchor->getAttribute('href'),'Framing changed customer link');
        mailCheck(str_contains($anchor->getAttribute('style'),'display:inline-block')&&str_contains($anchor->getAttribute('style'),'#123456'),'Configured button style missing');
        mailSame('Ergebnisdokumente öffnen',$anchor->textContent,'Customer link label missing');
    }
    mailCheck(str_contains($result['body'],'16.10.2026 12:00'),'Expiry lost in frame');
    mailSame([$result['body'],true],App\Services\SystemMailTemplateService::prepare($result['subject'],$result['body'],true),'Frame must not be duplicated');
}
mailCheck(str_contains($result['body'],'&lt;nicht HTML&gt; &amp; Grüße'),'Legacy text must not become markup');
$result=TenderSubmissionMessage::render('Leer','',$values);
mailCheck($result['html']&&str_contains($result['body'],'Konfigurierte Fußzeile'),'Empty message retains standard design');
echo "Tender customer mail: standard frame, configuration, legacy escaping, link buttons and disabled setting passed.\n";
