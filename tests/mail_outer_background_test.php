<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Services\{PublicRequestMailService, SystemMailTemplateService};
use App\Views\NewsletterMailRenderer;
mailFixture();
$GLOBALS['mail_settings'] = ['system_mail_template_logo_url'=>'https://example.test/logo.png', 'public_request_customer_mail_logo_url'=>'https://example.test/logo.png'];
$data=['request_kind'=>'request','company_name'=>'Testkunde & Partner','contact_name'=>'Testkontakt','service_type'=>'general_cargo'];
$frames = [
    'offer-link'=>SystemMailTemplateService::prepare('Ihr Link zum Angebot Nr. WEL26-00001-V2 * Palettenlogistik 2026', '<p><a href="https://example.test/angebot">Angebot öffnen</a></p>', true)[0],
    'customer-request'=>PublicRequestMailService::customerHtml($data, 'TEST-42'),
    'internal-request'=>PublicRequestMailService::internalHtml($data, 'TEST-42', 'https://example.test/lead'),
];
foreach (['classic'=>'32px', 'compact'=>'20px'] as $style=>$padding) {
    $frames['newsletter-'.$style]=NewsletterMailRenderer::html('Vorschau & Test',760,$padding,'<h2>Neuigkeiten</h2><div style="background:#f5f5f5">Bewusst hinterlegter Inhaltsblock</div>','Newsletter-Fußzeile','https://example.test/abmelden?x=1&y=2');
}
foreach ($frames as $kind=>$html) {
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath=new DOMXPath($dom);
    $outer=$xpath->query('/html/body')->item(0);
    if (!str_starts_with($kind,'newsletter-')) { $outer=$xpath->query('/html/body/div')->item(0); }
    mailCheck($outer instanceof DOMElement, $kind.' outer container exists');
    mailCheck(!preg_match('/background(?:-color)?\s*:/i',$outer->getAttribute('style')), $kind.' has no imposed outer background');
    $outerTable=$xpath->query('./table', $outer)->item(0);
    if($outerTable instanceof DOMElement)mailCheck(!preg_match('/background(?:-color)?\s*:/i',$outerTable->getAttribute('style')), $kind.' outer table has no imposed background');
    mailCheck(str_contains($html, 'background:#fff'), $kind.' content surface remains white');
    [$prepared] = SystemMailTemplateService::prepare('Delivery', $html, true);
    mailCheck(!str_contains($prepared, '#eef2f6'), $kind.' delivery does not reintroduce a gray outer background');
    mailSame([$prepared,true],SystemMailTemplateService::prepare('Delivery', $prepared, true),$kind.' repeated preparation preserves the frame');
}
mailCheck(str_contains($frames['offer-link'],'WEL26-00001-V2 * Palettenlogistik 2026') && str_contains($frames['offer-link'],'https://example.test/angebot'), 'Customer subject and offer link preserved');
foreach (['customer-request','internal-request'] as $kind) {
    mailCheck(str_contains($frames[$kind], 'TEST-42') && str_contains($frames[$kind], 'Testkunde &amp; Partner'), $kind.' reference and summary retained');
    mailCheck(str_contains($frames[$kind],'background:#f7f9fb'), $kind.' summary section highlighting retained');
}
foreach (['newsletter-classic','newsletter-compact'] as $kind) {
    mailCheck(str_contains($frames[$kind],'background:#f5f5f5'), $kind.' intentional content backgrounds retained');
    mailCheck(str_contains($frames[$kind],'https://example.test/abmelden?x=1&amp;y=2') && str_contains($frames[$kind],'Newsletter-Fußzeile'), $kind.' unsubscribe link and footer preserved');
}
echo "mail outer background regression passed\n";
