<?php
declare(strict_types=1);
require_once __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{MailEditorService, MailBadgeService, MailStyleService, SystemMailTemplateService, OfferMailTemplateService};

$GLOBALS['mail_settings'] = ['system_mail_template_logo_url'=>'https://example.test/logo.png'];
foreach (['', 'Größe & Süd', 'Zeile 1'."\r\n".'Zeile 2', '<p>Grüße<br>Österreich &amp; Süd</p>', '{"broken":', '{"time":1,"blocks":[],"version":"2.31.6"}'] as $value) {
    $html = MailEditorService::html($value);
    mailCheck(!str_contains($html, '"blocks"'), 'Editor.js structure is never shown as mail body');
    mailSame(trim($value), MailEditorService::textareaValue($value), 'Legacy template storage is preserved');
}
$template = json_encode(['time'=>1788700524292,'blocks'=>[
    ['type'=>'paragraph','data'=>['text'=>'Firma: {customer.name}']],
    ['type'=>'paragraph','data'=>['text'=>'Änderung: {lead.change}']],
    ['type'=>'list','data'=>['items'=>[['content'=>'{customer.name}','items'=>[['content'=>'{lead.change}']]]]]],
    ['type'=>'paragraph','data'=>['text'=>'Mit freundlichen Grüßen {user.signature}']],
], 'version'=>'2.31.6'], JSON_UNESCAPED_UNICODE);
$values = ['{customer.name}'=>'"Müller" & Söhne <Wien>', '{lead.change}'=>"Größe\nÄnderung", '{user.signature}'=>"Jörg Müller\nTelefon: 123\nÖsterreich"];
$mapped = MailEditorService::applyMap($template, $values);
mailCheck(editorjs_is_json($mapped), 'Quotes and umlauts keep Editor.js JSON valid');
$decoded = json_decode($mapped, true);
mailSame('&quot;Müller&quot; &amp; Söhne &lt;Wien&gt;', $decoded['blocks'][2]['data']['items'][0]['content'], 'Nested list values escaped');
mailSame('Größe<br>Änderung', $decoded['blocks'][2]['data']['items'][0]['items'][0]['content'], 'Nested line breaks retained');
$paragraphs = array_column(array_column($decoded['blocks'],'data'),'text');
mailCheck(in_array('Telefon: 123', $paragraphs,true), 'Signature line remains a separate paragraph');
mailCheck(in_array('Österreich', $paragraphs,true), 'Final signature line preserved without indentation');
$html = OfferMailTemplateService::renderHtml($template, $values);
mailCheck(str_contains($html, 'Müller') && str_contains($html, 'Söhne'), 'Offer renderer resolves quoted customer name');
mailCheck(!str_contains($html, '"blocks"') && !str_contains($html, '{customer.name}'), 'Offer HTML does not show raw template JSON');
mailSame("Grüße\nÖsterreich & Süd", MailEditorService::plainFromHtml('<p>Grüße<br>Österreich &amp; Süd</p>'), 'Entities and plain line breaks');
mailSame("Mit freundlichen Grüßen\n{user.signature}", MailEditorService::signatureLinebreaks('Mit freundlichen Grüßen {user.signature}', "\n"), 'Salutation signature separator');
$legacy = json_encode(['blocks'=>[['type'=>'list','data'=>['items'=>['Größe &amp; Süd',['content'=>'Österreich<br>Graz']]]]]]);
mailSame("• Größe & Süd\n\n• Österreich\nGraz", MailEditorService::plain($legacy), 'Historical list item formats');

$body = MailBadgeService::withBadge('Grüße', 'Änderung');
mailSame('Änderung', MailBadgeService::extract($body), 'Encoded badge round trip');
mailSame('Grüße', $body, 'Badge marker removed from body');
[$frame, $isHtml] = SystemMailTemplateService::prepare('Angebot <Größe>', MailBadgeService::withoutBadge("Österreich\n\nhttps://example.test/angebot?x=1&y=2"), false);
mailSame(true, $isHtml, 'System wrapper renders HTML');
mailCheck(str_contains($frame, 'Angebot &lt;Größe&gt;'), 'Subject escaped in frame');
mailCheck(!str_contains($frame,'__WENZEL_NO_BADGE__') && !str_contains($frame,'text-transform:uppercase'), 'Explicit no-badge setting');
mailCheck(str_contains($frame,'href="https://example.test/angebot?x=1&amp;y=2"'), 'Standalone URL rendered as escaped link');
mailSame([$frame, true], SystemMailTemplateService::prepare('Subject', $frame, true), 'Repeated preparation does not duplicate wrapper');
mailCheck(!str_contains($frame, 'background:#eef2f6;'), 'All system mails omit the gray outer background');
[$offerFrame] = SystemMailTemplateService::prepare(
    'Angebot versendet: WEL26-00534 · langer Betreff',
    MailBadgeService::withBadge('<p>Angebot öffnen</p>', 'Neues Angebot'),
    true,
    ['customer'=>'Kunde & Partner <GmbH>', 'title'=>'Transportanfrage <Schwerte> // 3033510']
);
mailCheck(!str_contains($offerFrame, 'background:#eef2f6;'), 'New-offer mail has no gray outer background');
mailCheck(str_contains($offerFrame, 'background:#111429;') && str_contains($offerFrame, 'background:#ffffff;'), 'Header and content backgrounds remain unchanged');
mailCheck(str_contains($offerFrame, '>Neues Angebot</div>'), 'New offer badge rendered');
mailCheck((bool)preg_match('~<h1[^>]*>Kunde &amp; Partner &lt;GmbH&gt;</h1>~', $offerFrame), 'Customer is the escaped heading');
mailCheck(str_contains($offerFrame, 'Transportanfrage &lt;Schwerte&gt; // 3033510</p>'), 'Offer designation is a separate escaped line');
mailCheck(!str_contains($offerFrame, 'Angebot versendet:'), 'Long subject is not repeated as the heading');
mailSame([$offerFrame, true], SystemMailTemplateService::prepare('Original mail subject', $offerFrame, true), 'Delivery preparation retains the custom heading without a second wrapper');
[$emptyTitleFrame] = SystemMailTemplateService::prepare('Subject', '<p>Body</p>', true, ['customer'=>'Kunde', 'title'=>'']);
mailCheck(!str_contains($emptyTitleFrame, 'font-size:18px;line-height:1.45'), 'Missing designation produces no empty subtitle');
$GLOBALS['mail_settings']['system_mail_template_enabled']='0';
mailSame(['Grüße',false], SystemMailTemplateService::prepare('Subject','Grüße',false), 'Disabled system frame leaves content unchanged');
foreach (['-1'=>8.0,'100'=>14.0,'10,5'=>10.5,'invalid'=>10.5] as $input=>$expected) {
    $GLOBALS['mail_settings']['offer_mail_font_size_pt']=$input;
    mailSame($expected, MailStyleService::fontSizePt(), 'Font-size settings clamp and normalize');
}
mailSame('#82BC21', SystemMailTemplateService::primary(), 'Brand color fallback');
echo "mail template services test passed\n";
